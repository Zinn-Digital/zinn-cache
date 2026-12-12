<?php
/**
 * A one-time request for a WordPress.org review, shown only once the cache has been working well.
 *
 * Why it exists: the plugin had no ratings on WordPress.org and nothing that asked for one
 * (P5-128 f). Why it looks like this:
 *
 * - It asks only after the object cache has served at least {@see self::HEALTHY_RATIO} per cent of
 *   reads from Redis for {@see self::WAIT_DAYS} days in a row, read from the status record
 *   {@see Object_Cache::status_report()} already stores. Asking someone whose cache is failing for
 *   a review is asking for a bad one, and it is rude.
 * - Administrators only (`manage_options`), on the Dashboard and the plugin's own screen only.
 * - Dismissed forever with one click ("Leave a review" or "Do not ask again"), for the whole site.
 * - No remote call of any kind: "Leave a review" dismisses, then sends the browser to WordPress.org.
 *
 * @package Zinn\Cache
 */

declare( strict_types=1 );

namespace Zinn\Cache;

defined( 'ABSPATH' ) || exit;

/**
 * The healthy-for-14-days review request.
 */
final class Review_Prompt {

	/**
	 * The option holding `healthy_since` (a timestamp, 0 when not healthy) and `dismissed`.
	 */
	public const OPTION = 'zinn_cache_review_prompt';

	/**
	 * The admin-post action (and nonce action) that dismisses the request.
	 */
	public const ACTION = 'zinn_cache_review_dismiss';

	/**
	 * The minimum Redis hit ratio, in per cent, that counts as working well.
	 */
	public const HEALTHY_RATIO = 80.0;

	/**
	 * How many days the cache must stay healthy before the request is shown.
	 */
	public const WAIT_DAYS = 14;

	/**
	 * Where a review is written.
	 */
	public const REVIEW_URL = 'https://wordpress.org/support/plugin/zinn-cache/reviews/#new-post';

	/**
	 * Hook the notice and the dismiss handler (wp-admin only).
	 */
	public static function register(): void {
		add_action( 'admin_notices', array( self::class, 'maybe_render' ) );
		add_action( 'admin_post_' . self::ACTION, array( self::class, 'dismiss' ) );
	}

	/**
	 * Whether a status record shows the cache working well.
	 *
	 * @param mixed $report The stored object-cache status record, or anything else when there is none.
	 */
	public static function is_healthy( $report ): bool {
		if ( ! is_array( $report ) || empty( $report['connected'] ) ) {
			return false;
		}
		$ratio = $report['server_hit_ratio'] ?? null;

		return is_numeric( $ratio ) && (float) $ratio >= self::HEALTHY_RATIO;
	}

	/**
	 * The next stored state, given the last status record.
	 *
	 * A missing record (nobody has looked at the status yet) changes nothing; an unhealthy one
	 * restarts the clock, so the 14 days are 14 healthy days in a row.
	 *
	 * @param array{healthy_since:int,dismissed:bool} $state  The stored state.
	 * @param mixed                                   $report The stored status record, if any.
	 * @param int                                     $now    The current time.
	 * @return array{healthy_since:int,dismissed:bool}
	 */
	public static function next_state( array $state, $report, int $now ): array {
		if ( ! is_array( $report ) ) {
			return $state;
		}
		if ( ! self::is_healthy( $report ) ) {
			$state['healthy_since'] = 0;
		} elseif ( 0 === $state['healthy_since'] ) {
			$state['healthy_since'] = $now;
		}

		return $state;
	}

	/**
	 * Whether the request is due.
	 *
	 * @param array{healthy_since:int,dismissed:bool} $state The stored state.
	 * @param int                                     $now   The current time.
	 */
	public static function is_due( array $state, int $now ): bool {
		return ! $state['dismissed']
			&& $state['healthy_since'] > 0
			&& $now - $state['healthy_since'] >= self::WAIT_DAYS * DAY_IN_SECONDS;
	}

	/**
	 * The stored state, normalised.
	 *
	 * @return array{healthy_since:int,dismissed:bool}
	 */
	public static function state(): array {
		$stored = get_option( self::OPTION, array() );
		$stored = is_array( $stored ) ? $stored : array();

		return array(
			'healthy_since' => (int) ( $stored['healthy_since'] ?? 0 ),
			'dismissed'     => ! empty( $stored['dismissed'] ),
		);
	}

	/**
	 * Advance the clock from the last status record and show the request when it is due.
	 */
	public static function maybe_render(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		$state = self::state();
		if ( $state['dismissed'] ) {
			return;
		}
		$next = self::next_state( $state, get_transient( Object_Cache::STATUS_TRANSIENT ), time() );
		if ( $next !== $state ) {
			update_option( self::OPTION, $next, false );
		}
		if ( ! self::is_due( $next, time() ) || ! self::on_allowed_screen() ) {
			return;
		}

		$dismiss = wp_nonce_url( admin_url( 'admin-post.php?action=' . self::ACTION ), self::ACTION );
		printf(
			'<div class="notice notice-info"><p>%1$s</p><p><a class="button button-primary" href="%2$s" target="_blank" rel="noopener noreferrer">%3$s</a> <a class="button" href="%4$s">%5$s</a></p></div>',
			esc_html__( 'Zinn® Cache has served more than 80% of this site’s database reads from memory for two weeks. If it has helped, a short review on WordPress.org helps other people find it.', 'zinn-cache' ),
			esc_url( add_query_arg( 'review', '1', $dismiss ) ),
			esc_html__( 'Leave a review', 'zinn-cache' ),
			esc_url( $dismiss ),
			esc_html__( 'Do not ask again', 'zinn-cache' )
		);
	}

	/**
	 * Dismiss the request for good.
	 */
	public static function dismiss(): void {
		check_admin_referer( self::ACTION );
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You are not allowed to do this.', 'zinn-cache' ), '', array( 'response' => 403 ) );
		}
		$state              = self::state();
		$state['dismissed'] = true;
		update_option( self::OPTION, $state, false );

		// "Leave a review" dismisses too, then goes on to WordPress.org (the only host added).
		if ( isset( $_GET['review'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- check_admin_referer() above verified the nonce.
			add_filter(
				'allowed_redirect_hosts',
				static function ( array $hosts ): array {
					$hosts[] = 'wordpress.org';
					return $hosts;
				}
			);
			wp_safe_redirect( self::REVIEW_URL );
			exit;
		}
		wp_safe_redirect( wp_get_referer() ? wp_get_referer() : admin_url() );
		exit;
	}

	/**
	 * Only the Dashboard and the plugin's own screen: never every admin page.
	 */
	private static function on_allowed_screen(): bool {
		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		if ( null === $screen ) {
			return false;
		}

		return 'dashboard' === $screen->id || str_contains( (string) $screen->id, 'zinn-cache' );
	}
}
