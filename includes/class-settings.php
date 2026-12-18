<?php
/**
 * Plugin settings.
 *
 * All configuration lives in one option, aiwc_settings. Secrets are stored in
 * the WordPress options table and are never printed in full after saving.
 * Nothing in this class reads a database name or a fixed table prefix.
 *
 * @package AiWooCartRecovery
 */

namespace AiWooCartRecovery;

defined( 'ABSPATH' ) || exit;

/**
 * Settings API wrapper.
 */
class Settings {

	const OPTION = 'aiwc_settings';

	/**
	 * Default settings used on every site.
	 *
	 * @return array<string, mixed>
	 */
	public static function defaults(): array {
		$defaults = array(
			'enabled'                       => 'yes',
			'abandonment_delay'             => '15',
			'custom_abandonment_delay'      => '90',
			'abandonment_hours'             => '0',
			'abandonment_minutes'           => '15',
			'abandonment_seconds'           => '0',
			'timing_mode'                   => 'testing',
			'track_carts'                   => 'yes',
			'track_guests'                  => 'yes',
			'track_logged_in'               => 'yes',
			'data_retention_days'           => '180',
			'delete_data_on_uninstall'      => 'no',
			'business_notes'                => '',
			'email_enabled'                 => 'yes',
			'email_from_name'               => '',
			'email_from_address'            => '',
			'email_intro_recovery'          => '',
			'email_intro_reminder'          => '',
			'email_intro_final'             => '',
			'email_intro_unrecovered'       => '',
			'unrecovered_email_enabled'     => 'no',
			'coupon_enabled'                => 'no',
			'coupon_type'                   => 'percent',
			'coupon_amount'                 => '10',
			'coupon_min_amount'             => '0',
			'coupon_max_discount'           => '0',
			'coupon_expiry_days'            => '7',
			'coupon_individual_use'         => 'yes',
			'coupon_usage_limit'            => '1',
			'coupon_product_ids'            => '',
			'recovery_links_enabled'        => 'yes',
			'recovery_link_days'            => '14',
			'attribution_window_days'       => '7',
		);

		/**
		 * Filter the default settings before they are merged with stored values.
		 *
		 * @param array<string, mixed> $defaults Default settings.
		 */
		return apply_filters( 'sbcr_default_settings', $defaults );
	}

	/**
	 * Install defaults without overwriting an existing configuration.
	 */
	public static function install_defaults(): void {
		$current = get_option( self::OPTION, null );
		if ( ! is_array( $current ) ) {
			add_option( self::OPTION, self::defaults(), '', false );
		}
	}

	/**
	 * All settings merged over defaults.
	 *
	 * @return array<string, mixed>
	 */
	public static function all(): array {
		$stored = get_option( self::OPTION, array() );
		if ( ! is_array( $stored ) ) {
			$stored = array();
		}
		return array_merge( self::defaults(), $stored );
	}

	/**
	 * Read one setting.
	 *
	 * @param string $key Setting key.
	 * @param mixed  $default Fallback when missing.
	 * @return mixed
	 */
	public static function get( string $key, $default = null ) {
		$all = self::all();
		if ( array_key_exists( $key, $all ) ) {
			return $all[ $key ];
		}
		return $default;
	}

	/**
	 * Whether a yes/no setting is enabled.
	 *
	 * @param string $key Setting key.
	 */
	public static function is_yes( string $key ): bool {
		return 'yes' === (string) self::get( $key, 'no' );
	}

	/**
	 * Abandonment delay in seconds. This is the timer the cart list and the scheduler use.
	 */
	public static function abandonment_seconds(): int {
		$stored = get_option( self::OPTION, array() );
		if ( is_array( $stored ) && ( isset( $stored['abandonment_hours'] ) || isset( $stored['abandonment_minutes'] ) || isset( $stored['abandonment_seconds'] ) ) ) {
			return max(
				1,
				self::combine_duration(
					absint( $stored['abandonment_hours'] ?? 0 ),
					absint( $stored['abandonment_minutes'] ?? 0 ),
					absint( $stored['abandonment_seconds'] ?? 0 )
				)
			);
		}
		return max( 1, self::abandonment_minutes() * MINUTE_IN_SECONDS );
	}

	/**
	 * Hours, minutes, and seconds clamped to one duration.
	 *
	 * @param int $hours Hours, 0 to 168.
	 * @param int $minutes Minutes, 0 to 59.
	 * @param int $seconds Seconds, 0 to 59.
	 */
	public static function combine_duration( int $hours, int $minutes, int $seconds ): int {
		$hours   = min( 180 * 24, max( 0, $hours ) );
		$minutes = min( 59, max( 0, $minutes ) );
		$seconds = min( 59, max( 0, $seconds ) );
		return ( $hours * HOUR_IN_SECONDS ) + ( $minutes * MINUTE_IN_SECONDS ) + $seconds;
	}

	/**
	 * Whether timers use the production day list.
	 */
	public static function is_production(): bool {
		return 'production' === (string) self::get( 'timing_mode', 'testing' );
	}

	/**
	 * Day choices shared by every timer in production mode.
	 *
	 * @return array<string, string>
	 */
	public static function day_choices(): array {
		$choices = array();
		for ( $day = 1; $day <= 30; $day++ ) {
			$choices[ (string) $day ] = sprintf(
				/* translators: %d: number of days */
				_n( '%d day', '%d days', $day, 'salebridge-abandoned-cart-recovery-for-woocommerce' ),
				$day
			);
		}
		foreach ( array( 35, 40, 45, 50, 55, 60 ) as $day ) {
			$choices[ (string) $day ] = sprintf(
				/* translators: %d: number of days */
				__( '%d days', 'salebridge-abandoned-cart-recovery-for-woocommerce' ),
				$day
			);
		}
		$choices['90']  = __( '3 months', 'salebridge-abandoned-cart-recovery-for-woocommerce' );
		$choices['180'] = __( '6 months', 'salebridge-abandoned-cart-recovery-for-woocommerce' );
		return $choices;
	}

	/**
	 * Keep a posted day inside the production list.
	 *
	 * @param int $days Requested days.
	 */
	public static function normalize_day_choice( int $days ): int {
		$allowed = array_map( 'intval', array_keys( self::day_choices() ) );
		if ( in_array( $days, $allowed, true ) ) {
			return $days;
		}
		$nearest = $allowed[0];
		$gap     = PHP_INT_MAX;
		foreach ( $allowed as $choice ) {
			$diff = abs( $choice - $days );
			if ( $diff < $gap ) {
				$nearest = $choice;
				$gap     = $diff;
			}
		}
		return $nearest;
	}

	/**
	 * Seconds for one production day choice.
	 *
	 * @param int $days Days from the dropdown.
	 */
	public static function seconds_for_days( int $days ): int {
		return self::normalize_day_choice( $days ) * DAY_IN_SECONDS;
	}

	/**
	 * Closest production day choice for a stored duration.
	 *
	 * @param int $seconds Stored seconds.
	 */
	public static function day_choice_for_seconds( int $seconds ): int {
		$days = (int) round( max( 0, $seconds ) / DAY_IN_SECONDS );
		return self::normalize_day_choice( $days );
	}

	/**
	 * Split a duration into hours, minutes, and seconds.
	 *
	 * @param int $total Seconds.
	 * @return array{hours: int, minutes: int, seconds: int}
	 */
	public static function split_duration( int $total ): array {
		$total = max( 0, $total );
		return array(
			'hours'   => intdiv( $total, HOUR_IN_SECONDS ),
			'minutes' => intdiv( $total % HOUR_IN_SECONDS, MINUTE_IN_SECONDS ),
			'seconds' => $total % MINUTE_IN_SECONDS,
		);
	}

	/**
	 * Abandonment delay in minutes. Older settings still use this.
	 */
	public static function abandonment_minutes(): int {
		$choice = (string) self::get( 'abandonment_delay', '60' );
		$map    = array(
			'15'   => 15,
			'30'   => 30,
			'60'   => 60,
			'120'  => 120,
			'360'  => 360,
			'720'  => 720,
			'1440' => 1440,
		);
		if ( isset( $map[ $choice ] ) ) {
			return $map[ $choice ];
		}
		$custom = absint( self::get( 'custom_abandonment_delay', 60 ) );
		return min( 10080, max( 5, $custom ) );
	}

	/**
	 * Replace settings with a sanitised payload.
	 *
	 * Empty secret fields keep the previously stored secret.
	 *
	 * @param array<string, mixed> $input Raw input.
	 * @return array<string, mixed>
	 */
	public static function update( array $input ): array {
		$current   = self::all();
		$sanitized = self::sanitize( array_merge( $current, $input ), $current, $input );
		update_option( self::OPTION, $sanitized, false );
		return $sanitized;
	}

	/**
	 * Sanitise a settings payload.
	 *
	 * @param array<string, mixed> $input Raw input merged with the current settings.
	 * @param array<string, mixed> $current Current settings.
	 * @param array<string, mixed> $submitted Fields posted by this screen.
	 * @return array<string, mixed>
	 */
	public static function sanitize( array $input, array $current, array $submitted = array() ): array {
		$clean = self::defaults();

		$yes_no = array(
			'enabled',
			'track_carts',
			'track_guests',
			'track_logged_in',
			'delete_data_on_uninstall',
			'email_enabled',
			'coupon_enabled',
			'coupon_individual_use',
			'recovery_links_enabled',
			'unrecovered_email_enabled',
		);

		foreach ( $yes_no as $key ) {
			$clean[ $key ] = ( isset( $input[ $key ] ) && 'yes' === $input[ $key ] ) ? 'yes' : 'no';
		}

		$delay = isset( $input['abandonment_delay'] ) ? sanitize_text_field( (string) $input['abandonment_delay'] ) : '15';
		if ( ! in_array( $delay, array( '15', '30', '60', '120', '360', '720', '1440', 'custom' ), true ) ) {
			$delay = '15';
		}
		$clean['abandonment_delay']        = $delay;
		$clean['custom_abandonment_delay'] = (string) min( 10080, max( 5, absint( $input['custom_abandonment_delay'] ?? 90 ) ) );
		$clean['timing_mode'] = 'production' === (string) ( $current['timing_mode'] ?? 'testing' ) ? 'production' : 'testing';
		if ( isset( $submitted['timing_mode'] ) ) {
			$clean['timing_mode'] = 'production' === sanitize_key( (string) $submitted['timing_mode'] ) ? 'production' : 'testing';
		}
		if ( isset( $submitted['abandonment_days'] ) ) {
			$parts = self::split_duration( self::seconds_for_days( absint( $submitted['abandonment_days'] ) ) );
		} elseif ( isset( $submitted['abandonment_hours'] ) || isset( $submitted['abandonment_minutes'] ) || isset( $submitted['abandonment_seconds'] ) ) {
			$parts = self::split_duration(
				self::combine_duration(
					absint( $submitted['abandonment_hours'] ?? 0 ),
					absint( $submitted['abandonment_minutes'] ?? 0 ),
					absint( $submitted['abandonment_seconds'] ?? 0 )
				)
			);
		} else {
			$stored = get_option( self::OPTION, array() );
			if ( is_array( $stored ) && ( isset( $stored['abandonment_hours'] ) || isset( $stored['abandonment_minutes'] ) || isset( $stored['abandonment_seconds'] ) ) ) {
				$total = self::combine_duration(
					absint( $stored['abandonment_hours'] ?? 0 ),
					absint( $stored['abandonment_minutes'] ?? 0 ),
					absint( $stored['abandonment_seconds'] ?? 0 )
				);
			} else {
				$total = self::legacy_abandonment_seconds( $current );
			}
			$parts = self::split_duration( $total );
		}
		if ( 0 === ( $parts['hours'] + $parts['minutes'] + $parts['seconds'] ) ) {
			$parts['seconds'] = 1;
		}
		$clean['abandonment_hours']        = (string) $parts['hours'];
		$clean['abandonment_minutes']      = (string) $parts['minutes'];
		$clean['abandonment_seconds']      = (string) $parts['seconds'];
		$clean['data_retention_days']      = (string) min( 3650, max( 7, absint( $input['data_retention_days'] ?? 180 ) ) );
		$clean['business_notes']           = sanitize_textarea_field( (string) ( $input['business_notes'] ?? '' ) );

		$clean['email_from_name']      = sanitize_text_field( (string) ( $input['email_from_name'] ?? '' ) );
		$from_email                    = sanitize_email( (string) ( $input['email_from_address'] ?? '' ) );
		$clean['email_from_address']   = is_email( $from_email ) ? $from_email : '';
		$clean['email_intro_recovery'] = sanitize_textarea_field( (string) ( $input['email_intro_recovery'] ?? '' ) );
		$clean['email_intro_reminder'] = sanitize_textarea_field( (string) ( $input['email_intro_reminder'] ?? '' ) );
		$clean['email_intro_final']       = sanitize_textarea_field( (string) ( $input['email_intro_final'] ?? '' ) );
		$clean['email_intro_unrecovered'] = sanitize_textarea_field( (string) ( $input['email_intro_unrecovered'] ?? '' ) );

		$type = isset( $input['coupon_type'] ) && 'fixed' === $input['coupon_type'] ? 'fixed' : 'percent';
		$clean['coupon_type']         = $type;
		$clean['coupon_amount']       = (string) min( 100000, max( 0, (float) ( $input['coupon_amount'] ?? 0 ) ) );
		$clean['coupon_min_amount']   = (string) min( 1000000, max( 0, (float) ( $input['coupon_min_amount'] ?? 0 ) ) );
		$clean['coupon_max_discount'] = (string) min( 1000000, max( 0, (float) ( $input['coupon_max_discount'] ?? 0 ) ) );
		$clean['coupon_expiry_days']  = (string) min( 365, max( 1, absint( $input['coupon_expiry_days'] ?? 7 ) ) );
		if ( isset( $submitted['coupon_expiry_days'] ) && 'production' === $clean['timing_mode'] ) {
			$clean['coupon_expiry_days'] = (string) self::normalize_day_choice( absint( $submitted['coupon_expiry_days'] ) );
		}
		$clean['coupon_usage_limit']  = (string) min( 100, max( 1, absint( $input['coupon_usage_limit'] ?? 1 ) ) );
		$clean['coupon_product_ids']  = self::sanitize_id_list( (string) ( $input['coupon_product_ids'] ?? '' ) );

		$clean['recovery_link_days']      = (string) min( 180, max( 1, absint( $input['recovery_link_days'] ?? 14 ) ) );
		$clean['attribution_window_days'] = (string) min( 180, max( 1, absint( $input['attribution_window_days'] ?? 7 ) ) );
		if ( 'production' === $clean['timing_mode'] ) {
			if ( isset( $submitted['recovery_link_days'] ) ) {
				$clean['recovery_link_days'] = (string) self::normalize_day_choice( absint( $submitted['recovery_link_days'] ) );
			}
			if ( isset( $submitted['attribution_window_days'] ) ) {
				$clean['attribution_window_days'] = (string) self::normalize_day_choice( absint( $submitted['attribution_window_days'] ) );
			}
			if ( isset( $submitted['data_retention_days'] ) ) {
				$clean['data_retention_days'] = (string) self::normalize_day_choice( absint( $submitted['data_retention_days'] ) );
			}
		}

		return $clean;
	}

	/**
	 * Seconds from the older minute dropdown, before the hours, minutes, and seconds fields existed.
	 *
	 * @param array<string, mixed> $settings Settings.
	 */
	private static function legacy_abandonment_seconds( array $settings ): int {
		$choice = (string) ( $settings['abandonment_delay'] ?? '15' );
		$map    = array(
			'15'   => 15,
			'30'   => 30,
			'60'   => 60,
			'120'  => 120,
			'360'  => 360,
			'720'  => 720,
			'1440' => 1440,
		);
		if ( isset( $map[ $choice ] ) ) {
			return $map[ $choice ] * MINUTE_IN_SECONDS;
		}
		$custom = absint( $settings['custom_abandonment_delay'] ?? 90 );
		return min( 10080, max( 5, $custom ) ) * MINUTE_IN_SECONDS;
	}

	/**
	 * Sanitise a comma-separated list of product IDs.
	 *
	 * @param string $list Raw list.
	 */
	private static function sanitize_id_list( string $list ): string {
		$ids = array();
		foreach ( explode( ',', $list ) as $part ) {
			$id = absint( trim( $part ) );
			if ( $id > 0 ) {
				$ids[] = (string) $id;
			}
		}
		return implode( ',', array_unique( $ids ) );
	}
}
