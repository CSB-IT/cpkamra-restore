<?php
/**
 * Who may use the plugin, and on which site of a multisite network.
 *
 * @package CPKamra
 */

namespace CPKamra;

defined( 'ABSPATH' ) || exit;

/**
 * The one check behind every screen, action and route.
 */
final class Access {

	/**
	 * Whether the plugin works on the current site. The sites of a network
	 * share their files and tables, so only the main site of the main
	 * network has it; on every other site the plugin does nothing.
	 */
	public static function site_supported(): bool {
		return ! is_multisite() || ( is_main_site() && is_main_network() );
	}

	/**
	 * The capability every screen and action needs. On a network a restore
	 * replaces the files and tables of all its sites: super admins only.
	 */
	public static function cap(): string {
		return is_multisite() ? 'manage_network_options' : 'manage_options';
	}

	/**
	 * Whether the current user may use the plugin here.
	 */
	public static function allowed(): bool {
		return self::site_supported() && current_user_can( self::cap() );
	}
}
