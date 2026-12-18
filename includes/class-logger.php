<?php
/**
 * Operational logger.
 *
 * Messages are redacted before they are stored. Secrets, email addresses and
 * phone numbers are not written in full.
 *
 * @package AiWooCartRecovery
 */

namespace AiWooCartRecovery;

defined( 'ABSPATH' ) || exit;

/**
 * Writes rows to the plugin log table.
 */
class Logger {

	/**
	 * Guard against logging a database failure with another database write.
	 *
	 * @var bool
	 */
	private static $writing = false;

	/**
	 * Log an informational event.
	 *
	 * @param string $component Component name.
	 * @param string $type Event type.
	 * @param string $message Description.
	 * @param int    $record_id Related record ID.
	 */
	public static function info( string $component, string $type, string $message, int $record_id = 0 ): void {
		self::write( 'info', $component, $type, $message, $record_id );
	}

	/**
	 * Log a warning.
	 *
	 * @param string $component Component name.
	 * @param string $type Event type.
	 * @param string $message Description.
	 * @param int    $record_id Related record ID.
	 */
	public static function warning( string $component, string $type, string $message, int $record_id = 0 ): void {
		self::write( 'warning', $component, $type, $message, $record_id );
	}

	/**
	 * Log an error.
	 *
	 * @param string $component Component name.
	 * @param string $type Event type.
	 * @param string $message Description.
	 * @param int    $record_id Related record ID.
	 */
	public static function error( string $component, string $type, string $message, int $record_id = 0 ): void {
		self::write( 'error', $component, $type, $message, $record_id );
	}

	/**
	 * Persist one log row.
	 *
	 * @param string $level Level.
	 * @param string $component Component.
	 * @param string $type Type.
	 * @param string $message Message.
	 * @param int    $record_id Record ID.
	 */
	private static function write( string $level, string $component, string $type, string $message, int $record_id ): void {
		if ( self::$writing ) {
			return;
		}

		self::$writing = true;
		Database::insert_log(
			array(
				'level'      => $level,
				'component'  => sanitize_key( $component ),
				'error_type' => sanitize_key( $type ),
				'record_id'  => absint( $record_id ),
				'message'    => Support::redact( wp_strip_all_tags( $message ) ),
				'created_at' => Support::now_gmt(),
			)
		);
		self::$writing = false;
	}
}
