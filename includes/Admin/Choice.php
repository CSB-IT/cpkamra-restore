<?php
/**
 * The files and folders chosen in a backup. The choice lives in the form
 * itself, from one view to the next: nothing of it is stored.
 *
 * @package CPKamra
 */

namespace CPKamra\Admin;

defined( 'ABSPATH' ) || exit;

use CPKamra\Site\Path;

/**
 * A set of paths, none of them inside another.
 */
final class Choice {

	/** The agent takes no more in one restore. */
	const MAX = 200;

	/** @var array<string,true> */
	private $paths = array();

	/**
	 * The choice in the fields of a form: null when one of them holds no
	 * path, as a restore of less than was chosen must not start.
	 *
	 * @param string   $kept  field() of the view before.
	 * @param string[] $added The hex of each path ticked in it.
	 */
	public static function from( string $kept, array $added ): ?self {
		$choice = new self();
		foreach ( array_merge( '' === $kept ? array() : explode( '-', $kept ), $added ) as $hex ) {
			$path = Path::from_hex( (string) $hex );
			if ( '' === $path ) {
				return null;
			}
			$choice->add( $path );
		}
		return $choice;
	}

	public function add( string $path ): void {
		if ( '' !== $this->holder( $path ) ) {
			return;
		}
		foreach ( $this->paths() as $have ) {
			if ( Path::inside( $have, $path ) ) {
				$this->remove( $have );
			}
		}
		$this->paths[ $path ] = true;
	}

	public function remove( string $path ): void {
		unset( $this->paths[ $path ] );
	}

	/**
	 * The chosen path that $path is, or lies in; '' when there is none.
	 */
	public function holder( string $path ): string {
		foreach ( $this->paths() as $have ) {
			if ( Path::inside( $path, $have ) ) {
				return $have;
			}
		}
		return '';
	}

	/**
	 * @return string[]
	 */
	public function paths(): array {
		return array_map( 'strval', array_keys( $this->paths ) );
	}

	/**
	 * The choice for a hidden field, without the paths that have a tick box
	 * of their own in the same form: a box that is no longer ticked sends
	 * nothing.
	 *
	 * @param string[] $boxes
	 */
	public function field( array $boxes ): string {
		return implode( '-', array_map( 'bin2hex', array_diff( $this->paths(), $boxes ) ) );
	}
}
