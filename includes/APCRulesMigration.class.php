<?php
namespace Penthouse\AutomaticProductCategories;

defined('ABSPATH') || exit;

/**
 *  Automatic Product Categories Migration from options to separate table
 */

use WP_Error;

/**
 * APCRulesMigration class
 */

class APCRulesMigration {

	/**
	 * This method check if migration is needed from old way of storing data (in wp_options table)
	 * to new (custom table)
	 *
	 * @return void
	 */
	public function migrate() {

		$ruleData = json_decode(get_option('automatic-product-categories-for-woocommerce', '{"rules": []}'), true);
		if (empty($ruleData['rules']) || !is_array($ruleData['rules'])) {
			return;
		}

		// backup old rules
		update_option('automatic-product-categories-for-woocommerce-backup', get_option('automatic-product-categories-for-woocommerce'), false );
		update_option('automatic-product-categories-for-woocommerce-backup-date', time(), false );

		$count = 0;
		$table = AutomaticProductCategories::instance()->rulesTable();
		foreach ( $ruleData['rules'] as $rule ) {
			$result = $table->create( $rule );
			if (is_wp_error( $result ) ) {
				continue;
			}
			$count++;
		}

		if ( $count !== count( $ruleData['rules']) ) {
			// TODO: maybe send and email to us about error with migration?
			// also, notify admin about error
		}

		delete_option('automatic-product-categories-for-woocommerce');
	}
}
