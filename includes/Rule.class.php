<?php 
namespace Penthouse\AutomaticProductCategories;

defined('ABSPATH') || exit;

class Rule {
	const ENABLED_FOR_NEW_PRODUCTS = 1;
	const ENABLED_FOR_EXISTING_PRODUCTS = 2;
	const ENABLED_DAILY = 3; // no longer used
	const ENABLED_SCHEDULE = 4;
	
	const SCHEDULE_DAILY = 11;
	
	private $name;
	private $isEnabled = true;
	private $isEnabledForNew = false;
	private $isEnabledForExisting = false;
	private $isEnabledSchedule = false;
	private $isEnabledScheduleDaily = false;
	private $conditionsEnable = true;
	private $conditionsAny = false;
	private $conditions = [];
	private $actions = [];
	private $actionsFalse = [];
	private $id;
	private $created_at;
	
	private static $lastId = 0;
	
	function __construct() {
		$this->name = __('New Rule', 'automatic-product-categories-for-woocommerce');
	}
	
	function isSatisfiedBy($product) {
		if (!$this->conditionsEnable) {
			return true;
		}
		
		foreach ($this->conditions as $condition) {
			if ($condition->isSatisfiedBy($product) == $this->conditionsAny) {
				return $this->conditionsAny;
			}
		}
		
		return !$this->conditionsAny;
	}
	
	function applyTo($product) {
		$productId = $product->get_id();
		foreach ( ($this->isSatisfiedBy($product) ? $this->actions : $this->actionsFalse) as $action ) {
			if (substr($action['action'], -7) == '_remove') {
				$taxonomy = substr($action['action'], 0, -7);
				$itemId = apply_filters('php_apc_action_item_id', (int) $action['itemId'], $taxonomy, $product, true); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- php_apc_ is the plugin prefix; public hook used by the Pro add-on.
				if ($itemId) {
					wp_remove_object_terms($productId, $itemId, $taxonomy);
					// Clear term cache immediately after modification
					clean_object_term_cache($productId, $taxonomy);
					if ($taxonomy == 'product_cat') {
						$assignedCategories = wp_get_object_terms($productId, 'product_cat', ['orderby' => 'none', 'fields' => 'ids']);
						if (is_array($assignedCategories) && empty($assignedCategories)) {
							$defaultCategory = (int) get_option('default_product_cat', 0);
							if ($defaultCategory) {
								wp_set_object_terms($productId, $defaultCategory, 'product_cat', true);
								clean_object_term_cache($productId, 'product_cat');
							}
						}
					}
				}
			} else {
				$itemId = apply_filters('php_apc_action_item_id', (int) $action['itemId'], $action['action'], $product, false); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- php_apc_ is the plugin prefix; public hook used by the Pro add-on.
				if ($itemId) {
					wp_set_object_terms($productId, $itemId, $action['action'], true);
					// Clear term cache immediately after modification
					clean_object_term_cache($productId, $action['action']);
					if ($action['action'] == 'product_cat') {
						wp_remove_object_terms($productId, (int) get_option('default_product_cat', 0), 'product_cat');
						clean_object_term_cache($productId, 'product_cat');
					}
				}
			}
		}
	}
	
	function toArray() {
		return [
			'id' => $this->id,
			'name' => $this->name,
			'enable' => (int) $this->isEnabled,
			'enable_new' => (int) $this->isEnabledForNew,
			'enable_existing' => (int) $this->isEnabledForExisting,
			'enable_schedule' => (int) $this->isEnabledSchedule,
			'enable_schedule_daily' => (int) $this->isEnabledScheduleDaily,
			'conditions' => array_map(function($condition) {
				return $condition->toArray();
			}, $this->conditions),
			'conditions_enable' => (int) $this->conditionsEnable,
			'conditions_any' => (int) $this->conditionsAny,
			'actions' => $this->actions,
			'actions_false' => $this->actionsFalse,
			'created_at' => $this->created_at ?? null
	];
	}
	
	static function fromArray($arr) {
		if (!is_array($arr)) {
			throw new \Exception();
		}
		$rule = new Rule();
		$rule->populateFromArray($arr);
		return $rule;
	}
	
	public function populateFromArray($arr) {

		if (isset($arr['id'])) {
			$this->setId( $arr['id'] );
		}

		if (isset($arr['name'])) {
			$this->setName( $arr['name'] );
		}

		if (isset($arr['created_at'])) {
			$this->created_at = $arr['created_at'];
		}
		
		$this->setIsEnabled(null, (bool) ( $arr['enable'] ?? (!empty($arr['enable_new']) || !empty($arr['enable_existing']) || !empty($arr['enable_daily'])) ));
		
		if (!empty($arr['enable_new'])) {
			$this->setIsEnabled(self::ENABLED_FOR_NEW_PRODUCTS);
		}
		
		if (!empty($arr['enable_existing'])) {
			$this->setIsEnabled(self::ENABLED_FOR_EXISTING_PRODUCTS);
		}
		
		if (!empty($arr['enable_schedule'])) {
			$this->setIsEnabled(self::ENABLED_SCHEDULE);
		}
		
		if (!empty($arr['enable_schedule_daily'])) {
			$this->setIsScheduleEnabled(self::SCHEDULE_DAILY);
		}
		
		if (!empty($arr['enable_daily'])) {
			$this->setIsEnabled(self::ENABLED_SCHEDULE);
			$this->setIsScheduleEnabled(self::SCHEDULE_DAILY);
		}
		
		if (empty($arr['conditions_enable']) && !isset($arr['terms'])) {
			$this->setIsConditionsEnabled(false);
		}
		
		if (!empty($arr['conditions_any'])) {
			$this->setIsConditionsAny();
		}
		
		if (isset($arr['conditions'])) {
			require_once(__DIR__.'/RuleCondition.class.php');
			
			if (!is_array($arr['conditions'])) {
				throw new \Exception();
			}
			
			array_map(function($conditionData) {
				try {
					$this->addCondition( RuleCondition::fromArray($conditionData) );
				} catch (\Exception $ex) { }
			}, $arr['conditions']);
		}
		
		foreach (['actions', 'actions_false'] as $isFalse => $arrKey) {
			if (isset($arr[$arrKey])) {
				if (!is_array($arr[$arrKey])) {
					throw new \Exception();
				}
				
				foreach ($arr[$arrKey] as $action) {
					try {
						$this->addAction( $action['action'], (int) $action['itemId'], (bool) $isFalse );
					} catch (\Exception $ex) { }
				}
			}
		}
		
		if (isset($arr['terms'])) {
			if (!is_array($arr['terms'])) {
				throw new \Exception();
			}
			
			foreach ($arr['terms'] as $taxonomy => $terms) {
				array_map(function($termId) use ($taxonomy, $arr) {
					try {
						$this->addAction( $taxonomy, (int) $termId );
						if (empty($arr['positive_only'])) {
							$this->addAction( $taxonomy.'_remove', (int) $termId, true );
						}
					} catch (\Exception $ex) { }
				}, $terms);
			}
		}
	}
	
	function getId() {
		return $this->id;
	}
	
	function setId($id) {
		$this->id = (int) $id;
	}
	
	function setName($name) {
		$this->name = $name;
	}
	
	function getName() {
		return $this->name;
	}
	
	function setIsConditionsEnabled($enable=true) {
		$this->conditionsEnable = (bool) $enable;
	}
	
	function isConditionsEnabled() {
		return $this->conditionsEnable;
	}
	
	function setIsConditionsAny($any=true) {
		$this->conditionsAny = (bool) $any;
	}
	
	function isConditionsAny() {
		return $this->conditionsAny;
	}
	
	function setIsEnabled($mode=null, $enabled=true) {
		switch ($mode) {
			case null:
				$this->isEnabled = (bool) $enabled;
				break;
			case self::ENABLED_FOR_NEW_PRODUCTS:
				$this->isEnabledForNew = (bool) $enabled;
				break;
			case self::ENABLED_FOR_EXISTING_PRODUCTS:
				$this->isEnabledForExisting = (bool) $enabled;
				break;
			case self::ENABLED_SCHEDULE:
				$this->isEnabledSchedule = (bool) $enabled;
				break;
		}
	}
	
	function isEnabled($mode=null) {
		switch ($mode) {
			case null:
				return $this->isEnabled;
			case self::ENABLED_FOR_NEW_PRODUCTS:
				return $this->isEnabledForNew;
			case self::ENABLED_FOR_EXISTING_PRODUCTS:
				return $this->isEnabledForExisting;
			case self::ENABLED_SCHEDULE:
				return $this->isEnabledSchedule;
		}
	}
	
	function setIsScheduleEnabled($schedule, $enabled=true) {
		switch ($schedule) {
			case self::SCHEDULE_DAILY:
				$this->isEnabledScheduleDaily = (bool) $enabled;
				break;
		}
	}
	
	function isScheduleEnabled($schedule) {
		if ($schedule === 'daily') {
			$schedule = self::SCHEDULE_DAILY;
		}
		return in_array($schedule, $this->getSchedules());
	}
	
	function getSchedules() {
		return $this->isEnabledScheduleDaily ? [self::SCHEDULE_DAILY] : [];
	}
	
	function getSupportedActions() {
		return ['product_cat', 'product_cat_remove', 'product_tag', 'product_tag_remove'];
	}
	
	function addAction($action, $itemId, $ifFalse=false) {
		if (!in_array($action, $this->getSupportedActions()) || !term_exists((int) $itemId, substr($action, -7) == '_remove' ? substr($action, 0, -7) : $action)) {
			throw new \Exception();
		}
		
		if ($ifFalse) {
			$this->actionsFalse[] = [
				'action' => $action,
				'itemId' => $itemId
			];
		} else {
			$this->actions[] = [
				'action' => $action,
				'itemId' => $itemId
			];
		}
	}
	
	function addCondition(RuleCondition $condition) {
		$this->conditions[] = $condition;
	}
	
	function getConditions() {
		return $this->conditions;
	}
	
	function hasActionsFalse() {
		return !empty($this->actionsFalse);
	}
	
	static function getActions() {
		// phpcs:ignore WordPressVIPMinimum.Performance.WPQueryParams.PostNotIn_exclude
		$categories = array_map('html_entity_decode', get_terms(['taxonomy' => 'product_cat', 'fields' => 'id=>name', 'hide_empty' => false ]));
		$tags = array_map('html_entity_decode', get_terms(['taxonomy' => 'product_tag', 'fields' => 'id=>name', 'hide_empty' => false]));
		return [
			'product_cat' => [
				'title' => __('add category', 'automatic-product-categories-for-woocommerce'),
				'items' => $categories
			],
			'product_cat_remove' => [
				'title' => __('remove category', 'automatic-product-categories-for-woocommerce'),
				'items' => $categories
			],
			'product_tag' => [
				'title' => __('add tag', 'automatic-product-categories-for-woocommerce'),
				'items' => $tags
			],
			'product_tag_remove' => [
				'title' => __('remove tag', 'automatic-product-categories-for-woocommerce'),
				'items' => $tags
			]
		];
	}
		
}