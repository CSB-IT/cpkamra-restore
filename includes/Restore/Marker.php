<?php
/**
 * The agent's sign that a restore has changed this site: the file .restored
 * in the plugin's folder. The agent writes from outside PHP, so it can clear
 * neither the object cache, which holds the options of the replaced
 * database, nor PHP's opcode cache. The first web request that finds the
 * sign does both, whoever sends it. Cron and WP-CLI before it clear the
 * object cache: from there they would write the options of before the restore
 * into the database.
 *
 * It runs inside a visitor's request: it prints nothing, no error leaves
 * it, and it takes a few seconds at most, once after a restore.
 *
 * @package CPKamra
 */

namespace CPKamra\Restore;

defined( 'ABSPATH' ) || exit;

use CPKamra\Agent\Api;
use CPKamra\Agent\Failure;

/**
 * Finds the sign and does its work.
 */
final class Marker {

	const NAME = '.restored';

	/** Seconds for a walk through the site's folders. */
	const WALK = 5;

	/** @var string */
	private $file;
	/** @var bool */
	private $web;

	/**
	 * @param bool|null $web Whether this PHP has the opcode cache of the
	 *                       site's visitors; null: find out.
	 */
	public function __construct( string $plugin_dir, ?bool $web = null ) {
		$this->file = $plugin_dir . '/' . self::NAME;
		$this->web  = $web ?? ! ( in_array( PHP_SAPI, array( 'cli', 'phpdbg' ), true ) || wp_doing_cron() );
	}

	/**
	 * Whether there is work for this request. This is all that a request
	 * costs when there is none.
	 */
	public function waits(): bool {
		return file_exists( $this->file );
	}

	/**
	 * Take the sign, clear the caches and remove it. WP-CLI and cron, where
	 * PHP has another opcode cache than the site's visitors or none, leave it
	 * for a web request.
	 *
	 * @param callable():Api      $api   Called only when the agent has to be asked.
	 * @param callable():string[] $roots The site's folders.
	 */
	public function work( callable $api, callable $roots ): void {
		try {
			if ( ! $this->web ) {
				wp_cache_flush();
				return;
			}
			$jobs = $this->take();
			if ( null === $jobs ) {
				return;
			}
			wp_cache_flush();
			self::opcache( $jobs, $api, $roots );
		} catch ( \Throwable $e ) {
			unset( $e ); // the visitor's page matters more, and there is nobody to tell
		}
	}

	/**
	 * Only one request can rename the sign away. What a request that was
	 * killed at this work left behind goes with it.
	 *
	 * @return int[]|null The jobs it names; null when another request has it.
	 */
	private function take(): ?array {
		foreach ( (array) glob( $this->file . '-*' ) as $left ) {
			wp_delete_file( (string) $left );
		}
		$mine = $this->file . '-' . bin2hex( random_bytes( 8 ) );
		if ( ! @rename( $this->file, $mine ) ) { // phpcs:ignore WordPress.WP.AlternativeFunctions.rename_rename, WordPress.PHP.NoSilencedErrors.Discouraged -- has to be one step that only one request can win; WP_Filesystem copies when it cannot, and the loser's warning means nothing
			return null;
		}
		$ids = (string) file_get_contents( $mine, false, null, 0, 4096 ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- a small local file of the plugin's own folder
		wp_delete_file( $mine );
		return array_values( array_filter( array_map( 'intval', explode( "\n", $ids ) ) ) );
	}

	/**
	 * Every compiled file of the site when PHP says which it has: that needs
	 * no agent, whose list is there only once the job has ended. Else the
	 * files of that list, else all PHP files there are.
	 *
	 * @param int[]               $jobs
	 * @param callable():Api      $api
	 * @param callable():string[] $roots
	 */
	private static function opcache( array $jobs, callable $api, callable $roots ): void {
		if ( ! Opcache::allowed() ) {
			return;
		}
		$dirs = $roots();
		if ( Opcache::invalidate_below( $dirs ) ) {
			return;
		}
		try {
			$files = array();
			foreach ( $jobs as $id ) {
				$changed = $api()->job( $id )->changed_php();
				if ( null === $changed ) {
					$files = null;
					break;
				}
				$files = array_merge( $files, $changed );
			}
		} catch ( Failure $e ) {
			$files = null;
		}
		if ( null === $files || ! $jobs ) {
			self::walk( $dirs );
			return;
		}
		array_map( array( Opcache::class, 'invalidate' ), $files );
	}

	/**
	 * @param string[] $dirs
	 */
	private static function walk( array $dirs ): void {
		$end = time() + self::WALK;
		foreach ( $dirs as $dir ) {
			$tree = new \RecursiveIteratorIterator(
				new \RecursiveDirectoryIterator( $dir, \FilesystemIterator::SKIP_DOTS | \FilesystemIterator::CURRENT_AS_PATHNAME ),
				\RecursiveIteratorIterator::LEAVES_ONLY,
				\RecursiveIteratorIterator::CATCH_GET_CHILD
			);
			foreach ( $tree as $path ) {
				if ( time() > $end ) {
					return;
				}
				if ( 1 === preg_match( '/\.(?:php|phtml|inc)$/Di', $path ) ) {
					Opcache::invalidate( $path );
				}
			}
		}
	}
}
