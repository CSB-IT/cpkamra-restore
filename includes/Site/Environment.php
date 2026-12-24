<?php
/**
 * What the plugin needs to know about the WordPress it runs in, behind an
 * interface so that Roots runs without WordPress in the tests.
 *
 * @package CPKamra
 */

namespace CPKamra\Site;

defined( 'ABSPATH' ) || exit;

/**
 * The site's places.
 */
interface Environment {

	/** ABSPATH without the trailing slash. */
	public function abspath(): string;

	/** WP_CONTENT_DIR without the trailing slash. */
	public function content_dir(): string;

	/** Whether WordPress loads its wp-config.php from above ABSPATH. */
	public function config_above(): bool;

	/**
	 * Directories WordPress uses that may lie outside ABSPATH and the
	 * content directory.
	 *
	 * @return string[]
	 */
	public function other_dirs(): array;
}
