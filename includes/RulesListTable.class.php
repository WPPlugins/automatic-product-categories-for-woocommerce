<?php
namespace Penthouse\AutomaticProductCategories;

defined('ABSPATH') || exit;

// based on wp-admin\includes\class-wp-links-list-table.php

/**
 * List Table API: WP_Links_List_Table class
 */

class RulesListTable extends \WP_List_Table {

	public function __construct( $args = array() ) {
		parent::__construct(
			array(
				'plural' => 'php-apc-rules',
				'screen' => isset( $args['screen'] ) ? $args['screen'] : null,
			)
		);
	}

	public function get_table_classes() {
		return array( 'widefat', 'table-view-list', 'striped', 'php-apc-rules', 'berrypress-table' );
	}

	public function get_rule_data() {
		$per_page = (int) get_user_meta(get_current_user_id(), 'berrypress_page_automatic_product_categories_for_woocommerce_per_page', true);
		if (!$per_page) {
			$per_page = 20;
		}
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended, WordPress.Security.ValidatedSanitizedInput.MissingUnslash, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- read-only operation for generating this page; int cast
		$page = (int) ($_GET['paged'] ?? 1);
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only operation for generating this page
		$orderby = isset($_GET['orderby']) && in_array($_GET['orderby'], ['id', 'name', 'enable', 'created_at'], true) ? sanitize_text_field(wp_unslash($_GET['orderby'])) : 'id';
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only operation for generating this page
		$order = sanitize_text_field(wp_unslash($_GET['order'] ?? 'desc')) == 'asc' ? 'ASC' : 'DESC';

		if ($page <= 0) {
			$page = 1;
		}
		
		$rules = AutomaticProductCategories::instance()->rulesTable()->read_all( $per_page, $page, $orderby, $order );
		
		return $rules;
	}
	
	public function prepare_items() {
		$per_page = (int) get_user_meta(get_current_user_id(), 'berrypress_page_automatic_product_categories_for_woocommerce_per_page', true);
		if (!$per_page) {
			$per_page = 20;
		}
		
		require_once(__DIR__.'/Rule.class.php');
		$ruleClass = AutomaticProductCategories::instance()->ruleClass();
		
		$rules = $this->get_rule_data();
		$this->items = array_map(function($rule) use ($ruleClass) {
			try {
				return $ruleClass::fromArray($rule);
			} catch (\Exception $ex) { }
		}, $rules['data'] );

		$this->set_pagination_args(
			array(
				'total_items' => $rules['total'],
				'per_page'    => $per_page,
			)
		);
	}


	public function display_rows_or_placeholder() {
		$ruleClass = AutomaticProductCategories::instance()->ruleClass();
		$rule = new $ruleClass();
		$rule->setId(0);
		echo('<tr class="php-apc-template">');
		$this->single_row_columns($rule);
		echo('</tr>');
		$this->edit_row($rule, 'php-apc-template');
		parent::display_rows_or_placeholder();
	}

	public function no_items() {
		esc_html_e( 'No rules found.', 'automatic-product-categories-for-woocommerce' );
	}

	public function single_row( $rule ) {
		parent::single_row($rule);
		$this->edit_row($rule);
	}

	protected function edit_row( $rule, $extraClasses='' ) {
		$numberOfColumns = count($this->get_columns());
		?>
        <tr class="php-apc-rule-edit <?php echo(esc_attr($extraClasses)); ?>">
            <td colspan="<?php echo((int) $numberOfColumns); ?>">
				<?php $this->edit_fields( $rule ); ?>
            </td>
        </tr>
        <tr class="hidden"><td colspan="<?php echo((int) $numberOfColumns); ?>"></td></tr>
		<?php
	}
	
	protected function edit_fields( $rule ) {
		$ruleId = $rule->getId();
		$ruleArray = $rule->toArray();
		?>
        <input type="hidden" class="php_apc_rule_conditions_id" id="php_apc_rule_<?php echo((int) $ruleId); ?>_id" name="php_apc[r<?php echo((int) $ruleId); ?>][id]" value="<?php echo((int) $ruleId); ?>">

		<div class="php-apc-rule-edit-group php-apc-rule-edit-group-status">
			<div class="php-apc-rule-edit-settings">
				<div class="berrypress-field berrypress-switch">
					<input type="checkbox" class="php-apc-toggle php_apc_rule_conditions_enable" id="php_apc_rule_<?php echo((int) $ruleId); ?>_conditions_enable" name="php_apc[r<?php echo((int) $ruleId); ?>][conditions_enable]" value="1" <?php checked($rule->isConditionsEnabled()); ?>>
					<label for="php_apc_rule_<?php echo((int) $ruleId); ?>_conditions_enable"><?php esc_html_e( 'Enable conditions', 'automatic-product-categories-for-woocommerce' ); ?></label>
				</div>
			</div>
		</div>

		<div class="php-apc-rule-edit-group php-apc-rule-edit-group-condition php-apc-rule-edit-group-label">
			<h3><?php esc_html_e( 'Condition', 'automatic-product-categories-for-woocommerce' ); ?></h3>


			<div class="php-apc-rule-edit-settings php-apc-rule-edit-settings-group">
				<fieldset>
					<legend>
						<label>
							<?php
							printf(
							// translators: %s is "all" or "any" (in dropdown)
								esc_html__( 'if %s of the following conditions are met', 'automatic-product-categories-for-woocommerce' ),
								'<select name="php_apc[r'.((int) $ruleId).'][conditions_any]">
										<option value="0"'.selected($rule->isConditionsAny(), false, false).'>'
								.esc_html__('all', 'automatic-product-categories-for-woocommerce')
								.'</option>
										<option value="1"'.selected($rule->isConditionsAny(), true, false).'>'
								.esc_html__('any', 'automatic-product-categories-for-woocommerce')
								.'</option>
									</select>'
							);
							?>
						</label>
					</legend>
					<ul class="php-apc-list-conditions" data-json="<?php if ($ruleArray['conditions']) echo(esc_attr(wp_json_encode($ruleArray['conditions']))); ?>"></ul>
				</fieldset>
			</div>
		</div>

		<div class="php-apc-rule-edit-group php-apc-rule-edit-group-label">
			<h3 class="php-apc-action-true">
				 <?php
				if ( $rule->isConditionsEnabled() ) {
					esc_html_e( 'Action if true', 'automatic-product-categories-for-woocommerce' );
				} else {
					esc_html_e( 'Action', 'automatic-product-categories-for-woocommerce' );
				}
				?>
			</h3>

			<div class="php-apc-rule-edit-settings">
				<fieldset>
					<legend>
						<label>
							<?php
							esc_html_e( 'perform the following action(s):', 'automatic-product-categories-for-woocommerce' );
							?>
						</label>
					</legend>
					<ul class="php-apc-list-actions php-apc-list-actions-true" data-json="<?php if ($ruleArray['actions']) echo(esc_attr(wp_json_encode($ruleArray['actions']))); ?>"></ul>
				</fieldset>
			</div>
		</div>

		<div class="php-apc-rule-edit-group php-apc-rule-edit-group-label">
			<h3><?php esc_html_e( 'Action if false', 'automatic-product-categories-for-woocommerce' ); ?></h3>

			<div class="php-apc-rule-edit-settings">
				<fieldset>
					<legend>
						<label>
							<?php
							esc_html_e( 'if the conditions are not met, perform the following action(s) instead:', 'automatic-product-categories-for-woocommerce' );
							?>
						</label>
					</legend>
					<ul class="php-apc-list-actions php-apc-list-actions-false" data-json="<?php if ($ruleArray['actions_false']) echo(esc_attr(wp_json_encode($ruleArray['actions_false']))); ?>"></ul>
				</fieldset>
			</div>
		</div>

		<div class="php-apc-rule-edit-group php-apc-rule-edit-group-status">
			<div class="php-apc-rule-edit-settings">
				<div class="berrypress-field berrypress-switch">
					<input type="checkbox" class="php-apc-toggle php_apc_rule_enable" id="php_apc_rule_<?php echo((int) $ruleId); ?>_enable" name="php_apc[r<?php echo((int) $ruleId); ?>][enable]" value="1" <?php checked($rule->isEnabled()); ?>>
					<div>
						<label for="php_apc_rule_<?php echo((int) $ruleId); ?>_enable"><?php esc_html_e( 'Enable triggers', 'automatic-product-categories-for-woocommerce' ); ?></label>
					</div>
				</div>
			</div>
		</div>

		<div class="php-apc-rule-edit-group php-apc-rule-edit-group-label php-apc-rule-edit-group-trigger">
			<h3><?php esc_html_e( 'Trigger', 'automatic-product-categories-for-woocommerce' ); ?></h3>
			<div class="php-apc-rule-edit-settings">
				<fieldset>
					<legend>
						<label>
							<?php esc_html_e( 'run this rule:', 'automatic-product-categories-for-woocommerce' ); ?>
						</label>
					</legend>

					<ul class="php-apc-toggle-list">
						<li><div class="berrypress-field">
								<input type="checkbox" class="php-apc-toggle" id="php_apc_rule_<?php echo((int) $ruleId); ?>_enable_new" name="php_apc[r<?php echo((int) $ruleId); ?>][enable_new]" value="1"<?php checked($rule->isEnabled(Rule::ENABLED_FOR_NEW_PRODUCTS)); ?>>
								<div>
									<label for="php_apc_rule_<?php echo((int) $ruleId); ?>_enable_new"><?php esc_html_e('For new products', 'automatic-product-categories-for-woocommerce'); ?></label>
									<p class="php-apc-setting-description berrypress-fs-12 berrypress-text-secondary">
										<?php esc_html_e('Runs when product is created', 'automatic-product-categories-for-woocommerce'); ?>
									</p>
								</div>
							</div>
						</li>
						<li>
							<div class="berrypress-field">
								<input type="checkbox" class="php-apc-toggle" id="php_apc_rule_<?php echo((int) $ruleId); ?>_enable_existing" name="php_apc[r<?php echo((int) $ruleId); ?>][enable_existing]" value="1"<?php checked($rule->isEnabled(Rule::ENABLED_FOR_EXISTING_PRODUCTS)); ?>>
								<div>
									<label for="php_apc_rule_<?php echo((int) $ruleId); ?>_enable_existing"><?php esc_html_e('For existing products (when updated)', 'automatic-product-categories-for-woocommerce'); ?></label>
									<p class="php-apc-setting-description berrypress-fs-12 berrypress-text-secondary">
										<?php esc_html_e('Runs when product is updated', 'automatic-product-categories-for-woocommerce'); ?>
									</p>
								</div>
							</div>
						</li>
						<li>
							<div class="berrypress-field">
								<input type="checkbox" class="php-apc-toggle" id="php_apc_rule_<?php echo((int) $ruleId); ?>_enable_schedule" name="php_apc[r<?php echo((int) $ruleId); ?>][enable_schedule]" value="1"<?php checked($rule->isEnabled(Rule::ENABLED_SCHEDULE)); ?>>
								<div>
									<label for="php_apc_rule_<?php echo((int) $ruleId); ?>_enable_schedule"><?php esc_html_e('Automatically for a publicly published products', 'automatic-product-categories-for-woocommerce'); ?></label>
									<p class="php-apc-setting-description berrypress-fs-12 berrypress-text-secondary">
										<?php esc_html_e('Lets you run your rule periodically at specific time intervals for all publicly published products', 'automatic-product-categories-for-woocommerce'); ?>
									</p>

									<ul>
										<?php
											$defaultDisplaySchedules = [
												'daily' => __('Schedule daily', 'automatic-product-categories-for-woocommerce'),
												'hourly' => __('Schedule hourly', 'automatic-product-categories-for-woocommerce'),
												'weekly' => __('Schedule weekly', 'automatic-product-categories-for-woocommerce'),
											];
											$supportedSchedules = apply_filters( 'automatic_product_categories_schedule_options', ['daily' => ''] );
											foreach ( array_merge($defaultDisplaySchedules, array_diff_key($supportedSchedules, $defaultDisplaySchedules)) as $scheduleType => $scheduleLabel ) {
										?>
										<li>
											<div class="berrypress-field">
												<input type="radio" class="php-apc-toggle" id="php_apc_rule_<?php echo((int) $ruleId); ?>_enable_schedule_<?php echo(esc_attr($scheduleType)); ?>" name="php_apc[r<?php echo((int) $ruleId); ?>][schedule_type]" value="<?php echo(esc_attr($scheduleType)); ?>"<?php if (isset($supportedSchedules[$scheduleType])) checked($rule->isScheduleEnabled($scheduleType)); else echo(' disabled'); ?>>
												<label for="php_apc_rule_<?php echo((int) $ruleId); ?>_enable_schedule_<?php echo(esc_attr($scheduleType)); ?>">
													<?php echo(esc_html($scheduleLabel)); ?>
													<?php if (!isset($supportedSchedules[$scheduleType])) { ?><span class="php-apc-pro-badge"><?php esc_html_e('Pro', 'automatic-product-categories-for-woocommerce'); ?></span><?php } ?>
												</label>
											</div>
										</li>
										<?php
											}
										?>
									</ul>
								</div>
							</div>
						</li>
					</ul>
				</fieldset>
			</div>
		</div>
		<?php
	}

	/**
     * Define buttons and filters in the top of the table.
	 * @param $which
	 *
	 * @return void
	 */

	protected function extra_tablenav( $which ) {
		if ($which == 'top') {
			?>
            <input type="hidden" name="php_apc_update" value="1">
			<?php
		}
		?>
        <div class="alignleft actions">
            <button class="berrypress-btn berrypress-btn-primary berrypress-btn-save">
				<?php esc_html_e('Save', 'automatic-product-categories-for-woocommerce' ); ?>
            </button>
            <button class="berrypress-btn berrypress-btn-secondary php-apc-run-rules" type="button">
                <i class="berrypress-icon-play_arrow"></i>
				<?php esc_html_e('Run Selected', 'automatic-product-categories-for-woocommerce' ); ?>
            </button>
            <button class="berrypress-btn berrypress-btn-secondary php-apc-remove-rules" type="button">
				<?php esc_html_e('Remove Selected Rules', 'automatic-product-categories-for-woocommerce' ); ?>
            </button>
            <button class="berrypress-btn berrypress-btn-secondary php-apc-add-rule" type="button">
				<?php esc_html_e('Add New Rule', 'automatic-product-categories-for-woocommerce' ); ?>
            </button>
        </div>
		<?php
	}

	public function get_columns() {
		return array(
			'cb'         => '<input type="checkbox" />',
			'created_at' => esc_html__( 'Created Date', 'automatic-product-categories-for-woocommerce' ),
			'name'       => esc_html__( 'Rule Name', 'automatic-product-categories-for-woocommerce' ),
			'status'        => esc_html__( 'Status', 'automatic-product-categories-for-woocommerce' ),
			'action' => esc_html__( 'Action', 'automatic-product-categories-for-woocommerce' )
		);
	}

	protected function get_sortable_columns() {
		return array (
			'name' => [ 'name', true],
			'status' => [ 'enable', true],
			'created_at' => [ 'created_at', false],
		);
	}

	protected function get_default_primary_column_name() {
		return 'name';
	}

	public function column_cb( $rule ) {
		$ruleId = $rule->getId();
		?>
        <label>
            <input type="checkbox" name="php_apc[r<?php echo((int) $ruleId); ?>][select]" data-rule-id="<?php echo((int) $ruleId); ?>" value="1" />
            <span class="screen-reader-text"><?php esc_html_e( 'Select rule', 'automatic-product-categories-for-woocommerce' ); ?></span>
        </label>

        <button type="button" class="berrypress-btn-icon php-apc-settings-toggle" title="<?php esc_attr_e( 'Toggle settings', 'automatic-product-categories-for-woocommerce' ); ?>"><i class="berrypress-icon-expand_more"></i></button>
		<?php
	}

	public function column_name( $rule ) {
		?>
        <h2><?php echo(esc_html($rule->getName())); ?></h2>
        <input type="text" name="php_apc[r<?php echo((int) $rule->getId()); ?>][name]" class="php-apc-field-rule-name hidden" value="<?php echo(esc_attr($rule->getName())); ?>" aria-label="<?php esc_attr_e( 'Rule name', 'automatic-product-categories-for-woocommerce' ); ?>">
		<?php
	}

	public function column_status( $rule ) {
		$enabled = $rule->isEnabled();
		?>
        <span class="php-apc-rule-status php-apc-rule-status-<?php echo($enabled ? 'enabled' : 'disabled'); ?>"><?php $enabled ? esc_html_e( 'Triggers enabled', 'automatic-product-categories-for-woocommerce' ) : esc_html_e( 'Triggers disabled', 'automatic-product-categories-for-woocommerce' ); ?></span>
		<?php
	}

	public function column_created_at( $rule ) {
		$ruleArray = $rule->toArray();
		$created_at = isset($ruleArray['created_at']) ? $ruleArray['created_at'] : '';
		
		if ($created_at) {
			$date = new \DateTime($created_at);
			echo esc_html($date->format('Y-m-d H:i'));
		} else {
			echo  '';
		}
	}

	public function column_action( $rule ) {
		?>
        <button type="button" class="berrypress-btn berrypress-btn-secondary php-apc-run-rule"><i class="berrypress-icon-play_arrow"></i><?php esc_html_e( 'Run', 'automatic-product-categories-for-woocommerce' ); ?></button>
        <button type="button" class="berrypress-btn berrypress-btn-secondary php-apc-remove-rule"><?php esc_html_e( 'Remove', 'automatic-product-categories-for-woocommerce' ); ?></button>
		<?php
	}

}
