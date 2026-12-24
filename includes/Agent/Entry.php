<?php
/**
 * One file or folder in a backup (GET /v1/u/wp/browse).
 *
 * @package CPKamra
 */

namespace CPKamra\Agent;

defined( 'ABSPATH' ) || exit;

use CPKamra\Site\Path;

/**
 * An entry of a folder.
 */
final class Entry {

	/** @var string */
	private $path;
	/** @var array<int|string,mixed> */
	private $json;

	/**
	 * @param array<int|string,mixed> $json
	 */
	private function __construct( string $path, array $json ) {
		$this->path = $path;
		$this->json = $json;
	}

	/**
	 * The entries of an answer, in the agent's order: folders first.
	 *
	 * @param array<int|string,mixed> $json
	 * @return self[]
	 */
	public static function all( array $json ): array {
		$out = array();
		foreach ( Json::parts( $json, 'entries' ) as $entry ) {
			$path = Path::from_hex( Json::text( $entry, 'path_hex' ) );
			if ( '' !== $path ) {
				$out[] = new self( $path, $entry );
			}
		}
		return $out;
	}

	/**
	 * Its whole path, byte for byte.
	 */
	public function path(): string {
		return $this->path;
	}

	/**
	 * Its name for a page only.
	 */
	public function name(): string {
		return Path::printable( substr( (string) strrchr( $this->path, '/' ), 1 ) );
	}

	public function is_dir(): bool {
		return 'dir' === $this->type();
	}

	/**
	 * "dir", "file", "symlink" or another type of the backup's.
	 */
	public function type(): string {
		return Json::text( $this->json, 'type' );
	}

	/**
	 * Whether the agent found another site there, or a link to one.
	 */
	public function other_site(): bool {
		return true === ( $this->json['other_site'] ?? null );
	}

	public function size(): int {
		return Json::number( $this->json, 'size' );
	}

	public function time(): int {
		return Json::time( $this->json['mtime'] ?? null );
	}
}
