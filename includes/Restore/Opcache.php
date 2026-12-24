<?php
/**
 * PHP's opcode cache around a restore.
 *
 * The agent writes PHP files from outside PHP. A file with another time is
 * compiled again after opcache.revalidate_freq seconds; one with the same
 * time and other content never is, and with opcache.validate_timestamps=0
 * none is. So every changed file is invalidated by itself, whatever its
 * time says. The whole cache is never reset: under PHP-FPM it can belong to
 * other accounts too.
 *
 * @package CPKamra
 */

namespace CPKamra\Restore;

defined( 'ABSPATH' ) || exit;

use CPKamra\Site\Path;

/**
 * The settings of the cache, and invalidation file by file.
 */
final class Opcache {

	/** Compiled files whose list still fits into the memory of a visitor's request. */
	const MAX_SCRIPTS = 20000;

	/**
	 * What the agent cannot know and has to: the settings can differ from
	 * site to site. Without a cache they say that every change is seen.
	 *
	 * @return array{validate_timestamps:bool,revalidate_freq:int,restrict_api:string}
	 */
	public static function settings(): array {
		$on = (bool) ini_get( 'opcache.enable' );
		return array(
			'validate_timestamps' => ! $on || (bool) ini_get( 'opcache.validate_timestamps' ),
			'revalidate_freq'     => $on ? max( 0, (int) ini_get( 'opcache.revalidate_freq' ) ) : 0,
			'restrict_api'        => $on ? (string) ini_get( 'opcache.restrict_api' ) : '',
		);
	}

	/**
	 * Whether there is a cache that this site may change.
	 */
	public static function allowed(): bool {
		return (bool) ini_get( 'opcache.enable' ) && self::invalidate( __FILE__ );
	}

	/**
	 * Whether there is one that it may not change (opcache.restrict_api, or
	 * disable_functions).
	 */
	public static function blocked(): bool {
		return (bool) ini_get( 'opcache.enable' ) && ! self::allowed();
	}

	/**
	 * Forget the compiled copy of $file. A file that is gone has one too.
	 *
	 * @return bool False when PHP may not do it (opcache.restrict_api).
	 */
	public static function invalidate( string $file ): bool {
		return function_exists( 'opcache_invalidate' ) && @opcache_invalidate( $file, true ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- warns when opcache.restrict_api forbids the call
	}

	/**
	 * Forget every compiled file below $roots.
	 *
	 * @param string[] $roots
	 * @return bool False when PHP does not say which files it has, or has so
	 *              many (of other accounts) that the list needs too much memory.
	 */
	public static function invalidate_below( array $roots ): bool {
		$status = self::status( false );
		if ( '' !== (string) ini_get( 'opcache.file_cache' ) || ( $status['opcache_statistics']['num_cached_scripts'] ?? self::MAX_SCRIPTS ) >= self::MAX_SCRIPTS ) {
			return false; // what is only in the file cache is not on the list
		}
		$status = self::status( true );
		if ( ! isset( $status['scripts'] ) ) {
			return false;
		}
		foreach ( array_keys( $status['scripts'] ) as $file ) {
			foreach ( $roots as $root ) {
				if ( Path::inside( (string) $file, $root ) ) {
					self::invalidate( (string) $file );
					break;
				}
			}
		}
		return true;
	}

	/**
	 * @return array<string,mixed> Empty when PHP does not say.
	 */
	private static function status( bool $scripts ): array {
		$status = function_exists( 'opcache_get_status' ) ? @opcache_get_status( $scripts ) : false; // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- as in invalidate()
		return is_array( $status ) ? $status : array();
	}
}
