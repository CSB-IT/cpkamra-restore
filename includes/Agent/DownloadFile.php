<?php
/**
 * A finished download in the account's downloads folder, where the agent
 * put it. The only class of the plugin that reads a file of a backup.
 *
 * @package CPKamra
 */

namespace CPKamra\Agent;

defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.WP.AlternativeFunctions.file_system_operations_fopen, WordPress.WP.AlternativeFunctions.file_system_operations_fread, WordPress.WP.AlternativeFunctions.file_system_operations_fclose, WordPress.PHP.NoSilencedErrors.Discouraged -- WP_Filesystem reads a whole file into the memory, and a download can have gigabytes; a file that is gone is reported as a Failure instead of a PHP warning

/**
 * Opened once and checked on what was opened, so it cannot be swapped for
 * another file between the check and the reading.
 */
final class DownloadFile {

	/** The folder in the account's home, as the agent names it. */
	const FOLDER = 'cpkamra-downloads';
	/** Bytes read at a time. */
	const PIECE = 1048576;

	/** @var resource */
	private $handle;
	/** @var int */
	private $size;

	/**
	 * @param resource $handle
	 */
	private function __construct( $handle, int $size ) {
		$this->handle = $handle;
		$this->size   = $size;
	}

	/**
	 * Whether $name is a name that the agent gives a download: nothing that
	 * leads to another folder or needs quoting in a header.
	 */
	public static function valid_name( string $name ): bool {
		return 1 === preg_match( '/^[A-Za-z0-9_-][A-Za-z0-9._-]{0,199}$/D', $name ) && false === strpos( $name, '..' );
	}

	/**
	 * Open the download $name of the account whose home is $home.
	 *
	 * @throws Failure When it is not there, or is not a plain file of this user right in that folder.
	 */
	public static function open( string $home, string $name ): self {
		$folder = @realpath( $home );
		if ( ! self::valid_name( $name ) || false === $folder ) {
			throw new Failure( 'no_file' );
		}
		$folder .= '/' . self::FOLDER;
		$path    = $folder . '/' . $name;
		clearstatcache();
		$there = @lstat( $path );
		if ( ! is_dir( $folder ) || is_link( $folder ) || false === $there || ! self::plain( $there ) ) {
			throw new Failure( 'no_file' );
		}
		$handle = @fopen( $path, 'rb' );
		if ( false === $handle ) {
			throw new Failure( 'no_file' );
		}
		$opened = fstat( $handle );
		$inside = fileowner( $folder ) === $there['uid'];
		if ( ! $inside || false === $opened || ! self::plain( $opened ) || $opened['ino'] !== $there['ino'] || $opened['dev'] !== $there['dev'] ) {
			fclose( $handle );
			throw new Failure( 'no_file' );
		}
		return new self( $handle, (int) $opened['size'] );
	}

	/**
	 * A regular file with one name, owned by the user that owns the site.
	 *
	 * @param array<int|string,int> $stat
	 */
	private static function plain( array $stat ): bool {
		return 0100000 === ( $stat['mode'] & 0170000 ) && 1 === $stat['nlink'] && fileowner( ABSPATH ) === $stat['uid'];
	}

	public function size(): int {
		return $this->size;
	}

	/**
	 * Give the file to $write piece by piece. One that ends early shows in the
	 * browser by its Content-Length.
	 *
	 * @param callable(string):void $write
	 */
	public function each( callable $write ): void {
		$left = $this->size;
		while ( $left > 0 ) {
			$piece = fread( $this->handle, min( self::PIECE, $left ) );
			if ( ! is_string( $piece ) || '' === $piece ) {
				return;
			}
			$write( $piece );
			$left -= strlen( $piece );
		}
	}

	public function __destruct() {
		fclose( $this->handle );
	}
}
