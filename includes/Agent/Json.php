<?php
/**
 * Values out of the agent's JSON. A value of another type than expected
 * counts as not said: the agent may be older or newer than the plugin.
 *
 * @package CPKamra
 */

namespace CPKamra\Agent;

defined( 'ABSPATH' ) || exit;

/**
 * Readers of one key.
 */
final class Json {

	/** The agent's word for WordPress, as a key and as a type. */
	const WORDPRESS = 'wordpress'; // phpcs:ignore WordPress.WP.CapitalPDangit.MisspelledInText -- a name in the agent's JSON, not a text

	/**
	 * @param array<int|string,mixed> $json
	 */
	public static function text( array $json, string $key ): string {
		return isset( $json[ $key ] ) && is_string( $json[ $key ] ) ? $json[ $key ] : '';
	}

	/**
	 * @param array<int|string,mixed> $json
	 */
	public static function number( array $json, string $key ): int {
		return isset( $json[ $key ] ) && is_int( $json[ $key ] ) ? max( 0, $json[ $key ] ) : 0;
	}

	/**
	 * @param array<int|string,mixed> $json
	 * @return array<int|string,mixed>
	 */
	public static function part( array $json, string $key ): array {
		return isset( $json[ $key ] ) && is_array( $json[ $key ] ) ? $json[ $key ] : array();
	}

	/**
	 * The objects in a list.
	 *
	 * @param array<int|string,mixed> $json
	 * @return array<int,array<int|string,mixed>>
	 */
	public static function parts( array $json, string $key ): array {
		return array_values( array_filter( self::part( $json, $key ), 'is_array' ) );
	}

	/**
	 * The timestamp of an RFC 3339 time, 0 for anything else.
	 *
	 * @param mixed $value
	 */
	public static function time( $value ): int {
		if ( ! is_string( $value ) || 1 !== preg_match( '/^(\d{4}-\d\d-\d\dT\d\d:\d\d:\d\d)(?:\.\d+)?(Z|[+-]\d\d:\d\d)$/D', $value, $m ) ) {
			return 0;
		}
		return max( 0, (int) strtotime( $m[1] . $m[2] ) );
	}
}
