<?php
namespace Penthouse\AutomaticProductCategories;

defined('ABSPATH') || exit;

/**
 * Optional debug log: records which trigger ran which rule on which product, and what changed.
 */
class APCLog {

	const OPTION_ENABLED = 'berrypress_apc_debug_log';
	const MAX_ROWS = 30000;

	protected string $current_version = '1.0';
	protected string $option_name = 'berrypress_apc_log_schema_version';
	protected string $table_name;

	public function __construct() {
		global $wpdb;
		$this->table_name = $wpdb->prefix . 'berrypress_apc_log';
	}

	public function get_table_name(): string {
		return $this->table_name;
	}

	public static function setEnabled(bool $enabled): void {
		update_option(self::OPTION_ENABLED, $enabled ? 1 : 0);
	}

	/**
	 * Human readable names of the places rules can be run from.
	 */
	public static function getSources(): array {
		return [
			'new_product'   => __('New product', 'automatic-product-categories-for-woocommerce'),
			'editor'        => __('New product', 'automatic-product-categories-for-woocommerce'),
			'direct_insert' => __('New product', 'automatic-product-categories-for-woocommerce'),
			'first_save'    => __('New product', 'automatic-product-categories-for-woocommerce'),
			'existing'      => __('Existing product updated', 'automatic-product-categories-for-woocommerce'),
			'schedule'      => __('Scheduled run', 'automatic-product-categories-for-woocommerce'),
			'manual'        => __('Run manually', 'automatic-product-categories-for-woocommerce'),
		];
	}

	public function setup_table(): void {
		if (get_option($this->option_name) === $this->current_version) {
			return;
		}

		global $wpdb;
		require_once ABSPATH . 'wp-admin/includes/upgrade.php';
		dbDelta("CREATE TABLE `" . $this->table_name . "` (
				id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
				created_at datetime NOT NULL,
				source varchar(32) NOT NULL DEFAULT '',
				product_id bigint(20) unsigned NOT NULL DEFAULT 0,
				product_name varchar(255) NOT NULL DEFAULT '',
				rule_id int NOT NULL DEFAULT 0,
				rule_name varchar(512) NOT NULL DEFAULT '',
				changes longtext,
				note varchar(255) NOT NULL DEFAULT '',
				PRIMARY KEY  (id),
				KEY created_at (created_at)
			) " . $wpdb->get_charset_collate());
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		if ($wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $wpdb->esc_like($this->table_name)))) {
			update_option($this->option_name, $this->current_version);
		}
	}

	/**
	 * @param array $entry source, product_id, product_name, rule_id, rule_name, changes (taxonomy => [before, after]), note
	 */
	public function add(array $entry): void {
		global $wpdb;
		$this->setup_table();

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$wpdb->insert($this->table_name, [
			'created_at'   => current_time('mysql', true),
			'source'       => substr((string) ($entry['source'] ?? ''), 0, 32),
			'product_id'   => (int) ($entry['product_id'] ?? 0),
			'product_name' => substr((string) ($entry['product_name'] ?? ''), 0, 255),
			'rule_id'      => (int) ($entry['rule_id'] ?? 0),
			'rule_name'    => substr((string) ($entry['rule_name'] ?? ''), 0, 512),
			'changes'      => wp_json_encode($entry['changes'] ?? []),
			'note'         => substr((string) ($entry['note'] ?? ''), 0, 255),
		]);

		if (wp_rand(1, 50) === 1) {
			$this->prune();
		}
	}

	protected function prune(): void {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$wpdb->query($wpdb->prepare(
			// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			"DELETE FROM `{$this->table_name}` WHERE id <= (SELECT id FROM (SELECT id FROM `{$this->table_name}` ORDER BY id DESC LIMIT 1 OFFSET %d) AS keep_rows)",
			self::MAX_ROWS
		));
	}

	public function read(int $perPage, int $page): array {
		global $wpdb;
		$this->setup_table();
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$total = (int) $wpdb->get_var("SELECT COUNT(*) FROM `{$this->table_name}`");
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$rows = $wpdb->get_results($wpdb->prepare(
			// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			"SELECT * FROM `{$this->table_name}` ORDER BY id DESC LIMIT %d OFFSET %d",
			$perPage,
			max(0, $page - 1) * $perPage
		), ARRAY_A);
		return ['data' => $rows ?: [], 'total' => $total];
	}

	public function clear(): void {
		global $wpdb;
		$this->setup_table();
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$wpdb->query("TRUNCATE TABLE `{$this->table_name}`");
	}
}
