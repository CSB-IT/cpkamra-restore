<?php
/**
 * One backup of the site: its files and its database, as the agent paired
 * them (GET /v1/u/wp/points and points/{id}).
 *
 * @package CPKamra
 */

namespace CPKamra\Agent;

defined( 'ABSPATH' ) || exit;

/**
 * A backup point.
 */
final class Point {

	/** The form of the agent's snapshot ids. */
	const ID = '/^[0-9a-f]{8,64}$/D';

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
	 * @throws Failure When it is no point.
	 */
	public static function from( array $json ): self {
		$point = new self( $json );
		if ( 1 !== preg_match( self::ID, $point->id() ) || 0 === $point->time() || ( '' === $point->files() && '' === $point->database() ) ) {
			throw new Failure( 'bad_response' );
		}
		return $point;
	}

	public function id(): string {
		return Json::text( $this->json, 'id' );
	}

	public function time(): int {
		return Json::time( $this->json['time'] ?? null );
	}

	/**
	 * The snapshot with its files; '' when it has none.
	 */
	public function files(): string {
		return Json::text( Json::part( $this->json, 'files' ), 'snapshot' );
	}

	/**
	 * When the files were saved.
	 */
	public function files_time(): int {
		return Json::time( Json::part( $this->json, 'files' )['time'] ?? null );
	}

	/**
	 * Bytes of the account's whole home directory in that snapshot, not of
	 * the site alone; 0: not said.
	 */
	public function home_size(): int {
		return Json::number( Json::part( $this->json, 'files' ), 'size' );
	}

	/**
	 * The snapshot with its database; '' when it has none.
	 */
	public function database(): string {
		return Json::text( Json::part( $this->json, 'database' ), 'snapshot' );
	}

	public function database_size(): int {
		return Json::number( Json::part( $this->json, 'database' ), 'size' );
	}

	/**
	 * What is wrong with it: the files and the database may not belong
	 * together.
	 */
	public function warning(): ?Text {
		return Text::from( $this->json['warning'] ?? null );
	}

	/**
	 * "before_update", "during_update" or ''.
	 */
	public function label(): string {
		return Json::text( $this->json, 'label' );
	}

	/**
	 * The WordPress in its files; '' when they have none in this folder, or
	 * the point comes from the list, which does not say.
	 */
	public function wordpress(): string {
		return Json::text( Json::part( $this->json, Json::WORDPRESS ), 'version' );
	}

	/**
	 * The oldest PHP that WordPress says it needs; '' when it does not say.
	 */
	public function required_php(): string {
		return Json::text( Json::part( $this->json, Json::WORDPRESS ), 'required_php' );
	}

	/**
	 * The WordPress that is there now.
	 */
	public function wordpress_now(): string {
		return Json::text( Json::part( $this->json, 'wordpress_now' ), 'version' );
	}
}
