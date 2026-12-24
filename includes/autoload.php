<?php
/**
 * PSR-4 autoloader for the CPKamra namespace (includes/ is its root). No
 * Composer at runtime.
 *
 * @package CPKamra
 */

defined( 'ABSPATH' ) || exit;

spl_autoload_register(
	static function ( $name ) {
		$prefix = 'CPKamra\\';
		if ( 0 !== strncmp( $name, $prefix, strlen( $prefix ) ) ) {
			return;
		}
		$rel = substr( $name, strlen( $prefix ) );
		if ( 1 !== preg_match( '/^[A-Za-z0-9_\\\\]+$/D', $rel ) ) {
			return;
		}
		$file = __DIR__ . '/' . str_replace( '\\', '/', $rel ) . '.php';
		if ( is_file( $file ) ) {
			require $file;
		}
	}
);
