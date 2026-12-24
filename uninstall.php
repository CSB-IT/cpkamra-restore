<?php
/**
 * Removes what cpKamra Restore stored: its one option, on every site of a
 * multisite. The backups are the hosting provider's and are not touched.
 *
 * @package CPKamra
 */

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;
defined( 'ABSPATH' ) || exit;

require __DIR__ . '/includes/autoload.php';

if ( is_multisite() ) {
	foreach ( get_sites(
		array(
			'fields' => 'ids',
			'number' => 0,
		)
	) as $cpkamra_site ) {
		switch_to_blog( (int) $cpkamra_site );
		delete_option( CPKamra\Admin\SettingsPage::OPTION );
		restore_current_blog();
	}
	unset( $cpkamra_site );
} else {
	delete_option( CPKamra\Admin\SettingsPage::OPTION );
}
