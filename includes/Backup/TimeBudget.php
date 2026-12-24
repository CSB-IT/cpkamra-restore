<?php
/**
 * How long an update may wait for its backup within PHP's own time limit
 * (max_execution_time): the update itself must still end before PHP kills the
 * request.
 *
 * @package CPKamra
 */

namespace CPKamra\Backup;

defined( 'ABSPATH' ) || exit;

/**
 * The arithmetic; the limit, the clock and set_time_limit() are passed in.
 */
final class TimeBudget {

	/** Seconds the update keeps at least of a limit that cannot be raised. */
	const UPDATE_MIN = 10.0;
	/** Seconds the update gets at least when the limit is raised. */
	const UPDATE_RAISED = 300;

	/**
	 * The seconds to wait of $want, under a limit of $limit seconds (0: none).
	 * The limit is raised to the wait and then the time the update had; when
	 * the host does not allow that, the wait leaves half of the limit to the
	 * update.
	 *
	 * @param callable():float   $elapsed Seconds of the limit that are used.
	 * @param callable(int):bool $raise   Sets the limit anew, from now on; false when the host refuses.
	 */
	public static function wait( float $want, int $limit, callable $elapsed, callable $raise ): float {
		if ( $want <= 0 ) {
			return 0.0;
		}
		if ( $limit <= 0 || $raise( (int) ceil( $want ) + max( $limit, self::UPDATE_RAISED ) ) ) {
			return $want;
		}
		return max( 0.0, min( $want, $limit - $elapsed() - max( self::UPDATE_MIN, $limit / 2 ) ) );
	}

	/**
	 * set_time_limit(), where the host has it.
	 */
	public static function raise( int $seconds ): bool {
		return function_exists( 'set_time_limit' ) && @set_time_limit( $seconds ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged, Squiz.PHP.DiscouragedFunctions.Discouraged -- the update must not die of the wait for its backup; when refused, the wait keeps within the limit
	}

	/**
	 * Seconds since WordPress started.
	 */
	public static function elapsed(): float {
		return microtime( true ) - (float) ( $GLOBALS['timestart'] ?? microtime( true ) );
	}
}
