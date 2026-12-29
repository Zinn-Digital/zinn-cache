<?php
/**
 * Uninstall cleanup, run by the licensing SDK's `after_uninstall` action.
 *
 * ⛔ There is no uninstall.php: Freemius refuses an upload that contains one (HTTP 400
 * `uninstall_script`), because WordPress runs that file INSTEAD of the SDK's own uninstall hook.
 *
 * @package Zinn\Cache
 */

declare( strict_types=1 );

defined( 'ABSPATH' ) || exit;

/**
 * Whether the plugin with this main file is still on the site, switched on or not.
 *
 * ⛔ The file itself is looked at: when both are deleted in one go, WordPress still lists the first
 * one from its memory while the second is being removed.
 *
 * @param string $main_file Name of the plugin's main file.
 * @return bool
 */
function zinn_cache_is_installed( string $main_file ): bool {
	if ( ! function_exists( 'get_plugins' ) ) {
		require_once ABSPATH . 'wp-admin/includes/plugin.php';
	}
	foreach ( array_keys( get_plugins() ) as $plugin ) {
		if ( basename( (string) $plugin ) === $main_file && is_file( WP_PLUGIN_DIR . '/' . $plugin ) ) {
			return true;
		}
	}
	return false;
}

/**
 * Run a clean-up on this site, or on every site of a network.
 *
 * @param callable $clean What to run.
 * @return void
 */
function zinn_cache_on_each_site( callable $clean ): void {
	if ( ! is_multisite() ) {
		$clean();
		return;
	}
	$sites = get_sites(
		array(
			'fields' => 'ids',
			'number' => 0,
		)
	);
	foreach ( $sites as $site ) {
		switch_to_blog( (int) $site );
		$clean();
		restore_current_blog();
	}
}

/**
 * Remove the plugin's drop-ins (only ours), its .htaccess block, the disk cache and the settings.
 *
 * What serves pages always goes. The settings and the history stay while Zinn® Cache Pro is still
 * installed: Pro works with them, and this plugin finds them again when it is put back.
 *
 * @return void
 */
function zinn_cache_uninstall(): void {
	( new Zinn\Cache\Object_Cache( Zinn\Cache\Settings::get() ) )->disable();
	Zinn\Cache\Htaccess::remove();
	Zinn\Cache\Page_Cache::uninstall();

	$zinn_cache_options = array(
		Zinn\Cache\Settings::OPTION,
		Zinn\Cache\Server\Probe::OPTION,
		Zinn\Cache\Server\Server_Cache::QUEUE_OPTION,
		Zinn\Cache\Server\Server_Cache::LOG_OPTION,
		Zinn\Cache\Refresh::OPTION,
		Zinn\Cache\Activity::OPTION,
		Zinn\Cache\Review_Prompt::OPTION,
		'zinn_cache_scorecard',
		'zinn_cache_setup_preset',
		'zinn_cache_settings_schema',
		'zinn_cache_link_scan_state',
		'zinn_cache_local_fonts',
	);
	// The licensed add-on's own settings, left when it was deleted first.
	$zinn_cache_pro_options = array(
		'zinn_cache_pro_settings',
		'zinn_cache_pro_health_last',
		'zinn_cache_pro_profile',
		'zinn_cache_pro_settings_schema',
		'zinn_cache_pro_log',
	);
	$zinn_cache_pro_stays   = zinn_cache_is_installed( 'zinn-cache-pro.php' );
	if ( ! $zinn_cache_pro_stays ) {
		delete_site_option( 'zinn_cache_network_cloudflare_token' );
	}
	zinn_cache_on_each_site(
		static function () use ( $zinn_cache_options, $zinn_cache_pro_options, $zinn_cache_pro_stays ): void {
			Zinn\Cache\Local_Fonts::clear();
			// Switching off on a network clears the main site only; the others are cleared here.
			array_map( 'wp_unschedule_hook', array( 'zinn_cache_probe', 'zinn_cache_probe_once', 'zinn_cache_refresh_tick', 'zinn_cache_link_scan', 'zinn_cache_localize_font', 'zinn_cache_server_purge' ) );
			if ( ! $zinn_cache_pro_stays ) {
				array_map( 'delete_option', array_merge( $zinn_cache_options, $zinn_cache_pro_options ) );
			}
		}
	);
}
