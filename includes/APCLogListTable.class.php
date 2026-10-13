<?php
namespace Penthouse\AutomaticProductCategories;

defined('ABSPATH') || exit;

class APCLogListTable extends \WP_List_Table {

	public function __construct( $args = array() ) {
		parent::__construct(
			array(
				'plural' => 'php-apc-log',
				'screen' => isset( $args['screen'] ) ? $args['screen'] : null,
			)
		);
	}

	public function get_table_classes() {
		return array( 'widefat', 'table-view-list', 'striped', 'php-apc-log', 'berrypress-table' );
	}

	public function get_columns() {
		return [
			'time'    => __('Time', 'automatic-product-categories-for-woocommerce'),
			'source'  => __('Triggered by', 'automatic-product-categories-for-woocommerce'),
			'product' => __('Product', 'automatic-product-categories-for-woocommerce'),
			'rule'    => __('Rule', 'automatic-product-categories-for-woocommerce'),
			'changes' => __('Changes', 'automatic-product-categories-for-woocommerce'),
		];
	}

	protected function get_sortable_columns() {
		return [];
	}

	public function prepare_items() {
		$perPage = 50;
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended, WordPress.Security.ValidatedSanitizedInput.MissingUnslash, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- read-only operation for generating this page; int cast
		$page = max(1, (int) ($_GET['paged'] ?? 1));

		$log = (new APCLog())->read($perPage, $page);
		$this->items = $log['data'];
		$this->_column_headers = [$this->get_columns(), [], [], 'time'];
		$this->set_pagination_args([
			'total_items' => $log['total'],
			'per_page'    => $perPage,
		]);
	}

	public function no_items() {
		if (AutomaticProductCategories::isDebugLogEnabled()) {
			esc_html_e('Nothing has been logged yet.', 'automatic-product-categories-for-woocommerce');
		} else {
			esc_html_e('The debug log is turned off.', 'automatic-product-categories-for-woocommerce');
		}
	}

	protected function pagination( $which ) {
		// only render the pagination once, below the table
		if ($which === 'bottom') {
			parent::pagination($which);
		}
	}

	public function column_time($row) {
		$timestamp = strtotime($row['created_at'] . ' UTC');
		echo esc_html(wp_date(get_option('date_format') . ' ' . get_option('time_format'), $timestamp));
	}

	public function column_source($row) {
		$sources = APCLog::getSources();
		echo '<span class="php-apc-'.esc_attr($row['source']).'">'.esc_html($sources[$row['source']] ?? $row['source']).'</span>';
	}

	public function column_product($row) {
		$name = $row['product_name'] !== '' ? $row['product_name'] : __('(no title)', 'automatic-product-categories-for-woocommerce');
		$editLink = get_edit_post_link((int) $row['product_id']);
		if ($editLink) {
			printf('<a href="%s">%s</a> <small>#%d</small>', esc_url($editLink), esc_html($name), (int) $row['product_id']);
		} else {
			printf('%s <small>#%d</small>', esc_html($name), (int) $row['product_id']);
		}
	}

	public function column_rule($row) {
		if ((int) $row['rule_id'] > 0) {
			echo esc_html($row['rule_name']);
		} else {
			echo '&mdash;';
		}
	}

	public function column_changes($row) {
		$changes = json_decode($row['changes'] ?? '', true);
		if (!$changes) {
			echo esc_html($row['note'] !== '' ? $row['note'] : __('No changes', 'automatic-product-categories-for-woocommerce'));
			return;
		}

		foreach ($changes as $taxonomy => $change) {
			$taxonomyObject = get_taxonomy($taxonomy);
			$label = $taxonomyObject ? $taxonomyObject->labels->name : $taxonomy;
			$before = (array) ($change[0] ?? []);
			$after = (array) ($change[1] ?? []);
			echo '<div class="php-apc-log-change"><strong>' . esc_html($label) . ':</strong> ';
			echo esc_html($before ? implode(', ', $before) : __('none', 'automatic-product-categories-for-woocommerce'));
			echo ' &rarr; ';
			echo esc_html($after ? implode(', ', $after) : __('none', 'automatic-product-categories-for-woocommerce'));
			echo '</div>';
		}
	}

	public function column_default($row, $columnName) {
		return '';
	}
}
