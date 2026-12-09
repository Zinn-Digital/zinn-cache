<?php
/**
 * Smart automatic purging on content change.
 *
 * @package Zinn\Cache
 */

declare( strict_types=1 );

namespace Zinn\Cache;

defined( 'ABSPATH' ) || exit;

use WP_Post;
use WP_Comment;

/**
 * Wires WordPress content-change events to targeted cache purges.
 *
 * Post edits purge the post plus the listings it appears on; comment changes
 * purge the parent post; term edits purge the term archive; theme switches,
 * plugin (de)activations, core/plugin/theme upgrades, customizer saves, menu
 * saves and site-wide option changes purge everything. Every purge is dispatched
 * to the LiteSpeed layer and mirrored to the control-plane panel (so the
 * CDN/edge purges in step) via a signed webhook.
 */
final class Purge_Controller {

	/**
	 * Options whose value is rendered into EVERY page, so a change must purge everything.
	 *
	 * Measured on a live site (D19743): a customer changed the Site Title in Settings and
	 * every cached page kept the old title for the full public TTL — a week — because no
	 * purge hook fires on an option. Post edits were already covered; these were not, and
	 * neither the third-party LiteSpeed Cache plugin nor this plugin listened for them.
	 * `wp_update_nav_menu` is registered beside these for the same reason: a menu is on
	 * every page and is saved through neither a post nor an option this list can name.
	 *
	 * ⛔ Keep this a list of option NAMES and register from it in one loop — a second
	 * hand-typed `add_action` block is how a hook gets added to the docstring and not to
	 * the code (§2.24).
	 *
	 * @var string[]
	 */
	public const SITE_WIDE_OPTIONS = array(
		'blogname',
		'blogdescription',
		'permalink_structure',
		'show_on_front',
		'page_on_front',
		'page_for_posts',
		'posts_per_page',
		'sidebars_widgets',
	);

	/**
	 * LiteSpeed cache controller.
	 *
	 * @var Lscache
	 */
	private Lscache $lscache;

	/**
	 * Current, normalised plugin settings.
	 *
	 * @var array<string,mixed>
	 */
	private array $settings;

	/**
	 * Constructor.
	 *
	 * @param Lscache             $lscache  LiteSpeed cache controller.
	 * @param array<string,mixed> $settings Normalised settings from {@see Settings::get()}.
	 */
	public function __construct( Lscache $lscache, array $settings ) {
		$this->lscache  = $lscache;
		$this->settings = $settings;
	}

	/**
	 * Register WordPress hooks.
	 *
	 * @return void
	 */
	public function register(): void {
		/**
		 * Purge exactly what a plan names: `do_action( 'zinn_cache_purge_plan', array( 'urls' => …, 'tags' => …, 'purge_all' => … ) )`.
		 *
		 * An explicit request (Zinn® Cache Pro's WooCommerce stock and price changes, an object-cache
		 * flush), so it is honoured even when automatic purging is switched off.
		 */
		add_action( 'zinn_cache_purge_plan', array( $this, 'purge_plan' ), 10, 1 );
		/**
		 * Purge everything: `do_action( 'zinn_cache_purge_all' )`.
		 *
		 * ⛔ Nothing listened to this until 1.9.10 (W16, 2026-10-05). The settings screen's "Purge
		 * everything now" button and every deploy fired it, and it did nothing — measured on
		 * demo.zinnchat.com from WP-CLI: 2 pages before, 2 after, `has_action()` 0. Explicit, so
		 * honoured even when automatic purging is switched off.
		 */
		add_action( 'zinn_cache_purge_all', array( $this, 'purge_everything' ), 10, 0 );

		if ( empty( $this->settings['auto_purge_enabled'] ) ) {
			return;
		}

		add_action( 'save_post', array( $this, 'on_save_post' ), 10, 1 );
		add_action( 'wp_trash_post', array( $this, 'on_save_post' ), 10, 1 );
		add_action( 'transition_post_status', array( $this, 'on_status_change' ), 10, 3 );
		// `before_delete_post` fires while the row still exists, so the permalink
		// and post type can still be resolved (unlike `deleted_post`).
		add_action( 'before_delete_post', array( $this, 'on_save_post' ), 10, 1 );

		add_action( 'comment_post', array( $this, 'on_comment_change' ), 10, 1 );
		add_action( 'edit_comment', array( $this, 'on_comment_change' ), 10, 1 );
		add_action( 'trashed_comment', array( $this, 'on_comment_change' ), 10, 1 );
		// `delete_comment` fires before the row is removed, so the parent post is
		// still resolvable (unlike `deleted_comment`).
		add_action( 'delete_comment', array( $this, 'on_comment_change' ), 10, 1 );
		add_action( 'wp_set_comment_status', array( $this, 'on_comment_change' ), 10, 1 );

		add_action( 'created_term', array( $this, 'on_term_change' ), 10, 1 );
		add_action( 'edited_term', array( $this, 'on_term_change' ), 10, 1 );
		add_action( 'delete_term', array( $this, 'on_term_change' ), 10, 1 );

		// ⛔⛔ Each of these changes every page, and NONE of them empties the cache any more: they
		// arm the paced refresh (Refresh), which rebuilds the site a batch per minute. Emptying
		// at once sent every visitor to PHP together (zinnhub.com, 2026-10-22).
		add_action( 'switch_theme', array( $this, 'purge_all' ) );
		add_action( 'customize_save_after', array( $this, 'purge_all' ) );
		add_action( 'activated_plugin', array( $this, 'on_plugin_toggle' ) );
		add_action( 'deactivated_plugin', array( $this, 'on_plugin_toggle' ) );
		add_action( 'wp_update_nav_menu', array( $this, 'purge_all' ) );

		foreach ( self::site_wide_option_hooks() as $hook ) {
			add_action( $hook, array( $this, 'purge_all' ) );
		}

		if ( ! empty( $this->settings['purge_on_upgrade'] ) ) {
			add_action( 'upgrader_process_complete', array( $this, 'on_upgrade' ) );
		}
	}

	/**
	 * A plugin was activated or deactivated: refresh the site, paced.
	 *
	 * @return void
	 */
	public function on_plugin_toggle(): void {
		Refresh::arm( 'plugin' );
	}

	/**
	 * WordPress, a plugin or a theme was updated: refresh the site, paced. Never "purge everything".
	 *
	 * @return void
	 */
	public function on_upgrade(): void {
		Refresh::arm( 'update' );
	}

	/**
	 * Purge a plan handed to the `zinn_cache_purge_plan` action.
	 *
	 * @param mixed $plan `{purge_all?:bool, urls?:string[], tags?:string[]}`.
	 * @return void
	 */
	public function purge_plan( $plan ): void {
		if ( ! is_array( $plan ) ) {
			return;
		}
		if ( ! empty( $plan['purge_all'] ) ) {
			$this->dispatch( Purge_Planner::everything() );
			return;
		}
		$this->dispatch(
			Purge_Planner::targets(
				array_map( 'strval', (array) ( $plan['urls'] ?? array() ) ),
				array_map( 'strval', (array) ( $plan['tags'] ?? array() ) )
			)
		);
	}

	/**
	 * Purge a post and the listings it can appear on.
	 *
	 * @param int $post_id Post ID.
	 * @return void
	 */
	public function on_save_post( int $post_id ): void {
		if ( wp_is_post_autosave( $post_id ) || wp_is_post_revision( $post_id ) ) {
			return;
		}

		$post = get_post( $post_id );
		if ( ! $post instanceof WP_Post ) {
			return;
		}

		if ( ! self::is_public_status( (string) $post->post_status ) && 'trash' !== $post->post_status ) {
			return;
		}

		$this->dispatch( $this->plan_for_post( $post ) );
	}

	/**
	 * Could a visitor have seen a post in this status (so its cached pages may be out of date)?
	 *
	 * ⛔ Not a draft, pending or scheduled post: saving one changes nothing anybody can see, and
	 * purging the home page and archives for it emptied the cache on every "Save draft" (found on
	 * demo.pagebuildersandwich.com, 2026-10-05, where each demo visitor's draft copy cleared the
	 * home page: Zinn® Cache served MISS four requests in a row). Unpublishing is caught by
	 * {@see self::on_status_change()}.
	 *
	 * @param string $status Post status.
	 * @return bool
	 */
	public static function is_public_status( string $status ): bool {
		return in_array( $status, array( 'publish', 'private' ), true );
	}

	/**
	 * A post that was public and no longer is (unpublished, back to draft, scheduled again):
	 * its pages and lists still show it until they are purged.
	 *
	 * @param string  $new_status New status.
	 * @param string  $old_status Old status.
	 * @param WP_Post $post       Post.
	 * @return void
	 */
	public function on_status_change( string $new_status, string $old_status, $post ): void {
		if ( ! $post instanceof WP_Post || ! self::is_public_status( $old_status ) || self::is_public_status( $new_status ) || 'trash' === $new_status ) {
			return; // Trashing is purged by wp_trash_post, before the status changes.
		}
		$this->dispatch( $this->plan_for_post( $post ) );
	}

	/**
	 * Purge the post a changed comment belongs to.
	 *
	 * @param int $comment_id Comment ID.
	 * @return void
	 */
	public function on_comment_change( int $comment_id ): void {
		// ⛔ The customer's switch, read on the event it governs. A very busy comment section
		// otherwise clears the same page hundreds of times an hour, which costs more than
		// the stale comment it prevents.
		if ( empty( $this->settings['purge_on_comment'] ) ) {
			return;
		}

		$comment = get_comment( $comment_id );
		if ( ! $comment instanceof WP_Comment ) {
			return;
		}

		$post = get_post( (int) $comment->comment_post_ID );
		if ( $post instanceof WP_Post ) {
			$this->dispatch( $this->plan_for_post( $post ) );
		}
	}

	/**
	 * Purge a taxonomy term archive (and the site listings).
	 *
	 * @param int $term_id Term ID.
	 * @return void
	 */
	public function on_term_change( int $term_id ): void {
		$urls = array();
		$link = get_term_link( $term_id );
		if ( is_string( $link ) ) {
			$urls[] = $link;
		}
		$urls[] = home_url( '/' );

		$tags = array(
			Cache_Tags::term( $term_id ),
			Cache_Tags::archive(),
			Cache_Tags::home(),
			Cache_Tags::front_page(),
		);

		$this->dispatch( Purge_Planner::targets( $urls, $tags ) );
	}

	/**
	 * The `update_option_<name>` hooks that must purge everything.
	 *
	 * Derived from {@see self::SITE_WIDE_OPTIONS} so the list and the registration cannot
	 * disagree; the unit test calls this rather than reading the source.
	 *
	 * @return string[]
	 */
	public static function site_wide_option_hooks(): array {
		$hooks = array();
		foreach ( self::SITE_WIDE_OPTIONS as $option ) {
			$hooks[] = 'update_option_' . $option;
		}
		return $hooks;
	}

	/**
	 * Purge the entire cache.
	 *
	 * @return void
	 */
	public function purge_all(): void {
		$this->dispatch( Purge_Planner::everything() );
	}

	/**
	 * Purge the entire cache on an explicit request (the `zinn_cache_purge_all` action, the
	 * settings screen's button, `wp zinn-cache purge all`).
	 *
	 * @return void
	 */
	public function purge_everything(): void {
		$this->lscache->purge_all( 'manual' );
	}

	/**
	 * Purge exactly these addresses, at once and on every layer (the status screen's
	 * "Purge this address", `wp zinn-cache purge url`, the REST API, an AI agent).
	 *
	 * @param string[] $urls   Absolute URLs.
	 * @param string   $source Who asked.
	 * @return array<string,array{ok:int,failed:int,error:string}> Per server layer.
	 */
	public function purge_urls_now( array $urls, string $source = 'manual' ): array {
		$urls = Purge_Planner::normalize_urls( array_map( 'strval', $urls ) );
		if ( array() === $urls ) {
			return array();
		}
		return $this->dispatch( Purge_Planner::targets( $urls ), 'cli' === $source ? 'cli' : 'manual' );
	}

	/**
	 * Purge one post's pages and the listings it can appear on, whatever its status
	 * (`wp zinn-cache purge post <id>`).
	 *
	 * @param int $post_id Post ID.
	 * @return bool False when there is no such post.
	 */
	public function purge_post( int $post_id ): bool {
		$post = get_post( $post_id );
		if ( ! $post instanceof WP_Post ) {
			return false;
		}
		$this->dispatch( $this->plan_for_post( $post ) );
		return true;
	}

	/**
	 * Build the purge plan for a single post.
	 *
	 * @param WP_Post $post Post being changed.
	 * @return array{purge_all:bool,urls:string[],tags:string[]}
	 */
	private function plan_for_post( WP_Post $post ): array {
		$post_id = (int) $post->ID;

		// WPML: the home page of the post's own language too (each language has its own address).
		// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WPML's own documented filters.
		$wpml_languages = apply_filters( 'wpml_active_languages', null, array( 'skip_missing' => 0 ) );
		$wpml_details   = apply_filters( 'wpml_post_language_details', null, $post_id );
		// phpcs:enable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound
		$post_language = is_array( $wpml_details ) && isset( $wpml_details['language_code'] ) ? (string) $wpml_details['language_code'] : '';
		$urls          = Purge_Planner::home_urls( home_url( '/' ), $wpml_languages, $post_language );

		/**
		 * Extend the home pages purged when a post changes (a landing page, a language switcher home).
		 *
		 * @param string[] $home_urls Home page addresses about to be purged.
		 * @param int      $post_id   The post that changed.
		 */
		$extra = apply_filters( 'zinn_cache_post_change_home_urls', $urls, $post_id );
		$urls  = is_array( $extra ) ? array_values( array_filter( array_map( 'strval', $extra ) ) ) : $urls;

		$permalink = get_permalink( $post_id );
		if ( is_string( $permalink ) ) {
			$urls[] = $permalink;
		}

		$archive = get_post_type_archive_link( (string) $post->post_type );
		if ( is_string( $archive ) ) {
			$urls[] = $archive;
		}

		// A server cache (nginx, Varnish, Cloudflare) purges by address, not by tag, so the lists
		// the post appears on are named too: its categories, tags and other terms, and its author.
		foreach ( get_object_taxonomies( (string) $post->post_type, 'objects' ) as $taxonomy ) {
			if ( empty( $taxonomy->public ) ) {
				continue;
			}
			$terms = get_the_terms( $post_id, (string) $taxonomy->name );
			foreach ( is_array( $terms ) ? $terms : array() as $term ) {
				$link = get_term_link( $term );
				if ( is_string( $link ) ) {
					$urls[] = $link;
				}
			}
		}
		if ( post_type_supports( (string) $post->post_type, 'author' ) && (int) $post->post_author > 0 ) {
			$urls[] = get_author_posts_url( (int) $post->post_author );
		}

		$tags = Cache_Tags::for_post_change( $post_id, (string) $post->post_type );

		return Purge_Planner::targets( $urls, $tags );
	}

	/**
	 * Dispatch a purge plan to LiteSpeed and mirror it to the panel.
	 *
	 * @param array{purge_all:bool,urls:string[],tags:string[]} $plan   Purge plan.
	 * @param string                                            $source Who asked (see Lscache::dispatch()).
	 * @return array<string,array<string,mixed>> What each cache layer answered.
	 */
	private function dispatch( array $plan, string $source = 'auto' ): array {
		if ( Purge_Planner::is_empty( $plan ) ) {
			return array();
		}

		$results = $this->lscache->dispatch( $plan, $source );

		/**
		 * Fires after the plugin has dispatched a cache purge.
		 *
		 * @param array{purge_all:bool,urls:string[],tags:string[]} $plan The purge plan that was dispatched.
		 */
		do_action( 'zinn_cache_purged', $plan );

		$this->notify_panel( $plan );
		return $results;
	}

	/**
	 * Mirror a purge to the control-plane panel via a signed, non-blocking webhook.
	 *
	 * Configured through the `ZINN_CACHE_PANEL_URL` and `ZINN_CACHE_PANEL_SECRET`
	 * constants (set per-site in the deploy footprint). Absent config = no-op, so
	 * the plugin works standalone.
	 *
	 * @param array{purge_all:bool,urls:string[],tags:string[]} $plan Purge plan.
	 * @return void
	 */
	private function notify_panel( array $plan ): void {
		if ( ! defined( 'ZINN_CACHE_PANEL_URL' ) || ! defined( 'ZINN_CACHE_PANEL_SECRET' ) ) {
			return;
		}

		$url    = (string) constant( 'ZINN_CACHE_PANEL_URL' );
		$secret = (string) constant( 'ZINN_CACHE_PANEL_SECRET' );
		if ( '' === $url || '' === $secret ) {
			return;
		}

		$payload = (string) wp_json_encode(
			array(
				'site'      => home_url( '/' ),
				'purge_all' => $plan['purge_all'],
				'urls'      => $plan['urls'],
				'tags'      => $plan['tags'],
				'at'        => time(),
			)
		);

		$timestamp = (string) time();
		$signature = hash_hmac( 'sha256', $timestamp . "\n" . $payload, $secret );

		wp_remote_post(
			$url,
			array(
				'timeout'  => 2,
				'blocking' => false,
				'headers'  => array(
					'Content-Type'           => 'application/json',
					'X-Zinn-Cache-Timestamp' => $timestamp,
					'X-Zinn-Cache-Signature' => 'sha256=' . $signature,
				),
				'body'     => $payload,
			)
		);
	}
}
