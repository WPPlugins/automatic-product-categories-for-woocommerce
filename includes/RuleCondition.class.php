<?php 
namespace Penthouse\AutomaticProductCategories;

defined('ABSPATH') || exit;

class RuleCondition {
	
	// Number operators for the meta field condition (the text operators keep their own keys)
	const NUMERIC_META_MATCH_TYPES = ['==', '!=', '>', '>=', '<', '<=', 'between', 'notbetween'];
	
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
				if (!empty($types[$type]['numeric_match_types'])) {
					$allowedMatchTypes = array_merge($allowedMatchTypes, self::NUMERIC_META_MATCH_TYPES);
				}
				break;
			case 'number':
			case 'currency':
				$allowedMatchTypes = ['exact', 'notexact', '<', '<=', '>', '>=', 'between', 'notbetween'];
				break;
			case 'secondary_select':
			case 'searchable_select':
				$allowedMatchTypes = ['', 'not'];
				break;
			default:
				$allowedMatchTypes = [''];
		}
		
		$allowedMatchTypes = apply_filters('berrypress_apc_allowed_match_types', $allowedMatchTypes, $type, $types[$type]);
	
		$matchType = wp_specialchars_decode($matchType);
		
		if (!in_array($matchType, $allowedMatchTypes)) {
			throw new \Exception();
		}
		
		$this->matchType = $matchType;
	}
	
	function toArray() {
		return [$this->type, $this->matchType, $this->values];
	}
	
	function getType() {
		return $this->type;
	}
	
	function getValue() {
		return isset($this->values[0]) ? $this->values[0] : null;
	}
	
	function getValues() {
		return $this->values;
	}
	
	function getMatchType() {
		return $this->matchType;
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
		$testValues = (array) $testValues;
		$filtered = apply_filters('berrypress_apc_list_match', null, $this->matchType, $testValues, $this->values, $useValue2);
		if ($filtered !== null) {
			return (bool) $filtered;
		}

		if (!isset($this->values[$useValue2 ? 1 : 0])) {
			return false;
		}
		
		$value = ($useValue2 ? $this->values[1] : $this->values[0]);

		$matches = (bool) array_intersect($value, $testValues);
		return $this->matchType === 'not' ? !$matches : $matches;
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
			$conditions = [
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
				'average_rating' => [
					'title' => __('average rating', 'automatic-product-categories-for-woocommerce'),
					'type' => 'number',
					'note' => __('The average customer review rating of the product, from 0 to 5 (0 if the product has no reviews). For example, "greater than or equal to 4.5" matches highly rated products.', 'automatic-product-categories-for-woocommerce'),
					'test' => function($condition, $product) {
						return $condition->numberValueMatch($product->get_average_rating());
					}
				],
				'review_count' => [
					'title' => __('review count', 'automatic-product-categories-for-woocommerce'),
					'type' => 'number',
					'note' => __('The number of approved customer reviews of the product.', 'automatic-product-categories-for-woocommerce'),
					'test' => function($condition, $product) {
						return $condition->numberValueMatch($product->get_review_count());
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
				'attribute_name' => [
					'title' => __('attribute term name', 'automatic-product-categories-for-woocommerce'),
					'type' => 'item_string',
					'test' => function($condition, $product) use ($attributes) {
						$allMustMatch = $condition->hasExclusiveMatchType();
						foreach ( $attributes as $attribute ) {
							foreach ( wc_get_product_terms( $product->get_id(), 'pa_'.$attribute->attribute_name, ['fields' => 'names'] ) as $termName ) {
								if ( $condition->stringValueMatch(html_entity_decode($termName)) ) {
									if (!$allMustMatch) {
										return true;
									}
								} else if ($allMustMatch) {
									return false;
								}
							}
						}
						return $allMustMatch;
					}
				],
				'meta' => [
					'title' => __('meta field', 'automatic-product-categories-for-woocommerce'),
					'type' => 'secondary_string',
					'options' => self::getProductMetaKeys(),
					// Text operators and number operators (self::NUMERIC_META_MATCH_TYPES)
					'numeric_match_types' => true,
					'note' => __('Text operators compare the meta value as text. Number operators compare it as a number; products where the meta field is missing or not a number never match a number operator.', 'automatic-product-categories-for-woocommerce'),
					'test' => function($condition, $product) {
						$metaValue = self::getProductMetaValue($product, current($condition->getValue()));
						if (in_array($condition->getMatchType(), self::NUMERIC_META_MATCH_TYPES, true)) {
							return self::numericMetaMatch($metaValue, $condition->getMatchType(), $condition->getValues());
						}
						return $condition->stringValueMatch($metaValue, null, true);
					}
				],
				'category_value' => [
					'title' => __('category value', 'automatic-product-categories-for-woocommerce'),
					'type' => 'searchable_select',
					'options' => array_map('html_entity_decode', get_terms(['taxonomy' => 'product_cat', 'fields' => 'id=>name', 'hide_empty' => false, 'orderby' => 'name', 'order' => 'ASC']) ?: []),
					'test' => function($condition, $product) {
						return $condition->listMatch(wc_get_product_terms( $product->get_id(), 'product_cat', ['fields' => 'ids'] ));
					},
					'filter_query' => function($query, $conditionMatchType, $conditionValues) {
						if (empty($query['tax_query'])) {
							// phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_tax_query
							$query['tax_query'] = [];
						} else {
							if (($query['tax_query']['relation'] ?? '') == 'OR') {
								return false;
							}
							$query['tax_query']['relation'] = 'AND';
						}
						$query['tax_query'][] = [
							'taxonomy' => 'product_cat',
							'field' => 'term_id',
							'terms' => $conditionValues,
							'operator' => $conditionMatchType == 'not' ? 'NOT IN' : 'IN'
						];
						return $query;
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
			];
			
			$taxonomies = get_taxonomies(['object_type' => ['product']], 'objects');
			array_walk( $taxonomies, function($taxonomy) use (&$conditions) {
				if (!in_array(
					$taxonomy->name,
					array_merge(
						['product_type', 'product_cat', 'product_tag'],
						array_map(
							function($attribute) {
								return 'pa_'.$attribute->attribute_name;
							},
							wc_get_attribute_taxonomies()
						)
					)
				)) {
					$taxonomyName = $taxonomy->name;
					if (!empty($taxonomy->labels->singular_name)) {
						$title = $taxonomy->labels->singular_name;
					} else if (!empty($taxonomy->labels->name)) {
						$title = $taxonomy->labels->name;
					} else {
						$title = $taxonomyName;
					}
					
					$conditions['taxonomy_'.$taxonomyName] = [
						'title' => sprintf(
							// translators: %s is the option name
							__('%s [Pro]', 'automatic-product-categories-for-woocommerce'),
							// translators: %s is the taxonomy
							sprintf(__('%s name', 'automatic-product-categories-for-woocommerce'), strtolower($title))
						),
						'disabled' => true
					];
					
					// Add a searchable dropdown condition right after the string-match condition for brand taxonomies
					if ($taxonomyName === 'product_brand') {
						$conditions['brand_value'] = [
							'title' => sprintf(
								// translators: %s is the option name
								__('%s [Pro]', 'automatic-product-categories-for-woocommerce'),
								__('brand value', 'automatic-product-categories-for-woocommerce')
							),
							'disabled' => true
						];
					}
					
				}
			} );
			
			$conditions['index'] = [
				'title' => sprintf(
							// translators: %s is the option name
							__('%s [Pro]', 'automatic-product-categories-for-woocommerce'),
							__('index', 'automatic-product-categories-for-woocommerce')
						),
				'disabled' => true
			];
			
			$conditions['prob_percent'] = [
				'title' => sprintf(
							// translators: %s is the option name
							__('%s [Pro]', 'automatic-product-categories-for-woocommerce'),
							__('probability (%)', 'automatic-product-categories-for-woocommerce')
						),
				'disabled' => true
			];
			
			$conditions['prob_count'] = [
				'title' => sprintf(
							// translators: %s is the option name
							__('%s [Pro]', 'automatic-product-categories-for-woocommerce'),
							 __('probability (count)', 'automatic-product-categories-for-woocommerce')
						),
				'disabled' => true
			];
			
			self::$types = apply_filters('automatic_product_categories_rule_conditions', $conditions);
		}
		
		return self::$types;
	}
	
	// Return ALL conditions that must be true for products matching ANY of the rules
	public static function getCommonConditions($rules) {
		$conditions = [];
		$types = self::getTypes();
		foreach (array_values($rules) as $i => $rule) {
			$ruleConditions = $rule->getConditions();
			
			if (!$rule->isConditionsEnabled() || empty($ruleConditions)) {
				// If the rule is unconditional, there are no common conditions
				return [];
			}
			
			if ($rule->hasActionsFalse()) {
				// Don't support rules with false actions
				return [];
			}
			
			if ($rule->isConditionsAny() && count($ruleConditions) > 1) {
				// No common conditions if the rule has multiple conditions with OR; ALL conditions from each rule must be required
				return [];
			}
			
			$ruleMatchedConditionTypes = [];
			foreach ($ruleConditions as $condition) {
				$conditionType = $condition->getType();
				$conditionMatchType = $condition->getMatchType();
				if ($types[$conditionType]['type'] == 'secondary_select' || $types[$conditionType]['type'] == 'secondary_string' || !in_array($conditionMatchType, ['', 'exact', 'exacti'], true) ) {
					// Unsupported condition type or match type
					return [];
				}
				$conditionValue = array_merge(...$condition->getValues());
				if (empty($conditionValue)) {
					// Don't return common conditions if value is missing
					return [];
				}
				if (
					!$i // This is the first rule, all conditions are required
					|| isset($conditions[$conditionType][$conditionMatchType]) // We already have a condition of the same type and match type
				) {
					if (!isset($conditions[$conditionType][$conditionMatchType])) {
						// Set up array
						if (isset($conditions[$conditionType])) {
							unset($conditions[$conditionType]); // Different match types for same condition type are not supported - only applies to first rule
							continue;
						} else {
							$conditions[$conditionType] = [];
						}
						$conditions[$conditionType][$conditionMatchType] = [];
					}
					// Add any unique match values
					$conditions[$conditionType][$conditionMatchType] = array_merge($conditions[$conditionType][$conditionMatchType], array_diff($conditionValue, $conditions[$conditionType][$conditionMatchType]));
					$ruleMatchedConditionTypes[$conditionType] = true;
				}
			}
			
			if (!$ruleMatchedConditionTypes) {
				// No common conditions if the rule did not share a condition (type + match type) with prior rule - at least one required condition (type + match type) must overlap throughout
				return [];
			}
			
			// Drop any condition types that the current rule didn't have
			$conditions = array_intersect_key($conditions, $ruleMatchedConditionTypes);
		}
		return $conditions;
	}
	
	/**
	 * Read a product meta value for the meta field condition.
	 * WooCommerce's get_meta() returns an empty string for some of its own meta keys, such as
	 * _wc_average_rating and _wc_review_count, so fall back to the stored post meta.
	 */
	/**
	 * Parse a meta value (or a rule value) as a number. Returns null if it isn't one,
	 * e.g. text, an empty value or a missing meta field. A decimal comma ("4,5") is accepted.
	 */
	public static function parseNumber($value) {
		if (!is_scalar($value) || is_bool($value)) {
			return null;
		}
		$value = trim((string) $value);
		if (preg_match('/^[+-]?\d+,\d+$/', $value)) {
			$value = str_replace(',', '.', $value);
		}
		return is_numeric($value) ? (float) $value : null;
	}
	
	/**
	 * Number comparison for the meta field condition. The rule values are [[meta key], [number, max number]].
	 * A meta value that isn't a number never matches, whatever the operator.
	 */
	public static function numericMetaMatch($metaValue, $matchType, $values) {
		$testNumber = self::parseNumber($metaValue);
		$number = self::parseNumber($values[1][0] ?? null);
		if ($testNumber === null || $number === null) {
			return false;
		}
		
		switch ($matchType) {
			case '==':
				return $testNumber == $number;
			case '!=':
				return $testNumber != $number;
			case '>':
				return $testNumber > $number;
			case '>=':
				return $testNumber >= $number;
			case '<':
				return $testNumber < $number;
			case '<=':
				return $testNumber <= $number;
			case 'between':
			case 'notbetween':
				$maxNumber = self::parseNumber($values[1][1] ?? null);
				if ($maxNumber === null) {
					return false;
				}
				$between = $testNumber >= $number && $testNumber <= $maxNumber;
				return $matchType === 'between' ? $between : !$between;
		}
		
		return false;
	}
	
	public static function getProductMetaValue($product, $key) {
		$value = $product->get_meta($key);
		if ($value === '' && $product->get_id() && metadata_exists('post', $product->get_id(), $key)) {
			$value = get_post_meta($product->get_id(), $key, true);
		}
		return $value;
	}
	
	private static function getProductMetaKeys() {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$result = $wpdb->get_col('SELECT DISTINCT meta_key FROM '.$wpdb->postmeta.' JOIN '.$wpdb->posts.' ON (ID=post_id) WHERE post_type="product" ORDER BY meta_key ASC');
		return array_combine($result, $result);
	}
	
}
