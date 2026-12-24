<?php
/**
 * Whether PHP runs as the owner of the site's files. The agent takes the
 * user of the process that connects for the cPanel account, and a process of
 * root for root, so this is checked before every call, in cron and WP-CLI
 * too (wp --allow-root).
 *
 * @package CPKamra
 */

namespace CPKamra\Agent;

defined( 'ABSPATH' ) || exit;

/**
 * The check.
 */
final class ProcessOwner {

	/** @var string */
	private $dir;

	/**
	 * @param string $dir The site's directory (ABSPATH).
	 */
	public function __construct( string $dir ) {
		$this->dir = $dir;
	}

	/**
	 * @throws Failure When PHP runs as another user, as root, or it cannot tell.
	 */
	public function check(): void {
		$uid   = self::uid();
		$owner = is_dir( $this->dir ) ? fileowner( $this->dir ) : false;
		if ( null === $uid || false === $owner ) {
			throw new Failure( 'owner_unknown' );
		}
		if ( 0 === $uid ) {
			throw new Failure( 'as_root' );
		}
		if ( $uid !== $owner ) {
			throw new Failure( 'not_owner' );
		}
	}

	/**
	 * The user this process runs as, or null. Without the posix extension
	 * (a host may not have it) it is the owner of a new temporary file, which
	 * PHP removes by itself. getmyuid() is no help: it gives the owner of the
	 * script.
	 */
	private static function uid(): ?int {
		if ( function_exists( 'posix_geteuid' ) ) {
			return posix_geteuid();
		}
		$file = function_exists( 'tmpfile' ) ? tmpfile() : false;
		$stat = false === $file ? false : fstat( $file );
		return false === $stat ? null : (int) $stat['uid'];
	}
}
