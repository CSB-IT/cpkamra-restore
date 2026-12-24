<?php
/**
 * Whether the account can start a backup by itself now: the part
 * "backup_now" of GET /v1/u/info.
 *
 * @package CPKamra
 */

namespace CPKamra\Agent;

defined( 'ABSPATH' ) || exit;

/**
 * The numbers are the agent's; the plugin counts nothing.
 */
final class BackupNow {

	/** @var int */
	private $per_day;
	/** @var int */
	private $left;
	/** @var int */
	private $next;
	/** @var string */
	private $active;

	/**
	 * @param array<int|string,mixed> $json
	 */
	public function __construct( array $json ) {
		$this->per_day = Json::number( $json, 'per_day' );
		$this->left    = Json::number( $json, 'left' );
		$this->next    = Json::time( $json['next_at'] ?? null );
		$state         = Json::text( Json::part( $json, 'job' ), 'state' );
		$this->active  = in_array( $state, array( 'queued', 'running' ), true ) ? $state : '';
	}

	/**
	 * How many backups the account may start in 24 hours.
	 */
	public function per_day(): int {
		return $this->per_day;
	}

	/**
	 * How many of them are left.
	 */
	public function left(): int {
		return $this->left;
	}

	/**
	 * When the next one is possible, if none is left; 0: not said.
	 */
	public function next(): int {
		return $this->next;
	}

	/**
	 * The state of the account's backup that has not ended, whoever started
	 * it: "queued", "running" or "" for none.
	 */
	public function active(): string {
		return $this->active;
	}
}
