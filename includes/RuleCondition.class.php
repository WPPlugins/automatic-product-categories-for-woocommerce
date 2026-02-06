<?php 
namespace Penthouse\AutomaticProductCategories;

defined('ABSPATH') || exit;

class RuleCondition {
	
	static $types;
	
	private $type;
	private $matchType;
	private $values;
	
	function __construct($type, $matchType, $values) {
		$types = self::getTypes();
		if (!isset($types[$type]) || !is_array($values) || !$values || count($values) > 2 || !is_array($values[0]) || (isset($values[1]) && !is_array($values[1]))) {
			throw new \Exception();
		}
		
		$this->type = $type;
		$this->values = $values;
		
		switch ($types[$type]['type']) {
			case 'string':
			case 'item_string':
			case 'secondary_string':
				$allowedMatchTypes = ['exact', 'exacti', 'notexact', 'notexacti', 'contains', 'containsi', 'notcontains', 'notcontainsi'];
				break;
			case 'number':
			case 'currency':
				$allowedMatchTypes = ['exact', 'notexact', '<', '<=', '>', '>=', 'between', 'notbetween'];
				break;
			default:
				$allowedMatchTypes = [''];
		}
		
		$matchType = wp_specialchars_decode($matchType);
		
		if (!in_array($matchType, $allowedMatchTypes)) {
			throw new \Exception();
		}
		
		$this->matchType = $matchType;
	}
	
	function toArray() {
		return [$this->type, $this->matchType, $this->values];
	}
	
	function getValue() {
		return isset($this->values[0]) ? $this->values[0] : null;
	}
	
	function hasExclusiveMatchType() {
		return substr($this->matchType, 0, 3) == 'not';
	}
	
	function isSatisfiedBy($product) {
		$types = self::getTypes();
		if (!isset($types[$this->type]['test'])) {
			return false;
		}
		return $types[$this->type]['test']($this, $product);
	}
	
	function stringValueMatch($testString, $matchType=null, $useValue2=false) {
		if ($matchType === null) {
			$matchType = $this->matchType;
		}
		
		if (!isset($this->values[$useValue2 ? 1 : 0])) {
			return false;
		}
		
		$testString = (string) $testString;
		$value = (string) ($useValue2 ? $this->values[1][0] : $this->values[0][0]);
		
		switch ($matchType) {
			case 'exact':
				return $testString === $value;
			case 'exacti':
				return strtolower($testString) === strtolower($value);
			case 'notexact':
				return $testString !== $value;
			case 'notexacti':
				return strtolower($testString) !== strtolower($value);
			case 'contains':
				return strpos($testString, $value) !== false;
			case 'containsi':
				return strpos(strtolower($testString), strtolower($value)) !== false;
			case 'notcontains':
				return strpos($testString, $value) === false;
			case 'notcontainsi':
				return strpos(strtolower($testString), strtolower($value)) === false;
		}
		
		return false;
	}
	
	function numberValueMatch($testNumber, $matchType=null, $useValue2=false) {
		if ($matchType === null) {
			$matchType = $this->matchType;
		}
		
		if (!isset($this->values[$useValue2 ? 1 : 0])) {
			return false;
		}
		
		$testNumber = (float) $testNumber;
		$value = (float) ($useValue2 ? $this->values[1][0] : $this->values[0][0]);
		
		switch ($matchType) {
			case 'exact':
				return $testNumber === $value;
			case 'notexact':
				return $testNumber !== $value;
			case '>':
				return $testNumber > $value;
			case '>=':
				return $testNumber >= $value;
			case '<':
				return $testNumber < $value;
			case '<=':
				return $testNumber <= $value;
			case 'between':
				return count($this->values) == 2 && $testNumber >= $value && $testNumber <= (float) $this->values[1][0];
			case 'notbetween':
				return count($this->values) == 2 && ($testNumber < $value || $testNumber > (float) $this->values[1][0]);
		}
		
		return false;
	}
	
	function listMatch($testValues, $useValue2=false) {
		if (!isset($this->values[$useValue2 ? 1 : 0])) {
			return false;
		}
		
		$value = ($useValue2 ? $this->values[1] : $this->values[0]);
		
		return (bool) array_intersect($value, (array) $testValues);
	}
	
	static function fromArray($arr) {
		require_once(__DIR__.'/RuleCondition.class.php');
		if (!is_array($arr) || count($arr) != 3 || !is_array($arr[2]) || count($arr[2]) > 2 || !is_array($arr[2][0]) || (isset($arr[2][1]) && !is_array($arr[2][1]))) {
			throw new \Exception();
		}
		return new RuleCondition(
			$arr[0],
			$arr[1],
			$arr[2]
		);
	}
	
	static function getTypes() {
		if (!isset(self::$types)) {
			$attributes = wc_get_attribute_taxonomies();
			$attributes = array_column($attributes, null, 'attribute_id');
			
			// translators: %1$s = condition name, %2$s = field name, %3$s = creation/modification date, %4$s = product creation/modification
			$dateRuleNote = __( 'The "%1$s" condition is based on the %2$s product field. This field may not always reflect the actual %3$s, for example if it is edited by the user. Evaluation of this condition includes fractional days (at seconds resolution). For example, if 3 days and 6 hours have elapsed since %4$s, this is evaluated as 3.25 days. A rule with value "greater than 3" would be applied, while a rule with value "equal to 3" would not.', 'automatic-product-categories-for-woocommerce' );
			$daysSinceCreated = __('days since created', 'automatic-product-categories-for-woocommerce');
			$daysSinceModified = __('days since modified', 'automatic-product-categories-for-woocommerce');

			$categoriesTagsNote = __(
				'Category & Tag Matching Rules: 
 1) Include - Matches only if the product has a category that exactly matches the provided string. 
 2) Include (case-insensitive) - Same as "Include," but ignores case sensitivity. 
 3) Do not include - Matches products that do not have any categories or tags that fully match the provided string. 
 4) Do not include (case-insensitive) - Same as "Do not include," but ignores case sensitivity. 
 5) Include one or more containing - Matches if at least one of the product\'s categories contains the provided string (not necessarily an exact match). 
 6) Include one or more containing (case-insensitive) - Same as "Include one or more containing," but ignores case sensitivity. 
 7) Do not include any containing - Matches products that do not have any categories or tags containing the provided string. 
 8) Do not include any containing (case-insensitive) - Same as "Do not include any containing," but ignores case sensitivity. 
 Click on the note to open documentation.',
				'automatic-product-categories-for-woocommerce'
			);
			self::$types = apply_filters('automatic_product_categories_rule_conditions', [
				'title' => [
					'title' => __('title', 'automatic-product-categories-for-woocommerce'),
					'type' => 'string',
					'test' => function($condition, $product) {
						return $condition->stringValueMatch($product->get_title());
					}
				],
				'description' => [
					'title' => __('description', 'automatic-product-categories-for-woocommerce'),
					'type' => 'string',
					'test' => function($condition, $product) {
						return $condition->stringValueMatch($product->get_description());
					}
				],
				'price' => [
					'title' => __('price', 'automatic-product-categories-for-woocommerce'),
					'type' => 'currency',
					'test' => function($condition, $product) {
						return $condition->numberValueMatch($product->get_price());
					}
				],
				'sales' => [
					'title' => __('total sales', 'automatic-product-categories-for-woocommerce'),
					'type' => 'currency',
					'test' => function($condition, $product) {
						return $condition->numberValueMatch($product->get_total_sales());
					}
				],
				'type' => [
					'title' => __('type', 'automatic-product-categories-for-woocommerce'),
					'type' => 'select',
					'options' => wc_get_product_types(),
					'test' => function($condition, $product) {
						return $condition->listMatch($product->get_type());
					}
				],
				'created_days' => [
					'title' => $daysSinceCreated,
					'type' => 'number',
					'test' => function($condition, $product) {
						$date = $product->get_date_created();
						return $date ? $condition->numberValueMatch((time() - $date->getTimestamp()) / 86400) : false;
					},
					'note' => sprintf(
						$dateRuleNote,
						$daysSinceCreated,
						'date_created',
						__('creation date', 'automatic-product-categories-for-woocommerce'),
						__('product creation', 'automatic-product-categories-for-woocommerce'),
					),
					'documentation' => 'https://berrypress.co/docs/automatic-product-categories-for-woocommerce/conditions#numeric-comparisons'
				],
				'modified_days' => [
					'title' => $daysSinceModified,
					'type' => 'number',
					'test' => function($condition, $product) {
						$date = $product->get_date_modified();
						return $date ? $condition->numberValueMatch((time() - $date->getTimestamp()) / 86400) : false;
					},
					'note' => sprintf(
						$dateRuleNote,
						$daysSinceModified,
						'date_modified',
						__('modification date', 'automatic-product-categories-for-woocommerce'),
						__('product modification', 'automatic-product-categories-for-woocommerce')
					),
					'documentation' => 'https://berrypress.co/docs/automatic-product-categories-for-woocommerce/conditions#numeric-comparisons'
				],
				'status' => [
					'title' => __('status', 'automatic-product-categories-for-woocommerce'),
					'type' => 'select',
					'options' => get_post_statuses(),
					'test' => function($condition, $product) {
						return $condition->listMatch($product->get_status());
					}
				],
				'stock_status' => [
					'title' => __('stock status', 'automatic-product-categories-for-woocommerce'),
					'type' => 'select',
					'options' => wc_get_product_stock_status_options(),
					'test' => function($condition, $product) {
						return $condition->listMatch($product->get_stock_status());
					}
				],
				'manage_stock' => [
					'title' => __('manage stock enabled', 'automatic-product-categories-for-woocommerce'),
					'type' => 'select',
					'options' => [
						'yes' => __('Yes', 'automatic-product-categories-for-woocommerce'),
						'no' => __('No', 'automatic-product-categories-for-woocommerce'),
					],
					'test' => function($condition, $product) {
						$manages = $product->get_manage_stock() ? 'yes' : 'no';
						return $condition->listMatch($manages);
					}
				],
				'stock_quantity' => [
					'title' => __('stock quantity', 'automatic-product-categories-for-woocommerce'),
					'type' => 'number',
					'test' => function($condition, $product) {
						return $product->get_manage_stock() && $condition->numberValueMatch($product->get_stock_quantity());
					}
				],
				'on_sale' => [
					'title' => __('is on sale', 'automatic-product-categories-for-woocommerce'),
					'type' => 'select',
					'options' => [
						'yes' => __('Yes', 'automatic-product-categories-for-woocommerce'),
						'no' => __('No', 'automatic-product-categories-for-woocommerce')
					],
					'test' => function($condition, $product) {
						return $condition->stringValueMatch($product->is_on_sale() ? 'yes' : 'no', 'exact');
					}
				],
				'attribute' => [
					'title' => __('attribute value', 'automatic-product-categories-for-woocommerce'),
					'type' => 'secondary_select',
					'options' => array_map(function($attribute) {
							return [
								'title' => $attribute->attribute_label,
								'options' => get_terms(['taxonomy' => 'pa_'.$attribute->attribute_name, 'fields' => 'id=>name', 'hide_empty' => false])
							];
						}, $attributes),
					'test' => function($condition, $product) {
						$taxonomyName = wc_attribute_taxonomy_name_by_id((int) current($condition->getValue()));
						return $taxonomyName ? $condition->listMatch(wc_get_product_terms( $product->get_id(), $taxonomyName, ['fields' => 'ids'] ), true) : false;
					}
					
				],
				'meta' => [
					'title' => __('meta field', 'automatic-product-categories-for-woocommerce'),
					'type' => 'secondary_string',
					'options' => self::getProductMetaKeys(),
					'test' => function($condition, $product) {
						return $condition->stringValueMatch($product->get_meta(current($condition->getValue())), null, true);
					}
				],
				'category' => [
					'title' => __('category names', 'automatic-product-categories-for-woocommerce'),
					'type' => 'item_string',
					'test' => function($condition, $product) {
						$allMustMatch = $condition->hasExclusiveMatchType();
						foreach ( wc_get_product_terms( $product->get_id(), 'product_cat', ['fields' => 'names'] ) as $categoryName ) {
							if ( $condition->stringValueMatch(html_entity_decode($categoryName)) ) {
								if (!$allMustMatch) {
									return true;
								}
							} else if ($allMustMatch) {
								return false;
							}
						}
						return $allMustMatch;
					},
					'note' => $categoriesTagsNote,
					'documentation' => 'https://berrypress.co/docs/automatic-product-categories-for-woocommerce/conditions#category-taxonomy-comparisons'
				],
				'tag' => [
					'title' => __('tag names', 'automatic-product-categories-for-woocommerce'),
					'type' => 'item_string',
					'test' => function($condition, $product) {
						$allMustMatch = $condition->hasExclusiveMatchType();
						foreach ( wc_get_product_terms( $product->get_id(), 'product_tag', ['fields' => 'names'] ) as $tagName ) {
							if ( $condition->stringValueMatch(html_entity_decode($tagName)) ) {
								if (!$allMustMatch) {
									return true;
								}
							} else if ($allMustMatch) {
								return false;
							}
						}
						return $allMustMatch;
					},
					'note' => $categoriesTagsNote,
					'documentation' => 'https://berrypress.co/docs/automatic-product-categories-for-woocommerce/conditions#category-taxonomy-comparisons'
				],
			]);
		}
		
		return self::$types;
	}
	
	private static function getProductMetaKeys() {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$result = $wpdb->get_col('SELECT DISTINCT meta_key FROM '.$wpdb->postmeta.' JOIN '.$wpdb->posts.' ON (ID=post_id) WHERE post_type="product" ORDER BY meta_key ASC');
		return array_combine($result, $result);
	}
	
}
