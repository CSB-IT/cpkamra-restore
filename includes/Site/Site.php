<?php
/**
 * This site as the agent is told about it: its folders, its database, the
 * server of that and the prefix of its tables.
 *
 * @package CPKamra
 */

namespace CPKamra\Site;

defined( 'ABSPATH' ) || exit;

/**
 * The part of a request that names the site.
 */
final class Site {

	/** @var string[] */
	private $roots;
	/** @var string */
	private $database;
	/** @var string */
	private $prefix;
	/** @var string */
	private $db_host;

	/**
	 * @param string[] $roots WordPress's own folder first.
	 */
	public function __construct( array $roots, string $database, string $prefix, string $db_host = '' ) {
		$this->roots    = $roots;
		$this->database = $database;
		$this->prefix   = $prefix;
		$this->db_host  = $db_host;
	}

	/**
	 * The running WordPress. On a network the tables of all its sites have
	 * the base prefix.
	 */
	public static function current( Roots $roots ): self {
		global $wpdb;
		return new self( $roots->roots(), defined( 'DB_NAME' ) ? (string) DB_NAME : '', (string) $wpdb->base_prefix, defined( 'DB_HOST' ) ? (string) DB_HOST : '' );
	}

	/**
	 * The same site with the folders the agent answered: their real paths.
	 *
	 * @param string[] $roots
	 */
	public function with_roots( array $roots ): self {
		return new self( $roots, $this->database, $this->prefix, $this->db_host );
	}

	/**
	 * @return string[]
	 */
	public function roots(): array {
		return $this->roots;
	}

	/**
	 * The parameters of a GET request.
	 *
	 * @return array<string,string|string[]>
	 */
	public function query(): array {
		return array_filter(
			array(
				'root'    => array_map( 'bin2hex', $this->roots ),
				'db'      => $this->database,
				'prefix'  => $this->prefix,
				'db_host' => $this->db_host,
			)
		);
	}

	/**
	 * The fields of a POST request.
	 *
	 * @return array<string,string|string[]>
	 */
	public function fields(): array {
		return array_filter(
			array(
				'roots'    => array_map( 'bin2hex', $this->roots ),
				'database' => $this->database,
				'prefix'   => $this->prefix,
				'db_host'  => $this->db_host,
			)
		);
	}
}
