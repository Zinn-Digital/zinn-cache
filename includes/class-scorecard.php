<?php
/**
 * The speed scorecard (ANS-128): a 0-100 score for the home page, and a link to the fix for
 * every check that fails.
 *
 * ⛔⛔ **MEASURED, NEVER INFERRED FROM SETTINGS ALONE.** A tick against "page cache" says what
 * was asked for; the scorecard fetches the home page as a signed-out visitor (twice, so the
 * second answer shows whether the cache served it) and scores what came back. A check that
 * depends on a setting AND on the page (lazy-loading, local fonts) passes only when the page
 * shows it.
 *
 * ⛔ The fetch runs only when the customer presses "Measure now": never on page load, never
 * on a schedule (a loopback on every admin view is a slower admin for no new answer).
 *
 * @package Zinn\Cache
 */

declare( strict_types=1 );

namespace Zinn\Cache;

defined( 'ABSPATH' ) || exit;

/**
 * Home-page speed score.
 */
final class Scorecard {

	/**
	 * Option holding the last measurement.
	 */
	public const OPTION = 'zinn_cache_scorecard';

	/**
	 * What one fetch of the page tells us. Pure.
	 *
	 * @param array<string, string> $headers Response headers, any case.
	 * @param string                $body    Response body.
	 * @param int                   $ms      Time to the response, in milliseconds.
	 * @return array<string, mixed>
	 */
	public static function probe( array $headers, string $body, int $ms ): array {
		$h = array_change_key_case( $headers, CASE_LOWER );

		$cache    = strtolower( (string) ( $h['x-zinn-cache'] ?? '' ) );
		$ls       = strtolower( (string) ( $h['x-litespeed-cache'] ?? '' ) );
		$cached   = 'hit' === $cache || 0 === strpos( $ls, 'hit' ) || 'hit' === strtolower( (string) ( $h['cf-cache-status'] ?? '' ) );
		$encoding = strtolower( (string) ( $h['content-encoding'] ?? '' ) );

		$imgs = (int) preg_match_all( '/<img\b[^>]*>/i', $body, $all );
		$lazy = 0;
		foreach ( $all[0] as $tag ) {
			if ( 1 === preg_match( '/\bloading\s*=\s*["\']?lazy/i', $tag ) ) {
				++$lazy;
			}
		}

		return array(
			'ms'           => max( 0, $ms ),
			'cached'       => $cached,
			'compressed'   => in_array( $encoding, array( 'gzip', 'br', 'zstd', 'deflate' ), true ),
			'bytes'        => strlen( $body ),
			'images'       => $imgs,
			'lazy_images'  => $lazy,
			'google_fonts' => false !== stripos( $body, 'fonts.googleapis.com' ),
		);
	}

	/**
	 * The checks, each with its weight. Pure; the weights add up to 100.
	 *
	 * @param array<string, mixed> $probe    From probe() on the second fetch.
	 * @param array<string, mixed> $settings The site's settings.
	 * @return array<int, array{id:string,pass:bool,weight:int,tab:string}>
	 */
	public static function checks( array $probe, array $settings ): array {
		$ms      = (int) ( $probe['ms'] ?? 0 );
		$images  = (int) ( $probe['images'] ?? 0 );
		$lazy    = (int) ( $probe['lazy_images'] ?? 0 );
		$skip    = (int) ( $settings['lazy_skip'] ?? 2 );
		$lazy_ok = $images <= $skip || $lazy > 0;

		return array(
			array(
				'id'     => 'page_cache',
				'pass'   => ! empty( $probe['cached'] ),
				'weight' => 30,
				'tab'    => 'page',
			),
			array(
				'id'     => 'response_time',
				'pass'   => $ms > 0 && $ms <= 600,
				'weight' => 20,
				'tab'    => 'status',
			),
			array(
				'id'     => 'compression',
				'pass'   => ! empty( $probe['compressed'] ),
				'weight' => 10,
				'tab'    => 'server',
			),
			array(
				'id'     => 'lazy_images',
				'pass'   => $lazy_ok,
				'weight' => 10,
				'tab'    => 'lighter',
			),
			array(
				'id'     => 'local_fonts',
				'pass'   => empty( $probe['google_fonts'] ),
				'weight' => 10,
				'tab'    => 'lighter',
			),
			array(
				'id'     => 'browser_cache',
				'pass'   => (int) ( $settings['browser_ttl'] ?? 0 ) > 0,
				'weight' => 10,
				'tab'    => 'page',
			),
			array(
				'id'     => 'page_size',
				'pass'   => (int) ( $probe['bytes'] ?? 0 ) <= 150000,
				'weight' => 10,
				'tab'    => 'lighter',
			),
		);
	}

	/**
	 * The score, 0 to 100. Pure.
	 *
	 * @param array<string, mixed> $probe    From probe().
	 * @param array<string, mixed> $settings The site's settings.
	 * @return int
	 */
	public static function score( array $probe, array $settings ): int {
		$score = 0;
		foreach ( self::checks( $probe, $settings ) as $check ) {
			if ( $check['pass'] ) {
				$score += $check['weight'];
			}
		}
		return max( 0, min( 100, $score ) );
	}

	/**
	 * What a check means, and what to do when it fails.
	 *
	 * @param string $id Check id.
	 * @return array{0:string,1:string}
	 */
	public static function describe( string $id ): array {
		switch ( $id ) {
			case 'page_cache':
				return array( __( 'Pages are served from the cache', 'zinn-cache' ), __( 'The second visit was built by WordPress again. Turn the page cache on, and check the home page is not excluded.', 'zinn-cache' ) );
			case 'response_time':
				return array( __( 'The page answers within 0.6 seconds', 'zinn-cache' ), __( 'The server took too long. A cached page is usually much faster; if it is cached already, ask your host about the server.', 'zinn-cache' ) );
			case 'compression':
				return array( __( 'The page is compressed', 'zinn-cache' ), __( 'The page was sent uncompressed. Turn on gzip or Brotli on the server.', 'zinn-cache' ) );
			case 'lazy_images':
				return array( __( 'Images below the fold load later', 'zinn-cache' ), __( 'Every image loads at once. Turn on lazy-loading for images.', 'zinn-cache' ) );
			case 'local_fonts':
				return array( __( 'Fonts are served from your own site', 'zinn-cache' ), __( 'The page still asks Google for fonts. Turn on local fonts.', 'zinn-cache' ) );
			case 'browser_cache':
				return array( __( 'Browsers keep the page for a while', 'zinn-cache' ), __( 'Browsers ask again on every visit. Set a browser cache lifetime.', 'zinn-cache' ) );
		}
		return array( __( 'The page is under 150 KB of HTML', 'zinn-cache' ), __( 'The HTML is large. Remove unused blocks or plugins that add markup to every page.', 'zinn-cache' ) );
	}

	/**
	 * Fetch the home page twice as a signed-out visitor and store the score.
	 *
	 * @return array{kind:string,message:string}
	 */
	public static function measure(): array {
		$url  = home_url( '/' );
		$args = array(
			'timeout'     => 15,
			'redirection' => 3,
			'sslverify'   => apply_filters( 'https_local_ssl_verify', false ), // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- core's own loopback filter, as Site Health uses it.
			'headers'     => array( 'Accept-Encoding' => 'gzip, br' ),
			'decompress'  => true,
		);
		wp_remote_get( $url, $args );
		$start    = microtime( true );
		$response = wp_remote_get( $url, $args );
		$ms       = (int) round( ( microtime( true ) - $start ) * 1000 );
		if ( is_wp_error( $response ) || 200 !== (int) wp_remote_retrieve_response_code( $response ) ) {
			return array(
				'kind'    => 'error',
				'message' => __( 'The home page could not be fetched from the site itself, so nothing was measured. The site may block requests to itself.', 'zinn-cache' ),
			);
		}
		$headers = array();
		foreach ( wp_remote_retrieve_headers( $response ) as $name => $value ) {
			$headers[ (string) $name ] = is_array( $value ) ? (string) end( $value ) : (string) $value;
		}
		$probe = self::probe( $headers, (string) wp_remote_retrieve_body( $response ), $ms );
		$score = self::score( $probe, Settings::get() );
		update_option(
			self::OPTION,
			array(
				'probe' => $probe,
				'score' => $score,
				'at'    => time(),
			),
			false
		);
		return array(
			'kind'    => 'success',
			/* translators: %d: score out of 100. */
			'message' => sprintf( __( 'Speed score: %d out of 100.', 'zinn-cache' ), $score ),
		);
	}

	/**
	 * The admin action.
	 *
	 * @return array<string, mixed>
	 */
	public static function action(): array {
		return array(
			'id'       => 'zinn_cache_measure',
			'tab'      => 'score',
			'label'    => __( 'Measure now', 'zinn-cache' ),
			'callback' => array( __CLASS__, 'measure' ),
		);
	}

	/**
	 * The Speed score tab.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	public static function fields(): array {
		$last = get_option( self::OPTION );
		if ( ! is_array( $last ) || ! isset( $last['probe'], $last['score'] ) ) {
			$html = '<p>' . esc_html__( 'No score yet. Press "Measure now" under Tools: Zinn® Cache fetches your home page as a visitor would and scores what comes back.', 'zinn-cache' ) . '</p>';
		} else {
			/* translators: %d: score out of 100. */
			$html  = '<p class="zinn-score"><strong>' . esc_html( sprintf( __( 'Speed score: %d out of 100', 'zinn-cache' ), (int) $last['score'] ) ) . '</strong> ';
			$html .= '<span>' . esc_html(
				sprintf(
					/* translators: %s: date and time of the measurement. */
					__( 'Measured %s.', 'zinn-cache' ),
					wp_date( (string) get_option( 'date_format' ) . ' ' . (string) get_option( 'time_format' ), (int) ( $last['at'] ?? 0 ) )
				)
			) . '</span></p><ul class="zinn-score__checks">';
			foreach ( self::checks( (array) $last['probe'], Settings::get() ) as $check ) {
				list( $name, $fix ) = self::describe( $check['id'] );
				$html              .= '<li>' . ( $check['pass'] ? '&#10003; ' : '&#10007; ' ) . esc_html( $name );
				if ( ! $check['pass'] ) {
					$html .= '<br>' . esc_html( $fix ) . ' <a href="' . esc_url( \Zinn_Cache_Admin_UI::page_url( $check['tab'] ) ) . '">' . esc_html__( 'Fix it', 'zinn-cache' ) . '</a>';
				}
				$html .= '</li>';
			}
			$html .= '</ul>';
		}
		return array(
			array(
				'type' => 'html',
				'html' => $html,
			),
		);
	}
}
