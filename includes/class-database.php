<?php
/**
 * Database schema and queries.
 *
 * Table names always use the current site's $wpdb->prefix, so the plugin can
 * be installed on any WordPress site, including a custom prefix or multisite.
 *
 * @package AiWooCartRecovery
 */

namespace AiWooCartRecovery;

defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.DirectDatabaseQuery.SchemaChange, PluginCheck.Security.DirectDB.UnescapedDBParameter, WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber -- Custom plugin tables; names come from Database::table().

/**
 * Custom tables for carts, campaigns, recovery, AI, webhooks and logs.
 */
class Database {

	const VERSION_OPTION = 'aiwc_db_version';

	/**
	 * Allowed table suffixes.
	 *
	 * @var string[]
	 */
	private static $tables = array(
		'carts',
		'campaigns',
		'recovery_logs',
		'events',
		'ai_logs',
		'webhook_logs',
		'logs',
		'suppressions',
	);

	/**
	 * Fully qualified table name for an allowed suffix.
	 *
	 * @param string $suffix Suffix without the plugin prefix.
	 */
	public static function table( string $suffix ): string {
		global $wpdb;

		if ( ! in_array( $suffix, self::$tables, true ) ) {
			return '';
		}

		return esc_sql( $wpdb->prefix . 'aiwc_' . $suffix );
	}

	/**
	 * Install or upgrade tables for the current site.
	 */
	public static function install(): void {
		global $wpdb;

		require_once ABSPATH . 'wp-admin/includes/upgrade.php';

		$charset    = $wpdb->get_charset_collate();
		$carts      = self::table( 'carts' );
		$campaigns  = self::table( 'campaigns' );
		$logs       = self::table( 'recovery_logs' );
		$events     = self::table( 'events' );
		$ai         = self::table( 'ai_logs' );
		$webhooks   = self::table( 'webhook_logs' );
		$app_logs   = self::table( 'logs' );
		$suppressed = self::table( 'suppressions' );

		$sql = "CREATE TABLE {$carts} (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			cart_token varchar(64) NOT NULL,
			session_id varchar(191) NOT NULL DEFAULT '',
			customer_id bigint(20) unsigned NOT NULL DEFAULT 0,
			customer_email varchar(191) NOT NULL DEFAULT '',
			customer_phone varchar(32) NOT NULL DEFAULT '',
			customer_name varchar(191) NOT NULL DEFAULT '',
			cart_contents longtext NULL,
			cart_total decimal(18,4) NOT NULL DEFAULT 0.0000,
			currency varchar(10) NOT NULL DEFAULT '',
			cart_status varchar(32) NOT NULL DEFAULT 'active',
			created_at datetime NOT NULL,
			updated_at datetime NOT NULL,
			last_activity_at datetime NOT NULL,
			abandoned_at datetime NULL,
			recovered_at datetime NULL,
			recovery_order_id bigint(20) unsigned NOT NULL DEFAULT 0,
			consent_email tinyint(1) NOT NULL DEFAULT 0,
			consent_whatsapp tinyint(1) NOT NULL DEFAULT 0,
			created_from varchar(32) NOT NULL DEFAULT 'cart',
			PRIMARY KEY  (id),
			UNIQUE KEY cart_token (cart_token),
			KEY session_id (session_id),
			KEY customer_id (customer_id),
			KEY customer_email (customer_email),
			KEY cart_status (cart_status),
			KEY last_activity_at (last_activity_at),
			KEY abandoned_at (abandoned_at),
			KEY recovered_at (recovered_at)
		) {$charset};
		CREATE TABLE {$campaigns} (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			campaign_name varchar(191) NOT NULL DEFAULT '',
			campaign_type varchar(32) NOT NULL DEFAULT 'recovery',
			channel varchar(32) NOT NULL DEFAULT 'email',
			delay_minutes int(10) unsigned NOT NULL DEFAULT 60,
			delay_seconds int(10) unsigned NOT NULL DEFAULT 0,
			ai_enabled tinyint(1) NOT NULL DEFAULT 1,
			coupon_enabled tinyint(1) NOT NULL DEFAULT 0,
			is_active tinyint(1) NOT NULL DEFAULT 1,
			created_at datetime NOT NULL,
			updated_at datetime NOT NULL,
			PRIMARY KEY  (id),
			KEY channel (channel),
			KEY is_active (is_active)
		) {$charset};
		CREATE TABLE {$logs} (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			cart_id bigint(20) unsigned NOT NULL DEFAULT 0,
			campaign_id bigint(20) unsigned NOT NULL DEFAULT 0,
			channel varchar(32) NOT NULL DEFAULT '',
			recipient varchar(191) NOT NULL DEFAULT '',
			subject varchar(191) NOT NULL DEFAULT '',
			message longtext NULL,
			status varchar(32) NOT NULL DEFAULT 'pending',
			provider_message_id varchar(191) NOT NULL DEFAULT '',
			coupon_code varchar(64) NOT NULL DEFAULT '',
			recovery_token varchar(64) NOT NULL DEFAULT '',
			scheduled_at datetime NULL,
			sent_at datetime NULL,
			clicked_at datetime NULL,
			error_message text NULL,
			attempt_count smallint(5) unsigned NOT NULL DEFAULT 0,
			created_at datetime NOT NULL,
			PRIMARY KEY  (id),
			KEY cart_campaign (cart_id, campaign_id),
			KEY status (status),
			KEY channel (channel),
			KEY recovery_token (recovery_token),
			KEY provider_message_id (provider_message_id),
			KEY created_at (created_at)
		) {$charset};
		CREATE TABLE {$events} (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			cart_id bigint(20) unsigned NOT NULL DEFAULT 0,
			event_type varchar(64) NOT NULL DEFAULT '',
			event_data longtext NULL,
			created_at datetime NOT NULL,
			PRIMARY KEY  (id),
			KEY cart_id (cart_id),
			KEY event_type (event_type),
			KEY created_at (created_at)
		) {$charset};
		CREATE TABLE {$ai} (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			cart_id bigint(20) unsigned NOT NULL DEFAULT 0,
			provider varchar(32) NOT NULL DEFAULT '',
			model varchar(64) NOT NULL DEFAULT '',
			prompt_type varchar(64) NOT NULL DEFAULT '',
			request_summary text NULL,
			response_data longtext NULL,
			tokens_used int(10) unsigned NOT NULL DEFAULT 0,
			estimated_cost decimal(12,6) NOT NULL DEFAULT 0.000000,
			status varchar(32) NOT NULL DEFAULT '',
			error_message text NULL,
			created_at datetime NOT NULL,
			PRIMARY KEY  (id),
			KEY cart_id (cart_id),
			KEY created_at (created_at)
		) {$charset};
		CREATE TABLE {$webhooks} (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			provider varchar(32) NOT NULL DEFAULT '',
			event_type varchar(64) NOT NULL DEFAULT '',
			external_message_id varchar(191) NULL,
			event_data longtext NULL,
			processing_status varchar(32) NOT NULL DEFAULT 'pending',
			received_at datetime NOT NULL,
			processed_at datetime NULL,
			PRIMARY KEY  (id),
			UNIQUE KEY provider_message (provider, external_message_id),
			KEY processing_status (processing_status)
		) {$charset};
		CREATE TABLE {$app_logs} (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			level varchar(16) NOT NULL DEFAULT 'info',
			component varchar(64) NOT NULL DEFAULT '',
			error_type varchar(64) NOT NULL DEFAULT '',
			record_id bigint(20) unsigned NOT NULL DEFAULT 0,
			message text NULL,
			created_at datetime NOT NULL,
			PRIMARY KEY  (id),
			KEY component (component),
			KEY level (level),
			KEY created_at (created_at)
		) {$charset};
		CREATE TABLE {$suppressed} (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			channel varchar(32) NOT NULL DEFAULT '',
			recipient varchar(191) NOT NULL DEFAULT '',
			created_at datetime NOT NULL,
			PRIMARY KEY  (id),
			UNIQUE KEY channel_recipient (channel, recipient)
		) {$charset};";

		dbDelta( $sql );
		self::seed_campaigns();
		self::migrate_fifteen_minute_timing();
		self::retire_whatsapp_and_ai();
		self::migrate_delay_seconds();
		update_option( self::VERSION_OPTION, AIWC_DB_VERSION, false );
	}

	/**
	 * Upgrade when the stored schema version differs.
	 */
	public static function maybe_upgrade(): void {
		$installed = (string) get_option( self::VERSION_OPTION, '' );
		if ( AIWC_DB_VERSION !== $installed ) {
			self::install();
		}
	}

	/**
	 * Move the original 60-minute abandonment and first-email waits to 15 minutes.
	 *
	 * Later emails stay at 24 hours and 48 hours. A delay the merchant already
	 * changed away from 60 is left alone.
	 */
	public static function migrate_fifteen_minute_timing(): void {
		global $wpdb;

		$settings = get_option( Settings::OPTION, array() );
		if ( is_array( $settings ) && isset( $settings['abandonment_delay'] ) && '60' === (string) $settings['abandonment_delay'] ) {
			$settings['abandonment_delay'] = '15';
			update_option( Settings::OPTION, $settings, false );
		}

		$table = self::table( 'campaigns' );
		$now   = Support::now_gmt();
		$wpdb->query(
			$wpdb->prepare(
				"UPDATE {$table} SET delay_minutes = 15, updated_at = %s WHERE delay_minutes = 60 AND campaign_name = 'Recovery email 1'", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				$now
			)
		);

		$carts = self::table( 'carts' );
		$open  = $wpdb->get_col( "SELECT id FROM {$carts} WHERE cart_status IN ('active','pending')" ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		foreach ( (array) $open as $cart_id ) {
			$cart = self::get_cart( (int) $cart_id );
			if ( ! $cart ) {
				continue;
			}
			$activity = strtotime( (string) $cart['last_activity_at'] . ' UTC' );
			$when     = ( false === $activity ? time() : $activity ) + ( 15 * MINUTE_IN_SECONDS );
			if ( $when < time() ) {
				$when = time() + 60;
			}
			RecoveryScheduler::schedule_check( (int) $cart_id, $when );
		}
	}

	/**
	 * Remove leftover WhatsApp campaigns and keep email copy on templates. Email campaigns stay active.
	 */
	public static function retire_whatsapp_and_ai(): void {
		global $wpdb;

		$table = self::table( 'campaigns' );
		$now   = Support::now_gmt();
		$wpdb->query( "DELETE FROM {$table} WHERE channel = 'whatsapp'" ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$wpdb->query(
			$wpdb->prepare(
				"UPDATE {$table} SET ai_enabled = 0, updated_at = %s WHERE channel = 'email'", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				$now
			)
		);

		if ( did_action( 'action_scheduler_init' ) && function_exists( 'as_unschedule_all_actions' ) ) {
			as_unschedule_all_actions( 'aiwc_send_recovery_whatsapp' );
			as_unschedule_all_actions( 'aiwc_generate_ai_message' );
			as_unschedule_all_actions( 'aiwc_process_whatsapp_webhook' );
		}
		wp_clear_scheduled_hook( 'aiwc_send_recovery_whatsapp' );
		wp_clear_scheduled_hook( 'aiwc_generate_ai_message' );
		wp_clear_scheduled_hook( 'aiwc_process_whatsapp_webhook' );
	}

	/**
	 * Store each campaign delay in seconds so hours, minutes, and seconds all count.
	 *
	 * Existing minute values are copied once. A later save of 30 seconds is left as 30 seconds.
	 */
	public static function migrate_delay_seconds(): void {
		global $wpdb;

		if ( '1' === (string) get_option( 'aiwc_delay_seconds_ready', '' ) ) {
			return;
		}

		$table  = self::table( 'campaigns' );
		$exists = $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $table ) );
		if ( $exists !== $table ) {
			return;
		}
		$column = $wpdb->get_results( "SHOW COLUMNS FROM {$table} LIKE 'delay_seconds'" ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		if ( empty( $column ) ) {
			$wpdb->query( "ALTER TABLE {$table} ADD COLUMN delay_seconds int(10) unsigned NOT NULL DEFAULT 0 AFTER delay_minutes" ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		}
		$wpdb->query( "UPDATE {$table} SET delay_seconds = delay_minutes * 60 WHERE delay_seconds = 0 AND delay_minutes > 0" ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		update_option( 'aiwc_delay_seconds_ready', '1', false );
	}

	/**
	 * Delay for one campaign, in seconds.
	 *
	 * @param array<string, mixed> $campaign Campaign row.
	 */
	public static function campaign_delay_seconds( array $campaign ): int {
		if ( '1' === (string) get_option( 'aiwc_delay_seconds_ready', '' ) && array_key_exists( 'delay_seconds', $campaign ) ) {
			return max( 0, (int) $campaign['delay_seconds'] );
		}
		return max( 0, (int) ( $campaign['delay_minutes'] ?? 0 ) ) * MINUTE_IN_SECONDS;
	}

	/**
	 * Correct carts that checkout or logout marked expired.
	 *
	 * A paid order becomes recovered. A cart that never reached the abandonment
	 * wait is put back to active so the timer can run.
	 */
	public static function repair_cart_statuses(): void {
		global $wpdb;

		$table = self::table( 'carts' );
		$wpdb->query( "UPDATE {$table} SET cart_status = 'cancelled' WHERE cart_status = 'expired'" ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared

		$ids = $wpdb->get_col( "SELECT id FROM {$table} WHERE cart_status IN ('cancelled','abandoned','recovery_started','active')" ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		foreach ( (array) $ids as $cart_id ) {
			$cart_id = (int) $cart_id;
			$cart    = self::get_cart( $cart_id );
			if ( ! $cart ) {
				continue;
			}
			if ( OrderTracker::cart_has_paid_order( $cart_id ) || OrderTracker::cart_has_open_order( $cart_id ) ) {
				OrderTracker::mark_placed_from_cart( $cart_id );
				continue;
			}
			if ( 'cancelled' !== (string) $cart['cart_status'] ) {
				continue;
			}
			$abandoned = (string) $cart['abandoned_at'];
			$has_items = ! empty( CartManager::contents( $cart )['items'] );
			if ( $has_items && ( '' === $abandoned || '0000-00-00 00:00:00' === $abandoned ) ) {
				CartManager::transition( $cart_id, 'active' );
				RecoveryScheduler::schedule_check( $cart_id, time() + 60 );
			}
		}
	}

	public static function recover_checked_out_carts(): void {
		global $wpdb;

		$table = self::table( 'carts' );
		$ids   = $wpdb->get_col( "SELECT id FROM {$table} WHERE cart_status IN ('active','pending','abandoned','recovery_started')" ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		foreach ( (array) $ids as $cart_id ) {
			OrderTracker::mark_placed_from_cart( (int) $cart_id );
		}
	}

	/**
	 * Add the optional unrecovered email for sites that already have the first three emails.
	 *
	 * It stays inactive until the merchant turns it on. The delay is 72 hours after abandonment.
	 */
	public static function ensure_unrecovered_campaign(): void {
		global $wpdb;

		$table = self::table( 'campaigns' );
		$found = $wpdb->get_var( $wpdb->prepare( "SELECT id FROM {$table} WHERE campaign_name = %s", 'Unrecovered email' ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		if ( $found ) {
			return;
		}
		$now     = Support::now_gmt();
		$seconds = 72 * HOUR_IN_SECONDS;
		$wpdb->insert(
			$table,
			array(
				'campaign_name'  => 'Unrecovered email',
				'campaign_type'  => 'unrecovered',
				'channel'        => 'email',
				'delay_minutes'  => 72 * 60,
				'delay_seconds'  => $seconds,
				'ai_enabled'     => 0,
				'coupon_enabled' => 0,
				'is_active'      => 0,
				'created_at'     => $now,
				'updated_at'     => $now,
			)
		);
	}

	/**
	 * Insert the default recovery sequence once per site.
	 */
	public static function seed_campaigns(): void {
		global $wpdb;

		$table = self::table( 'campaigns' );
		$count = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$table}" ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		if ( $count > 0 ) {
			return;
		}

		$now  = Support::now_gmt();
		$rows = array(
			array( 'Recovery email 1', 'recovery', 'email', 15, 0, 0, 1 ),
			array( 'Recovery email 2', 'reminder', 'email', 1440, 0, 0, 1 ),
			array( 'Recovery email 3', 'final', 'email', 2880, 0, 0, 1 ),
			array( 'Unrecovered email', 'unrecovered', 'email', 4320, 0, 0, 0 ),
		);

		foreach ( $rows as $row ) {
			$wpdb->insert(
				$table,
				array(
					'campaign_name'  => $row[0],
					'campaign_type'  => $row[1],
					'channel'        => $row[2],
					'delay_minutes'  => $row[3],
					'ai_enabled'     => $row[4],
					'coupon_enabled' => $row[5],
					'is_active'      => $row[6],
					'created_at'     => $now,
					'updated_at'     => $now,
				),
				array( '%s', '%s', '%s', '%d', '%d', '%d', '%d', '%s', '%s' )
			);
		}
	}

	/**
	 * Insert a cart row.
	 *
	 * @param array<string, mixed> $data Cart columns.
	 */
	public static function insert_cart( array $data ): int {
		global $wpdb;

		$row = self::cart_data( $data );
		$ok  = $wpdb->insert( self::table( 'carts' ), $row, self::formats_for( $row ) );
		if ( false === $ok ) {
			Logger::error( 'database', 'insert_cart', (string) $wpdb->last_error );
			return 0;
		}
		return (int) $wpdb->insert_id;
	}

	/**
	 * Update a cart row.
	 *
	 * @param int                  $id Cart ID.
	 * @param array<string, mixed> $data Columns.
	 */
	public static function update_cart( int $id, array $data ): bool {
		global $wpdb;

		$row = self::cart_data( $data, false );
		$ok  = $wpdb->update(
			self::table( 'carts' ),
			$row,
			array( 'id' => $id ),
			self::formats_for( $row ),
			array( '%d' )
		);
		if ( false === $ok ) {
			Logger::error( 'database', 'update_cart', (string) $wpdb->last_error, $id );
			return false;
		}
		return true;
	}

	/**
	 * Fetch a cart by ID.
	 *
	 * @param int $id Cart ID.
	 * @return array<string, mixed>|null
	 */
	public static function get_cart( int $id ): ?array {
		global $wpdb;

		$table = self::table( 'carts' );
		$row   = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$table} WHERE id = %d", $id ), ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		return is_array( $row ) ? $row : null;
	}

	/**
	 * Fetch a cart by its session token.
	 *
	 * @param string $token Cart token.
	 * @return array<string, mixed>|null
	 */
	public static function get_cart_by_token( string $token ): ?array {
		global $wpdb;

		if ( '' === $token ) {
			return null;
		}
		$table = self::table( 'carts' );
		$row   = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$table} WHERE cart_token = %s", $token ), ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		return is_array( $row ) ? $row : null;
	}

	/**
	 * Latest cart still being tracked for a logged-in customer.
	 *
	 * Expired, recovered, and excluded carts are not reused.
	 *
	 * @param int $customer_id WordPress user ID.
	 * @return array<string, mixed>|null
	 */
	public static function get_open_cart_for_customer( int $customer_id, string $email = '' ): ?array {
		global $wpdb;

		$table = self::table( 'carts' );
		$open  = "cart_status IN ('active','pending','abandoned','recovery_started')";
		if ( $customer_id > 0 ) {
			$row = $wpdb->get_row(
				$wpdb->prepare(
					"SELECT * FROM {$table} WHERE customer_id = %d AND {$open} ORDER BY id DESC LIMIT 1", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
					$customer_id
				),
				ARRAY_A
			);
			if ( is_array( $row ) ) {
				return $row;
			}
		}

		$email = sanitize_email( $email );
		if ( '' === $email ) {
			return null;
		}
		$row = $wpdb->get_row(
			$wpdb->prepare(
				"SELECT * FROM {$table} WHERE customer_email = %s AND {$open} ORDER BY id DESC LIMIT 1", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				$email
			),
			ARRAY_A
		);
		return is_array( $row ) ? $row : null;
	}

	/**
	 * Count carts grouped by status.
	 *
	 * @return array<string, int>
	 */
	public static function status_counts(): array {
		global $wpdb;

		$table = self::table( 'carts' );
		$rows  = $wpdb->get_results( "SELECT cart_status, COUNT(*) AS total FROM {$table} GROUP BY cart_status", ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$counts = array();
		foreach ( (array) $rows as $row ) {
			$counts[ (string) $row['cart_status'] ] = (int) $row['total'];
		}
		return $counts;
	}

	/**
	 * Every cart ID, used when the admin clears the list.
	 *
	 * @return int[]
	 */
	public static function all_cart_ids(): array {
		global $wpdb;

		$table = self::table( 'carts' );
		$ids   = $wpdb->get_col( "SELECT id FROM {$table}" ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		return array_map( 'intval', is_array( $ids ) ? $ids : array() );
	}

	/**
	 * Latest cart for an email in the given statuses.
	 *
	 * @param string   $email Email.
	 * @param string[] $statuses Statuses.
	 * @return array<string, mixed>|null
	 */
	public static function get_cart_by_email( string $email, array $statuses ): ?array {
		global $wpdb;

		$email = sanitize_email( $email );
		if ( '' === $email || empty( $statuses ) ) {
			return null;
		}

		$statuses = array_values( array_intersect( $statuses, Support::cart_statuses() ) );
		if ( empty( $statuses ) ) {
			return null;
		}

		$table        = self::table( 'carts' );
		$placeholders = implode( ',', array_fill( 0, count( $statuses ), '%s' ) );
		$args         = array_merge( array( $email ), $statuses );
		$row          = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$table} WHERE customer_email = %s AND cart_status IN ({$placeholders}) ORDER BY id DESC LIMIT 1", $args ), ARRAY_A );
		return is_array( $row ) ? $row : null;
	}

	/**
	 * Carts for an email address, used by privacy tools.
	 *
	 * @param string $email Email.
	 * @return array<int, array<string, mixed>>
	 */
	public static function carts_for_email( string $email ): array {
		global $wpdb;

		$email = sanitize_email( $email );
		if ( '' === $email ) {
			return array();
		}
		$table = self::table( 'carts' );
		$rows  = $wpdb->get_results( $wpdb->prepare( "SELECT * FROM {$table} WHERE customer_email = %s ORDER BY id DESC LIMIT 200", $email ), ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		return is_array( $rows ) ? $rows : array();
	}

	/**
	 * Paginated cart query.
	 *
	 * @param array<string, mixed> $args Query args.
	 * @return array{rows: array<int, array<string, mixed>>, total: int}
	 */
	public static function query_carts( array $args ): array {
		global $wpdb;

		$table    = self::table( 'carts' );
		$where    = array( '1=1' );
		$params   = array();
		$status   = isset( $args['status'] ) ? sanitize_key( (string) $args['status'] ) : '';
		$search   = isset( $args['search'] ) ? sanitize_text_field( (string) $args['search'] ) : '';
		$per_page = max( 1, min( 100, absint( $args['per_page'] ?? 20 ) ) );
		$page     = max( 1, absint( $args['paged'] ?? 1 ) );
		$offset   = ( $page - 1 ) * $per_page;

		if ( '' !== $status && in_array( $status, Support::cart_statuses(), true ) ) {
			$where[]  = 'cart_status = %s';
			$params[] = $status;
		}
		if ( '' !== $search ) {
			$like     = '%' . $wpdb->esc_like( $search ) . '%';
			$where[]  = '(customer_email LIKE %s OR customer_name LIKE %s OR cart_token LIKE %s OR id = %d)';
			$params[] = $like;
			$params[] = $like;
			$params[] = $like;
			$params[] = absint( $search );
		}
		if ( ! empty( $args['start'] ) && ! empty( $args['end'] ) ) {
			$where[]  = 'created_at >= %s AND created_at <= %s';
			$params[] = (string) $args['start'];
			$params[] = (string) $args['end'];
		}

		$orderby_map = array(
			'id'               => 'id',
			'customer_name'    => 'customer_name',
			'customer_email'   => 'customer_email',
			'cart_total'       => 'cart_total',
			'last_activity_at' => 'last_activity_at',
			'abandoned_at'     => 'abandoned_at',
			'cart_status'      => 'cart_status',
		);
		$requested = isset( $args['orderby'] ) ? sanitize_key( (string) $args['orderby'] ) : 'id';
		$orderby   = $orderby_map[ $requested ] ?? 'id';
		$order     = ( isset( $args['order'] ) && 'asc' === strtolower( (string) $args['order'] ) ) ? 'ASC' : 'DESC';
		$where_sql = implode( ' AND ', $where );
		$count_sql = "SELECT COUNT(*) FROM {$table} WHERE {$where_sql}";
		$list_sql  = "SELECT * FROM {$table} WHERE {$where_sql} ORDER BY {$orderby} {$order}, id DESC LIMIT %d OFFSET %d";

		if ( empty( $params ) ) {
			$total = (int) $wpdb->get_var( $count_sql ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
			$rows  = $wpdb->get_results( $wpdb->prepare( $list_sql, $per_page, $offset ), ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
		} else {
			$total = (int) $wpdb->get_var( $wpdb->prepare( $count_sql, $params ) ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
			$rows  = $wpdb->get_results( $wpdb->prepare( $list_sql, array_merge( $params, array( $per_page, $offset ) ) ), ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
		}

		return array(
			'rows'  => is_array( $rows ) ? $rows : array(),
			'total' => $total,
		);
	}

	/**
	 * Carts created after the newest row already on the open admin list.
	 *
	 * @param int    $after_id Highest cart ID already shown. Zero means the list is empty.
	 * @param string $status Status filter, or empty for every status.
	 * @param string $search Search text.
	 * @param int    $limit Maximum rows.
	 * @return array<int, array<string, mixed>>
	 */
	public static function carts_created_after( int $after_id, string $status, string $search, int $limit = 10 ): array {
		global $wpdb;

		$table  = self::table( 'carts' );
		$where  = array( 'id > %d' );
		$params = array( max( 0, $after_id ) );
		$status = sanitize_key( $status );
		$search = sanitize_text_field( $search );

		if ( '' !== $status && in_array( $status, Support::cart_statuses(), true ) ) {
			$where[]  = 'cart_status = %s';
			$params[] = $status;
		}
		if ( '' !== $search ) {
			$like     = '%' . $wpdb->esc_like( $search ) . '%';
			$where[]  = '(customer_email LIKE %s OR customer_name LIKE %s OR cart_token LIKE %s OR id = %d)';
			$params[] = $like;
			$params[] = $like;
			$params[] = $like;
			$params[] = absint( $search );
		}

		$params[] = max( 1, min( 10, $limit ) );
		$rows     = $wpdb->get_results( $wpdb->prepare( "SELECT * FROM {$table} WHERE " . implode( ' AND ', $where ) . ' ORDER BY id DESC LIMIT %d', $params ), ARRAY_A );

		return is_array( $rows ) ? $rows : array();
	}

	/**
	 * Record a cart event.
	 *
	 * @param int                  $cart_id Cart ID.
	 * @param string               $type Event type.
	 * @param array<string, mixed> $data Extra data.
	 */
	public static function insert_event( int $cart_id, string $type, array $data = array() ): void {
		global $wpdb;

		$allowed = array(
			'cart_created',
			'product_added',
			'product_removed',
			'cart_updated',
			'customer_identified',
			'checkout_started',
			'checkout_email_captured',
			'cart_abandoned',
			'recovery_email_sent',
			'recovery_link_clicked',
			'order_created',
			'order_paid',
			'cart_recovered',
			'payment_failed',
			'unsubscribed',
		);
		if ( ! in_array( $type, $allowed, true ) ) {
			return;
		}

		$wpdb->insert(
			self::table( 'events' ),
			array(
				'cart_id'    => $cart_id,
				'event_type' => $type,
				'event_data' => Support::json_encode( $data ),
				'created_at' => Support::now_gmt(),
			),
			array( '%d', '%s', '%s', '%s' )
		);
	}

	/**
	 * Recent events for one cart.
	 *
	 * @param int $cart_id Cart ID.
	 * @return array<int, array<string, mixed>>
	 */
	public static function get_events( int $cart_id, int $limit = 50 ): array {
		global $wpdb;

		$table = self::table( 'events' );
		$rows  = $wpdb->get_results(
			$wpdb->prepare( "SELECT * FROM {$table} WHERE cart_id = %d ORDER BY id DESC LIMIT %d", $cart_id, max( 1, $limit ) ), // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			ARRAY_A
		);
		return is_array( $rows ) ? $rows : array();
	}

	/**
	 * All campaigns.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	public static function get_campaigns(): array {
		global $wpdb;

		$table = self::table( 'campaigns' );
		$rows  = $wpdb->get_results( "SELECT * FROM {$table} ORDER BY channel ASC, delay_minutes ASC, id ASC", ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		return is_array( $rows ) ? $rows : array();
	}

	/**
	 * Active campaigns.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	public static function get_active_campaigns(): array {
		global $wpdb;

		$table = self::table( 'campaigns' );
		$rows  = $wpdb->get_results( "SELECT * FROM {$table} WHERE is_active = 1 AND channel = 'email' ORDER BY delay_minutes ASC, id ASC", ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		return is_array( $rows ) ? $rows : array();
	}

	/**
	 * One campaign.
	 *
	 * @param int $id Campaign ID.
	 * @return array<string, mixed>|null
	 */
	public static function get_campaign( int $id ): ?array {
		global $wpdb;

		$table = self::table( 'campaigns' );
		$row   = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$table} WHERE id = %d", $id ), ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		return is_array( $row ) ? $row : null;
	}

	/**
	 * Insert or update a campaign.
	 *
	 * @param array<string, mixed> $data Campaign fields.
	 * @param int                  $id Existing ID, or 0 to insert.
	 */
	public static function save_campaign( array $data, int $id = 0 ): int {
		global $wpdb;

		$now  = Support::now_gmt();
		$type = in_array( $data['campaign_type'] ?? '', array( 'recovery', 'reminder', 'final', 'unrecovered' ), true ) ? $data['campaign_type'] : 'recovery';
		$seconds = 0;
		if ( isset( $data['delay_days'] ) ) {
			$seconds = Settings::seconds_for_days( absint( $data['delay_days'] ) );
		} elseif ( isset( $data['delay_hours'] ) || isset( $data['delay_seconds'] ) ) {
			$seconds = Settings::combine_duration(
				absint( $data['delay_hours'] ?? 0 ),
				absint( $data['delay_minutes'] ?? 0 ),
				absint( $data['delay_seconds'] ?? 0 )
			);
		} elseif ( isset( $data['delay_total_seconds'] ) ) {
			$seconds = min( 180 * DAY_IN_SECONDS, max( 0, absint( $data['delay_total_seconds'] ) ) );
		} else {
			$seconds = min( 180 * DAY_IN_SECONDS, max( 0, absint( $data['delay_minutes'] ?? 60 ) * MINUTE_IN_SECONDS ) );
		}
		$row  = array(
			'campaign_name'  => sanitize_text_field( (string) ( $data['campaign_name'] ?? '' ) ),
			'campaign_type'  => $type,
			'channel'        => 'email',
			'delay_minutes'  => (int) min( 180 * 24 * 60, (int) ceil( $seconds / MINUTE_IN_SECONDS ) ),
			'delay_seconds'  => $seconds,
			'ai_enabled'     => 0,
			'coupon_enabled' => empty( $data['coupon_enabled'] ) ? 0 : 1,
			'is_active'      => empty( $data['is_active'] ) ? 0 : 1,
			'updated_at'     => $now,
		);

		if ( $id > 0 ) {
			$wpdb->update( self::table( 'campaigns' ), $row, array( 'id' => $id ) );
			return $id;
		}

		$row['created_at'] = $now;
		$wpdb->insert( self::table( 'campaigns' ), $row );
		return (int) $wpdb->insert_id;
	}

	/**
	 * Delete a campaign.
	 *
	 * @param int $id Campaign ID.
	 */
	public static function delete_campaign( int $id ): void {
		global $wpdb;
		$wpdb->delete( self::table( 'campaigns' ), array( 'id' => $id ), array( '%d' ) );
	}

	/**
	 * Claim a recovery log so two workers cannot send the same campaign.
	 *
	 * Returns 0 when a send is already pending, in progress, or completed.
	 * A failed row is reused until three attempts have been recorded.
	 *
	 * @param array<string, mixed> $seed Columns for a new row.
	 */
	public static function begin_send( int $cart_id, int $campaign_id, array $seed ): int {
		global $wpdb;

		$lock = 'sbcr_lock_' . $cart_id . '_' . $campaign_id;
		if ( ! add_option( $lock, time(), '', false ) ) {
			$locked_at = (int) get_option( $lock, 0 );
			if ( $locked_at > ( time() - 300 ) ) {
				return 0;
			}
			delete_option( $lock );
			if ( ! add_option( $lock, time(), '', false ) ) {
				return 0;
			}
		}

		$table    = self::table( 'recovery_logs' );
		$existing = $wpdb->get_row(
			$wpdb->prepare(
				"SELECT * FROM {$table} WHERE cart_id = %d AND campaign_id = %d ORDER BY id DESC LIMIT 1", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				$cart_id,
				$campaign_id
			),
			ARRAY_A
		);

		if ( is_array( $existing ) ) {
			$status = (string) $existing['status'];
			if ( in_array( $status, array( 'pending', 'processing', 'sent', 'clicked', 'converted' ), true ) ) {
				delete_option( $lock );
				return 0;
			}
			if ( 'failed' === $status && (int) $existing['attempt_count'] < 3 ) {
				$wpdb->update(
					$table,
					array(
						'status'        => 'processing',
						'attempt_count' => (int) $existing['attempt_count'] + 1,
						'error_message' => '',
					),
					array( 'id' => (int) $existing['id'] ),
					array( '%s', '%d', '%s' ),
					array( '%d' )
				);
				return (int) $existing['id'];
			}
			if ( 'failed' === $status ) {
				delete_option( $lock );
				return 0;
			}
		}

		$now = Support::now_gmt();
		$ok  = $wpdb->insert(
			$table,
			array(
				'cart_id'             => $cart_id,
				'campaign_id'         => $campaign_id,
				'channel'             => sanitize_key( (string) ( $seed['channel'] ?? '' ) ),
				'recipient'           => sanitize_text_field( (string) ( $seed['recipient'] ?? '' ) ),
				'status'              => 'processing',
				'attempt_count'       => 1,
				'scheduled_at'        => $now,
				'created_at'          => $now,
				'subject'             => '',
				'message'             => '',
				'provider_message_id' => '',
				'coupon_code'         => '',
				'recovery_token'      => '',
				'error_message'       => '',
			)
		);
		if ( false === $ok ) {
			delete_option( $lock );
			Logger::error( 'database', 'begin_send', (string) $wpdb->last_error, $cart_id );
			return 0;
		}
		return (int) $wpdb->insert_id;
	}

	/**
	 * Insert a manual recovery attempt. A short lock stops a double-click.
	 *
	 * @param int                  $cart_id Cart ID.
	 * @param array<string, mixed> $seed Channel and recipient.
	 */
	public static function begin_manual( int $cart_id, array $seed ): int {
		global $wpdb;

		$channel = sanitize_key( (string) ( $seed['channel'] ?? 'email' ) );
		$lock    = 'sbcr_manual_' . $cart_id . '_' . $channel;
		if ( ! add_option( $lock, time(), '', false ) ) {
			$locked_at = (int) get_option( $lock, 0 );
			if ( $locked_at > ( time() - 30 ) ) {
				return 0;
			}
			delete_option( $lock );
			if ( ! add_option( $lock, time(), '', false ) ) {
				return 0;
			}
		}

		$now = Support::now_gmt();
		$ok  = $wpdb->insert(
			self::table( 'recovery_logs' ),
			array(
				'cart_id'             => $cart_id,
				'campaign_id'         => 0,
				'channel'             => $channel,
				'recipient'           => sanitize_text_field( (string) ( $seed['recipient'] ?? '' ) ),
				'status'              => 'processing',
				'attempt_count'       => 1,
				'scheduled_at'        => $now,
				'created_at'          => $now,
				'subject'             => '',
				'message'             => '',
				'provider_message_id' => '',
				'coupon_code'         => '',
				'recovery_token'      => '',
				'error_message'       => '',
			)
		);
		if ( false === $ok ) {
			delete_option( $lock );
			return 0;
		}
		return (int) $wpdb->insert_id;
	}

	/**
	 * Release a manual-send lock.
	 *
	 * @param int    $cart_id Cart ID.
	 * @param string $channel Channel.
	 */
	public static function release_manual_lock( int $cart_id, string $channel ): void {
		$channel = sanitize_key( $channel );
		delete_option( 'sbcr_manual_' . $cart_id . '_' . $channel );
		delete_option( 'aiwc_manual_' . $cart_id . '_' . $channel );
	}

	/**
	 * Release the send lock for a cart and campaign.
	 */
	public static function release_send_lock( int $cart_id, int $campaign_id ): void {
		delete_option( 'sbcr_lock_' . $cart_id . '_' . $campaign_id );
		delete_option( 'aiwc_lock_' . $cart_id . '_' . $campaign_id );
	}

	/**
	 * Update a recovery log.
	 *
	 * @param int                  $id Log ID.
	 * @param array<string, mixed> $data Columns.
	 */
	public static function update_recovery_log( int $id, array $data ): void {
		global $wpdb;

		$allowed = array(
			'recipient'           => '%s',
			'subject'             => '%s',
			'message'             => '%s',
			'status'              => '%s',
			'provider_message_id' => '%s',
			'coupon_code'         => '%s',
			'recovery_token'      => '%s',
			'scheduled_at'        => '%s',
			'sent_at'             => '%s',
			'clicked_at'          => '%s',
			'error_message'       => '%s',
			'attempt_count'       => '%d',
		);
		$update  = array();
		$formats = array();
		foreach ( $allowed as $key => $format ) {
			if ( array_key_exists( $key, $data ) ) {
				$update[ $key ] = $data[ $key ];
				$formats[]      = $format;
			}
		}
		if ( empty( $update ) ) {
			return;
		}
		$wpdb->update( self::table( 'recovery_logs' ), $update, array( 'id' => $id ), $formats, array( '%d' ) );
	}

	/**
	 * One recovery log.
	 *
	 * @param int $id Log ID.
	 * @return array<string, mixed>|null
	 */
	public static function get_recovery_log( int $id ): ?array {
		global $wpdb;

		$table = self::table( 'recovery_logs' );
		$row   = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$table} WHERE id = %d", $id ), ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		return is_array( $row ) ? $row : null;
	}

	/**
	 * Find a recovery log by the stored token hash.
	 *
	 * @param string $hash SHA-256 hash.
	 * @return array<string, mixed>|null
	 */
	public static function get_recovery_log_by_hash( string $hash ): ?array {
		global $wpdb;

		if ( '' === $hash ) {
			return null;
		}
		$table = self::table( 'recovery_logs' );
		$row   = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$table} WHERE recovery_token = %s ORDER BY id DESC LIMIT 1", $hash ), ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		return is_array( $row ) ? $row : null;
	}

	/**
	 * Recovery attempts for a cart.
	 *
	 * @param int $cart_id Cart ID.
	 * @return array<int, array<string, mixed>>
	 */
	public static function recovery_logs_for_cart( int $cart_id ): array {
		global $wpdb;

		$table = self::table( 'recovery_logs' );
		$rows  = $wpdb->get_results( $wpdb->prepare( "SELECT * FROM {$table} WHERE cart_id = %d ORDER BY id DESC", $cart_id ), ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		return is_array( $rows ) ? $rows : array();
	}

	/**
	 * Carts that still have a recovery email to send.
	 *
	 * @param int $limit Maximum rows.
	 * @return int[]
	 */
	public static function carts_waiting_for_email( int $limit = 20 ): array {
		global $wpdb;

		$table = self::table( 'carts' );
		$ids   = $wpdb->get_col(
			$wpdb->prepare(
				"SELECT id FROM {$table} WHERE cart_status IN ('abandoned','recovery_started') ORDER BY id ASC LIMIT %d", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				max( 1, $limit )
			)
		);
		return array_map( 'intval', is_array( $ids ) ? $ids : array() );
	}

	/**
	 * Campaign IDs already emailed for each cart.
	 *
	 * @param int[] $cart_ids Cart IDs on the current list page.
	 * @return array<int, int[]>
	 */
	public static function sent_campaign_ids_for_carts( array $cart_ids ): array {
		global $wpdb;

		$cart_ids = array_values( array_filter( array_map( 'absint', $cart_ids ) ) );
		if ( empty( $cart_ids ) ) {
			return array();
		}

		$table        = self::table( 'recovery_logs' );
		$placeholders = implode( ',', array_fill( 0, count( $cart_ids ), '%d' ) );
		$sql          = "SELECT cart_id, campaign_id, sent_at FROM {$table} WHERE status IN ('sent','clicked','converted') AND campaign_id > 0 AND cart_id IN ({$placeholders})"; // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$rows         = $wpdb->get_results( $wpdb->prepare( $sql, $cart_ids ), ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
		$map          = array();
		if ( ! is_array( $rows ) ) {
			return $map;
		}
		foreach ( $rows as $row ) {
			$cart_id = (int) $row['cart_id'];
			$map[ $cart_id ][] = (int) $row['campaign_id'];
		}
		return $map;
	}

	/**
	 * Send time of each emailed campaign, newest send wins.
	 *
	 * @param int[] $cart_ids Cart IDs.
	 * @return array<int, array<int, int>> Cart ID, then campaign ID, then a UTC unix time.
	 */
	public static function sent_campaign_times_for_carts( array $cart_ids ): array {
		global $wpdb;

		$cart_ids = array_values( array_filter( array_map( 'absint', $cart_ids ) ) );
		if ( empty( $cart_ids ) ) {
			return array();
		}

		$table        = self::table( 'recovery_logs' );
		$placeholders = implode( ',', array_fill( 0, count( $cart_ids ), '%d' ) );
		$sql          = "SELECT cart_id, campaign_id, sent_at FROM {$table} WHERE status IN ('sent','clicked','converted') AND campaign_id > 0 AND cart_id IN ({$placeholders})"; // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$rows         = $wpdb->get_results( $wpdb->prepare( $sql, $cart_ids ), ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
		$map          = array();
		if ( ! is_array( $rows ) ) {
			return $map;
		}
		foreach ( $rows as $row ) {
			$cart_id     = (int) $row['cart_id'];
			$campaign_id = (int) $row['campaign_id'];
			$sent_at     = strtotime( (string) $row['sent_at'] . ' UTC' );
			if ( false === $sent_at ) {
				continue;
			}
			if ( ! isset( $map[ $cart_id ][ $campaign_id ] ) || $sent_at > $map[ $cart_id ][ $campaign_id ] ) {
				$map[ $cart_id ][ $campaign_id ] = $sent_at;
			}
		}
		return $map;
	}

	/**
	 * Find a recovery log by the provider message ID.
	 *
	 * @param string $provider_id Provider message ID.
	 * @return array<string, mixed>|null
	 */
	public static function get_recovery_log_by_provider_id( string $provider_id ): ?array {
		global $wpdb;

		if ( '' === $provider_id ) {
			return null;
		}
		$table = self::table( 'recovery_logs' );
		$row   = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$table} WHERE provider_message_id = %s ORDER BY id DESC LIMIT 1", $provider_id ), ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		return is_array( $row ) ? $row : null;
	}

	/**
	 * Store an operational log. Does not call Logger, so failures cannot recurse.
	 *
	 * @param array<string, mixed> $data Log columns.
	 */
	public static function insert_log( array $data ): void {
		global $wpdb;

		$wpdb->insert(
			self::table( 'logs' ),
			array(
				'level'      => sanitize_key( (string) ( $data['level'] ?? 'info' ) ),
				'component'  => sanitize_key( (string) ( $data['component'] ?? '' ) ),
				'error_type' => sanitize_key( (string) ( $data['error_type'] ?? '' ) ),
				'record_id'  => absint( $data['record_id'] ?? 0 ),
				'message'    => mb_substr( (string) ( $data['message'] ?? '' ), 0, 2000 ),
				'created_at' => (string) ( $data['created_at'] ?? Support::now_gmt() ),
			)
		);
	}

	/**
	 * Paginated operational logs.
	 *
	 * @param array<string, mixed> $args Filters.
	 * @return array{rows: array<int, array<string, mixed>>, total: int}
	 */
	public static function query_logs( array $args ): array {
		global $wpdb;

		$table    = self::table( 'logs' );
		$where    = array( '1=1' );
		$params   = array();
		$level     = sanitize_key( (string) ( $args['level'] ?? '' ) );
		$component = sanitize_key( (string) ( $args['component'] ?? '' ) );
		$search    = sanitize_text_field( (string) ( $args['search'] ?? '' ) );
		$per_page  = absint( $args['per_page'] ?? 25 );
		if ( ! in_array( $per_page, array( 5, 25, 100 ), true ) ) {
			$per_page = 25;
		}
		$page   = max( 1, absint( $args['paged'] ?? 1 ) );
		$offset = ( $page - 1 ) * $per_page;
		$orderby = sanitize_key( (string) ( $args['orderby'] ?? 'created_at' ) );
		$allowed = array( 'id', 'created_at', 'level', 'component', 'error_type', 'record_id', 'message' );
		if ( ! in_array( $orderby, $allowed, true ) ) {
			$orderby = 'created_at';
		}
		$order = 'asc' === strtolower( (string) ( $args['order'] ?? 'desc' ) ) ? 'ASC' : 'DESC';

		if ( in_array( $level, array( 'info', 'warning', 'error' ), true ) ) {
			$where[]  = 'level = %s';
			$params[] = $level;
		}
		if ( '' !== $component ) {
			$where[]  = 'component = %s';
			$params[] = $component;
		}
		if ( '' !== $search ) {
			$like     = '%' . $wpdb->esc_like( $search ) . '%';
			$where[]  = '(message LIKE %s OR component LIKE %s OR error_type LIKE %s OR level LIKE %s OR CAST(record_id AS CHAR) LIKE %s)';
			$params[] = $like;
			$params[] = $like;
			$params[] = $like;
			$params[] = $like;
			$params[] = $like;
		}

		$where_sql = implode( ' AND ', $where );
		$count_sql = "SELECT COUNT(*) FROM {$table} WHERE {$where_sql}";
		$list_sql  = "SELECT * FROM {$table} WHERE {$where_sql} ORDER BY {$orderby} {$order}, id DESC LIMIT %d OFFSET %d";
		if ( empty( $params ) ) {
			$total = (int) $wpdb->get_var( $count_sql ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
			$rows  = $wpdb->get_results( $wpdb->prepare( $list_sql, $per_page, $offset ), ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
		} else {
			$total = (int) $wpdb->get_var( $wpdb->prepare( $count_sql, $params ) ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
			$rows  = $wpdb->get_results( $wpdb->prepare( $list_sql, array_merge( $params, array( $per_page, $offset ) ) ), ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
		}

		return array(
			'rows'  => is_array( $rows ) ? $rows : array(),
			'total' => $total,
		);
	}

	/**
	 * Delete operational logs.
	 */
	public static function clear_logs(): void {
		global $wpdb;
		$table = self::table( 'logs' );
		$wpdb->query( "DELETE FROM {$table}" ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
	}

	/**
	 * Remember an unsubscribe.
	 *
	 * @param string $channel Channel. Email is the only recovery channel.
	 * @param string $recipient Normalised recipient.
	 */
	public static function suppress( string $channel, string $recipient ): void {
		global $wpdb;

		unset( $channel );
		$channel   = 'email';
		$recipient = strtolower( trim( $recipient ) );
		if ( '' === $recipient ) {
			return;
		}

		$wpdb->query(
			$wpdb->prepare(
				'INSERT IGNORE INTO ' . self::table( 'suppressions' ) . ' (channel, recipient, created_at) VALUES (%s, %s, %s)', // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
				$channel,
				$recipient,
				Support::now_gmt()
			)
		);
	}

	/**
	 * Whether a recipient has unsubscribed from a channel.
	 *
	 * @param string $channel Channel.
	 * @param string $recipient Recipient.
	 */
	public static function is_suppressed( string $channel, string $recipient ): bool {
		global $wpdb;

		unset( $channel );
		$table = self::table( 'suppressions' );
		$found = $wpdb->get_var(
			$wpdb->prepare(
				"SELECT id FROM {$table} WHERE channel = %s AND recipient = %s LIMIT 1", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				'email',
				strtolower( trim( $recipient ) )
			)
		);
		return ! empty( $found );
	}

	/**
	 * Remove consent and return matching cart IDs.
	 *
	 * @param string $email Email address.
	 * @return int[]
	 */
	public static function revoke_email_consent( string $email ): array {
		global $wpdb;

		$email = sanitize_email( $email );
		if ( '' === $email ) {
			return array();
		}
		$table = self::table( 'carts' );
		$ids   = $wpdb->get_col( $wpdb->prepare( "SELECT id FROM {$table} WHERE customer_email = %s", $email ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$wpdb->update(
			$table,
			array( 'consent_email' => 0 ),
			array( 'customer_email' => $email ),
			array( '%d' ),
			array( '%s' )
		);
		return array_map( 'intval', is_array( $ids ) ? $ids : array() );
	}

	/**
	 * Delete one cart and its child rows.
	 *
	 * @param int $cart_id Cart ID.
	 */
	public static function delete_cart( int $cart_id ): void {
		global $wpdb;

		$wpdb->delete( self::table( 'events' ), array( 'cart_id' => $cart_id ), array( '%d' ) );
		$wpdb->delete( self::table( 'recovery_logs' ), array( 'cart_id' => $cart_id ), array( '%d' ) );
		$wpdb->delete( self::table( 'ai_logs' ), array( 'cart_id' => $cart_id ), array( '%d' ) );
		$wpdb->delete( self::table( 'carts' ), array( 'id' => $cart_id ), array( '%d' ) );
	}

	/**
	 * Delete carts and logs older than the retention window.
	 *
	 * Active carts are kept. Terminal carts are removed after the configured age.
	 *
	 * @param int $days Retention in days.
	 */
	public static function cleanup( int $days ): void {
		global $wpdb;

		$days   = max( 7, $days );
		$cutoff = gmdate( 'Y-m-d H:i:s', time() - ( $days * DAY_IN_SECONDS ) );
		$table  = self::table( 'carts' );
		$ids    = $wpdb->get_col(
			$wpdb->prepare(
				"SELECT id FROM {$table} WHERE updated_at < %s AND cart_status IN ('abandoned','recovery_started','recovered','unrecovered','cancelled','excluded') LIMIT 200", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				$cutoff
			)
		);
		foreach ( (array) $ids as $id ) {
			self::delete_cart( (int) $id );
		}

		foreach ( array( 'logs', 'webhook_logs', 'ai_logs' ) as $suffix ) {
			$log_table = self::table( $suffix );
			$column    = 'ai_logs' === $suffix || 'logs' === $suffix ? 'created_at' : 'received_at';
			$wpdb->query( $wpdb->prepare( "DELETE FROM {$log_table} WHERE {$column} < %s LIMIT 500", $cutoff ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		}
	}

	/**
	 * Count rows for a simple aggregate.
	 *
	 * @param string $sql Prepared SQL.
	 * @param array  $args Prepare args. Unused when the SQL is already final.
	 */
	public static function count_where( string $table_suffix, string $where_sql, array $args ): int {
		global $wpdb;

		$table = self::table( $table_suffix );
		if ( '' === $table ) {
			return 0;
		}
		$sql = "SELECT COUNT(*) FROM {$table} WHERE {$where_sql}";
		if ( empty( $args ) ) {
			return (int) $wpdb->get_var( $sql ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
		}
		return (int) $wpdb->get_var( $wpdb->prepare( $sql, $args ) ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
	}

	/**
	 * Whitelist cart columns for insert and update.
	 *
	 * @param array<string, mixed> $data Input.
	 * @param bool                 $insert Whether created_at is required.
	 * @return array<string, mixed>
	 */
	private static function cart_data( array $data, bool $insert = true ): array {
		$columns = array(
			'cart_token',
			'session_id',
			'customer_id',
			'customer_email',
			'customer_phone',
			'customer_name',
			'cart_contents',
			'cart_total',
			'currency',
			'cart_status',
			'updated_at',
			'last_activity_at',
			'abandoned_at',
			'recovered_at',
			'recovery_order_id',
			'consent_email',
			'created_from',
		);
		if ( $insert ) {
			$columns[] = 'created_at';
		}

		$row = array();
		foreach ( $columns as $column ) {
			if ( array_key_exists( $column, $data ) ) {
				$row[ $column ] = $data[ $column ];
			}
		}
		return $row;
	}

	/**
	 * Positional formats for the columns actually being written.
	 *
	 * @param array<string, mixed> $data Row data.
	 * @return string[]
	 */
	private static function formats_for( array $data ): array {
		$map     = array(
			'customer_id'       => '%d',
			'recovery_order_id' => '%d',
			'consent_email'     => '%d',
		);
		$formats = array();
		foreach ( array_keys( $data ) as $key ) {
			$formats[] = $map[ $key ] ?? '%s';
		}
		return $formats;
	}
}
