<?php
/**
 * The Environment of the running WordPress.
 *
 * @package CPKamra
 */

namespace CPKamra\Site;

defined( 'ABSPATH' ) || exit;

/**
 * WordPress environment.
 */
final class WpEnvironment implements Environment {

	public function abspath(): string {
		return rtrim( ABSPATH, '/' );
	}

	public function content_dir(): string {
		return rtrim( WP_CONTENT_DIR, '/' );
	}

	/**
	 * As wp-load.php decides it: ../wp-config.php when ABSPATH has none and
	 * the parent is not another WordPress (no wp-settings.php there).
	 */
	public function config_above(): bool {
		$parent = dirname( $this->abspath() );
		return ! file_exists( ABSPATH . 'wp-config.php' ) && @file_exists( $parent . '/wp-config.php' ) && ! @file_exists( $parent . '/wp-settings.php' ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- open_basedir may leave the parent out, and then warns
	}

	public function other_dirs(): array {
		$uploads = wp_upload_dir( null, false );
		return array(
			rtrim( WP_PLUGIN_DIR, '/' ),
			rtrim( WPMU_PLUGIN_DIR, '/' ),
			isset( $uploads['basedir'] ) ? rtrim( (string) $uploads['basedir'], '/' ) : '',
		);
	}
}
