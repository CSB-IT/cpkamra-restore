<?php
/**
 * The agent's routes for the backups that the plugin asks for.
 *
 * @package CPKamra
 */

namespace CPKamra\Backup;

defined( 'ABSPATH' ) || exit;

use CPKamra\Agent\Failure;
use CPKamra\Agent\Json;
use CPKamra\Agent\Socket;
use CPKamra\Site\Site;

/**
 * Every call throws a Failure when there is no usable answer.
 */
final class Backups {

	/** @var Socket */
	private $socket;
	/** @var Site */
	private $site;

	public function __construct( Socket $socket, Site $site ) {
		$this->socket = $socket;
		$this->site   = $site;
	}

	/**
	 * "Back up now": a backup of the account, which waits in the agent's
	 * queue then.
	 *
	 * @throws Failure When the agent does not take it.
	 */
	public function start(): void {
		$this->ask( array( 'trigger' => 'manual' ), Socket::TIMEOUT );
	}

	/**
	 * Ask for a backup before an update that waits for it.
	 *
	 * @param int $wait Seconds the update waits at most.
	 * @return array{wait:int,job:int} The seconds to wait for that job. 0: do not, as a backup from
	 *                                 just before covers the update, or an earlier wait led to none.
	 * @throws Failure When the agent does not take it.
	 */
	public function before_update( int $wait, float $timeout ): array {
		$json = $this->ask(
			array(
				'trigger'      => 'pre-update',
				'wait_seconds' => $wait,
			),
			$timeout
		);
		$job  = Json::number( Json::part( $json, 'job' ), 'id' );
		return array(
			'wait' => $job > 0 ? Json::number( $json, 'wait_seconds' ) : 0,
			'job'  => $job,
		);
	}

	/**
	 * The state of a job: queued, running, done, failed or canceled.
	 *
	 * @throws Failure When it cannot be read.
	 */
	public function job_state( int $job, float $timeout ): string {
		$json  = $this->socket->get( '/v1/u/wp/jobs/' . $job, $this->site->query(), $timeout );
		$state = Json::text( $json, 'state' );
		if ( '' === $state ) {
			throw new Failure( 'bad_response' );
		}
		return $state;
	}

	/**
	 * @param array<string,mixed> $more
	 * @return array<int|string,mixed>
	 * @throws Failure When the agent does not take it.
	 */
	private function ask( array $more, float $timeout ): array {
		return $this->socket->post( '/v1/u/wp/backup', $this->site->fields() + $more, $timeout );
	}
}
