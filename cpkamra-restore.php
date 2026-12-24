<?php
/**
 * Plugin Name:       cpKamra Restore
 * Plugin URI:        https://github.com/CSB-IT/cpkamra-restore
 * Description:       Restores this site from the backups that your hosting provider makes with cpKamra on its cPanel server.
 * Version:           1.3.0
 * Requires at least: 5.3
 * Requires PHP:      7.4
 * Author:            CSB IT Bt.
 * Author URI:        https://www.csb-it.hu
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       cpkamra-restore
 * Domain Path:       /languages
 *
 * @package CPKamra
 */

defined( 'ABSPATH' ) || exit;

// Set with the header's Version and the readme's Stable tag by
// packaging/release/set-version.sh.
define( 'CPKAMRA_VERSION', '1.3.0' );
define( 'CPKAMRA_FILE', __FILE__ );

require __DIR__ . '/includes/autoload.php';

( new CPKamra\Plugin( __FILE__ ) )->register();
