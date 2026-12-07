<?php
/**
 * Presets and the set-up wizard (ANS-128): one press sets the cache up for the kind of site it is.
 *
 * ⚖️ Owner answer [A128]: one release with lazy-loading, presets with a set-up wizard, local
 * fonts and a speed scorecard.
 *
 * ⛔⛔ **A PRESET ADDS, IT NEVER TAKES AWAY.** An exclusion the customer typed by hand is the
 * one thing a preset must not lose: a shop that excluded `/basket/` and then pressed "Shop"
 * would otherwise start caching its basket. Lists are merged (union), and only the scalar
 * switches a preset names are changed. `apply()` is pure so that rule is a test, not a hope.
 *
 * ⛔ **The shop preset excludes the cart, checkout and account pages BY THEIR REAL PATHS**
 * when WooCommerce knows them (a translated or renamed checkout is still excluded), and by the
 * WooCommerce defaults when it does not.
 *
 * @package Zinn\Cache
 */

declare( strict_types=1 );

namespace Zinn\Cache;

defined( 'ABSPATH' ) || exit;

/**
 * Site-kind presets: blog, shop, membership, brochure.
 */
final class Setup {

	/**
	 * Option holding the preset last applied ('' = the wizard has not been finished).
	 */
	public const DONE_OPTION = 'zinn_cache_setup_preset';

	/**
	 * The value stored when the customer chose to set things up by hand.
	 */
	public const SKIPPED = 'skipped';

	/**
	 * Every preset slug, in the order the wizard shows them.
	 *
	 * @return string[]
	 */
	public static function slugs(): array {
		return array( 'blog', 'shop', 'membership', 'brochure' );
	}

	/**
	 * The settings a preset sets. Lists are ADDED to the site's own; scalars replace.
	 *
	 * @param string   $preset     Preset slug.
	 * @param string[] $shop_paths Cart/checkout/account paths for the shop preset.
	 * @return array<string, mixed> Empty for an unknown preset.
	 */
	public static function preset( string $preset, array $shop_paths = array() ): array {
		// Every kind of site gains from these: nothing in them changes what a visitor sees.
		$common = array(
			'lscache_enabled'       => true,
			'cache_logged_out_only' => true,
			'auto_purge_enabled'    => true,
			'lazy_images'           => true,
			'lazy_iframes'          => true,
			'lazy_skip'             => 2,
			'local_fonts'           => true,
			'font_display_swap'     => true,
		);
		switch ( $preset ) {
			case 'blog':
				return $common + array(
					'lscache_ttl'      => 604800,
					'browser_ttl'      => 3600,
					'purge_on_comment' => true,
					'heartbeat_mode'   => 'reduce',
				);
			case 'shop':
				$paths = array() !== $shop_paths ? $shop_paths : array( '/cart/', '/checkout/', '/my-account/' );
				return $common + array(
					'lscache_ttl'     => 86400,
					'browser_ttl'     => 0,
					'heartbeat_mode'  => 'default',
					'exclude_uris'    => $paths,
					'exclude_cookies' => array( 'woocommerce_items_in_cart', 'woocommerce_cart_hash', 'wp_woocommerce_session_' ),
				);
			case 'membership':
				return $common + array(
					'lscache_ttl'    => 86400,
					'browser_ttl'    => 0,
					'heartbeat_mode' => 'default',
					'exclude_uris'   => array( '/account/', '/login/', '/register/', '/members/' ),
				);
			case 'brochure':
				return $common + array(
					'lscache_ttl'      => 2592000,
					'browser_ttl'      => 86400,
					'purge_on_comment' => true,
					'heartbeat_mode'   => 'off_front',
				);
		}
		return array();
	}

	/**
	 * The settings after a preset, from the settings before it. Pure.
	 *
	 * @param array<string, mixed> $current    The site's settings now.
	 * @param string               $preset     Preset slug.
	 * @param string[]             $shop_paths Cart/checkout/account paths (shop only).
	 * @return array<string, mixed>
	 */
	public static function apply( array $current, string $preset, array $shop_paths = array() ): array {
		$next = $current;
		foreach ( self::preset( $preset, $shop_paths ) as $key => $value ) {
			if ( is_array( $value ) ) {
				$mine         = isset( $current[ $key ] ) && is_array( $current[ $key ] ) ? $current[ $key ] : array();
				$next[ $key ] = array_values( array_unique( array_merge( $mine, $value ) ) );
				continue;
			}
			$next[ $key ] = $value;
		}
		return $next;
	}

	/**
	 * The keys a preset would change on this site, so the wizard can say so before the press.
	 *
	 * @param array<string, mixed> $current The site's settings now.
	 * @param array<string, mixed> $next    The settings after the preset.
	 * @return string[]
	 */
	public static function changed( array $current, array $next ): array {
		$keys = array();
		foreach ( $next as $key => $value ) {
			if ( ! array_key_exists( $key, $current ) || $current[ $key ] !== $value ) {
				$keys[] = (string) $key;
			}
		}
		return $keys;
	}

	/**
	 * The preset the wizard suggests for this site. Pure.
	 *
	 * @param string[] $active_plugins Active plugin basenames.
	 * @return string
	 */
	public static function suggest( array $active_plugins ): string {
		$shops   = array( 'woocommerce/', 'easy-digital-downloads/', 'wp-e-commerce/' );
		$members = array( 'memberpress/', 'paid-memberships-pro/', 'restrict-content', 'ultimate-member/', 'learndash', 'lifterlms/', 'tutor/' );
		foreach ( $active_plugins as $plugin ) {
			foreach ( $shops as $prefix ) {
				if ( 0 === strpos( (string) $plugin, $prefix ) ) {
					return 'shop';
				}
			}
		}
		foreach ( $active_plugins as $plugin ) {
			foreach ( $members as $prefix ) {
				if ( 0 === strpos( (string) $plugin, $prefix ) ) {
					return 'membership';
				}
			}
		}
		return 'blog';
	}

	/**
	 * The shop's own cart, checkout and account paths, from WooCommerce when it is active.
	 *
	 * @return string[]
	 */
	public static function shop_paths(): array {
		if ( ! function_exists( 'wc_get_page_id' ) ) {
			return array();
		}
		$paths = array();
		foreach ( array( 'cart', 'checkout', 'myaccount' ) as $page ) {
			$id = (int) wc_get_page_id( $page );
			if ( $id <= 0 ) {
				continue;
			}
			$path = (string) wp_parse_url( (string) get_permalink( $id ), PHP_URL_PATH );
			if ( '' !== $path ) {
				$paths[] = trailingslashit( $path );
			}
		}
		return $paths;
	}

	/**
	 * A preset's name and one line saying who it is for.
	 *
	 * @param string $preset Preset slug.
	 * @return array{0:string,1:string}
	 */
	public static function label( string $preset ): array {
		switch ( $preset ) {
			case 'shop':
				return array( __( 'Shop', 'zinn-cache' ), __( 'WooCommerce or another store: pages cache for a day; cart, checkout and account pages are never cached.', 'zinn-cache' ) );
			case 'membership':
				return array( __( 'Membership or courses', 'zinn-cache' ), __( 'Members sign in: signed-in visitors and account pages skip the cache; public pages cache for a day.', 'zinn-cache' ) );
			case 'brochure':
				return array( __( 'Brochure site', 'zinn-cache' ), __( 'Pages that rarely change: they cache for 30 days and browsers keep them for a day.', 'zinn-cache' ) );
		}
		return array( __( 'Blog or news', 'zinn-cache' ), __( 'Posts cache for a week and refresh when you publish or a comment arrives.', 'zinn-cache' ) );
	}

	/**
	 * A readable name for a setting a preset changes.
	 *
	 * @param string $key Settings key.
	 * @return string
	 */
	public static function setting_name( string $key ): string {
		$names = array(
			'lscache_enabled'       => __( 'Page cache', 'zinn-cache' ),
			'cache_logged_out_only' => __( 'Cache for visitors only', 'zinn-cache' ),
			'auto_purge_enabled'    => __( 'Refresh pages on update', 'zinn-cache' ),
			'lazy_images'           => __( 'Lazy-load images', 'zinn-cache' ),
			'lazy_iframes'          => __( 'Lazy-load embeds', 'zinn-cache' ),
			'lazy_skip'             => __( 'Images loaded at once', 'zinn-cache' ),
			'local_fonts'           => __( 'Local fonts', 'zinn-cache' ),
			'font_display_swap'     => __( 'Show text while fonts load', 'zinn-cache' ),
			'lscache_ttl'           => __( 'Page cache lifetime', 'zinn-cache' ),
			'browser_ttl'           => __( 'Browser cache lifetime', 'zinn-cache' ),
			'purge_on_comment'      => __( 'Refresh on new comments', 'zinn-cache' ),
			'heartbeat_mode'        => __( 'WordPress heartbeat', 'zinn-cache' ),
			'exclude_uris'          => __( 'Pages never cached', 'zinn-cache' ),
			'exclude_cookies'       => __( 'Cookies that skip the cache', 'zinn-cache' ),
		);
		return $names[ $key ] ?? $key;
	}

	/**
	 * Apply a preset to the live settings and remember it.
	 *
	 * @param string $preset Preset slug.
	 * @return array{kind:string,message:string}
	 */
	public static function run( string $preset ): array {
		if ( ! in_array( $preset, self::slugs(), true ) ) {
			return array(
				'kind'    => 'error',
				'message' => __( 'That preset does not exist.', 'zinn-cache' ),
			);
		}
		$current = Settings::get();
		$next    = self::apply( $current, $preset, self::shop_paths() );
		$changed = self::changed( $current, $next );
		Settings::save( $next );
		update_option( self::DONE_OPTION, $preset, false );
		list( $name ) = self::label( $preset );
		return array(
			'kind'    => 'success',
			/* translators: 1: preset name, 2: number of settings changed. */
			'message' => sprintf( _n( 'The %1$s preset is on: %2$d setting changed. Every setting stays yours to change on its tab.', 'The %1$s preset is on: %2$d settings changed. Every setting stays yours to change on its tab.', count( $changed ), 'zinn-cache' ), $name, count( $changed ) ),
		);
	}

	/**
	 * Mark the wizard finished without applying a preset.
	 *
	 * @return array{kind:string,message:string}
	 */
	public static function skip(): array {
		update_option( self::DONE_OPTION, self::SKIPPED, false );
		return array(
			'kind'    => 'success',
			'message' => __( 'Set-up skipped. Your settings are unchanged; the presets stay on the Set-up tab.', 'zinn-cache' ),
		);
	}

	/**
	 * Whether the first-run notice should show.
	 *
	 * @return bool
	 */
	public static function needs_wizard(): bool {
		return '' === (string) get_option( self::DONE_OPTION, '' );
	}

	/**
	 * The admin actions: one button per preset, plus skip.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	public static function actions(): array {
		// Literal ids, so the MCP coverage test (docs/plugins-overhaul/mcp-coverage-plugins.json) sees each one.
		$ids     = array(
			'blog'       => array( 'id' => 'zinn_cache_preset_blog' ),
			'shop'       => array( 'id' => 'zinn_cache_preset_shop' ),
			'membership' => array( 'id' => 'zinn_cache_preset_membership' ),
			'brochure'   => array( 'id' => 'zinn_cache_preset_brochure' ),
		);
		$actions = array();
		foreach ( self::slugs() as $slug ) {
			list( $name ) = self::label( $slug );
			$actions[]    = array(
				'id'       => $ids[ $slug ]['id'],
				'tab'      => 'setup',
				/* translators: %s: preset name, e.g. "Shop". */
				'label'    => sprintf( __( 'Use the %s preset', 'zinn-cache' ), $name ),
				'confirm'  => __( 'This changes the settings listed for this preset and keeps every exclusion you added. Continue?', 'zinn-cache' ),
				'callback' => static function () use ( $slug ): array {
					return Setup::run( $slug );
				},
			);
		}
		$actions[] = array(
			'id'       => 'zinn_cache_preset_skip',
			'tab'      => 'setup',
			'label'    => __( 'I will set it up myself', 'zinn-cache' ),
			'callback' => array( __CLASS__, 'skip' ),
		);
		return $actions;
	}

	/**
	 * The Set-up tab: the suggestion, then each preset with exactly what it would change here.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	public static function fields(): array {
		$current    = Settings::get();
		$suggestion = self::suggest( (array) get_option( 'active_plugins', array() ) );
		$applied    = (string) get_option( self::DONE_OPTION, '' );
		$html       = '<p>' . esc_html__( 'Pick the kind of site this is and Zinn® Cache sets itself up for it. A preset only adds exclusions, never removes yours, and every setting stays yours to change on its tab.', 'zinn-cache' ) . '</p>';
		if ( '' !== $applied && self::SKIPPED !== $applied ) {
			list( $name ) = self::label( $applied );
			/* translators: %s: preset name. */
			$html .= '<p><strong>' . esc_html( sprintf( __( 'In use: %s.', 'zinn-cache' ), $name ) ) . '</strong></p>';
		}
		$html .= '<ul class="zinn-setup-presets">';
		foreach ( self::slugs() as $slug ) {
			list( $name, $about ) = self::label( $slug );
			$changes              = self::changed( $current, self::apply( $current, $slug, self::shop_paths() ) );
			$html                .= '<li><strong>' . esc_html( $name ) . '</strong>';
			if ( $slug === $suggestion ) {
				$html .= ' <em>' . esc_html__( '(suggested for this site)', 'zinn-cache' ) . '</em>';
			}
			$html .= '<br>' . esc_html( $about ) . '<br>';
			if ( array() === $changes ) {
				$html .= esc_html__( 'Nothing would change: this site already matches.', 'zinn-cache' );
			} else {
				// ⛔ Not Zinn_Cache_Admin_UI::field_label(): it resolves every tab, this one
				// included, and would call back into this method for ever.
				$labels = array_map( array( __CLASS__, 'setting_name' ), $changes );
				/* translators: %s: comma-separated list of setting names. */
				$html .= esc_html( sprintf( __( 'Would change: %s.', 'zinn-cache' ), implode( ', ', $labels ) ) );
			}
			$html .= '</li>';
		}
		$html .= '</ul><p>' . esc_html__( 'Use the buttons under Tools below to apply one.', 'zinn-cache' ) . '</p>';
		return array(
			array(
				'type' => 'html',
				'html' => $html,
			),
		);
	}
}
