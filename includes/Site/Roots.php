<?php
/**
 * The directories that make up the site's files: ABSPATH, and a content
 * directory outside it as a second root. A plugins, mu-plugins or uploads
 * directory outside both is not part of the site here: it is reported as
 * left out. A wp-config.php above ABSPATH belongs to the site but is no root,
 * as the rest of that directory is not the site's.
 *
 * Paths are real ones: /home and public_html may be links, and the agent
 * compares them with the account's home.
 *
 * @package CPKamra
 */

namespace CPKamra\Site;

defined( 'ABSPATH' ) || exit;

/**
 * The site's roots.
 */
final class Roots {

	/** @var string[] */
	private $roots;
	/** @var string[] */
	private $left_out = array();
	/** @var bool */
	private $config_above;
	/** @var string */
	private $content = '';

	public function __construct( Environment $env ) {
		$abspath            = self::real( $env->abspath() );
		$this->roots        = array( $abspath );
		$this->config_above = $env->config_above();

		$content = self::real( $env->content_dir() );
		if ( ! Path::inside( $content, $abspath ) ) {
			if ( self::is_dir( $content ) && ! Path::inside( $abspath, $content ) ) {
				$this->roots[] = $content;
			} else {
				$this->left_out[] = $content;
			}
		}
		$this->content = $this->covers( $content ) ? $content : '';
		foreach ( $env->other_dirs() as $dir ) {
			$dir = '' === $dir ? '' : self::real( $dir );
			if ( '' !== $dir && self::is_dir( $dir ) && ! $this->covers( $dir ) && ! in_array( $dir, $this->left_out, true ) ) {
				$this->left_out[] = $dir;
			}
		}
	}

	/**
	 * ABSPATH first.
	 *
	 * @return string[]
	 */
	public function roots(): array {
		return $this->roots;
	}

	/**
	 * The content directory (wp-content, or whatever WP_CONTENT_DIR names);
	 * '' when it is not in the roots.
	 */
	public function content(): string {
		return $this->content;
	}

	/**
	 * Whether the site's wp-config.php lies one level above ABSPATH.
	 */
	public function config_above(): bool {
		return $this->config_above;
	}

	/**
	 * Directories that WordPress uses outside the roots.
	 *
	 * @return string[]
	 */
	public function left_out(): array {
		return $this->left_out;
	}

	/**
	 * The roots that are not below the account's home directory; the agent
	 * restores nothing there.
	 *
	 * @return string[]
	 */
	public function outside( string $home ): array {
		$home = rtrim( $home, '/' );
		$home = '' === $home ? '' : self::real( $home ); // realpath( '' ) is the current directory
		return array_values(
			array_filter(
				$this->roots,
				static function ( string $root ) use ( $home ): bool {
					return '' === $home || $root === $home || ! Path::inside( $root, $home );
				}
			)
		);
	}

	private function covers( string $dir ): bool {
		foreach ( $this->roots as $root ) {
			if ( Path::inside( $dir, $root ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * $path with its links resolved, or as it is when it cannot be.
	 */
	private static function real( string $path ): string {
		$real = @realpath( $path ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- warns when open_basedir leaves the path out
		return false === $real ? $path : $real;
	}

	private static function is_dir( string $path ): bool {
		return @is_dir( $path ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- as in real()
	}
}
