<?php
namespace Penthouse\AutomaticProductCategories;

defined('ABSPATH') || exit;

// based on wp-admin\includes\class-wp-links-list-table.php

/**
 * List Table API: WP_Links_List_Table class
 *
 * @package WordPress
 * @subpackage Administration
 * @since 3.1.0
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
		return array( 'widefat', 'fixed', 'table-view-list', 'striped', 'php-apc-rules', 'berrypress-table' );
	}

	public function prepare_items() {
		$this->items = AutomaticProductCategories::instance()->getSavedRules();
	}


	public function display_rows_or_placeholder() {
		$rule = new Rule();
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
		$ruleId = $rule->getId();
		$ruleArray = $rule->toArray();
		
		?>
		<tr class="php-apc-rule-edit <?php echo(esc_attr($extraClasses)); ?>">
			<td colspan="4">
				<div class="php-apc-rule-edit-group php-apc-rule-edit-group-status">
					<h3><?php esc_html_e( 'Status', 'automatic-product-categories-for-woocommerce' ); ?></h3>
					<div class="php-apc-rule-edit-settings">
                        <div class="berrypress-field berrypress-switch">
                            <input type="checkbox" class="php-apc-toggle php_apc_rule_enable" id="php_apc_rule_<?php echo((int) $ruleId); ?>_enable" name="php_apc[<?php echo((int) $ruleId); ?>][enable]" value="1" <?php checked($rule->isEnabled()); ?>>
                            <div>
                                <label for="php_apc_rule_<?php echo((int) $ruleId); ?>_enable"><?php esc_html_e( 'Enable this rule', 'automatic-product-categories-for-woocommerce' ); ?></label>
                                <p class="berrypress-fs-12 berrypress-text-secondary"> When enabled, this rule will automatically execute based on the enabled triggers.</p>
                            </div>
                        </div>
                        <div class="berrypress-field berrypress-switch">
                            <input type="checkbox" class="php-apc-toggle php_apc_rule_conditions_enable" id="php_apc_rule_<?php echo((int) $ruleId); ?>_conditions_enable" name="php_apc[<?php echo((int) $ruleId); ?>][conditions_enable]" value="1" <?php checked($rule->isConditionsEnabled()); ?>>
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
											'<select name="php_apc['.((int) $ruleId).'][conditions_any]">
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
							
							<p class="php-apc-condition-note berrypress-text-secondary php-apc-condition-note-created_days hidden">
								<?php esc_html_e('The "Days since product created" condition is based on the date_created product field. This field may not always reflect the actual creation date, for example if it is edited by the user. Evaluation of this condition includes fractional days (at seconds resolution). For example, if 3 days and 6 hours have elapsed since product creation, this is evaluated as 3.25 days. A rule with value "greater than 3" would be applied, while a rule with value "equal to 3" would not.', 'automatic-product-categories-for-woocommerce'); ?>
							</p>
							<p class="php-apc-condition-note berrypress-text-secondary php-apc-condition-note-modified_days hidden">
								<?php esc_html_e('The "Days since product modified" condition is based on the date_modified product field. This field may not always reflect the actual modification date, for example if it is edited by the user. Evaluation of this condition includes fractional days (at seconds resolution). For example, if 3 days and 6 hours have elapsed since product modification, this is evaluated as 3.25 days. A rule with value "greater than 3" would be applied, while a rule with value "equal to 3" would not.', 'automatic-product-categories-for-woocommerce'); ?>
							</p>
						</fieldset>
					</div>
				</div>

                <div class="php-apc-rule-edit-group php-apc-rule-edit-group-label">
					<h3><?php esc_html_e( 'Action if true', 'automatic-product-categories-for-woocommerce' ); ?></h3>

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

                <div class="php-apc-rule-edit-group php-apc-rule-edit-group-label">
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
									<input type="checkbox" class="php-apc-toggle" id="php_apc_rule_<?php echo((int) $ruleId); ?>_enable_new" name="php_apc[<?php echo((int) $ruleId); ?>][enable_new]" value="1"<?php checked($rule->isEnabled(Rule::ENABLED_FOR_NEW_PRODUCTS)); ?>>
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
									    <input type="checkbox" class="php-apc-toggle" id="php_apc_rule_<?php echo((int) $ruleId); ?>_enable_existing" name="php_apc[<?php echo((int) $ruleId); ?>][enable_existing]" value="1"<?php checked($rule->isEnabled(Rule::ENABLED_FOR_EXISTING_PRODUCTS)); ?>>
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
									<input type="checkbox" class="php-apc-toggle" id="php_apc_rule_<?php echo((int) $ruleId); ?>_enable_schedule" name="php_apc[<?php echo((int) $ruleId); ?>][enable_schedule]" value="1"<?php checked($rule->isEnabled(Rule::ENABLED_SCHEDULE)); ?>>
                                    <div>
										<label for="php_apc_rule_<?php echo((int) $ruleId); ?>_enable_schedule"><?php esc_html_e('Automatically for a publicly published products', 'automatic-product-categories-for-woocommerce'); ?></label>
										<p class="php-apc-setting-description berrypress-fs-12 berrypress-text-secondary">
											<?php esc_html_e('Lets you run your rule periodically at specific time intervals for all publicly published products', 'automatic-product-categories-for-woocommerce'); ?>
										</p>
										
										<ul>
											<li>
                                                <div class="berrypress-field">
												<input type="checkbox" class="php-apc-toggle" id="php_apc_rule_<?php echo((int) $ruleId); ?>_enable_schedule_daily" name="php_apc[<?php echo((int) $ruleId); ?>][enable_schedule_daily]" value="1"<?php checked($rule->isScheduleEnabled(Rule::SCHEDULE_DAILY)); ?>>

                                                <label for="php_apc_rule_<?php echo((int) $ruleId); ?>_enable_schedule_daily">
                                                    <?php esc_html_e('Schedule daily', 'automatic-product-categories-for-woocommerce'); ?>
                                                </label>
                                                </div>
											</li>
										</ul>
									</div>
                                    </div>
								</li>
							</ul>
						</fieldset>
					</div>
				</div>
				
			</td>
		</tr>
		<tr class="hidden"><td colspan="4"></td></tr>
		<?php
		
	}

	protected function extra_tablenav( $which ) {
		if ($which == 'top') {
		?>
			<input type="hidden" name="php_apc_update" value="1">
		<?php
		}
		?>
		<div class="alignleft actions">
			<button class="berrypress-btn berrypress-btn-secondary berrypress-btn-save">
				<?php esc_html_e('Save', 'automatic-product-categories-for-woocommerce' ); ?>
			</button>
			<button class="berrypress-btn berrypress-btn-secondary" name="run" value="1">
				<?php esc_html_e('Save All & Run Selected', 'automatic-product-categories-for-woocommerce' ); ?>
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
			'name'       => esc_html__( 'Rule Name', 'automatic-product-categories-for-woocommerce' ),
			'status'        => esc_html__( 'Status', 'automatic-product-categories-for-woocommerce' ),
			'action' => esc_html__( 'Action', 'automatic-product-categories-for-woocommerce' )
		);
	}

	protected function get_sortable_columns() {
		return [];
	}

	protected function get_default_primary_column_name() {
		return 'enable';
	}

	public function column_cb( $rule ) {
		$ruleId = $rule->getId();
		?>
		<label>
			<input type="checkbox" name="php_apc[<?php echo((int) $ruleId); ?>][select]" data-rule-id="<?php echo((int) $ruleId); ?>" value="1" />
			<span class="screen-reader-text"><?php esc_html_e( 'Select rule', 'automatic-product-categories-for-woocommerce' ); ?></span>
		</label>
		
        <button type="button" class="berrypress-btn-icon php-apc-settings-toggle" title="<?php esc_attr_e( 'Toggle settings', 'automatic-product-categories-for-woocommerce' ); ?>"><i class="berrypress-icon-expand_more"></i></button>
		<?php
	}
	
	public function column_name( $rule ) {
		?>
		<h2><?php echo(esc_html($rule->getName())); ?></h2>
		
		<input type="text" name="php_apc[<?php echo((int) $rule->getId()); ?>][name]" class="php-apc-field-rule-name hidden" value="<?php echo(esc_attr($rule->getName())); ?>" aria-label="<?php esc_attr_e( 'Rule name', 'automatic-product-categories-for-woocommerce' ); ?>">
		<?php
	}
	
	public function column_status( $rule ) {
		$enabled = $rule->isEnabled();
		?>
		<span class="php-apc-rule-status php-apc-rule-status-<?php echo($enabled ? 'enabled' : 'disabled'); ?>"><?php $enabled ? esc_html_e( 'Enabled', 'automatic-product-categories-for-woocommerce' ) : esc_html_e( 'Disabled', 'automatic-product-categories-for-woocommerce' ); ?></span>
		<?php
	}
	
	public function column_action( $rule ) {
		?>
		<button type="button" class="berrypress-btn berrypress-btn-secondary php-apc-run-rule"><i class="berrypress-icon-play_arrow"></i><?php esc_html_e( 'Run', 'automatic-product-categories-for-woocommerce' ); ?></button>
		<button type="button" class="berrypress-btn berrypress-btn-secondary php-apc-remove-rule"><?php esc_html_e( 'Remove', 'automatic-product-categories-for-woocommerce' ); ?></button>
		<?php
	}
	
}
