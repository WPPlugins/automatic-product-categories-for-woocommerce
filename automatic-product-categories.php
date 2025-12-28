<?php
/*
 * Plugin Name:       Automatic Product Categories for WooCommerce
 * Version:           1.2.4
 * Description:       Automatically assign product categories to new and existing products based on rules you define.
 * License:           GNU General Public License version 3 or later
 * License URI:       https://www.gnu.org/licenses/gpl-3.0.html
 * Author:            BerryPress
 * Plugin URI:        https://berrypress.com/
 * Requires Plugins:  woocommerce
 * Requires at least: 6.2
 * Text Domain:       automatic-product-categories-for-woocommerce
 * GitHub Plugin URI: BerryPress/automatic-product-categories-for-woocommerce
 * WC tested up to:   10.4
 * WC requires at least: 7.0
 */

namespace Penthouse\AutomaticProductCategories;

defined( 'ABSPATH' ) || exit;

require_once( __DIR__ . '/includes/APCRulesMigration.class.php' );

class AutomaticProductCategories {
	const VERSION = '1.2.4', ADMIN_CAPABILITY = 'manage_woocommerce';

	public $rulesListTable;
	private	$newProductIds = [], $ruleClass, $rulesTable;
	private static $instance;

	public static function instance() {
		if (!isset(self::$instance)) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	public function __construct() {
		add_action('current_screen', [$this, 'onCurrentScreen']);
		add_action('admin_menu', [$this, 'onAdminMenu']);
		add_filter('set-screen-option', [$this, 'filterSubmittedScreenOption'], 10, 3);
		add_action('save_post_product', [$this, 'processNewProduct'], 10, 3);
		add_action('woocommerce_update_product', [$this, 'processExistingProduct'], 10, 2);
		add_action('penthouse_apc_daily_rules', [$this, 'processProductsDaily']);
		add_action('wp_ajax_php_apc_run_rule', [$this, 'runRuleAjax']);
		add_action('admin_init', [$this, 'onAdminInit']);

		// Add Settings link on Plugins screen (single site and network)
		add_filter('plugin_action_links_'.plugin_basename(__FILE__), [$this, 'addPluginActionLinks']);


		// Declare HPOS compatibility
		add_action('before_woocommerce_init', function(){
			if ( class_exists( \Automattic\WooCommerce\Utilities\FeaturesUtil::class ) ) {
				\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'custom_order_tables', __FILE__, true );
			}
		});

	}
	public function onAdminInit() {
		$this->rulesTable()->setup_table();
		(new APCRulesMigration())->migrate();
	}

	public function addPluginActionLinks($links) {
		$settingsUrl = admin_url('admin.php?page=automatic-product-categories-for-woocommerce');
		$links[] = '<a href="'.esc_url($settingsUrl).'">'.esc_html__('Settings', 'automatic-product-categories-for-woocommerce').'</a>';
		return $links;
	}
	
	public function filterSubmittedScreenOption($valueToSave, $screenOptionName, $submittedValue) {
		if ($screenOptionName == 'berrypress_page_automatic_product_categories_for_woocommerce_per_page') {
			return max(1, (int) $submittedValue);
		}
		return $valueToSave;
	}
	
	public function ruleClass() {
		if (!$this->ruleClass) {
			$this->ruleClass = apply_filters('berrypress_apc_rule_class', 'Penthouse\AutomaticProductCategories\Rule');
		}
		return $this->ruleClass;
	}
	
	public function rulesTable() {
		if (!$this->rulesTable) {
			require_once( __DIR__ . '/includes/APCRulesTable.class.php' );
			$rulesTableClass = apply_filters('berrypress_apc_rules_table_class', APCRulesTable::class);
			$this->rulesTable = new $rulesTableClass();
		}
		return $this->rulesTable;
	}

	public function onAdminMenu() {

        add_menu_page(
	        __('Automatic Product Categories for WooCommerce', 'automatic-product-categories-for-woocommerce'),
	        __('BerryPress', 'automatic-product-categories-for-woocommerce'),
	        self::ADMIN_CAPABILITY,
	        'berrypress',
	        '',
            'data:image/svg+xml;base64,PD94bWwgdmVyc2lvbj0iMS4wIiBlbmNvZGluZz0iVVRGLTgiPz4KPHN2ZyBpZD0iV2Fyc3R3YV8xIiBkYXRhLW5hbWU9IldhcnN0d2EgMSIgeG1sbnM9Imh0dHA6Ly93d3cudzMub3JnLzIwMDAvc3ZnIiB2aWV3Qm94PSIwIDAgNTguNjkgNTkuOTYiPgogIDxwYXRoIGQ9Ik0xOC43Myw1Mi40NnYtNy4zN2MwLTIuMzgtLjY3LTQuNzEtMS44NC02LjM3bC0yLjg2LTQuMDktMy4yNS00LjY0LDMuMjUtNC42NCwyLjg2LTQuMDljMS4xNy0xLjY3LDEuODQtMy45OSwxLjg0LTYuMzd2LTcuMzdjMC0yLjcyLjYzLTUuMjcsMS43Mi03LjVoLTUuMzljLTIuOSwwLTUuMjQsMi4zNS01LjI0LDUuMjR2Ny43NGMwLDEuOTQtLjYsMy44NC0xLjcxLDUuNDNMMCwyOS45OGw4LjEsMTEuNTZjMS4xMiwxLjU5LDEuNzEsMy40OSwxLjcxLDUuNDN2Ny43NGMwLDIuOSwyLjM1LDUuMjQsNS4yNCw1LjI0aDUuMzljLTEuMS0yLjIzLTEuNzItNC43OC0xLjcyLTcuNVoiIHN0eWxlPSJmaWxsOiAjRkZGRkZGOyIvPgogIDxwYXRoIGQ9Ik01MS4wOSwyOWMzLjE5LTMuMDgsNS4xNy03LjMyLDUuMTctMTEuOTlDNTYuMjUsNy42Myw0OC4zMSwwLDM4LjU0LDBoLTUuODVjLTMuMjQsMC01Ljg2LDMuMzYtNS44Niw3LjV2Ny4zN2MwLDQuMDYtMS4xNyw3Ljk4LTMuMywxMS4wMmwtMi44Niw0LjA5LDIuODYsNC4wOWMyLjEzLDMuMDQsMy4zLDYuOTYsMy4zLDExLjAydjcuMzdjMCw0LjE0LDIuNjIsNy41LDUuODYsNy41aDguMjhjOS43NywwLDE3LjcxLTcuNjMsMTcuNzEtMTcuMDEsMC01Ljc3LTMuMDEtMTAuODgtNy42LTEzLjk1WiIgc3R5bGU9ImZpbGw6ICNGRkZGRkY7Ii8+Cjwvc3ZnPg==',
            59
        );

		// Remove the "BerryPress" submenu item
		add_action('admin_menu', function () {
			remove_submenu_page('berrypress', 'berrypress');
		}, 999);

		$adminPageClass = apply_filters('automatic_product_categories_admin_page_class', AdminPage::class);

		// Add submenu item for Automatic Product Categories
		add_submenu_page(
			'berrypress',
			__('Automatic Product Categories', 'automatic-product-categories-for-woocommerce'),
			__('Automatic Product Categories', 'automatic-product-categories-for-woocommerce'),
			self::ADMIN_CAPABILITY,
			'automatic-product-categories-for-woocommerce',
			[new $adminPageClass(), 'render'],
			1
		);

	}
	
	public function runRuleAjax() {
		
		if (current_user_can(self::ADMIN_CAPABILITY) ) {
			check_ajax_referer('bulk-php-apc-rules');
			
			// Increase memory limit for bulk processing
			// phpcs:ignore WordPress.PHP.IniSet.memory_limit_Blacklisted
			@ini_set('memory_limit', '512M');
			// phpcs:ignore Squiz.PHP.DiscouragedFunctions.Discouraged
			@set_time_limit(300);
			
			if (is_array($_POST['php_apc'] ?? null)) {
				require_once(__DIR__.'/includes/Rule.class.php');
				require_once(__DIR__.'/includes/RuleCondition.class.php');
				
				// Get offset from request (default to 0)
				$offset = isset($_POST['offset']) ? absint($_POST['offset']) : 0;
				
				// Get total product count
				$productsTotal = 0;
				// Count products efficiently without loading them into memory
				$counts = wp_count_posts('product');
				// Sum all statuses (publish, draft, pending, private, etc.)
				foreach ($counts as $status => $count) {
					if ($status !== 'trash' && $status !== 'auto-draft' && $status !== 'inherit') {
						$productsTotal += $count;
					}
				}
				
				// Validate offset doesn't exceed total
				if ($offset > $productsTotal) {
					wp_send_json_error(['message' => __('Invalid offset value.', 'automatic-product-categories-for-woocommerce')]);
					return;
				}
				
				// Retrieve up to 50 products starting from offset
				$products = wc_get_products([
					'status' => 'any',
					'limit' => 5,
					'offset' => $offset,
					'orderby' => 'ID'
				]);
				
				$productsProcessed = $offset + count($products);
				
				// Parse all rules first to avoid re-parsing in loop
				$parsedRules = [];
				// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.MissingUnslash, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- the ruleFromArray() function handles unslashing/sanitization
				foreach ($_POST['php_apc'] as $ruleData) {
					try {
						if (!is_array($ruleData)) {
							throw new \Exception();
						}
						$parsedRules[] = $this->ruleFromArray($ruleData);
					} catch (\Exception $ex) {
						wp_send_json_error();
					}
				}
				
				if (empty($parsedRules)) {
					wp_send_json_error();
					return;
				}
				
				// Process all rules on this batch of products
				$this->runRules($parsedRules, $products);
				
				do_action('php_apc_ran_ajax_rules', $products, $productsProcessed, $productsTotal);
				
				$response_data = apply_filters('php_apc_ajax_response_data', [
					'productsProcessed' => $productsProcessed,
					'productsTotal' => $productsTotal
				], $products, $productsProcessed, $productsTotal);
				
				wp_send_json_success($response_data);
				
			}
		}
		
		wp_send_json_error();
	}
	
	public function onCurrentScreen($screen) {

		wp_enqueue_style('berrypress_global_admin', plugins_url('includes/berrypress-admin-framework/assets/css/global-admin.min.css', __FILE__), null, self::VERSION);

		if ( $screen->id == 'berrypress_page_automatic-product-categories-for-woocommerce' && current_user_can(self::ADMIN_CAPABILITY)) {
			
			// per wordpress/wp-admin/plugins.php
			add_screen_option('per_page', ['default' => 20]);

			wp_enqueue_style('php_auto_productcats_admin', plugins_url('assets/css/admin.min.css', __FILE__), null, self::VERSION);
			wp_enqueue_style('berrypress_global_admin_page', plugins_url('includes/berrypress-admin-framework/assets/css/global-admin-page.min.css', __FILE__), null, self::VERSION);
			wp_enqueue_script('php_auto_productcats_admin', plugins_url('assets/js/admin.min.js', __FILE__), ['wp-i18n', 'wp-hooks'], self::VERSION, true);
			wp_set_script_translations('php_auto_productcats_admin', 'automatic-product-categories-for-woocommerce');

			add_filter('admin_body_class', [$this, 'addAdminBodyClass']);

			require_once(__DIR__.'/includes/Rule.class.php');
			require_once(__DIR__.'/includes/RuleCondition.class.php');
			wp_localize_script('php_auto_productcats_admin', 'php_auto_productcats', [
				'conditions' => RuleCondition::getTypes(),
				'actions' => $this->ruleClass()::getActions()
			]);
			
			// phpcs:ignore WordPress.Security.NonceVerification.Missing -- nonce check is the first thing in processSubmittedRules()
			if (!empty($_POST['php_apc_update'])) {
				$this->processSubmittedRules();
			}

			require_once(__DIR__.'/includes/RulesListTable.class.php');
			$listTableClass = apply_filters('automatic_product_categories_list_table_class', RulesListTable::class);
			$this->rulesListTable = new $listTableClass(['screen' => get_current_screen()]);
			$this->rulesListTable->prepare_items();
		}
	}

	public function addAdminBodyClass($classes) {
		$classes .= ' berrypress-page ';
		return $classes;
	}

	public function getEnabledRules( $enabledMode = null ) {
		require_once(__DIR__.'/includes/Rule.class.php');

		$enabledModesColumns[ Rule::ENABLED_FOR_EXISTING_PRODUCTS ] = 'enable_existing';
		$enabledModesColumns[ Rule::ENABLED_FOR_NEW_PRODUCTS ] = 'enable_new';
		$enabledModesColumns[ Rule::ENABLED_DAILY ] = 'enable_schedule_daily';
		$enabledModesColumns[ Rule::ENABLED_SCHEDULE ] = 'enable_schedule';

		if ( ! key_exists( $enabledMode, $enabledModesColumns ) ) {
			return [];
		}

        $rules = $this->rulesTable()->read_enabled( $enabledModesColumns[$enabledMode], 1 );

		$rules = array_map(function($rule) {
			try {
				return $this->ruleClass()::fromArray($rule);
			} catch (\Exception $ex) { }
		}, $rules );

		return $rules;
	}
	
	public function processSubmittedRules($submittedData=null) {
		if ($submittedData === null) {
			check_admin_referer('bulk-php-apc-rules');
			$fromPost = true;
		}
		
		require_once(__DIR__.'/includes/Rule.class.php');
		require_once(__DIR__.'/includes/RuleCondition.class.php');
		
		$rules = [];
		$rulesToRun = [];
		
		if ($fromPost) {
			if (isset($_POST['php_apc_chunks']) && is_array($_POST['php_apc_chunks'])) {
				$submittedData = [];
				// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.MissingUnslash, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- the ruleFromArray() function handles unslashing/sanitization
				foreach ($_POST['php_apc_chunks'] as $chunkString) {
					parse_str($chunkString, $chunk);
					$submittedData = array_merge($submittedData, $chunk['php_apc'] ?? []);
				}
			} else if (isset($_POST['php_apc']) && is_array($_POST['php_apc'])) {
				// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.MissingUnslash, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- the ruleFromArray() function handles unslashing/sanitization
				$submittedData = $_POST['php_apc'];
			}
		}

		if (isset($submittedData)) {
			foreach ($submittedData as $ruleId => $ruleData) {
				if (!$ruleId || !is_string($ruleId) || $ruleId[0] !== 'r') {
					continue;
				}
				$ruleId = (int) substr($ruleId, 1);
				if (!$ruleId) {
					continue;
				}

				$rule = $this->ruleFromArray($ruleData);
				if ($rule->isEnabled(Rule::ENABLED_SCHEDULE) && $rule->isScheduleEnabled(Rule::SCHEDULE_DAILY)) {
					$hasDailyRule = true;
				}
				$rules['r'.$ruleId] = $rule;
				
				if (($fromPost ?? false) && !empty($_POST['run']) && !empty($ruleData['select'])) {
					$rulesToRun[] = $rule;
				}
			}
		}
		
		if ($rules) {
			$ruleIds = array_map(function($ruleId) {
						return (int) substr($ruleId, 1);
					}, array_keys($rules));

            if (min($ruleIds) < 0) {
				$maxId = max(0, max($ruleIds));
				foreach ($rules as $ruleId => $rule) {
					$ruleIdNum = (int) substr($ruleId, 1);
					if ($ruleIdNum < 0) {
						unset($rules[$ruleId]);
						$rules['r'.($maxId - $ruleIdNum)] = $rule;
					}
				}
			}
			
			$newRules = [];
			foreach ($rules as $ruleId => $rule) {
				$newRules[(int) substr($ruleId, 1)] = $rule;
			}
			$rules = $newRules;
			
			ksort($rules);
	
			$rules = array_map(function($rule) {
					return $rule->toArray();
				}, array_values($rules));
		}

		if ($rules) {
            foreach ($rules as $rule) {
                if ( absint( $rule['id'] ) > 0 ) {
	                $this->rulesTable()->update($rule['id'], $rule );
                } else {
	                $this->rulesTable()->create( $rule );
                }

            }

			if ($rulesToRun) {
				$this->runRules($rulesToRun);
			}
		}

		if ($fromPost) {
			if (!empty($_POST['php_apc_to_remove_ids'])) {
				$ruleIds = explode(',', sanitize_text_field(wp_unslash($_POST['php_apc_to_remove_ids'])));
				foreach ( $ruleIds as $rule_id  ) {
					$rule_id = absint($rule_id);
					if ($rule_id > 0) {
						$this->rulesTable()->delete( $rule_id );
					}
				}
			}
		}

        $this->resetDailySchedule( $hasDailyRule ?? false);
	}

    public function resetDailySchedule( $hasDailyRule ) {
	    $nextDailyEventTime = wp_next_scheduled('penthouse_apc_daily_rules');
	    if ($hasDailyRule) {
		    if (!$nextDailyEventTime) {
			    wp_schedule_event( time() + 60, 'daily', 'penthouse_apc_daily_rules' );
		    }
	    } else if ($nextDailyEventTime) {
		    wp_unschedule_event($nextDailyEventTime, 'penthouse_apc_daily_rules');
	    }
    }
    
	private function runRules($rulesToRun, $products = null) {
		wp_suspend_cache_addition(true);
		
		if ($products !== null) {
			// Use provided products array
			foreach ($products as $product) {
				$this->processProduct($product, $rulesToRun);
			}
		} else {
			// Retrieve all products in batches (for cron/triggers)
			for ($i = 0; ; $i += 100) {
				// phpcs:ignore Squiz.PHP.DiscouragedFunctions.Discouraged
				set_time_limit(300);
				$products = wc_get_products([
					'status' => 'any',
					'limit' => 100,
					'offset' => $i,
					'orderby' => 'ID'
				]);
				if (!$products) break;
				
				foreach ($products as $product) {
					$this->processProduct($product, $rulesToRun);
				}
				
			}
		}
		
		wp_suspend_cache_addition(false);
	}
	
	private function ruleFromArray($ruleData) {
		// Note: $ruleData is unsanitized and unslashed
		
		$ruleArray = [
            'id' => (int) ($ruleData['id'] ?? 0),
			'name' => sanitize_text_field( wp_unslash($ruleData['name'] ?? '') ),
			'enable' => (int) !empty($ruleData['enable']),
			'enable_new' => (int) !empty($ruleData['enable_new']),
			'enable_existing' => (int) !empty($ruleData['enable_existing']),
			'enable_schedule' => (int) !empty($ruleData['enable_schedule']),
			'enable_schedule_daily' => (int) !empty($ruleData['enable_schedule_daily']),
			'conditions' => [],
			'conditions_enable' => (int) ($ruleData['conditions_enable'] ?? false),
			'conditions_any' => (int) ($ruleData['conditions_any'] ?? false),
			'actions' => [],
			'actions_false' => []
		];
		
		foreach (['actions', 'actions_false'] as $actionsKey) {
			if (isset($ruleData[$actionsKey]['action']) && is_array($ruleData[$actionsKey]['action'])) {
				foreach ($ruleData[$actionsKey]['action'] as $index => $action) {
					$ruleArray[$actionsKey][] = [
						'action' => sanitize_text_field( wp_unslash($action) ),
						'itemId' => (int) $ruleData[$actionsKey]['itemId'][$index]
					];
				}
			}
		}
		
		if (isset($ruleData['conditions']['condition']) && is_array($ruleData['conditions']['condition'])) {
			foreach ($ruleData['conditions']['condition'] as $index => $conditionType) {
				if (isset($ruleData['conditions']['match'][$index]) && isset($ruleData['conditions']['value'][$index]) && is_array($ruleData['conditions']['value'][$index])) {
					$values = [ array_map('sanitize_text_field', wp_unslash($ruleData['conditions']['value'][$index])) ];
					if (!empty($ruleData['conditions']['value2'][$index]) && is_array($ruleData['conditions']['value2'][$index])) {
						$values[] = array_map('sanitize_text_field', wp_unslash($ruleData['conditions']['value2'][$index]));
					}
					$ruleArray['conditions'][] = [
						sanitize_text_field( wp_unslash($conditionType) ),
						sanitize_text_field( wp_unslash($ruleData['conditions']['match'][$index]) ),
						$values
					];
				}
			}
		}
		
		return $this->ruleClass()::fromArray(apply_filters('automatic_product_categories_submitted_rule', $ruleArray, $ruleData));
	}
	
	private function processProduct($product, $rules) {
		require_once(__DIR__.'/includes/Rule.class.php');
		
		if (!is_object($product)) {
			$product = wc_get_product($product);
		}

		foreach ($rules as $rule) {
			$rule->applyTo($product);
		}
	}
	
	public function processNewProduct($productId, $product=null, $isExisting=true) {
		if (!$isExisting) {
			require_once(__DIR__.'/includes/Rule.class.php');
			
			if ($product === null || !is_a($product, 'WC_Product')) {
				$product = is_object($productId) ? $productId : wc_get_product($productId);
			}
			
			$this->processProduct($product, $this->getEnabledRules(Rule::ENABLED_FOR_NEW_PRODUCTS));
			$this->newProductIds[] = $product->get_id();
		}
	}
	
	public function processExistingProduct($productId, $product=null) {
		require_once(__DIR__.'/includes/Rule.class.php');

		if ($product === null) {
			$product = is_object($productId) ? $productId : wc_get_product($productId);
		}
		
		if (!in_array($product->get_id(), $this->newProductIds)) {
			$this->processProduct($product, $this->getEnabledRules(Rule::ENABLED_FOR_EXISTING_PRODUCTS));
		}
	}
	
	public function processProductsDaily() {
		require_once(__DIR__.'/includes/Rule.class.php');
		require_once(__DIR__.'/includes/RuleCondition.class.php');
		$this->runRules(
			array_merge($this->getEnabledRules(Rule::ENABLED_SCHEDULE), $this->getEnabledRules(Rule::ENABLED_DAILY))
		);
	}
}

require_once(__DIR__.'/includes/berrypress-admin-framework/Page.php');

class AdminPage extends \BerryPress\Admin\Page {
	public static function getUrl() {
		return admin_url('admin.php?page=automatic-product-categories-for-woocommerce');
	}
	
	function getNav() {
		$nav = [
			[
					'link'   => AdminPage::getUrl(),
					'icon'   => 'berrypress-icon-filter_alt',
					'title'  => __('Rules', 'automatic-product-categories-for-woocommerce'),
					// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only operation for generating this page
					'active' => empty($_GET['berrypress_page']) || $_GET['berrypress_page'] === 'rules'
			],
			[
				'link'    => '#',
				'icon'    => 'berrypress-icon-settings',
				'title'   => __('Settings', 'automatic-product-categories-for-woocommerce'),
				'active'  => false,
				'link_id' => 'berrypress-show-settings-link'
			]
		];

		return $nav;
	}
	
	function getLogoUrl() {
		return plugin_dir_url(__FILE__) . 'assets/img/logo.svg';
	}
	
	function getProductUrl() {
		return 'https://wordpress.org/plugins/automatic-product-categories-for-woocommerce/';
	}
	
	function getHeaderText() {
		return __( 'Automatic Product Categories', 'automatic-product-categories-for-woocommerce' );
	}
	
	function getAboveHeaderHtml() {
		$product_url = 'https://berrypress.com/product/woocommerce/automatic-product-categories/';

        // Check for Black Friday promotion
        $black_friday_notice = AdminPage::get_black_friday_notice( 'https://berrypress.com/shop/',  __('Automatic Product Categories', 'automatic-product-categories-for-woocommerce') );
        if ( !empty( $black_friday_notice ) ) {
            return $black_friday_notice;
        }

        // Default upgrade notice
        return sprintf(
            '<div class="berrypress-top-bar"><h2>%s <a class="berrypress-link" href="%s">%s<i class="berrypress-icon-filled berrypress-icon-keyboard_double_arrow_right"></i></a></h2></div>',
            esc_html__( 'Upgrade to PRO to access rule cloning, rule filtering, quick search, import/export, dry-run previews, and more!', 'automatic-product-categories-for-woocommerce' ),
            $product_url,
            esc_html__( 'Upgrade', 'automatic-product-categories-for-woocommerce' )
        );
	}
	
	public function body() {
		$per_page = (int) get_user_meta(get_current_user_id(), 'berrypress_page_automatic_product_categories_for_woocommerce_per_page', true);
		if (!$per_page) {
			$per_page = 20;
		}
?>
		<div id="php-apc-admin-page">
			<div id="php-apc-admin-page-header">
			</div>
			<div id="php-apc-admin-page-body">
				<div id="php-apc-admin-page-body-sidebar">
				</div>
				<div id="php-apc-admin-page-body-main">
					<form method="get">
						<input type="hidden" name="php_apc_save_range_start" value="<?php
							// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized, WordPress.Security.ValidatedSanitizedInput.MissingUnslash, WordPress.Security.NonceVerification.Recommended -- sanitized via int cast; only numbers are supported so slashing is not an issue; non-persistent so no csrf risk
							echo((int) (($_GET['paged'] ?? 1) - 1) * $per_page);
						?>">
						<input type="hidden" name="php_apc_save_range_length" value="<?php echo((int) $per_page); ?>">
                        <?php do_action( 'apc_before_table' ); ?>
						<?php AutomaticProductCategories::instance()->rulesListTable->display(); ?>
					</form>
				</div>
			</div>
		</div>
<?php
	}
}

AutomaticProductCategories::instance();

register_deactivation_hook(__FILE__, function() {
	// Clear scheduled events
	$nextDailyEventTime = wp_next_scheduled('penthouse_apc_daily_rules');
	if ($nextDailyEventTime) {
		wp_unschedule_event($nextDailyEventTime, 'penthouse_apc_daily_rules');
	}
});
