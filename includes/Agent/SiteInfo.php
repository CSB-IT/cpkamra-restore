<?php
/**
 * What the agent says about this site now, and what the account can do with
 * it (GET /v1/u/wp/site).
 *
 * @package CPKamra
 */

namespace CPKamra\Agent;

defined( 'ABSPATH' ) || exit;

use CPKamra\Site\Path;

/**
 * The site's answer.
 */
final class SiteInfo {

	/** @var array<int|string,mixed> */
	private $json;
	/** @var string[] */
	private $roots;
	/** @var Job|null */
	private $active;

	/**
	 * @param array<int|string,mixed> $json
	 * @throws Failure When it is not that answer.
	 */
	public static function from( array $json ): self {
		$info        = new self();
		$info->json  = $json;
		$info->roots = array();
		foreach ( Json::parts( $json, 'roots' ) as $root ) {
			$path = Path::from_hex( Json::text( $root, 'path_hex' ) );
			if ( '' !== $path ) {
				$info->roots[] = $path;
			}
		}
		if ( ! $info->roots ) {
			throw new Failure( 'bad_response' );
		}
		$active       = Json::part( $json, 'active_restore' );
		$info->active = $active ? Job::from( $active ) : null;
		return $info;
	}

	/**
	 * The real paths of the site's folders, WordPress's own first.
	 *
	 * @return string[]
	 */
	public function roots(): array {
		return $this->roots;
	}

	/**
	 * @param string $what "restore", "database", "download" or "pre_update".
	 */
	public function can( string $what ): bool {
		return true === ( $this->capability( $what )['available'] ?? false );
	}

	/**
	 * Whether a restore may name the site's content folder; an agent before
	 * 1.5.1 refuses a request with a field that it does not know.
	 */
	public function takes_content_dir(): bool {
		return true === ( $this->capability( 'restore' )['content_dir'] ?? false );
	}

	/**
	 * Why not.
	 */
	public function reason( string $what ): ?Text {
		return Text::from( $this->capability( $what )['reason'] ?? null );
	}

	/**
	 * What the account's restore limit leaves: how many it can still start,
	 * how many it may, and within how many hours; null without a limit.
	 *
	 * @return array{int,int,int}|null
	 */
	public function restore_limit(): ?array {
		$restore = $this->capability( 'restore' );
		$limit   = Json::number( $restore, 'limit' );
		return $limit > 0 ? array( Json::number( $restore, 'left' ), $limit, Json::number( $restore, 'period_hours' ) ) : null;
	}

	/**
	 * The other sites below the site's folders, which are not part of it:
	 * their paths, each with the domains it has.
	 *
	 * @return array<string,string[]>
	 */
	public function other_sites(): array {
		$out = array();
		foreach ( Json::parts( $this->json, 'other_sites' ) as $site ) {
			$path = Path::from_hex( Json::text( $site, 'path_hex' ) );
			if ( '' !== $path ) {
				$out[ $path ] = array_values( array_filter( Json::part( $site, 'domains' ), 'is_string' ) );
			}
		}
		return $out;
	}

	/**
	 * Why there may be more of them; null when the agent looked everywhere.
	 */
	public function other_sites_cut(): ?Text {
		return Text::from( $this->json['other_sites_cut'] ?? null );
	}

	/**
	 * The restore of this site that waits or runs.
	 */
	public function active_restore(): ?Job {
		return $this->active;
	}

	/**
	 * @return array<int|string,mixed>
	 */
	private function capability( string $what ): array {
		return Json::part( Json::part( $this->json, 'capabilities' ), $what );
	}
}
