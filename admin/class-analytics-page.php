<?php
/**
 * Analytics screen.
 *
 * @package AiWooCartRecovery
 */

namespace AiWooCartRecovery\Admin;

use AiWooCartRecovery\Analytics;

defined( 'ABSPATH' ) || exit;

/**
 * Trends and channel performance.
 */
class AnalyticsPage {

	/**
	 * Chart, email results, and campaign table for the dashboard.
	 *
	 * @param array<string, mixed>              $summary Summary figures.
	 * @param array{start: string, end: string} $range Date range.
	 */
	public function sections( array $summary, array $range ): void {
		$trend = Analytics::trend( $range );
		$max   = 1;
		foreach ( $trend as $point ) {
			$max = max( $max, (int) $point['abandoned'], (int) $point['recovered'] );
		}

		echo '<div class="aiwc-dash-grid">';
		echo '<section class="aiwc-panel">';
		echo '<h2>' . esc_html__( 'Carts by day', 'salebridge-abandoned-cart-recovery-for-woocommerce' ) . '</h2>';
		echo '<p class="aiwc-note">' . esc_html__( 'Each day has two bars. Read the color key, then the number on the bar.', 'salebridge-abandoned-cart-recovery-for-woocommerce' ) . '</p>';
		echo '<div class="aiwc-legend">';
		echo '<span><i class="aiwc-swatch aiwc-swatch-abandoned"></i>' . esc_html__( 'Amber — carts abandoned that day', 'salebridge-abandoned-cart-recovery-for-woocommerce' ) . '</span>';
		echo '<span><i class="aiwc-swatch aiwc-swatch-recovered"></i>' . esc_html__( 'Green — carts recovered that day', 'salebridge-abandoned-cart-recovery-for-woocommerce' ) . '</span>';
		echo '</div>';
		$this->chart( $trend, $max );
		echo '</section>';

		echo '<section class="aiwc-panel">';
		echo '<h2>' . esc_html__( 'Email results', 'salebridge-abandoned-cart-recovery-for-woocommerce' ) . '</h2>';
		echo '<p class="aiwc-note">' . esc_html__( 'These counts are for recovery emails in the selected dates.', 'salebridge-abandoned-cart-recovery-for-woocommerce' ) . '</p>';
		$this->email_cards( $summary['emails'] );
		echo '<p class="aiwc-note">' . esc_html(
			sprintf(
				/* translators: %d: number of coupons */
				__( 'Coupons created with those emails: %d', 'salebridge-abandoned-cart-recovery-for-woocommerce' ),
				Analytics::coupons_issued( $range )
			)
		) . '</p>';
		echo '</section></div>';

		echo '<section class="aiwc-panel">';
		echo '<h2>' . esc_html__( 'Each recovery email', 'salebridge-abandoned-cart-recovery-for-woocommerce' ) . '</h2>';
		echo '<p class="aiwc-note">' . esc_html__( 'Sent is delivered. Failed did not send. Clicked means the customer opened the recovery link. Converted means they placed an order after that email.', 'salebridge-abandoned-cart-recovery-for-woocommerce' ) . '</p>';
		echo '<table class="widefat striped aiwc-analytics-table"><thead><tr><th>' . esc_html__( 'Email', 'salebridge-abandoned-cart-recovery-for-woocommerce' ) . '</th><th>' . esc_html__( 'Sent', 'salebridge-abandoned-cart-recovery-for-woocommerce' ) . '</th><th>' . esc_html__( 'Failed', 'salebridge-abandoned-cart-recovery-for-woocommerce' ) . '</th><th>' . esc_html__( 'Clicked', 'salebridge-abandoned-cart-recovery-for-woocommerce' ) . '</th><th>' . esc_html__( 'Converted', 'salebridge-abandoned-cart-recovery-for-woocommerce' ) . '</th></tr></thead><tbody>';
		$campaigns = Analytics::campaigns( $range );
		if ( empty( $campaigns ) ) {
			echo '<tr><td colspan="5">' . esc_html__( 'No campaign activity in this range.', 'salebridge-abandoned-cart-recovery-for-woocommerce' ) . '</td></tr>';
		}
		foreach ( $campaigns as $campaign ) {
			if ( isset( $campaign['channel'] ) && 'email' !== (string) $campaign['channel'] ) {
				continue;
			}
			echo '<tr>';
			echo '<td>' . esc_html( (string) $campaign['name'] ) . '</td>';
			echo '<td>' . esc_html( (string) $campaign['sent'] ) . '</td>';
			echo '<td>' . esc_html( (string) $campaign['failed'] ) . '</td>';
			echo '<td>' . esc_html( (string) $campaign['clicked'] ) . '</td>';
			echo '<td>' . esc_html( (string) $campaign['converted'] ) . '</td>';
			echo '</tr>';
		}
		echo '</tbody></table></section>';
	}

	/**
	 * Email result cards with a one-line meaning for each count.
	 *
	 * @param array<string, int> $counts Counts.
	 */
	private function email_cards( array $counts ): void {
		$items = array(
			'sent'      => array( __( 'Sent', 'salebridge-abandoned-cart-recovery-for-woocommerce' ), __( 'Delivered to the customer.', 'salebridge-abandoned-cart-recovery-for-woocommerce' ) ),
			'failed'    => array( __( 'Failed', 'salebridge-abandoned-cart-recovery-for-woocommerce' ), __( 'Could not be sent.', 'salebridge-abandoned-cart-recovery-for-woocommerce' ) ),
			'clicked'   => array( __( 'Clicked', 'salebridge-abandoned-cart-recovery-for-woocommerce' ), __( 'Customer opened the recovery link.', 'salebridge-abandoned-cart-recovery-for-woocommerce' ) ),
			'converted' => array( __( 'Converted', 'salebridge-abandoned-cart-recovery-for-woocommerce' ), __( 'Customer placed an order from that email.', 'salebridge-abandoned-cart-recovery-for-woocommerce' ) ),
		);
		echo '<div class="aiwc-email-cards">';
		foreach ( $items as $key => $copy ) {
			echo '<div class="aiwc-email-card aiwc-email-' . esc_attr( $key ) . '">';
			echo '<span>' . esc_html( $copy[0] ) . '</span>';
			echo '<strong>' . esc_html( (string) ( $counts[ $key ] ?? 0 ) ) . '</strong>';
			echo '<small>' . esc_html( $copy[1] ) . '</small>';
			echo '</div>';
		}
		echo '</div>';
	}

	/**
	 * Daily bars with a count scale and a color key.
	 *
	 * @param array<int, array{label: string, abandoned: int, recovered: int}> $trend Days.
	 * @param int                                                               $max Tallest bar.
	 */
	private function chart( array $trend, int $max ): void {
		echo '<div class="aiwc-chart" role="img" aria-label="' . esc_attr__( 'Amber bars are abandoned carts. Green bars are recovered carts.', 'salebridge-abandoned-cart-recovery-for-woocommerce' ) . '">';
		if ( empty( $trend ) ) {
			echo '<p class="aiwc-note">' . esc_html__( 'No abandoned or recovered carts in this date range.', 'salebridge-abandoned-cart-recovery-for-woocommerce' ) . '</p></div>';
			return;
		}

		echo '<div class="aiwc-chart-scale" aria-hidden="true">';
		for ( $step = 4; $step >= 0; $step-- ) {
			echo '<span>' . esc_html( (string) (int) round( $max * ( $step / 4 ) ) ) . '</span>';
		}
		echo '</div>';
		echo '<div class="aiwc-chart-plot">';
		foreach ( $trend as $point ) {
			$stamp = strtotime( (string) $point['label'] . ' UTC' );
			$label = false === $stamp ? (string) $point['label'] : wp_date( 'M j', $stamp );
			echo '<div class="aiwc-chart-day">';
			echo '<div class="aiwc-chart-bars">';
			$this->bar( 'abandoned', (int) $point['abandoned'], $max, __( 'Abandoned', 'salebridge-abandoned-cart-recovery-for-woocommerce' ) );
			$this->bar( 'recovered', (int) $point['recovered'], $max, __( 'Recovered', 'salebridge-abandoned-cart-recovery-for-woocommerce' ) );
			echo '</div>';
			echo '<small>' . esc_html( $label ) . '</small>';
			echo '</div>';
		}
		echo '</div></div>';
	}

	/**
	 * One bar and the count it represents.
	 *
	 * @param string $tone abandoned or recovered.
	 * @param int    $count Count.
	 * @param int    $max Tallest value in the chart.
	 * @param string $name Color meaning.
	 */
	private function bar( string $tone, int $count, int $max, string $name ): void {
		$height = $max > 0 ? (int) round( ( $count / $max ) * 100 ) : 0;
		echo '<span class="aiwc-bar-col">';
		echo '<em>' . esc_html( (string) $count ) . '</em>';
		echo '<span class="aiwc-bar aiwc-bar-' . esc_attr( $tone ) . '" style="height:' . esc_attr( (string) $height ) . '%" title="' . esc_attr( $name . ': ' . $count ) . '"></span>';
		echo '</span>';
	}
}
