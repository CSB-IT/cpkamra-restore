<?php
/**
 * File names as the agent takes them: the lower-case hex of their bytes.
 * JSON cannot carry a name that is not UTF-8, and a sanitizer of WordPress
 * changes legal names, but leaves hex alone.
 *
 * @package CPKamra
 */

namespace CPKamra\Site;

defined( 'ABSPATH' ) || exit;

/**
 * Absolute paths.
 */
final class Path {

	/** Bytes of a path, as the agent's limit. */
	const MAX = 4096;

	/**
	 * The path in $hex, or '' when it holds none: an absolute path in its
	 * shortest form, without a slash at its end.
	 */
	public static function from_hex( string $hex ): string {
		if ( strlen( $hex ) > 2 * self::MAX || 0 !== strlen( $hex ) % 2 || 1 !== preg_match( '/^[0-9a-f]+$/D', $hex ) ) {
			return '';
		}
		$path = (string) hex2bin( $hex );
		if ( false !== strpos( $path, "\0" ) || 1 !== preg_match( '#^(?:/(?!\.{0,2}(?:/|$))[^/]+)+$#D', $path ) ) {
			return '';
		}
		return $path;
	}

	/**
	 * Whether $path is $root or lies below it; both in their shortest form.
	 */
	public static function inside( string $path, string $root ): bool {
		return 0 === strpos( $path . '/', rtrim( $root, '/' ) . '/' );
	}

	/**
	 * $path below the $roots it lies in, for people: without the folder of
	 * the site in front of it.
	 *
	 * @param string[] $roots
	 */
	public static function below( string $path, array $roots ): string {
		foreach ( $roots as $root ) {
			if ( $path !== $root && self::inside( $path, $root ) ) {
				return self::printable( substr( $path, strlen( rtrim( $root, '/' ) ) + 1 ) );
			}
		}
		return self::printable( $path );
	}

	/**
	 * $path for a page only: bytes that are not UTF-8, control characters
	 * and marks that turn the direction of the text show as U+FFFD.
	 */
	public static function printable( string $path ): string {
		$text = json_decode( (string) wp_json_encode( $path, JSON_INVALID_UTF8_SUBSTITUTE ) );
		return (string) preg_replace( '/[\p{Cc}\x{200E}\x{200F}\x{202A}-\x{202E}\x{2066}-\x{2069}]/u', "\u{FFFD}", (string) $text );
	}
}
