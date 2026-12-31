<?php
/**
 * What the agent is asked to restore, and what stands against it. The agent
 * checks everything again; this is for saying it before the button.
 *
 * @package CPKamra
 */

namespace CPKamra\Restore;

defined( 'ABSPATH' ) || exit;

use CPKamra\Admin\Choice;
use CPKamra\Agent\Messages;
use CPKamra\Agent\Point;
use CPKamra\Agent\SiteInfo;
use CPKamra\Site\Path;
use CPKamra\Site\Roots;
use CPKamra\Site\WpEnvironment;

/**
 * The order for one backup of this site.
 */
final class Order {

	const EVERYTHING = 'everything';
	const FILES      = 'files';
	const DATABASE   = 'database';
	const PATHS      = 'paths';

	/** @var SiteInfo */
	private $site;
	/** @var Point */
	private $point;
	/** @var string the plugin's main file */
	private $plugin;

	public function __construct( SiteInfo $site, Point $point, string $plugin ) {
		$this->site   = $site;
		$this->point  = $point;
		$this->plugin = $plugin;
	}

	/**
	 * Why $scope cannot be restored from this backup, for people; '' when it
	 * can.
	 *
	 * @param string[] $paths For PATHS.
	 */
	public function problem( string $scope, array $paths = array() ): string {
		if ( ! in_array( $scope, array( self::EVERYTHING, self::FILES, self::DATABASE, self::PATHS ), true ) ) {
			return __( 'Choose what to restore.', 'cpkamra-restore' );
		}
		$needs = array( 'restore' );
		if ( self::EVERYTHING === $scope || self::DATABASE === $scope ) {
			$needs[] = 'database';
		}
		foreach ( $needs as $what ) {
			if ( ! $this->site->can( $what ) ) {
				$reason = $this->site->reason( $what );
				return null === $reason ? __( 'cpKamra does not offer this for this site.', 'cpkamra-restore' ) : Messages::render( $reason );
			}
		}
		if ( in_array( 'database', $needs, true ) && '' === $this->point->database() ) {
			return __( 'This backup does not hold the database of this site.', 'cpkamra-restore' );
		}
		if ( self::DATABASE === $scope ) {
			return '';
		}
		if ( '' === $this->point->files() ) {
			return __( 'This backup does not hold the files of this site.', 'cpkamra-restore' );
		}
		return self::PATHS === $scope ? $this->paths_problem( $paths ) : $this->core_problem();
	}

	/**
	 * Whether $scope puts back another WordPress than the one that is there.
	 */
	public function changes_core( string $scope ): bool {
		return in_array( $scope, array( self::EVERYTHING, self::FILES ), true ) && $this->other_core();
	}

	/**
	 * Whether the backup has another WordPress than the site.
	 */
	public function other_core(): bool {
		return '' !== $this->point->wordpress() && $this->point->wordpress() !== $this->point->wordpress_now();
	}

	/**
	 * Why the WordPress of the backup cannot be put back. One of the branch
	 * that the site has runs on this PHP, whatever the table says: it does so
	 * now.
	 */
	private function core_problem(): string {
		if ( '' === $this->point->wordpress() ) {
			return __( 'The files of this backup have no WordPress in the folder of this site, so only single files and folders can be restored from them.', 'cpkamra-restore' );
		}
		return Compat::same_branch( $this->point->wordpress(), $this->point->wordpress_now() )
			? ''
			: Compat::problem( $this->point->wordpress(), PHP_VERSION, $this->point->required_php() );
	}

	/**
	 * What may go wrong when the WordPress of the backup is put back, for
	 * people; '' when nothing is known of it.
	 */
	public function core_warning(): string {
		return Compat::same_branch( $this->point->wordpress(), $this->point->wordpress_now() )
			? ''
			: Compat::warning( $this->point->wordpress(), PHP_VERSION );
	}

	/**
	 * @param string[] $paths
	 */
	private function paths_problem( array $paths ): string {
		if ( ! $paths ) {
			return __( 'Tick at least one file or folder.', 'cpkamra-restore' );
		}
		if ( count( $paths ) > Choice::MAX ) {
			/* translators: %s: number of files and folders */
			return sprintf( __( 'These are too many: choose at most %s files and folders at once, or a folder that holds them.', 'cpkamra-restore' ), number_format_i18n( Choice::MAX ) );
		}
		foreach ( $paths as $path ) {
			$stays = $this->stays( $path );
			if ( '' !== $stays ) {
				return Path::below( $path, $this->site->roots() ) . ': ' . $stays;
			}
		}
		return '';
	}

	/**
	 * Why the file or folder $path cannot be restored by itself; '' when it
	 * can. $other_site: the agent said that it is another site.
	 */
	public function stays( string $path, bool $other_site = false ): string {
		$roots = $this->site->roots();
		$in    = false;
		foreach ( $roots as $root ) {
			$in = $in || ( $path !== $root && Path::inside( $path, $root ) );
		}
		if ( ! $in ) {
			return __( 'This is not a part of this site.', 'cpkamra-restore' );
		}
		if ( self::is_config( $path ) ) {
			return __( 'Stays as it is: it holds the present access to the database.', 'cpkamra-restore' );
		}
		if ( Path::inside( $path, (string) realpath( dirname( $this->plugin ) ) ) ) {
			return __( 'Stays as it is: this plugin runs the restore.', 'cpkamra-restore' );
		}
		if ( $other_site || $this->in_other_site( $path ) ) {
			return __( 'Stays as it is: this is another site.', 'cpkamra-restore' );
		}
		if ( '' === $this->point->wordpress() && $this->is_core( $path ) ) {
			return __( 'Part of WordPress, which this backup does not have in the folder of this site.', 'cpkamra-restore' );
		}
		if ( $this->other_core() && $this->is_core( $path ) ) {
			/* translators: %s: WordPress version */
			return sprintf( __( 'Part of WordPress %s, another version than the one of the site: it can only come back with all files.', 'cpkamra-restore' ), $this->point->wordpress() );
		}
		return '';
	}

	/**
	 * Whether the agent gives $path as a download: never the access to the
	 * database, and nothing of another site.
	 */
	public function downloads( string $path ): bool {
		return $this->site->can( 'download' ) && ! self::is_config( $path ) && ! $this->in_other_site( $path );
	}

	/**
	 * A wp-config.php in any folder: the agent never restores one, nor gives
	 * it as a download.
	 */
	private static function is_config( string $path ): bool {
		return '/wp-config.php' === strrchr( $path, '/' );
	}

	/**
	 * Whether $path is in another site: the agent does not list what is in it.
	 */
	public function in_other_site( string $path ): bool {
		foreach ( array_keys( $this->site->other_sites() ) as $other ) {
			if ( Path::inside( $path, (string) $other ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * wp-admin, wp-includes and the PHP files right in WordPress's folder.
	 */
	private function is_core( string $path ): bool {
		$root = $this->site->roots()[0];
		return Path::inside( $path, $root . '/wp-admin' ) || Path::inside( $path, $root . '/wp-includes' )
			|| ( dirname( $path ) === $root && 1 === preg_match( '/\.php$/Di', $path ) );
	}

	/**
	 * The fields of POST /v1/u/wp/restore, without those that name the site.
	 *
	 * @param string[] $paths For PATHS.
	 * @return array<string,mixed>
	 */
	public function request( string $scope, array $paths = array() ): array {
		$basename = plugin_basename( $this->plugin );
		$request  = array(
			'scope'           => $scope,
			'plugin_dir'      => bin2hex( dirname( $this->plugin ) ),
			'plugin_basename' => $basename,
			'config_above'    => ( new WpEnvironment() )->config_above(),
			'opcache'         => Opcache::settings(),
		);
		if ( self::DATABASE !== $scope ) {
			$request['files_snapshot'] = $this->point->files();
		}
		if ( self::PATHS === $scope ) {
			$request['paths_hex'] = array_map( 'bin2hex', $paths );
			return $request;
		}
		if ( self::FILES !== $scope ) {
			$request['db_snapshot'] = $this->point->database();
		}
		if ( self::DATABASE !== $scope && $this->site->takes_content_dir() ) {
			// all files of a backup without this folder would empty it
			$content = ( new Roots( new WpEnvironment() ) )->content();
			if ( '' !== $content ) {
				$request['content_dir'] = bin2hex( $content );
			}
		}
		// what keeps this plugin active in the restored database
		$request['network_active']    = is_multisite() && array_key_exists( $basename, (array) get_site_option( 'active_sitewide_plugins', array() ) );
		$request['blog_id']           = get_current_blog_id();
		$request['allow_core_change'] = $this->changes_core( $scope ); // confirmed before
		return $request;
	}
}
