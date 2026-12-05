<?php
/*
 * Plugin Name:       Automatic Product Categories for WooCommerce
 * Version:           1.2.11
 * Description:       Automatically assign product categories to new and existing products based on rules you define.
 * License:           GNU General Public License version 3 or later
 * License URI:       https://www.gnu.org/licenses/gpl-3.0.html
 * Author:            BerryPress
 * Plugin URI:        https://berrypress.com/
 * Requires Plugins:  woocommerce
 * Requires at least: 6.2
 * Text Domain:       automatic-product-categories-for-woocommerce
 * GitHub Plugin URI: BerryPress/automatic-product-categories-for-woocommerce
 * WC tested up to:   11.3
 * WC requires at least: 7.0
 * Requires PHP:      7.0
 */

namespace Penthouse\AutomaticProductCategories;

defined( 'ABSPATH' ) || exit;

require_once( __DIR__ . '/includes/APCRulesMigration.class.php' );

class AutomaticProductCategories {
	const VERSION = '1.2.11', ADMIN_CAPABILITY = 'manage_woocommerce';

	public $rulesListTable;
	private	$newProductIds = [], $pendingNewProductIds = [], $ruleClass, $rulesTable, $log;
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
		// save_post_product fires before WooCommerce has finished saving a new product (e.g. its categories), so it
		// only queues the product. WooCommerce's own creation hook and the editor's first save do the actual work.
		add_action('save_post_product', [$this, 'queueNewProduct'], 10, 3);
		add_action('woocommerce_new_product', [$this, 'processNewProductAfterSave'], 10, 2);
		add_action('transition_post_status', [$this, 'onTransitionPostStatus'], 10, 3);
		add_action('shutdown', [$this, 'processQueuedNewProducts']);
		add_action('woocommerce_update_product', [$this, 'processExistingProduct'], 10, 2);
		add_action('penthouse_apc_daily_rules', [$this, 'processProductsSchedule']);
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
		
		if (!wp_doing_ajax()) {
			// Created on admin_init so other plugins (e.g. Pro) have already registered
			// their 'phplugins_apc_review_request_config' filters.
			require_once( __DIR__ . '/includes/ReviewRequest.class.php' );
			new ReviewRequest([
				'product_name' => 'Automatic Product Categories for WooCommerce',
				'product_name_short' => 'Automatic Product Categories',
				'plugin_id' => 'phplugins_apc',
				'review_url' => 'https://wordpress.org/support/plugin/automatic-product-categories-for-woocommerce/reviews/',
				'support_url' => 'https://wordpress.org/support/plugin/automatic-product-categories-for-woocommerce/',
				'screen_id' => 'berrypress_page_automatic-product-categories-for-woocommerce',
				'screen_admin_url' => 'admin.php?page=automatic-product-categories-for-woocommerce',
				'screen_capability' => self::ADMIN_CAPABILITY
			]);
		}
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

	public function log() {
		if (!$this->log) {
			require_once( __DIR__ . '/includes/APCLog.class.php' );
			$this->log = new APCLog();
		}
		return $this->log;
	}

	private function handleDebugLogRequest() {
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- nonce is checked right below
		$action = sanitize_text_field(wp_unslash($_POST['berrypress_apc_log_action'] ?? ''));
		if (!$action) {
			return;
		}
		
		check_admin_referer('berrypress-apc-log', 'log_nonce');
		
		require_once(__DIR__.'/includes/APCLog.class.php');
		if ($action === 'save') {
			APCLog::setEnabled(!empty($_POST['berrypress_apc_log_enabled']));
		} else if ($action === 'clear') {
			$this->log()->clear();
		}
		
		wp_safe_redirect(add_query_arg('berrypress_page', 'debug_log', AdminPage::getUrl()));
		exit;
	}
	
	public static function isDebugLogEnabled() {
		return (bool) get_option('berrypress_apc_debug_log', false);
	}
	
	public function debugLogPage() {
		$this->log(); // loads APCLog
		require_once(__DIR__.'/includes/APCLogListTable.class.php');
		$table = new APCLogListTable(['screen' => get_current_screen()]);
		$table->prepare_items();
		?>
		<div class="berrypress-cards-wrapper">
			<div class="berrypress-card">
				<div class="berrypress-card-header">
					<h2><?php esc_html_e('Debug log', 'automatic-product-categories-for-woocommerce'); ?></h2>
				</div>
				<form method="post" action="<?php echo(esc_url(add_query_arg('berrypress_page', 'debug_log', AdminPage::getUrl()))); ?>" class="berrypress-card-content">
					<p><?php esc_html_e('Records which trigger ran your rules on which product and what changed, to help find out why a product was or was not categorized. Turn it off when you are done.', 'automatic-product-categories-for-woocommerce'); ?> <?php
						/* translators: %s: maximum number of log entries */
						echo esc_html(sprintf(__('The log keeps the last %s entries (approximately).', 'automatic-product-categories-for-woocommerce'), number_format_i18n(APCLog::MAX_ROWS))); ?></p>
					
					<div class="berrypress-field">
						<input type="checkbox" name="berrypress_apc_log_enabled" id="berrypress_apc_log_enabled" value="1" <?php checked(self::isDebugLogEnabled()); ?>>
						<div>
							<label for="berrypress_apc_log_enabled"><?php esc_html_e('Enable debug log', 'automatic-product-categories-for-woocommerce'); ?></label>
						</div>
					</div>
					
					<?php wp_nonce_field('berrypress-apc-log', 'log_nonce'); ?>
					<button class="berrypress-btn berrypress-btn-primary" name="berrypress_apc_log_action" value="save" type="submit"><?php esc_html_e('Save', 'automatic-product-categories-for-woocommerce'); ?></button>
					<button class="berrypress-btn berrypress-btn-secondary" name="berrypress_apc_log_action" value="clear" type="submit" onclick="return confirm('<?php echo(esc_js(__('Delete all log entries?', 'automatic-product-categories-for-woocommerce'))); ?>');"><?php esc_html_e('Clear log', 'automatic-product-categories-for-woocommerce'); ?></button>
				</form>
			</div>
		</div>
		
		<form method="get">
			<input type="hidden" name="page" value="automatic-product-categories-for-woocommerce">
			<input type="hidden" name="berrypress_page" value="debug_log">
			<?php $table->display(); ?>
		</form>
		<?php
		return true;
	}

	public function onAdminMenu() {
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
			// phpcs:ignore WordPress.PHP.IniSet.memory_limit_Blacklisted, Squiz.PHP.DiscouragedFunctions.Discouraged
			@ini_set('memory_limit', '512M');
			// phpcs:ignore Squiz.PHP.DiscouragedFunctions.Discouraged
			@set_time_limit(300);
			
			if (is_array($_POST['php_apc'] ?? null)) {
				self::includeRuleClass();
				require_once(__DIR__.'/includes/RuleCondition.class.php');
				
				// Get offset from request (default to 0)
				$offset = isset($_POST['offset']) ? absint($_POST['offset']) : 0;
				
				
				wp_suspend_cache_addition(true);
				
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
				
				$productIds = $this->getProductsForRulesRun($parsedRules, null, null, true);
				
				// Total is always the number of all products; products excluded by the pre-filter count as already processed
				$productsTotal = wc_get_products(['status' => 'any', 'limit' => 1, 'return' => 'ids', 'paginate' => true])->total;
				$productsSkipped = max(0, $productsTotal - count($productIds));
				
				// Validate offset doesn't exceed total
				if ($offset > $productsTotal) {
					wp_send_json_error(['message' => __('Invalid offset value.', 'automatic-product-categories-for-woocommerce')]);
					return;
				}
				
				// Retrieve up to 50 products starting from offset (the offset includes the skipped products)
				$filteredOffset = max(0, $offset - $productsSkipped);
				$products = array_map('wc_get_product', array_slice($productIds, $filteredOffset, 50));
				
				$productsProcessed = $productsSkipped + $filteredOffset + count($products);
				
				// Process all rules on this batch of products
				$this->runRules($parsedRules, $products);
				
				do_action('php_apc_ran_ajax_rules', $products, $productsProcessed, $productsTotal); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- php_apc_ is the plugin prefix; public hook used by the Pro add-on.
				
				$response_data = apply_filters('php_apc_ajax_response_data', [ // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- php_apc_ is the plugin prefix; public hook used by the Pro add-on.
					'productsProcessed' => $productsProcessed,
					'productsTotal' => $productsTotal
				], $products, $productsProcessed, $productsTotal);
				
				wp_send_json_success($response_data);
				
			}
		}
		
		wp_send_json_error();
	}
	
	public function onCurrentScreen($screen) {

		$min = defined('SCRIPT_DEBUG') && SCRIPT_DEBUG ? '' : '.min';

		// Styles are enqueued on admin_enqueue_scripts so they print after the WordPress admin styles
		// (common.css, forms.css); enqueued here, they would print first and lose to equally specific core rules.
		add_action('admin_enqueue_scripts', [$this, 'enqueueAdminStyles']);

		if ( $screen->id == 'berrypress_page_automatic-product-categories-for-woocommerce' && current_user_can(self::ADMIN_CAPABILITY)) {
			
			// per wordpress/wp-admin/plugins.php
			add_screen_option('per_page', ['default' => 20]);

			wp_enqueue_script('berrypress-apc-admin-page', plugins_url('includes/berrypress-admin-framework/assets/js/global-admin-page'.$min.'.js', __FILE__), ['jquery'], self::VERSION, true);
			wp_localize_script('berrypress-apc-admin-page', 'berrypressApcAdminPage', [
				'dismissTopBarLabel' => __('Dismiss this notice', 'automatic-product-categories-for-woocommerce'),
				'topBarCookie' => \BerryPress\Admin\Page::TOP_BAR_COOKIE,
				'topBarCookieBf' => \BerryPress\Admin\Page::TOP_BAR_COOKIE_BF,
			]);
			wp_enqueue_script('php_auto_productcats_admin', plugins_url('assets/js/admin.min.js', __FILE__), ['wp-i18n', 'wp-hooks', 'jquery-ui-sortable'], self::VERSION, true);
			wp_set_script_translations('php_auto_productcats_admin', 'automatic-product-categories-for-woocommerce');

			add_filter('admin_body_class', [$this, 'addAdminBodyClass']);
			
			// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- just checking the page we're on
			if (sanitize_text_field(wp_unslash($_GET['berrypress_page'] ?? '')) === 'debug_log') {
				$this->handleDebugLogRequest();
				add_filter('berrypress_admin_page_replace_body', [$this, 'debugLogPage']);
				return;
			}
			
			self::includeRuleClass();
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
	
	public function enqueueAdminStyles() {
		$min = defined('SCRIPT_DEBUG') && SCRIPT_DEBUG ? '' : '.min';
		$screen = get_current_screen();

		wp_enqueue_style('berrypress-apc-admin-global', plugins_url('includes/berrypress-admin-framework/assets/css/global-admin'.$min.'.css', __FILE__), null, self::VERSION);

		if ( $screen && $screen->id == 'berrypress_page_automatic-product-categories-for-woocommerce' && current_user_can(self::ADMIN_CAPABILITY)) {
			wp_enqueue_style('php_auto_productcats_admin', plugins_url('assets/css/admin'.$min.'.css', __FILE__), null, self::VERSION);
			wp_enqueue_style('berrypress-apc-admin-page', plugins_url('includes/berrypress-admin-framework/assets/css/global-admin-page'.$min.'.css', __FILE__), null, self::VERSION);
		}
	}
	
	public static function includeRuleClass() {
		require_once(__DIR__.'/includes/Rule.class.php');
	}
	
	public function addAdminBodyClass($classes) {
		$classes .= ' berrypress-page ';
		return $classes;
	}

	public function getEnabledRules( $enabledMode = null ) {
		self::includeRuleClass();
		
		$table = $this->rulesTable();

		$enabledModesColumns = $table->getEnabledModesColumns();

		if ( ! key_exists( $enabledMode, $enabledModesColumns ) ) {
			return [];
		}

        $rules = $table->read_enabled( $enabledModesColumns[$enabledMode], 1 );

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
		
		self::includeRuleClass();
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

		$schedules = [];
		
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
				if ($rule->isEnabled(Rule::ENABLED_SCHEDULE)) {
					$schedules = array_merge($schedules, $rule->getSchedules());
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
		
        $this->resetSchedule( Rule::SCHEDULE_DAILY, 'daily', in_array(Rule::SCHEDULE_DAILY, $schedules) );
		do_action('php_apc_reset_schedules', $schedules); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- php_apc_ is the plugin prefix; public hook used by the Pro add-on.
	}

    public function resetSchedule( $scheduleType, $wpSchedule, $hasRule ) {
	    $nextDailyEventTime = wp_next_scheduled('penthouse_apc_daily_rules', [$scheduleType]);
	    if ($hasRule) {
		    if (!$nextDailyEventTime) {
			    wp_schedule_event( time() + 60, $wpSchedule, 'penthouse_apc_daily_rules', [$scheduleType] );
		    }
	    } else if ($nextDailyEventTime) {
		    wp_unschedule_event($nextDailyEventTime, 'penthouse_apc_daily_rules', [$scheduleType]);
	    }
    }
    
	private function runRules($rulesToRun, $products = null, $source = 'manual') {
		$cacheWasSuspended = wp_suspend_cache_addition();
		wp_suspend_cache_addition(true);
		
		if ($products !== null) {
			// Use provided products array
			foreach ($products as $product) {
				$this->processProduct($product, $rulesToRun, $source);
			}
		} else {
			// Retrieve the IDs of all products once and process them in batches (for cron/triggers).
			// The product set must not be queried again per batch because rules can change it (e.g. by changing categories) while it is paged through by offset.
			foreach (array_chunk($this->getProductsForRulesRun($rulesToRun, null, null, true), 100) as $productIds) {
				// phpcs:ignore Squiz.PHP.DiscouragedFunctions.Discouraged
				set_time_limit(300);
				
				foreach ($productIds as $productId) {
					$product = wc_get_product($productId);
					if ($product) {
						$this->processProduct($product, $rulesToRun, $source);
					}
				}
			}
		}
		
		if (!$cacheWasSuspended) {
			wp_suspend_cache_addition(false);
		}
	}
	
	private function getProductsForRulesRun($rules, $limit=null, $offset=null, $idsOnly=false) {
		$initialQuery = [
			'status' => 'any',
			'limit' => $limit ?? -1,
			'offset' => $offset ?? 0,
			'orderby' => 'ID'
		];
		
		if ($idsOnly) {
			$initialQuery['return'] = 'ids';
		}
		
		$query = $initialQuery;
		
		if (apply_filters('automatic_product_categories_enable_products_pre_filter', true, $rules)) {
			// Get conditions that must be true across all rules
			$conditions = RuleCondition::getCommonConditions($rules);
			
			if ($conditions) {
			
				$allConditionTypes = RuleCondition::getTypes();
				foreach ($conditions as $conditionType => $conditionValuesByMatchType) {
					foreach ($conditionValuesByMatchType as $conditionMatchType => $conditionValues) {
						if (isset($allConditionTypes[$conditionType]['filter_query'])) {
							$query = $allConditionTypes[$conditionType]['filter_query']($query, $conditionMatchType, $conditionValues);
							if (!$query) {
								$query = $initialQuery;
								break 2;
							}
						}
					}
				}
			
			}
		}
		
		$products = wc_get_products($query);
		return $products;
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
			'enable_schedule_daily' => (sanitize_text_field(wp_unslash($ruleData['schedule_type'] ?? '')) === 'daily') ? 1 : 0,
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
	
	private function processProduct($product, $rules, $source = 'manual') {
		self::includeRuleClass();
		
		if (!is_object($product)) {
			$product = wc_get_product($product);
		}

		$logging = self::isDebugLogEnabled();
		$snapshot = $logging ? $this->termSnapshot($product->get_id()) : [];
		$logged = false;

		foreach ($rules as $rule) {
			$rule->applyTo($product);
			
			if ($logging) {
				$after = $this->termSnapshot($product->get_id());
				$changes = $this->termChanges($snapshot, $after);
				if ($changes) {
					$this->logEntry($source, $product, $rule, $changes);
					$logged = true;
				}
				$snapshot = $after;
			}
		}
		
		// Triggers for new products are always logged, so it's visible that they ran even if nothing changed
		if ($logging && !$logged && in_array($source, ['new_product', 'editor', 'direct_insert', 'first_save'], true)) {
			$this->logEntry($source, $product, null, [], $rules ? sprintf(
				/* translators: %d: number of rules */
				_n('%d rule checked, none changed this product', '%d rules checked, none changed this product', count($rules), 'automatic-product-categories-for-woocommerce'),
				count($rules)
			) : __('No rules are enabled for new products', 'automatic-product-categories-for-woocommerce'));
		}
	}
	
	private function termSnapshot($productId) {
		$snapshot = [];
		foreach (get_object_taxonomies('product') as $taxonomy) {
			$terms = wp_get_object_terms($productId, $taxonomy, ['orderby' => 'none', 'fields' => 'id=>name']);
			$snapshot[$taxonomy] = is_wp_error($terms) ? [] : $terms;
		}
		return $snapshot;
	}
	
	private function termChanges($before, $after) {
		$changes = [];
		foreach ($after as $taxonomy => $terms) {
			$previous = $before[$taxonomy] ?? [];
			if (array_keys($previous) != array_keys($terms) && (array_diff_key($previous, $terms) || array_diff_key($terms, $previous))) {
				$changes[$taxonomy] = [array_values($previous), array_values($terms)];
			}
		}
		return $changes;
	}
	
	private function logEntry($source, $product, $rule, $changes, $note = '') {
		$this->log()->add([
			'source' => $source,
			'product_id' => $product->get_id(),
			'product_name' => $product->get_name(),
			'rule_id' => $rule ? (int) $rule->getId() : 0,
			'rule_name' => $rule ? $rule->getName() : '',
			'changes' => $changes,
			'note' => $note
		]);
	}
	
	public function processNewProduct($productId, $product=null, $isExisting=true, $source='new_product') {
		if (!$isExisting) {
			self::includeRuleClass();
			
			if ($product === null || !is_a($product, 'WC_Product')) {
				$product = is_object($productId) ? $productId : wc_get_product($productId);
			}
			
			$this->processProduct($product, $this->getEnabledRules(Rule::ENABLED_FOR_NEW_PRODUCTS), $source);
			$this->newProductIds[] = $product->get_id();
		}
	}
	
	public function queueNewProduct($productId, $post = null, $isUpdate = true) {
		if (!$isUpdate && (!is_object($post) || $post->post_status !== 'auto-draft')) {
			$this->pendingNewProductIds[(int) $productId] = 'queued';
		}
	}
	
	public function onTransitionPostStatus($newStatus, $oldStatus, $post) {
		// Products created in the admin editor exist as auto-drafts, so their first real save is an update
		if ($oldStatus === 'auto-draft' && $newStatus !== 'auto-draft' && is_object($post) && $post->post_type === 'product') {
			$this->pendingNewProductIds[(int) $post->ID] = 'first-save';
		}
	}
	
	public function processNewProductAfterSave($productId, $product = null) {
		unset($this->pendingNewProductIds[(int) $productId]);
		$this->processNewProduct($productId, $product, false);
	}
	
	public function processQueuedNewProducts() {
		// Products created without WooCommerce's CRUD (e.g. a direct wp_insert_post) never reach woocommerce_new_product
		foreach ($this->pendingNewProductIds as $productId => $reason) {
			if (($reason === 'queued' || $reason === 'first-save')  && !in_array($productId, $this->newProductIds, true) && wc_get_product($productId)) {
				$this->processNewProduct($productId, null, false, $reason === 'first-save' ? 'first_save' : 'direct_insert');
			}
		}
		$this->pendingNewProductIds = [];
	}
	
	public function processExistingProduct($productId, $product=null) {
		self::includeRuleClass();

		if ($product === null) {
			$product = is_object($productId) ? $productId : wc_get_product($productId);
		}
		
		$isFirstEditorSave = ($this->pendingNewProductIds[$product->get_id()] ?? null) === 'first-save';
		if ($isFirstEditorSave) {
			unset($this->pendingNewProductIds[$product->get_id()]);
			$this->processProduct($product, $this->getEnabledRules(Rule::ENABLED_FOR_NEW_PRODUCTS), 'editor');
		} else if (!in_array($product->get_id(), $this->newProductIds)) {
			$this->processProduct($product, $this->getEnabledRules(Rule::ENABLED_FOR_EXISTING_PRODUCTS), 'existing');
		}
		
		if ($isFirstEditorSave) {
			$this->newProductIds[] = $product->get_id();
		}
	}
	
	public function processProductsSchedule($scheduleType) {
		self::includeRuleClass();
		require_once(__DIR__.'/includes/RuleCondition.class.php');
		$this->runRules(
			array_filter($this->getEnabledRules($scheduleType), function($rule) { return $rule->isEnabled(Rule::ENABLED_SCHEDULE); }),
			null,
			'schedule'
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
			],
			[
				'link'   => add_query_arg('berrypress_page', 'debug_log', AdminPage::getUrl()),
				'icon'   => 'berrypress-icon-library_books',
				'title'  => __('Debug log', 'automatic-product-categories-for-woocommerce'),
				// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only operation for generating this page
				'active' => !empty($_GET['berrypress_page']) && $_GET['berrypress_page'] === 'debug_log'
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
            '<div class="berrypress-top-bar"><h2>%s <a class="berrypress-link" href="%s" target="_blank">%s<i class="berrypress-icon-filled berrypress-icon-keyboard_double_arrow_right"></i></a></h2></div>',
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
	AutomaticProductCategories::includeRuleClass();
	// Clear scheduled events
	wp_clear_scheduled_hook('penthouse_apc_daily_rules', [Rule::SCHEDULE_DAILY]);
});
