<?php
/**
 * Lazy-loading: images, iframes and videos below the fold wait until the visitor scrolls.
 *
 * WordPress adds `loading="lazy"` to images in post content only. Themes, page builders,
 * widgets and embeds print images and iframes WordPress never sees, and a video element
 * downloads its file before anyone presses play. This rewrites the finished page instead:
 *
 *  - **Images**: every `<img>` after the first N gets `loading="lazy" decoding="async"`. The first
 *    N (a logo and a main picture) stay as they are, and the very first gets
 *    `fetchpriority="high"`, so the largest picture at the top is not delayed (a lazy hero image is
 *    the most common way a lazy-loader makes a site SLOWER).
 *  - **Iframes** (YouTube, Vimeo, maps, forms): `loading="lazy"`.
 *  - **Videos**: `preload="none"`, so the file downloads only when it is played.
 *
 * An attribute the theme already set is kept, and `data-no-lazy` on an element opts it out.
 * Markup inside `<script>`, `<style>`, `<noscript>` and `<textarea>` is text and is never touched.
 * Native browser lazy-loading only: no JavaScript is added to the page.
 *
 * The buffer opens after the CDN rewrite's (priority 2 against 1), so it runs first and the page
 * cache stores the rewritten page: the work is done once per cached page, not per visit.
 *
 * @package Zinn\Cache
 */

declare( strict_types=1 );

namespace Zinn\Cache;

defined( 'ABSPATH' ) || exit;

/**
 * The lazy-loading switches.
 */
final class Lazy_Load {

	/**
	 * Normalised settings.
	 *
	 * @var array<string,mixed>
	 */
	private array $settings;

	/**
	 * The output-buffer level this class opened, or null.
	 *
	 * @var int|null
	 */
	private $buffer_level = null;

	/**
	 * Constructor.
	 *
	 * @param array<string,mixed> $settings Normalised settings.
	 */
	public function __construct( array $settings ) {
		$this->settings = $settings;
	}

	/**
	 * Hook in only when a switch is on.
	 *
	 * @return void
	 */
	public function register(): void {
		if ( empty( $this->settings['lazy_images'] ) && empty( $this->settings['lazy_iframes'] ) ) {
			return;
		}
		// The page decides now: WordPress's own content-only lazy attribute would count against the skip.
		add_filter( 'wp_lazy_loading_enabled', '__return_false' );
		add_action( 'template_redirect', array( $this, 'start_buffer' ), 2 );
	}

	/**
	 * Start the page buffer on public HTML requests.
	 *
	 * @return void
	 */
	public function start_buffer(): void {
		if ( is_admin() || is_feed() || wp_doing_ajax() || ( defined( 'REST_REQUEST' ) && REST_REQUEST ) || is_customize_preview() ) {
			return;
		}
		if ( ! ob_start( array( $this, 'rewrite' ) ) ) {
			return;
		}
		$this->buffer_level = ob_get_level();
		add_action( 'shutdown', array( $this, 'close_buffer' ), 0 );
	}

	/**
	 * Close the buffer this class opened, and only that one.
	 *
	 * @return void
	 */
	public function close_buffer(): void {
		if ( null === $this->buffer_level ) {
			return;
		}
		$level              = $this->buffer_level;
		$this->buffer_level = null;
		while ( ob_get_level() >= $level && ob_get_level() > 0 ) {
			$status = ob_get_status();
			$flags  = is_array( $status ) ? (int) ( $status['flags'] ?? 0 ) : 0;
			if ( 0 === ( $flags & PHP_OUTPUT_HANDLER_REMOVABLE ) || ! ob_end_flush() ) {
				return;
			}
		}
	}

	/**
	 * Output-buffer callback.
	 *
	 * @param string $html The page.
	 * @return string
	 */
	public function rewrite( $html ): string {
		$html = (string) $html;
		if ( false === stripos( $html, '<html' ) && false === stripos( $html, '<body' ) ) {
			return $html; // Not a page (JSON, XML, a fragment): leave it.
		}
		return self::apply(
			$html,
			! empty( $this->settings['lazy_images'] ),
			! empty( $this->settings['lazy_iframes'] ),
			(int) ( $this->settings['lazy_skip'] ?? 2 )
		);
	}

	/**
	 * Add the lazy attributes to a page. Pure.
	 *
	 * @param string $html    The page.
	 * @param bool   $images  Lazy-load images.
	 * @param bool   $iframes Lazy-load iframes and videos.
	 * @param int    $skip    How many images at the top stay eager.
	 * @return string
	 */
	public static function apply( string $html, bool $images, bool $iframes, int $skip ): string {
		if ( ! $images && ! $iframes ) {
			return $html;
		}
		// Raw-text blocks are split out whole (odd indexes) and passed through untouched.
		$parts = preg_split( '#(<(script|style|noscript|textarea)\b[^>]*>.*?</\2\s*>)#is', $html, -1, PREG_SPLIT_DELIM_CAPTURE );
		if ( false === $parts ) {
			return $html;
		}
		$seen = 0;
		$out  = '';
		$n    = count( $parts );
		for ( $i = 0; $i < $n; $i += 3 ) {
			$out .= (string) preg_replace_callback(
				'#<(img|iframe|video)\b([^>]*)>#i',
				static function ( array $m ) use ( $images, $iframes, $skip, &$seen ): string {
					$tag   = $m[1];
					$attrs = $m[2];
					$name  = strtolower( $tag );
					if ( 'img' === $name ) {
						if ( ! $images ) {
							return $m[0];
						}
						++$seen;
						if ( preg_match( '#\sdata-no-lazy\b#i', $attrs ) || preg_match( '#\sloading\s*=#i', $attrs ) ) {
							return $m[0];
						}
						if ( $seen <= $skip ) {
							if ( 1 === $seen && ! preg_match( '#\sfetchpriority\s*=#i', $attrs ) ) {
								return '<' . $tag . ' fetchpriority="high"' . $attrs . '>';
							}
							return $m[0];
						}
						$add = ' loading="lazy"' . ( preg_match( '#\sdecoding\s*=#i', $attrs ) ? '' : ' decoding="async"' );
						return '<' . $tag . $add . $attrs . '>';
					}
					if ( ! $iframes || preg_match( '#\sdata-no-lazy\b#i', $attrs ) ) {
						return $m[0];
					}
					if ( 'iframe' === $name ) {
						return preg_match( '#\sloading\s*=#i', $attrs ) ? $m[0] : '<' . $tag . ' loading="lazy"' . $attrs . '>';
					}
					return preg_match( '#\spreload\s*=#i', $attrs ) ? $m[0] : '<' . $tag . ' preload="none"' . $attrs . '>';
				},
				$parts[ $i ]
			);
			if ( isset( $parts[ $i + 1 ] ) ) {
				$out .= $parts[ $i + 1 ];
			}
		}
		return $out;
	}
}
