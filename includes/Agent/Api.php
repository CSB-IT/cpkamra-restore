<?php
/**
 * The agent's routes for WordPress sites, /v1/u/wp/, for one site.
 *
 * @package CPKamra
 */

namespace CPKamra\Agent;

defined( 'ABSPATH' ) || exit;

use CPKamra\Site\Site;

/**
 * One method for each route the Restore and Settings screens use. All of them throw a
 * Failure when there is no usable answer.
 */
final class Api {

	/**
	 * Seconds for an answer that may need a look into the backups, which can
	 * be on another server. Only the Restore screen waits this long.
	 */
	const TIMEOUT = 30.0;
	/** Bytes of a folder's list: the agent lists up to 10,000 entries. */
	const MAX_FOLDER = 16777216;
	/** Bytes of a job: a restore's lists the PHP files that it changed. */
	const MAX_JOB = 4194304;

	/** @var Socket */
	private $socket;
	/** @var Site */
	private $site;

	public function __construct( Socket $socket, Site $site ) {
		$this->socket = $socket;
		$this->site   = $site;
	}

	/**
	 * What the agent makes of the site. The other calls then name the site
	 * by the folders it answered.
	 */
	public function site( float $timeout = self::TIMEOUT ): SiteInfo {
		$info       = SiteInfo::from( $this->socket->get( '/v1/u/wp/site', $this->site->query(), $timeout ) );
		$this->site = $this->site->with_roots( $info->roots() );
		return $info;
	}

	/**
	 * The site's backups, newest first.
	 *
	 * @return Point[]
	 */
	public function points( float $timeout = self::TIMEOUT ): array {
		return array_map( array( Point::class, 'from' ), Json::parts( $this->socket->get( '/v1/u/wp/points', $this->site->query(), $timeout ), 'points' ) );
	}

	/**
	 * One of them, with the WordPress in it.
	 */
	public function point( string $id ): Point {
		return Point::from( $this->socket->get( '/v1/u/wp/points/' . $id, $this->site->query(), self::TIMEOUT ) );
	}

	/**
	 * What a folder of the site holds in a backup.
	 *
	 * @param string $snapshot A Point's files().
	 * @return Entry[]
	 */
	public function browse( string $snapshot, string $path ): array {
		$query = $this->site->query() + array(
			'snapshot' => $snapshot,
			'path'     => bin2hex( $path ),
		);
		return Entry::all( $this->socket->get( '/v1/u/wp/browse', $query, self::TIMEOUT, self::MAX_FOLDER ) );
	}

	/**
	 * Queue a restore.
	 *
	 * @param array<string,mixed> $request Everything but the site.
	 */
	public function restore( array $request ): Job {
		return $this->started( '/v1/u/wp/restore', $request );
	}

	/**
	 * Queue the download of a file or folder, or of the database when $path
	 * is ''.
	 */
	public function download( string $snapshot, string $path ): Job {
		$request = '' === $path ? array( 'type' => 'database' ) : array(
			'type'     => 'files',
			'path_hex' => bin2hex( $path ),
		);
		return $this->started( '/v1/u/wp/download', $request + array( 'snapshot' => $snapshot ) );
	}

	/**
	 * A job that was made for this site, or a backup of the account. The
	 * agent knows no other for it.
	 */
	public function job( int $id ): Job {
		return Job::from( $this->socket->get( '/v1/u/wp/jobs/' . $id, $this->site->query(), Socket::TIMEOUT, self::MAX_JOB ) );
	}

	public function cancel( int $id ): void {
		$this->socket->post( '/v1/u/wp/jobs/' . $id . '/cancel', $this->site->fields() );
	}

	/**
	 * @param array<string,mixed> $request
	 */
	private function started( string $route, array $request ): Job {
		return Job::from( Json::part( $this->socket->post( $route, $this->site->fields() + $request, self::TIMEOUT ), 'job' ) );
	}
}
