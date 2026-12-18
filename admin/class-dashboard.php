<?php
/**
 * Dashboard screen.
 *
 * @package AiWooCartRecovery
 */

namespace AiWooCartRecovery\Admin;

use AiWooCartRecovery\Analytics;
use AiWooCartRecovery\Support;

defined( 'ABSPATH' ) || exit;

/**
 * Sales dashboard for recovered revenue, cart outcomes, and email performance.
 */
class Dashboard {

	/**
	 * Render the dashboard.
	 */
	public function render(): void {
		if ( ! Support::can_manage() ) {
			return;
		}
		$range    = Support::date_range_from_request();
		$summary  = Analytics::summary( $range );
		$currency = (string) $summary['currency'];
		$emails   = is_array( $summary['emails'] ?? null ) ? $summary['emails'] : array();
		$coupons  = Analytics::coupons_issued( $range );

		echo '<div class="wrap aiwc-wrap aiwc-dashboard">';
		echo '<header class="aiwc-sales-top">';
		echo '<div>';
		echo '<p class="aiwc-eyebrow">' . esc_html__( 'Cart recovery', 'salebridge-abandoned-cart-recovery-for-woocommerce' ) . '</p>';
		echo '<h1 class="aiwc-sales-title">' . esc_html__( 'Sales dashboard', 'salebridge-abandoned-cart-recovery-for-woocommerce' ) . '</h1>';
		echo '</div>';
		Admin::range_form();
		echo '</header>';
		echo '<div class="aiwc-dashboard-body">';
		echo '<div class="aiwc-dashboard-panels">';
		$this->panels( $range, $summary, $currency, $emails, $coupons );
		echo '</div>';
		echo '<div class="aiwc-list-loader" aria-hidden="true"><span class="aiwc-spinner"></span></div>';
		echo '</div></div>';
	}

	/**
	 * Figures, charts, and campaign table for one date range.
	 *
	 * @param array{key: string, start: string, end: string} $range Date range.
	 * @param array<string, mixed>                           $summary Summary.
	 * @param string                                         $currency Currency code.
	 * @param array<string, mixed>                           $emails Email counts.
	 * @param int                                            $coupons Coupons issued.
	 */
	private function panels( array $range, array $summary, string $currency, array $emails, int $coupons ): void {
		$sent      = (int) ( $emails['sent'] ?? 0 );
		$clicked   = (int) ( $emails['clicked'] ?? 0 );
		$converted = (int) ( $emails['converted'] ?? 0 );
		$failed    = (int) ( $emails['failed'] ?? 0 );

		echo '<section class="aiwc-hero">';
		echo '<div class="aiwc-hero-copy">';
		echo '<span>' . esc_html__( 'Recovered revenue', 'salebridge-abandoned-cart-recovery-for-woocommerce' ) . '</span>';
		echo '<strong>' . esc_html( $this->money( $summary['revenue'], $currency ) ) . '</strong>';
		echo '<p>' . esc_html(
			sprintf(
				/* translators: %d: number of recovered carts */
				_n( '%d order from a recovered cart. On-hold orders are included.', '%d orders from recovered carts. On-hold orders are included.', (int) $summary['recovered'], 'salebridge-abandoned-cart-recovery-for-woocommerce' ),
				(int) $summary['recovered']
			)
		) . '</p>';
		echo '</div>';
		echo '<div class="aiwc-hero-metrics">';
		$this->hero_metric( __( 'Recovery rate', 'salebridge-abandoned-cart-recovery-for-woocommerce' ), $this->percent( $summary['rate'] ) );
		$this->hero_metric( __( 'Recovered orders', 'salebridge-abandoned-cart-recovery-for-woocommerce' ), (string) (int) $summary['recovered'] );
		$this->hero_metric( __( 'Email click rate', 'salebridge-abandoned-cart-recovery-for-woocommerce' ), $this->percent( $sent > 0 ? ( $clicked / $sent ) * 100 : 0 ) );
		$this->hero_metric( __( 'Coupons created', 'salebridge-abandoned-cart-recovery-for-woocommerce' ), (string) $coupons );
		echo '</div></section>';

		echo '<section class="aiwc-stat-row">';
		$this->stat( __( 'Tracked carts', 'salebridge-abandoned-cart-recovery-for-woocommerce' ), (string) (int) $summary['tracked'], __( 'Created in this range', 'salebridge-abandoned-cart-recovery-for-woocommerce' ), 'blue', admin_url( 'admin.php?page=aiwc-carts' ) );
		$this->stat( __( 'Abandoned', 'salebridge-abandoned-cart-recovery-for-woocommerce' ), (string) (int) $summary['abandoned'], __( 'Passed the abandon time', 'salebridge-abandoned-cart-recovery-for-woocommerce' ), 'amber', admin_url( 'admin.php?page=aiwc-carts&status=abandoned' ) );
		$this->stat( __( 'Open pipeline', 'salebridge-abandoned-cart-recovery-for-woocommerce' ), $this->money( $summary['potential'], $currency ), __( 'Still abandoned, no order yet', 'salebridge-abandoned-cart-recovery-for-woocommerce' ), 'teal', admin_url( 'admin.php?page=aiwc-carts&status=abandoned' ) );
		$this->stat( __( 'Emails sent', 'salebridge-abandoned-cart-recovery-for-woocommerce' ), (string) $sent, __( 'Delivered recovery emails', 'salebridge-abandoned-cart-recovery-for-woocommerce' ), 'ink', '' );
		echo '</section>';

		$trend = Analytics::trend( $range );
		echo '<section class="aiwc-sales-grid">';
		echo '<div class="aiwc-sales-card">';
		echo '<div class="aiwc-card-head"><h2>' . esc_html__( 'Recovery trend', 'salebridge-abandoned-cart-recovery-for-woocommerce' ) . '</h2>';
		echo '<div class="aiwc-legend"><span><i class="aiwc-dot aiwc-dot-abandoned"></i>' . esc_html__( 'Abandoned', 'salebridge-abandoned-cart-recovery-for-woocommerce' ) . '</span><span><i class="aiwc-dot aiwc-dot-recovered"></i>' . esc_html__( 'Recovered', 'salebridge-abandoned-cart-recovery-for-woocommerce' ) . '</span></div></div>';
		$this->trend_chart( $trend );
		echo '</div>';
		echo '<div class="aiwc-sales-card">';
		echo '<div class="aiwc-card-head"><h2>' . esc_html__( 'Cart outcomes', 'salebridge-abandoned-cart-recovery-for-woocommerce' ) . '</h2></div>';
		$this->outcomes(
			array(
				array( 'label' => __( 'Recovered', 'salebridge-abandoned-cart-recovery-for-woocommerce' ), 'value' => (int) $summary['recovered'], 'color' => '#059669' ),
				array( 'label' => __( 'Unrecovered', 'salebridge-abandoned-cart-recovery-for-woocommerce' ), 'value' => (int) $summary['unrecovered'], 'color' => '#64748b' ),
				array( 'label' => __( 'Cancelled', 'salebridge-abandoned-cart-recovery-for-woocommerce' ), 'value' => (int) $summary['cancelled'], 'color' => '#e11d48' ),
			)
		);
		echo '</div></section>';

		echo '<section class="aiwc-sales-grid">';
		echo '<div class="aiwc-sales-card">';
		echo '<div class="aiwc-card-head"><h2>' . esc_html__( 'Email performance', 'salebridge-abandoned-cart-recovery-for-woocommerce' ) . '</h2>';
		echo '<p>' . esc_html(
			sprintf(
				/* translators: 1: click rate, 2: conversion rate */
				__( '%1$s clicked · %2$s ordered', 'salebridge-abandoned-cart-recovery-for-woocommerce' ),
				$this->percent( $sent > 0 ? ( $clicked / $sent ) * 100 : 0 ),
				$this->percent( $sent > 0 ? ( $converted / $sent ) * 100 : 0 )
			)
		) . '</p></div>';
		$this->meters(
			array(
				array( 'label' => __( 'Sent', 'salebridge-abandoned-cart-recovery-for-woocommerce' ), 'value' => $sent, 'color' => '#0f766e' ),
				array( 'label' => __( 'Clicked', 'salebridge-abandoned-cart-recovery-for-woocommerce' ), 'value' => $clicked, 'color' => '#2563eb' ),
				array( 'label' => __( 'Converted', 'salebridge-abandoned-cart-recovery-for-woocommerce' ), 'value' => $converted, 'color' => '#059669' ),
				array( 'label' => __( 'Failed', 'salebridge-abandoned-cart-recovery-for-woocommerce' ), 'value' => $failed, 'color' => '#e11d48' ),
			)
		);
		echo '</div>';
		$this->campaigns( Analytics::campaigns( $range ) );
		echo '</section>';
	}

	/**
	 * Dashboard markup for an Ajax refresh of the open date range.
	 */
	public function ajax_html(): string {
		$range    = Support::date_range_from_request();
		$summary  = Analytics::summary( $range );
		$currency = (string) $summary['currency'];
		$emails   = is_array( $summary['emails'] ?? null ) ? $summary['emails'] : array();
		$coupons  = Analytics::coupons_issued( $range );
		ob_start();
		$this->panels( $range, $summary, $currency, $emails, $coupons );
		return (string) ob_get_clean();
	}

	/**
	 * One figure inside the revenue panel.
	 *
	 * @param string $label Label.
	 * @param string $value Value.
	 */
	private function hero_metric( string $label, string $value ): void {
		echo '<div><span>' . esc_html( $label ) . '</span><strong>' . esc_html( $value ) . '</strong></div>';
	}

	/**
	 * One white metric card.
	 *
	 * @param string $label Title.
	 * @param string $value Number.
	 * @param string $help Caption.
	 * @param string $tone Color key.
	 * @param string $url Optional destination.
	 */
	private function stat( string $label, string $value, string $help, string $tone, string $url ): void {
		if ( '' !== $url ) {
			echo '<a class="aiwc-stat aiwc-stat-' . esc_attr( $tone ) . '" href="' . esc_url( $url ) . '">';
		} else {
			echo '<div class="aiwc-stat aiwc-stat-' . esc_attr( $tone ) . '">';
		}
		echo '<span>' . esc_html( $label ) . '</span>';
		echo '<strong>' . esc_html( $value ) . '</strong>';
		echo '<small>' . esc_html( $help ) . '</small>';
		echo '' !== $url ? '</a>' : '</div>';
	}

	/**
	 * Grouped column chart for abandoned and recovered carts.
	 *
	 * @param array<int, array{label: string, abandoned: int, recovered: int}> $trend Days.
	 */
	private function trend_chart( array $trend ): void {
		if ( empty( $trend ) ) {
			echo '<p class="aiwc-empty">' . esc_html__( 'No abandoned or recovered carts in this range.', 'salebridge-abandoned-cart-recovery-for-woocommerce' ) . '</p>';
			return;
		}

		$max = 1;
		foreach ( $trend as $point ) {
			$max = max( $max, (int) $point['abandoned'], (int) $point['recovered'] );
		}
		$max    = $this->nice_max( $max );
		$width  = 720;
		$height = 280;
		$left   = 36;
		$right  = 12;
		$top    = 16;
		$bottom = 32;
		$plot_w = $width - $left - $right;
		$plot_h = $height - $top - $bottom;
		$count  = count( $trend );
		$group  = $plot_w / $count;
		$bar    = min( 16, max( 6, $group * 0.22 ) );

		echo '<svg class="aiwc-trend" viewBox="0 0 ' . esc_attr( (string) $width ) . ' ' . esc_attr( (string) $height ) . '" role="img" aria-label="' . esc_attr__( 'Abandoned and recovered carts by day', 'salebridge-abandoned-cart-recovery-for-woocommerce' ) . '">';
		for ( $step = 0; $step <= 4; $step++ ) {
			$value = (int) round( $max * ( $step / 4 ) );
			$y     = $top + $plot_h - ( $plot_h * ( $step / 4 ) );
			echo '<line x1="' . esc_attr( (string) $left ) . '" y1="' . esc_attr( (string) $y ) . '" x2="' . esc_attr( (string) ( $width - $right ) ) . '" y2="' . esc_attr( (string) $y ) . '" />';
			echo '<text x="' . esc_attr( (string) ( $left - 8 ) ) . '" y="' . esc_attr( (string) ( $y + 4 ) ) . '" text-anchor="end">' . esc_html( (string) $value ) . '</text>';
		}

		foreach ( $trend as $index => $point ) {
			$stamp = strtotime( (string) $point['label'] . ' UTC' );
			$label = false === $stamp ? (string) $point['label'] : wp_date( 'M j', $stamp );
			$base  = $left + ( $index * $group );
			$x1    = $base + ( $group / 2 ) - $bar - 2;
			$x2    = $base + ( $group / 2 ) + 2;
			$this->column( $x1, $top, $plot_h, (int) $point['abandoned'], $max, $bar, '#d97706', __( 'Abandoned', 'salebridge-abandoned-cart-recovery-for-woocommerce' ) . ' ' . $label );
			$this->column( $x2, $top, $plot_h, (int) $point['recovered'], $max, $bar, '#059669', __( 'Recovered', 'salebridge-abandoned-cart-recovery-for-woocommerce' ) . ' ' . $label );
			echo '<text class="aiwc-axis" x="' . esc_attr( (string) ( $base + ( $group / 2 ) ) ) . '" y="' . esc_attr( (string) ( $height - 8 ) ) . '" text-anchor="middle">' . esc_html( $label ) . '</text>';
		}
		echo '</svg>';
	}

	/**
	 * One chart column.
	 *
	 * @param float  $x Left.
	 * @param float  $top Plot top.
	 * @param float  $plot_h Plot height.
	 * @param int    $value Count.
	 * @param int    $max Axis maximum.
	 * @param float  $width Bar width.
	 * @param string $color Fill.
	 * @param string $title Accessible title.
	 */
	private function column( float $x, float $top, float $plot_h, int $value, int $max, float $width, string $color, string $title ): void {
		$height = $max > 0 ? ( $value / $max ) * $plot_h : 0;
		$y      = $top + $plot_h - max( $value > 0 ? 3 : 0, $height );
		echo '<rect x="' . esc_attr( (string) $x ) . '" y="' . esc_attr( (string) $y ) . '" width="' . esc_attr( (string) $width ) . '" height="' . esc_attr( (string) max( $value > 0 ? 3 : 0, $height ) ) . '" rx="4" fill="' . esc_attr( $color ) . '"><title>' . esc_html( $title . ': ' . $value ) . '</title></rect>';
	}

	/**
	 * Donut and legend for where carts ended.
	 *
	 * @param array<int, array{label: string, value: int, color: string}> $parts Slices.
	 */
	private function outcomes( array $parts ): void {
		$total = 0;
		foreach ( $parts as $part ) {
			$total += (int) $part['value'];
		}
		if ( $total < 1 ) {
			echo '<p class="aiwc-empty">' . esc_html__( 'No cart outcomes in this range.', 'salebridge-abandoned-cart-recovery-for-woocommerce' ) . '</p>';
			return;
		}

		$radius = 58;
		$circ   = 2 * M_PI * $radius;
		$offset = 0.0;
		echo '<div class="aiwc-outcome">';
		echo '<svg viewBox="0 0 160 160" role="img" aria-label="' . esc_attr__( 'Recovered, unrecovered, and cancelled carts', 'salebridge-abandoned-cart-recovery-for-woocommerce' ) . '">';
		echo '<circle cx="80" cy="80" r="58" fill="none" stroke="#e2e8f0" stroke-width="16" />';
		foreach ( $parts as $part ) {
			$value = (int) $part['value'];
			if ( $value < 1 ) {
				continue;
			}
			$length = ( $value / $total ) * $circ;
			echo '<circle cx="80" cy="80" r="58" fill="none" stroke="' . esc_attr( $part['color'] ) . '" stroke-width="16" stroke-linecap="butt" stroke-dasharray="' . esc_attr( $length . ' ' . ( $circ - $length ) ) . '" stroke-dashoffset="' . esc_attr( (string) ( 0 - $offset ) ) . '" transform="rotate(-90 80 80)"><title>' . esc_html( $part['label'] . ': ' . $value ) . '</title></circle>';
			$offset += $length;
		}
		echo '<text x="80" y="76" text-anchor="middle">' . esc_html( (string) $total ) . '</text>';
		echo '<text class="aiwc-donut-label" x="80" y="96" text-anchor="middle">' . esc_html__( 'results', 'salebridge-abandoned-cart-recovery-for-woocommerce' ) . '</text>';
		echo '</svg>';
		echo '<ul>';
		foreach ( $parts as $part ) {
			$share = (int) round( ( (int) $part['value'] / $total ) * 100 );
			echo '<li><i style="background:' . esc_attr( $part['color'] ) . '"></i><span>' . esc_html( $part['label'] ) . '</span><strong>' . esc_html( (string) (int) $part['value'] ) . '</strong><em>' . esc_html( $share . '%' ) . '</em></li>';
		}
		echo '</ul></div>';
	}

	/**
	 * Horizontal performance bars.
	 *
	 * @param array<int, array{label: string, value: int, color: string}> $rows Rows.
	 */
	private function meters( array $rows ): void {
		$max = 1;
		foreach ( $rows as $row ) {
			$max = max( $max, (int) $row['value'] );
		}
		echo '<div class="aiwc-meters">';
		foreach ( $rows as $row ) {
			$width = max( (int) $row['value'] > 0 ? 4 : 0, (int) round( ( (int) $row['value'] / $max ) * 100 ) );
			echo '<div class="aiwc-meter">';
			echo '<div><span>' . esc_html( $row['label'] ) . '</span><strong>' . esc_html( (string) (int) $row['value'] ) . '</strong></div>';
			echo '<div class="aiwc-meter-track"><span style="width:' . esc_attr( (string) $width ) . '%;background:' . esc_attr( $row['color'] ) . '"></span></div>';
			echo '</div>';
		}
		echo '</div>';
	}

	/**
	 * Per-email results.
	 *
	 * @param array<int, array<string, mixed>> $campaigns Campaign rows.
	 */
	private function campaigns( array $campaigns ): void {
		echo '<div class="aiwc-sales-card">';
		echo '<div class="aiwc-card-head"><h2>' . esc_html__( 'Each recovery email', 'salebridge-abandoned-cart-recovery-for-woocommerce' ) . '</h2><p>' . esc_html__( 'Converted means an order after that email.', 'salebridge-abandoned-cart-recovery-for-woocommerce' ) . '</p></div>';
		echo '<table class="aiwc-sales-table"><thead><tr>';
		echo '<th>' . esc_html__( 'Email', 'salebridge-abandoned-cart-recovery-for-woocommerce' ) . '</th>';
		echo '<th>' . esc_html__( 'Sent', 'salebridge-abandoned-cart-recovery-for-woocommerce' ) . '</th>';
		echo '<th>' . esc_html__( 'Clicked', 'salebridge-abandoned-cart-recovery-for-woocommerce' ) . '</th>';
		echo '<th>' . esc_html__( 'Orders', 'salebridge-abandoned-cart-recovery-for-woocommerce' ) . '</th>';
		echo '<th>' . esc_html__( 'Rate', 'salebridge-abandoned-cart-recovery-for-woocommerce' ) . '</th>';
		echo '</tr></thead><tbody>';
		$shown = 0;
		foreach ( $campaigns as $campaign ) {
			if ( isset( $campaign['channel'] ) && 'email' !== (string) $campaign['channel'] ) {
				continue;
			}
			++$shown;
			$sent  = (int) $campaign['sent'];
			$rate  = $sent > 0 ? ( (int) $campaign['converted'] / $sent ) * 100 : 0;
			echo '<tr>';
			echo '<td>' . esc_html( (string) $campaign['name'] ) . '</td>';
			echo '<td>' . esc_html( (string) $sent ) . '</td>';
			echo '<td>' . esc_html( (string) (int) $campaign['clicked'] ) . '</td>';
			echo '<td>' . esc_html( (string) (int) $campaign['converted'] ) . '</td>';
			echo '<td>' . esc_html( $this->percent( $rate ) ) . '</td>';
			echo '</tr>';
		}
		if ( 0 === $shown ) {
			echo '<tr><td colspan="5">' . esc_html__( 'No recovery emails in this range.', 'salebridge-abandoned-cart-recovery-for-woocommerce' ) . '</td></tr>';
		}
		echo '</tbody></table></div>';
	}

	/**
	 * Format a percent without a trailing .0.
	 *
	 * @param float|int|string $value Percent.
	 */
	private function percent( $value ): string {
		$value = round( (float) $value, 1 );
		$text  = abs( $value - round( $value ) ) < 0.05 ? (string) (int) round( $value ) : (string) $value;
		return $text . '%';
	}

	/**
	 * Format money as plain text.
	 *
	 * @param float|int|string $amount Amount.
	 * @param string           $currency Currency code.
	 */
	private function money( $amount, string $currency ): string {
		return wp_strip_all_tags( Support::price( $amount, $currency ) );
	}

	/**
	 * Round a chart axis up to a readable maximum.
	 *
	 * @param int $max Largest value.
	 */
	private function nice_max( int $max ): int {
		if ( $max <= 4 ) {
			return 4;
		}
		$power = 10 ** (int) floor( log10( $max ) );
		return (int) ( ceil( $max / $power ) * $power );
	}
}
