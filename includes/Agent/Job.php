<?php
/**
 * One of the account's jobs, as GET /v1/u/wp/jobs/{id} shows it.
 *
 * @package CPKamra
 */

namespace CPKamra\Agent;

defined( 'ABSPATH' ) || exit;

use CPKamra\Site\Path;

/**
 * A restore, a download or a backup.
 */
final class Job {

	const QUEUED   = 'queued';
	const RUNNING  = 'running';
	const DONE     = 'done';
	const FAILED   = 'failed';
	const CANCELED = 'canceled';

	/** @var array<int|string,mixed> */
	private $json;

	/**
	 * @param array<int|string,mixed> $json
	 */
	private function __construct( array $json ) {
		$this->json = $json;
	}

	/**
	 * @param array<int|string,mixed> $json
	 * @throws Failure When it is no job.
	 */
	public static function from( array $json ): self {
		$job = new self( $json );
		if ( $job->id() < 1 || ! in_array( $job->state(), array( self::QUEUED, self::RUNNING, self::DONE, self::FAILED, self::CANCELED ), true ) ) {
			throw new Failure( 'bad_response' );
		}
		return $job;
	}

	public function id(): int {
		return Json::number( $this->json, 'id' );
	}

	public function state(): string {
		return Json::text( $this->json, 'state' );
	}

	public function finished(): bool {
		return ! in_array( $this->state(), array( self::QUEUED, self::RUNNING ), true );
	}

	/**
	 * Whether it ended without anything to look at: a job that is done can
	 * have the status "warning".
	 */
	public function clean(): bool {
		return self::DONE === $this->state() && in_array( Json::text( $this->json, 'status' ), array( '', 'ok' ), true );
	}

	public function is_backup(): bool {
		return 'backup' === Json::text( $this->json, 'kind' );
	}

	public function is_download(): bool {
		return 'download' === Json::text( $this->json, 'action' );
	}

	/**
	 * Whether it is the restore of a WordPress site.
	 */
	public function is_site_restore(): bool {
		return Json::WORDPRESS === Json::text( $this->json, 'type' );
	}

	/**
	 * Why it cannot start yet: "maintenance" (of the backups), "backup",
	 * Json::WordPress (the restore of another site), a word this plugin does
	 * not know, or ''.
	 */
	public function waiting(): string {
		return Json::text( $this->json, 'waiting' );
	}

	public function cancelable(): bool {
		return true === ( $this->json['cancelable'] ?? false );
	}

	/**
	 * Why it failed.
	 */
	public function error(): ?Text {
		return Text::from( $this->json['error'] ?? null );
	}

	/**
	 * What it did, one text after the other.
	 *
	 * @return Text[]
	 */
	public function messages(): array {
		return array_values( array_filter( array_map( array( Text::class, 'from' ), Json::part( $this->json, 'message' ) ) ) );
	}

	/**
	 * The name of a download's file in the downloads folder.
	 */
	public function file(): string {
		return Json::text( $this->json, 'file' );
	}

	/**
	 * The PHP files that a restore of a site wrote with other content or
	 * deleted; null when the agent has no full list (now).
	 *
	 * @return string[]|null
	 */
	public function changed_php(): ?array {
		$site = Json::part( $this->json, Json::WORDPRESS );
		if ( ! $this->finished() || true === ( $site['changed_php_more'] ?? false ) ) {
			return null;
		}
		$out = array();
		foreach ( array_filter( Json::part( $site, 'changed_php' ), 'is_string' ) as $hex ) {
			$out[] = Path::from_hex( $hex );
		}
		return array_values( array_filter( $out, 'strlen' ) );
	}
}
