<?php
/**
 * A backup before an automatic update: asks the agent for one and waits for
 * it within a short bound. It never stops an update: whatever goes wrong (the
 * agent refuses or does not answer, the backup fails, the wait runs out), the
 * update goes ahead.
 *
 * It keeps nothing: what is stored on the site would be in that very backup
 * and come back with a restore. The agent knows whether a backup is from just
 * before, whether an earlier wait was killed, and whether the backup ended
 * before the update went ahead (otherwise it may hold a half-updated site,
 * and is never shown as one from before the update).
 *
 * WordPress-free: the clock and the sleep are passed in (PreUpdateHook is the
 * glue).
 *
 * @package CPKamra
 */

namespace CPKamra\Backup;

defined( 'ABSPATH' ) || exit;

use CPKamra\Agent\Failure;
use CPKamra\Agent\Refusal;
use CPKamra\Agent\Socket;

/**
 * The wait.
 */
final class PreUpdate {

	/** Seconds the whole of it may take. */
	const WAIT = 120.0;
	/** Seconds between two questions about the backup. */
	const POLL = 5.0;
	/** Seconds the last question may take. */
	const LAST = 1.0;

	const DONE        = 'done';         // the backup ended well before the update
	const FAILED      = 'failed';       // it failed, was canceled or is gone
	const TIMEOUT     = 'timeout';      // it did not end within the wait
	const NOT_WAITED  = 'not_waited';   // the agent said that there is nothing to wait for
	const NO_TIME     = 'no_time';      // PHP's time limit leaves none: nothing asked for
	const UNAVAILABLE = 'unavailable';  // the agent refused, or gave no answer

	/** @var Backups */
	private $backups;
	/** @var callable():float */
	private $now;
	/** @var callable(float):void */
	private $sleep;

	/**
	 * @param callable():float     $now   The clock, in seconds.
	 * @param callable(float):void $sleep Waits that many seconds.
	 */
	public function __construct( Backups $backups, callable $now, callable $sleep ) {
		$this->backups = $backups;
		$this->now     = $now;
		$this->sleep   = $sleep;
	}

	/**
	 * Ask and wait, $wait seconds at most for all of it.
	 *
	 * @return string One of the constants.
	 */
	public function run( float $wait ): string {
		$until = $this->now() + $wait;
		if ( $this->most( $until ) < 1 ) {
			return self::NO_TIME;
		}
		$answer = $this->ask( $until );
		if ( null === $answer ) {
			return self::UNAVAILABLE;
		}
		if ( $answer['wait'] < 1 ) {
			return self::NOT_WAITED;
		}
		return $this->wait_for( $answer['job'], $this->now() + $answer['wait'] );
	}

	/**
	 * Wait for the backup until $end. The whole time is waited unless the
	 * backup ends, also when the agent stops answering (it may be restarting,
	 * and goes on with the backup then): the agent takes a backup that ends
	 * within this time for one from before the update.
	 *
	 * @return string DONE, FAILED or TIMEOUT.
	 */
	private function wait_for( int $job, float $end ): string {
		do {
			call_user_func( $this->sleep, max( 0.0, min( self::POLL, $end - $this->now() ) ) );
			$left = $end - $this->now();
			try {
				$state = $this->backups->job_state( $job, max( self::LAST, min( Socket::TIMEOUT, $left ) ) );
			} catch ( Failure $e ) {
				$state = $e instanceof Refusal && 404 === $e->status() ? 'gone' : 'running';
			}
			if ( 'queued' !== $state && 'running' !== $state ) {
				return 'done' === $state ? self::DONE : self::FAILED;
			}
		} while ( $left > 0 );
		return self::TIMEOUT;
	}

	/**
	 * Ask for the backup. An agent that did not answer in time may have taken
	 * the request all the same: asked again it says so, and knows then that
	 * the update goes ahead.
	 *
	 * @return array{wait:int,job:int}|null As Backups::before_update(); null when there is no backup.
	 */
	private function ask( float $until ): ?array {
		for ( $most = $this->most( $until ), $tries = 2; $most > 0 && $tries > 0; $most = $this->most( $until ), $tries-- ) {
			try {
				$answer         = $this->backups->before_update( $most, Socket::TIMEOUT );
				$answer['wait'] = min( $most, $answer['wait'] );
				return $answer;
			} catch ( Failure $e ) {
				if ( 'timeout' !== $e->reason() ) {
					return null;
				}
			}
		}
		return null;
	}

	/**
	 * The seconds a backup can be waited for until $until, after the time
	 * that the request and the last question may take.
	 */
	private function most( float $until ): int {
		return (int) floor( $until - $this->now() - Socket::TIMEOUT - self::LAST );
	}

	private function now(): float {
		return (float) call_user_func( $this->now );
	}
}
