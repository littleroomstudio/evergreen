<?php
/**
 * Decisions, not options. Inspired by Trac ticket #58389 by
 * Jos Velasco and an offhanded comment on the fedi by Andy
 * Fragen.
 *
 * Plugin Name:        Evergreen
 * Plugin URI:         https://github.com/littleroomstudio/evergreen
 * GitHub Plugin URI:  https://github.com/littleroomstudio/evergreen
 * Update URI:         https://github.com/littleroomstudio/evergreen
 * Primary Branch:     main
 * Description:        Enables auto-updates for plugins by default when plugins are installed or activated.
 * Version:            1.1.0
 * Author:             Little Room
 * Author URI:         https://littleroom.studio
 * License:            GPL-3.0-or-later
 * License URI:        https://www.gnu.org/licenses/gpl-3.0.html
 * Requires PHP:       8.3
 * Requires at least:  6.0
 * Text Domain:        evergreen
 *
 * @package Evergreen
 */

declare( strict_types=1 );

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/*
 * Plugins Evergreen enrolled that the user has not touched since. Only these
 * are unenrolled on uninstall.
 */
const EVERGREEN_MANAGED_OPTION = 'evergreen_managed_plugins';

/*
 * Every plugin Evergreen has made a decision about. These are never enrolled
 * again, so a user who turns auto-updates off keeps them off.
 */
const EVERGREEN_SEEN_OPTION = 'evergreen_seen_plugins';

/**
 * Read a list of plugin files from a network-wide option.
 *
 * Core stores `auto_update_plugins` as a site option, so Evergreen's own
 * tracking lives alongside it. On single-site installs these fall back to
 * regular options.
 *
 * @param string $option Option name.
 * @return string[]
 */
function evergreen_get_list( string $option ): array {
	$value = get_site_option( $option, array() );

	return is_array( $value ) ? array_values( $value ) : array();
}

/**
 * Enable auto-updates for newly installed plugins.
 *
 * @param mixed $upgrader   Upgrader instance.
 * @param mixed $hook_extra Array of bulk item update data.
 */
function evergreen_install_plugin( mixed $upgrader, mixed $hook_extra ): void {
	if ( ! $upgrader instanceof Plugin_Upgrader || ! is_array( $hook_extra ) ) {
		return;
	}

	if ( 'install' !== ( $hook_extra['action'] ?? '' ) || 'plugin' !== ( $hook_extra['type'] ?? '' ) ) {
		return;
	}

	$plugin = $upgrader->plugin_info();

	if ( ! is_string( $plugin ) || '' === $plugin ) {
		return;
	}

	evergreen_enable_auto_update( $plugin );
}
add_action( 'upgrader_process_complete', 'evergreen_install_plugin', 10, 2 );

/**
 * Enable auto-updates for activated plugins, including network activations.
 *
 * @param string $plugin The plugin file.
 */
function evergreen_activate_plugin( string $plugin ): void {
	evergreen_enable_auto_update( $plugin );
}
add_action( 'activate_plugin', 'evergreen_activate_plugin', 10, 1 );

/**
 * Enable auto-updates for a plugin the first time Evergreen sees it.
 *
 * @param string $plugin The plugin file.
 */
function evergreen_enable_auto_update( string $plugin ): void {
	$seen    = evergreen_get_list( EVERGREEN_SEEN_OPTION );
	$managed = evergreen_get_list( EVERGREEN_MANAGED_OPTION );

	// Already decided once; respect whatever the user has done since.
	// Checking the managed list too covers sites upgraded from 1.0.0.
	if ( in_array( $plugin, $seen, true ) || in_array( $plugin, $managed, true ) ) {
		return;
	}

	$seen[] = $plugin;
	update_site_option( EVERGREEN_SEEN_OPTION, $seen );

	$auto_updates = evergreen_get_list( 'auto_update_plugins' );

	// The user already enabled it themselves, so it isn't Evergreen's to manage.
	if ( in_array( $plugin, $auto_updates, true ) ) {
		return;
	}

	$auto_updates[] = $plugin;
	update_site_option( 'auto_update_plugins', $auto_updates );

	$managed[] = $plugin;
	update_site_option( EVERGREEN_MANAGED_OPTION, $managed );
}

/**
 * Stop managing plugins once the user turns their auto-updates off.
 *
 * If the user later turns them back on, that is the user's setting, and
 * uninstalling Evergreen leaves it alone.
 *
 * @param string $option    Option name.
 * @param mixed  $value     New option value.
 * @param mixed  $old_value Old option value.
 */
function evergreen_sync_managed( string $option, mixed $value, mixed $old_value ): void {
	$removed = array_diff( (array) $old_value, (array) $value );

	if ( empty( $removed ) ) {
		return;
	}

	$managed = evergreen_get_list( EVERGREEN_MANAGED_OPTION );
	$dropped = array_intersect( $managed, $removed );

	if ( empty( $dropped ) ) {
		return;
	}

	update_site_option( EVERGREEN_MANAGED_OPTION, array_values( array_diff( $managed, $dropped ) ) );

	$seen = evergreen_get_list( EVERGREEN_SEEN_OPTION );
	update_site_option( EVERGREEN_SEEN_OPTION, array_values( array_unique( array_merge( $seen, $dropped ) ) ) );
}
add_action( 'update_site_option_auto_update_plugins', 'evergreen_sync_managed', 10, 3 );

/**
 * Forget deleted plugins so the tracking lists don't grow forever.
 *
 * Core leaves deleted plugins in `auto_update_plugins`, so Evergreen removes
 * the entries it added itself. A plugin that is deleted and later reinstalled
 * counts as a fresh install.
 *
 * @param string $plugin  The plugin file.
 * @param bool   $deleted Whether the plugin was deleted successfully.
 */
function evergreen_forget_plugin( string $plugin, bool $deleted ): void {
	if ( ! $deleted ) {
		return;
	}

	if ( in_array( $plugin, evergreen_get_list( EVERGREEN_MANAGED_OPTION ), true ) ) {
		$auto_updates = evergreen_get_list( 'auto_update_plugins' );

		if ( in_array( $plugin, $auto_updates, true ) ) {
			update_site_option( 'auto_update_plugins', array_values( array_diff( $auto_updates, array( $plugin ) ) ) );
		}
	}

	foreach ( array( EVERGREEN_MANAGED_OPTION, EVERGREEN_SEEN_OPTION ) as $option ) {
		$list = evergreen_get_list( $option );

		if ( in_array( $plugin, $list, true ) ) {
			update_site_option( $option, array_values( array_diff( $list, array( $plugin ) ) ) );
		}
	}
}
add_action( 'deleted_plugin', 'evergreen_forget_plugin', 10, 2 );

/**
 * Clean up on uninstall - remove auto-update entries for plugins managed by Evergreen.
 */
function evergreen_uninstall(): void {
	$managed = evergreen_get_list( EVERGREEN_MANAGED_OPTION );

	if ( ! empty( $managed ) ) {
		$auto_updates = evergreen_get_list( 'auto_update_plugins' );
		update_site_option( 'auto_update_plugins', array_values( array_diff( $auto_updates, $managed ) ) );
	}

	delete_site_option( EVERGREEN_MANAGED_OPTION );
	delete_site_option( EVERGREEN_SEEN_OPTION );
}
register_uninstall_hook( __FILE__, 'evergreen_uninstall' );
