<?php
/**
 * Quick actions on the WordPress dashboard: empty the cache, start or stop the paced refresh.
 *
 * @package Zinn\Cache
 */

declare( strict_types = 1 );

namespace Zinn\Cache;

defined( 'ABSPATH' ) || exit;

/**
 * A "Zinn® Cache" box in the dashboard's side column (rival gap: WP Rocket 3.24.4 Quick Actions).
 *
 * ⭐ It is a TOOL, not a promotion: no offer, no link off the site, no upsell — the cross-sell
 * widget is a separate thing this plugin does not show (`Zinn_Cache_Promo::DASHBOARD_WIDGET`).
 * Every button is a POST to admin-post.php, nonce- and capability-checked, and runs the same
 * code the settings screen, the admin bar and WP-CLI use: the purge function the plugin wires
 * in, and {@see Refresh::arm()} / {@see Refresh::stop()} (the paced refresh is this plugin's
 * preload: it rebuilds every page a batch per minute instead of emptying the cache at once).
 * WordPress's own Screen Options lets an administrator hide the box.
 */
final class Dashboard_Widget {

	/** Dashboard widget id. */
	public const ID = 'zinn_cache_quick_actions';

	/** The admin-post action and the nonce action. */
	public const ACTION = 'zinn_cache_dash_action';

	/** Query argument naming the action that just ran (display only). */
	public const DONE_ARG = 'zinn_cache_dash';

	/** Capability needed to see and use the box (the settings screen's). */
	public const CAPABILITY = 'manage_options';

	/** The operations a button may ask for. Anything else is refused. */
	public const OPS = array( 'purge', 'refresh_start', 'refresh_stop' );

	/**
	 * Purges everything.
	 *
	 * @var callable():void
	 */
	private $purge_all;

	/**
	 * Starts the paced refresh.
	 *
	 * @var callable():void
	 */
	private $refresh_start;

	/**
	 * Stops the paced refresh.
	 *
	 * @var callable():void
	 */
	private $refresh_stop;

	/**
	 * Wire the purge and refresh functions in.
	 *
	 * @param callable():void      $purge_all     Purge everything ({@see Purge_Controller::purge_everything()}).
	 * @param callable():void|null $refresh_start Start the paced refresh (default {@see Refresh::arm()}).
	 * @param callable():void|null $refresh_stop  Stop it (default {@see Refresh::stop()}).
	 */
	public function __construct( callable $purge_all, ?callable $refresh_start = null, ?callable $refresh_stop = null ) {
		$this->purge_all     = $purge_all;
		$this->refresh_start = $refresh_start ?? static function (): void {
			Refresh::arm( 'manual' );
		};
		$this->refresh_stop  = $refresh_stop ?? array( Refresh::class, 'stop' );
	}

	/**
	 * Register the hooks (admin requests only).
	 *
	 * @return void
	 */
	public function register(): void {
		add_action( 'wp_dashboard_setup', array( $this, 'add' ) );
		add_action( 'admin_post_' . self::ACTION, array( $this, 'handle' ) );
		add_action( 'admin_notices', array( $this, 'notice' ) );
	}

	/**
	 * Add the box to the side column, for users who may manage the cache.
	 *
	 * @return void
	 */
	public function add(): void {
		if ( ! current_user_can( self::CAPABILITY ) ) {
			return;
		}
		wp_add_dashboard_widget(
			self::ID,
			/* translators: the plugin's name; Zinn® is a trade mark and is not translated. */
			__( 'Zinn® Cache — quick actions', 'zinn-cache' ),
			array( $this, 'render' ),
			null,
			null,
			'side',
			'high'
		);
	}

	/**
	 * The buttons to show, in order, for the current refresh state.
	 *
	 * @param bool $refresh_running Whether a paced refresh is running.
	 * @return array<int,array{op:string,label:string,help:string,primary:bool}>
	 */
	public static function buttons( bool $refresh_running ): array {
		$out   = array(
			array(
				'op'      => 'purge',
				'label'   => __( 'Empty the cache now', 'zinn-cache' ),
				'help'    => __( 'Discards every cached page at once. Pages are cached again as visitors open them.', 'zinn-cache' ),
				'primary' => true,
			),
		);
		$out[] = $refresh_running
			? array(
				'op'      => 'refresh_stop',
				'label'   => __( 'Stop the refresh', 'zinn-cache' ),
				'help'    => __( 'The paced refresh is running. Stopping it leaves the remaining pages as they are.', 'zinn-cache' ),
				'primary' => false,
			)
			: array(
				'op'      => 'refresh_start',
				'label'   => __( 'Refresh every page', 'zinn-cache' ),
				'help'    => __( 'Rebuilds every page a batch per minute, newest first, so the site stays fast while it runs.', 'zinn-cache' ),
				'primary' => false,
			);
		return $out;
	}

	/**
	 * Render the box.
	 *
	 * @return void
	 */
	public function render(): void {
		$state = Refresh::state();
		echo '<div class="zinn-cache-quick">';
		if ( null !== $state ) {
			printf(
				'<p>%s</p>',
				esc_html(
					sprintf(
						/* translators: %d: pages refreshed so far. */
						_n( 'Paced refresh running: %d page refreshed so far.', 'Paced refresh running: %d pages refreshed so far.', (int) ( $state['done'] ?? 0 ), 'zinn-cache' ),
						(int) ( $state['done'] ?? 0 )
					)
				)
			);
		}
		foreach ( self::buttons( null !== $state ) as $button ) {
			echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" style="margin-block-end:12px">';
			echo '<input type="hidden" name="action" value="' . esc_attr( self::ACTION ) . '" />';
			echo '<input type="hidden" name="op" value="' . esc_attr( $button['op'] ) . '" />';
			wp_nonce_field( self::ACTION );
			printf(
				'<button type="submit" class="button %1$s" data-op="%2$s">%3$s</button>',
				$button['primary'] ? 'button-primary' : 'button-secondary',
				esc_attr( $button['op'] ),
				esc_html( $button['label'] )
			);
			printf( '<p class="description">%s</p>', esc_html( $button['help'] ) );
			echo '</form>';
		}
		printf(
			'<p><a href="%1$s">%2$s</a></p>',
			esc_url( class_exists( \Zinn_Cache_Admin_UI::class ) ? \Zinn_Cache_Admin_UI::page_url() : admin_url( 'admin.php?page=zinn-admin-ui-zinn-cache' ) ),
			esc_html__( 'All cache settings', 'zinn-cache' )
		);
		echo '</div>';
	}

	/**
	 * A request may act only with a valid nonce AND the capability.
	 *
	 * @param string $nonce The request's nonce.
	 * @return bool
	 */
	public static function authorized( string $nonce ): bool {
		return current_user_can( self::CAPABILITY ) && false !== wp_verify_nonce( $nonce, self::ACTION );
	}

	/**
	 * Run one operation. An unknown one does nothing.
	 *
	 * @param string $op One of {@see self::OPS}.
	 * @return string What ran, or 'none'.
	 */
	public function run( string $op ): string {
		switch ( $op ) {
			case 'purge':
				( $this->purge_all )();
				return 'purge';
			case 'refresh_start':
				( $this->refresh_start )();
				return 'refresh_start';
			case 'refresh_stop':
				( $this->refresh_stop )();
				return 'refresh_stop';
			default:
				return 'none';
		}
	}

	/**
	 * The admin-post handler: check, act, back to the dashboard.
	 *
	 * @return void
	 */
	public function handle(): void {
		// phpcs:disable WordPress.Security.NonceVerification.Missing -- verified by self::authorized() before anything is used.
		$nonce = isset( $_POST['_wpnonce'] ) ? sanitize_text_field( wp_unslash( $_POST['_wpnonce'] ) ) : '';
		if ( ! self::authorized( $nonce ) ) {
			wp_die( esc_html__( 'You are not allowed to change the cache, or the form has expired. Reload the dashboard and try again.', 'zinn-cache' ), '', array( 'response' => 403 ) );
			return;
		}
		$op = isset( $_POST['op'] ) ? sanitize_key( wp_unslash( $_POST['op'] ) ) : '';
		// phpcs:enable WordPress.Security.NonceVerification.Missing
		$done = $this->run( in_array( $op, self::OPS, true ) ? $op : '' );
		wp_safe_redirect( add_query_arg( self::DONE_ARG, $done, admin_url( 'index.php' ) ) );
		exit;
	}

	/**
	 * The confirmation for an operation that just ran.
	 *
	 * @param string $done What ran.
	 * @return string '' when there is nothing to confirm.
	 */
	public static function notice_text( string $done ): string {
		return match ( $done ) {
			'purge'         => __( 'Zinn® Cache: the whole cache was emptied. Pages are cached again as visitors open them.', 'zinn-cache' ),
			'refresh_start' => __( 'Zinn® Cache: the paced refresh has started. Every page is rebuilt a batch per minute.', 'zinn-cache' ),
			'refresh_stop'  => __( 'Zinn® Cache: the paced refresh was stopped.', 'zinn-cache' ),
			default         => '',
		};
	}

	/**
	 * On the dashboard, the confirmation for the operation that just ran.
	 *
	 * @return void
	 */
	public function notice(): void {
		if ( ! current_user_can( self::CAPABILITY ) ) {
			return;
		}
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only display flag after a nonce-checked action.
		$done    = isset( $_GET[ self::DONE_ARG ] ) ? sanitize_key( wp_unslash( $_GET[ self::DONE_ARG ] ) ) : '';
		$message = self::notice_text( $done );
		if ( '' !== $message ) {
			printf( '<div class="notice notice-success is-dismissible"><p>%s</p></div>', esc_html( $message ) );
		}
	}
}
