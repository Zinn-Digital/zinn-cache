<?php
/**
 * Zinn® Cache local fonts (ANS-128): Google Fonts served from the site itself.
 *
 * When the switch is on, a Google Fonts stylesheet (`fonts.googleapis.com/css…`) that a theme or
 * plugin enqueues is copied once to `wp-content/uploads/zinn-cache/fonts/<key>/`, with the font
 * files it names, and the page then loads that copy. The visitor's browser never contacts Google:
 * one less connection before text can show, and no visitor IP address sent to a third party.
 *
 * The copy is made by a single WP-Cron event per stylesheet, never during a page view: until it
 * exists the page keeps the Google address, so switching this on can never break a page. Only
 * `https://fonts.gstatic.com/` files are fetched, each with a size cap, and nothing else in the
 * stylesheet is followed.
 *
 * @package Zinn\Cache
 */

declare( strict_types=1 );

namespace Zinn\Cache;

defined( 'ABSPATH' ) || exit;

/**
 * The local fonts switch.
 */
final class Local_Fonts {

	/**
	 * Option: stylesheet key => local stylesheet path relative to the uploads base.
	 */
	public const OPTION = 'zinn_cache_local_fonts';

	/**
	 * The WP-Cron hook that makes a local copy.
	 */
	public const CRON_HOOK = 'zinn_cache_localize_font';

	/**
	 * Largest stylesheet accepted, in bytes.
	 */
	public const MAX_CSS_BYTES = 524288;

	/**
	 * Largest single font file accepted, in bytes.
	 */
	public const MAX_FONT_BYTES = 2097152;

	/**
	 * Most font files one stylesheet may name.
	 */
	public const MAX_FILES = 120;

	/**
	 * A browser that is sent WOFF2 (Google serves the format the user agent can read).
	 */
	public const WOFF2_UA = 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/131.0 Safari/537.36';

	/**
	 * Normalised settings.
	 *
	 * @var array<string,mixed>
	 */
	private array $settings;

	/**
	 * Constructor.
	 *
	 * @param array<string,mixed> $settings Normalised settings.
	 */
	public function __construct( array $settings ) {
		$this->settings = $settings;
	}

	/**
	 * Register the hooks. The cron handler is always registered so a queued copy still finishes.
	 *
	 * @return void
	 */
	public function register(): void {
		add_action( self::CRON_HOOK, array( __CLASS__, 'localize' ), 10, 1 );
		if ( empty( $this->settings['local_fonts'] ) ) {
			return;
		}
		add_filter( 'style_loader_src', array( __CLASS__, 'swap_src' ), 20, 1 );
		add_filter( 'wp_resource_hints', array( __CLASS__, 'drop_google_hints' ), 20, 2 );
	}

	/**
	 * Whether a stylesheet address is a Google Fonts stylesheet.
	 *
	 * @param mixed $src Stylesheet URL.
	 * @return bool
	 */
	public static function is_google_css( $src ): bool {
		if ( ! is_string( $src ) || '' === $src ) {
			return false;
		}
		if ( str_starts_with( $src, '//' ) ) {
			$src = 'https:' . $src;
		}
		$parts = wp_parse_url( $src );
		if ( ! is_array( $parts ) ) {
			return false;
		}
		$host = strtolower( (string) ( $parts['host'] ?? '' ) );
		$path = (string) ( $parts['path'] ?? '' );
		return 'fonts.googleapis.com' === $host && 1 === preg_match( '#^/css2?$#', $path );
	}

	/**
	 * The stable key of a stylesheet address (scheme and `display=` do not make a new copy).
	 *
	 * @param string $src Stylesheet URL.
	 * @return string
	 */
	public static function key_for( string $src ): string {
		$src = (string) preg_replace( '#^(https?:)?//#i', '', $src );
		$src = (string) preg_replace( '#([?&])display=[^&]*&?#', '$1', $src );
		$src = rtrim( $src, '?&' );
		return substr( md5( strtolower( $src ) ), 0, 16 );
	}

	/**
	 * Rewrite a Google Fonts stylesheet to point at local copies.
	 *
	 * Pure: returns the rewritten CSS and the list of files to fetch. A `url()` that is not an
	 * `https://fonts.gstatic.com/` address is refused (the whole stylesheet is, so a half-local
	 * copy never ships), as is a stylesheet naming more than {@see MAX_FILES} files. Every
	 * `@font-face` gets `font-display: swap` when it names none.
	 *
	 * @param string $css      Stylesheet as Google served it.
	 * @param string $base_url URL of the folder the copy is served from, no trailing slash.
	 * @return array{css:string,files:array<string,string>}|null Files map local name => remote URL; null when refused.
	 */
	public static function rewrite_css( string $css, string $base_url ): ?array {
		if ( '' === trim( $css ) || strlen( $css ) > self::MAX_CSS_BYTES || false !== stripos( $css, '@import' ) ) {
			return null;
		}
		$files   = array();
		$refused = false;
		$out     = preg_replace_callback(
			'#url\(\s*([\'"]?)([^\'")]+)\1\s*\)#i',
			static function ( array $m ) use ( &$files, &$refused, $base_url ): string {
				$url = trim( $m[2] );
				if ( 1 !== preg_match( '#^https://fonts\.gstatic\.com/[A-Za-z0-9/_\-.]+\.(woff2|woff|ttf|otf)$#', $url, $ext ) ) {
					$refused = true;
					return $m[0];
				}
				$name           = substr( md5( $url ), 0, 20 ) . '.' . strtolower( $ext[1] );
				$files[ $name ] = $url;
				return 'url(' . $base_url . '/' . $name . ')';
			},
			$css
		);
		if ( $refused || ! is_string( $out ) || array() === $files || count( $files ) > self::MAX_FILES ) {
			return null;
		}
		$out = (string) preg_replace_callback(
			'#@font-face\s*\{([^}]*)\}#i',
			static function ( array $m ): string {
				if ( false !== stripos( $m[1], 'font-display' ) ) {
					return $m[0];
				}
				return '@font-face {' . rtrim( $m[1] ) . "\n  font-display: swap;\n}";
			},
			$out
		);
		return array(
			'css'   => $out,
			'files' => $files,
		);
	}

	/**
	 * Serve the local copy when it exists; otherwise queue one copy and keep Google's address.
	 *
	 * @param mixed $src Stylesheet URL.
	 * @return mixed
	 */
	public static function swap_src( $src ) {
		if ( ! self::is_google_css( $src ) ) {
			return $src;
		}
		$key   = self::key_for( (string) $src );
		$map   = get_option( self::OPTION, array() );
		$local = is_array( $map ) ? (string) ( $map[ $key ] ?? '' ) : '';
		$up    = wp_upload_dir( null, false );
		if ( '' !== $local && empty( $up['error'] ) && is_readable( trailingslashit( (string) $up['basedir'] ) . $local ) ) {
			return set_url_scheme( trailingslashit( (string) $up['baseurl'] ) . $local );
		}
		$abs = str_starts_with( (string) $src, '//' ) ? 'https:' . $src : (string) $src;
		$abs = set_url_scheme( $abs, 'https' );
		if ( false === wp_next_scheduled( self::CRON_HOOK, array( $abs ) ) ) {
			wp_schedule_single_event( time() + 5, self::CRON_HOOK, array( $abs ) );
		}
		return $src;
	}

	/**
	 * With local fonts on, the browser no longer needs an early connection to Google's servers.
	 *
	 * @param array<int,mixed> $urls          Hint URLs.
	 * @param string           $relation_type Relation.
	 * @return array<int,mixed>
	 */
	public static function drop_google_hints( array $urls, string $relation_type ): array {
		if ( 'preconnect' !== $relation_type && 'dns-prefetch' !== $relation_type ) {
			return $urls;
		}
		$map = get_option( self::OPTION, array() );
		if ( ! is_array( $map ) || array() === $map ) {
			return $urls;
		}
		return array_values(
			array_filter(
				$urls,
				static function ( $u ): bool {
					$href = is_array( $u ) ? (string) ( $u['href'] ?? '' ) : (string) $u;
					return 1 !== preg_match( '#^(https?:)?//fonts\.(gstatic|googleapis)\.com/?$#i', $href );
				}
			)
		);
	}

	/**
	 * WP-Cron: copy one Google Fonts stylesheet and its font files to the uploads folder.
	 *
	 * @param string $src Absolute https stylesheet URL.
	 * @return bool Whether a local copy now exists.
	 */
	public static function localize( $src ): bool {
		if ( ! is_string( $src ) || ! self::is_google_css( $src ) ) {
			return false;
		}
		$key = self::key_for( $src );
		$up  = wp_upload_dir();
		if ( ! empty( $up['error'] ) ) {
			return false;
		}
		$rel = 'zinn-cache/fonts/' . $key;
		$dir = trailingslashit( (string) $up['basedir'] ) . $rel;
		$res = wp_safe_remote_get(
			$src,
			array(
				'timeout'             => 15,
				'user-agent'          => self::WOFF2_UA,
				'limit_response_size' => self::MAX_CSS_BYTES,
			)
		);
		if ( is_wp_error( $res ) || 200 !== (int) wp_remote_retrieve_response_code( $res ) ) {
			return false;
		}
		$plan = self::rewrite_css( (string) wp_remote_retrieve_body( $res ), set_url_scheme( trailingslashit( (string) $up['baseurl'] ) . $rel ) );
		if ( null === $plan || ! wp_mkdir_p( $dir ) ) {
			return false;
		}
		foreach ( $plan['files'] as $name => $url ) {
			$target = $dir . '/' . $name;
			if ( is_readable( $target ) ) {
				continue;
			}
			$font = wp_safe_remote_get(
				$url,
				array(
					'timeout'             => 20,
					'limit_response_size' => self::MAX_FONT_BYTES,
				)
			);
			$body = is_wp_error( $font ) ? '' : (string) wp_remote_retrieve_body( $font );
			if ( '' === $body || 200 !== (int) wp_remote_retrieve_response_code( $font ) || strlen( $body ) >= self::MAX_FONT_BYTES ) {
				return false;
			}
			if ( false === file_put_contents( $target, $body ) ) { // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- a binary written to our own uploads folder.
				return false;
			}
		}
		if ( false === file_put_contents( $dir . '/fonts.css', $plan['css'] ) ) { // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- see above.
			return false;
		}
		$map         = get_option( self::OPTION, array() );
		$map         = is_array( $map ) ? $map : array();
		$map[ $key ] = $rel . '/fonts.css';
		update_option( self::OPTION, $map, false );
		// Stored pages still name Google's stylesheet: refresh them, paced, so they pick up the copy.
		Refresh::arm( 'site-change' );
		return true;
	}

	/**
	 * Delete every local copy (switched off, or uninstalled).
	 *
	 * @return void
	 */
	public static function clear(): void {
		delete_option( self::OPTION );
		$up = wp_upload_dir( null, false );
		if ( ! empty( $up['error'] ) ) {
			return;
		}
		$root = trailingslashit( (string) $up['basedir'] ) . 'zinn-cache/fonts';
		if ( ! is_dir( $root ) ) {
			return;
		}
		$items = new \RecursiveIteratorIterator(
			new \RecursiveDirectoryIterator( $root, \FilesystemIterator::SKIP_DOTS ),
			\RecursiveIteratorIterator::CHILD_FIRST
		);
		foreach ( $items as $item ) {
			if ( $item->isDir() ) {
				rmdir( $item->getPathname() ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_rmdir -- our own folder.
			} else {
				wp_delete_file( $item->getPathname() );
			}
		}
		rmdir( $root ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_rmdir -- our own folder.
	}
}
