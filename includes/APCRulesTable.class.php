<?php
namespace Penthouse\AutomaticProductCategories;

defined('ABSPATH') || exit;

/**
 *  Automatic Product Categories Table
 */

use WP_Error;

/**
 * APCRulesTable class
 */

class APCRulesTable {

	/**
	 * The current table version.
	 *
	 * @var string
	 */
	protected string $current_version = '1.0';

	/**
	 * The option name for the table schema version.
	 *
	 * @var string
	 */
	protected string $option_name = 'berrypress_apc_rules_schema_version';

	/**
	 * The table name.
	 *
	 * @var string
	 */
	protected string $table_name;
	
	/**
	 * JSON columns
	 *
	 * @var array
	 */
	protected array $json_columns;

	/**
	 * Class constructor.
	 */
	public function __construct() {
		$this->table_name = $this->get_prefix() . $this->get_name();
		$this->json_columns = ['conditions', 'actions', 'actions_false'];
	}

	/**
	 * Get the table class name.
	 *
	 * @return string
	 */
	public function get_name(): string {
		return 'berrypress_apc_rules';
	}

	/**
	 * Get the table prefix.
	 *
	 * @return string
	 */
	public function get_prefix(): string {
		global $wpdb;
		return $wpdb->prefix;
	}

	/**
	 * Get the table name.
	 *
	 * @return string
	 */
	public function get_table_name(): string {
		return $this->table_name;
	}

	/**
	 * Register hooks and actions.
	 *
	 * @return void
	 */
	public function register(): void {
		add_action( 'admin_init', [ $this, 'setup_table' ] );
	}
	
	
	/**
	 * Get SQL for creating the rules table.
	 *
	 * @return string
	 */
	public function get_schema_sql(): string {
		global $wpdb;
		
		// Define the database character collate.
		$charset_collate = $wpdb->get_charset_collate();
		
		return "CREATE TABLE `".$this->table_name."` (
				id int NOT NULL AUTO_INCREMENT,
				name varchar(512) NOT NULL DEFAULT '',
				enable tinyint(1) NOT NULL DEFAULT 0,
				enable_new tinyint(1) NOT NULL DEFAULT 0,
				enable_existing tinyint(1) NOT NULL DEFAULT 0,
				enable_schedule tinyint(1) NOT NULL DEFAULT 0,
				enable_schedule_daily tinyint(1) NOT NULL DEFAULT 0,
				conditions longtext,
				conditions_enable tinyint(1) NOT NULL DEFAULT 0,
				conditions_any tinyint(1) NOT NULL DEFAULT 0,
				actions longtext,
				actions_false longtext,
				last_modified timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
				created_at timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP,
				PRIMARY KEY  (id)
			) ".$charset_collate;
	}

	/**
	 * Set up the rules table.
	 *
	 * @return void
	 */
	public function setup_table(): void {
		if ( is_network_admin() ) {
			return;
		}

		// Get the stored schema version.
		$stored_version = get_option( $this->option_name );

		if ( $stored_version !== $this->current_version ) {

			$sql = $this->get_schema_sql();
			
			// Execute the SQL.
			require_once ABSPATH . 'wp-admin/includes/upgrade.php';
			dbDelta( $sql );

			// Update the schema version in options and ensure it is auto-loaded.
			if ( false === $stored_version ) {
				add_option( $this->option_name, $this->current_version, '', true );
			} else {
				update_option( $this->option_name, $this->current_version );
			}
		}
	}

	/**
	 * Sanitize user provided data.
	 *
	 * @param array $data The user provided data.
	 * @return WP_Error|array
	 */
	public function sanitize_data( array $data ) {
		// Validate required fields.

		if ( empty( $data['name'] ) ) {
			return new WP_Error( 'missing_data', __( 'Rule name is required.', 'automatic-product-categories-for-woocommerce' ) );
		}

		// Sanitize input data.
		$sanitized_data = [
			'name'      => $data['name'],
			'enable'    => isset( $data['enable'] ) ? (int) $data['enable'] : 0,
			'enable_new' => isset( $data['enable_new'] ) ? (int) $data['enable_new'] : 0,
			'enable_existing' => isset( $data['enable_existing'] ) ? (int) $data['enable_existing'] : 0,
			'enable_schedule' => isset( $data['enable_schedule'] ) ? (int) $data['enable_schedule'] : 0,
			'enable_schedule_daily' => isset( $data['enable_schedule_daily'] ) ? (int) $data['enable_schedule_daily'] : 0,
			'conditions_enable' => isset( $data['conditions_enable'] ) ? (int) $data['conditions_enable'] : 0,
			'conditions_any' => isset( $data['conditions_any'] ) ? (int) $data['conditions_any'] : 0,
			'conditions' => is_array( $data['conditions'] ?? null ) ? $data['conditions'] : [],
			'actions' => is_array( $data['actions'] ?? null ) ? $data['actions'] : [],
			'actions_false' => is_array( $data['actions_false'] ?? null ) ? $data['actions_false'] : [],
		];

		return $sanitized_data;
	}

	/**
	 * Create a new rule.
	 *
	 * @param array $data The rule data.
	 * @return WP_Error|int
	 */
	public function create( array $data )  {
		global $wpdb;

		$sanitized_data = $this->sanitize_data( $data );

		if ( \is_wp_error( $sanitized_data ) ) {
			return $sanitized_data;
		}

		$formatted_data = $this->getRuleDataForDb($sanitized_data);
		
		foreach ($this->json_columns as $column) {
			$formatted_data[$column] = ! empty( $sanitized_data[$column] ) ? wp_json_encode( $sanitized_data[$column] ) : '';
		}
		
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery
		$result = $wpdb->insert(
			$this->table_name,
			$formatted_data,
			$this->getDbFormats($formatted_data)
		);

		do_action( 'apc_save_rule', $formatted_data );

		return false !== $result ? $wpdb->insert_id : new WP_Error( 'db_insert_error', __( 'Failed to insert rule into the database.', 'automatic-product-categories-for-woocommerce' ) );
	}
	
	protected function getRuleDataForDb($sanitized_data) {
		return [
			'name'        => $sanitized_data['name'],
			'enable'      => $sanitized_data['enable'],
			'enable_new' => $sanitized_data['enable_new'],
			'enable_existing' => $sanitized_data['enable_existing'],
			'enable_schedule' => $sanitized_data['enable_schedule'],
			'enable_schedule_daily' => $sanitized_data['enable_schedule_daily'],
			'conditions_enable' => $sanitized_data['conditions_enable'],
			'conditions_any' => $sanitized_data['conditions_any']
		];
	}
	
	protected function getDbFormats($data) {
		// Build format array dynamically based on actual fields
		$formats = ['%s']; // name
		$non_json_fields = count($data) - count($this->json_columns);
		for ($i = 1; $i < $non_json_fields; $i++) {
			$formats[] = '%d';
		}
		return array_merge($formats, array_fill(0, count($this->json_columns), '%s'));
	}

	/**
	 * Read a rule by specified column with optional pagination.
	 *
	 * @param string     $column_name The column name. Either `name`, or `enabled`.
	 * @param int     $value       The column value.
	 * @param bool       $pagination  Whether to paginate the results.
	 * @param int        $limit       Number of results to retrieve per page.
	 * @param int        $page        Page number for pagination.
	 * @return WP_Error|array
	 */
	public function read( string $column_name, int $value, bool $pagination = false, int $limit = 20, int $page = 1 ) {
		global $wpdb;

		$allowed_columns = [ 'enabled', 'name' ];

		// Ensure the column name is valid.
		if ( ! in_array( $column_name, $allowed_columns, true ) ) {
			return new WP_Error( 'invalid_column_name', __( 'Invalid column name.', 'automatic-product-categories-for-woocommerce' ) );
		}

		// Manually escape the table and column names.
		$table_name  = esc_sql( $this->table_name );
		$column_name = esc_sql( $column_name );

		// Sanitize input data.
		$value = 'id' === $column_name ? absint( $value ) : sanitize_text_field( $value );


		if ( $pagination ) {
			// Calculate the offset for pagination.
			$offset = ( $page - 1 ) * $limit;

			$total_query = $wpdb->prepare(
				'SELECT count(*) FROM %i WHERE %i LIKE %s',
				$table_name,
				$column_name,
				'%' . $wpdb->esc_like( $value ) . '%'
			);

			// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
			$total            = $wpdb->get_var( $total_query );
			$results['total'] = (int) $total;

			// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
			$query = $wpdb->prepare(
				'SELECT * FROM %i WHERE %i LIKE %s LIMIT %d OFFSET %d',
				$table_name,
				$column_name,
				'%' . $wpdb->esc_like( $value ) . '%',
				$limit,
				$offset
			);

			// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
			$results['data'] = $wpdb->get_results( $query, ARRAY_A );
		} else {

			$query = $wpdb->prepare(
				'SELECT * FROM %i WHERE %i = %s',
				$table_name,
				$column_name,
				$value,
			);
			// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
			$results = $wpdb->get_results( $query, ARRAY_A );
		}

		return $results;
	}

	/**
	 * Read a rule by its ID.
	 *
	 * @param int $id
	 *
	 * @return WP_Error|array|null
	 */
	public function read_by_id( int $id ) {
		global $wpdb;

		$query = $wpdb->prepare(
			'SELECT * FROM %i WHERE id = %d LIMIT 1',
			$this->table_name,
			absint( $id )
		);

		// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		return $wpdb->get_row( $query, ARRAY_A );
	}
	
	
	/**
	 * Process JSON columns in a result array
	 *
	 * @param array     $results The query results.
	 * @return array
	 */
	protected function process_json_columns( array $results ) {
		foreach ($results as &$result) {
			foreach ($this->json_columns as $column) {
				$result[$column] = $result[$column] ? json_decode( $result[$column], true ) : [];
			}
		}
		return $results;
	}
	
	public function getEnabledModesColumns() {
		return apply_filters('automatic_product_categories_enabled_columns', [
			Rule::ENABLED_FOR_EXISTING_PRODUCTS  => 'enable_existing',
			Rule::ENABLED_FOR_NEW_PRODUCTS => 'enable_new',
			Rule::SCHEDULE_DAILY => 'enable_schedule_daily',
			Rule::ENABLED_SCHEDULE => 'enable_schedule',
		]);
	}

	/**
	 * Read enabled rules by specified column
	 *
	 * @param string     $column_name The column name. Either `enabled_new`, or `enabled_existing`.
	 * @param int $value       The column value.
	 * @return WP_Error|array
	 */
	public function read_enabled( string $column_name, int $value ) {
		global $wpdb;

		// Ensure the column name is valid.
		if ( ! in_array( $column_name, $this->getEnabledModesColumns(), true ) ) {
			return new WP_Error( 'invalid_column_name', __( 'Invalid column name.', 'automatic-product-categories-for-woocommerce' ) );
		}

		// Manually escape the table and column names.
		$table_name  = esc_sql( $this->table_name );
		$column_name = esc_sql( $column_name );

		// Sanitize input data.
		$value = absint( $value );

		$query = $wpdb->prepare(
			'SELECT * FROM %i WHERE %i = %s AND `enable` = 1',
			$table_name,
			$column_name,
			$value,
		);

		// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$results = $wpdb->get_results( $query, ARRAY_A );

		return $this->process_json_columns($results);
	}

	/**
	 * Read all rules with pagination.
	 *
	 * @param int $limit The rules limit. Default: 100.
	 * @param int $page  The page number. Default: 1.
	 * @return WP_Error|array
	 */
	public function read_all( int $limit = 100, int $page = 1, $order_by = 'created_at', $order = 'DESC' ) {
		global $wpdb;

		$offset = ( absint( $page ) - 1 ) * absint( $limit );

		$total_query = $wpdb->prepare(
			"SELECT COUNT(*) FROM %i",
			$this->table_name
		);
		
		// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$total = $wpdb->get_var( $total_query );
		$results['total'] = (int) $total;

		$query = $wpdb->prepare(
			// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
			"SELECT * FROM %i ORDER BY %i ".('ASC' === strtoupper( (string) $order ) ? 'ASC' : 'DESC')." LIMIT %d OFFSET %d",
			$this->table_name,
			$order_by,
			absint( $limit ),
			$offset
		);

		// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$results['data'] = $this->process_json_columns($wpdb->get_results( $query, ARRAY_A ));

		return $results;
	}

	/**
	 * Read all rules without pagination (for import)
	 *
	 * @return WP_Error|array
	 */
	public function read_all_no_pagination() {
		global $wpdb;

		$query = $wpdb->prepare(
			"SELECT * FROM %i",
			$this->table_name
		);

		// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$results = $wpdb->get_results( $query, ARRAY_A );

		return $this->process_json_columns($results);
	}

	/**
	 * Update a redirect by id.
	 *
	 * @param int   $id   The redirect id.
	 * @param array $data The redirect data.
	 * @return WP_Error|true
	 */
	public function update( int $id, array $data ) {
		global $wpdb;

		$sanitized_data = $this->sanitize_data( $data );

		if ( \is_wp_error( $sanitized_data ) ) {
			return $sanitized_data;
		}

		$formatted_data = $this->getRuleDataForDb($sanitized_data);
		
		foreach ($this->json_columns as $column) {
			$formatted_data[$column] = ! empty( $sanitized_data[$column] ) ? wp_json_encode( $sanitized_data[$column] ) : '';
		}

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$result = $wpdb->update(
			$this->table_name,
			$formatted_data,
			[ 'id' => absint( $id ) ],
			$this->getDbFormats($formatted_data),
			[ '%d' ]
		);

		do_action( 'apc_save_rule', $formatted_data );

		return false !== $result ? true : new WP_Error( 'db_update_error', __( 'Failed to update rule in the database.', 'automatic-product-categories-for-woocommerce' ) );
	}


	/**
	 * Delete a Rule by id.
	 *
	 * @param int $id The Rule id.
	 * @return WP_Error|true
	 */
	public function delete( int $id ) {
		global $wpdb;

		do_action( 'apc_delete_rule', $id );

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$result = $wpdb->delete(
			$this->table_name,
			[ 'id' => absint( $id ) ],
			[ '%d' ]
		);

		return false !== $result ? true : new WP_Error( 'db_delete_error', __( 'Failed to delete rule from the database.', 'automatic-product-categories-for-woocommerce' ) );
	}

	/**
	 * Delete all Rules.
	 *
	 * @return WP_Error|true
	 */
	public function delete_all() {
		global $wpdb;

		do_action( 'apc_delete_all_rule' );

		$result = $wpdb->query($wpdb->prepare("TRUNCATE TABLE %i", $this->table_name));

		return false !== $result ? true : new WP_Error( 'db_delete_error', __( 'Failed to delete rule from the database.', 'automatic-product-categories-for-woocommerce' ) );
	}
}
