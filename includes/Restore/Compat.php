<?php
/**
 * Which PHP versions a WordPress runs on: one that needs a newer PHP than
 * this site has is not put back, and one that is older than this PHP only
 * with a warning.
 *
 * Source: WordPress's own table "PHP Compatibility and WordPress Versions"
 * in the core handbook on make.wordpress.org, as of December 15, 2026. A new
 * WordPress or PHP release that changes it changes both tables here. A PHP
 * newer than the table needs at least the WordPress of the newest PHP it has.
 *
 * @package CPKamra
 */

namespace CPKamra\Restore;

defined( 'ABSPATH' ) || exit;

/**
 * WordPress and PHP versions.
 */
final class Compat {

	/** PHP => the first WordPress that supports it; older ones often run on it too. */
	const FIRST_WP_FOR_PHP = array(
		'7.0' => '4.4',
		'7.1' => '4.7',
		'7.2' => '4.9',
		'7.3' => '5.0',
		'7.4' => '5.3',
		'8.0' => '5.6',
		'8.1' => '5.9',
		'8.2' => '6.1',
		'8.3' => '6.4',
		'8.4' => '6.7',
		'8.5' => '6.9',
		'8.6' => '7.2',
	);

	/** From this WordPress on => the oldest PHP it runs on. */
	const MIN_PHP_FOR_WP = array(
		'5.2' => '5.6.20',
		'6.3' => '7.0.0',
		'6.6' => '7.2.24',
		'7.0' => '7.4',
	);

	/**
	 * Why WordPress $wp cannot run on PHP $php, for people; '' when it can,
	 * or when the tables do not know.
	 *
	 * @param string $required The oldest PHP that WordPress itself says it needs; '' when not known.
	 */
	public static function problem( string $wp, string $php, string $required = '' ): string {
		$wpmm  = self::major_minor( $wp );
		$phpmm = self::major_minor( $php );
		if ( '' === $wpmm || '' === $phpmm ) {
			return '';
		}
		if ( '' === $required ) {
			foreach ( self::MIN_PHP_FOR_WP as $from => $min ) {
				if ( version_compare( $wpmm, $from, '>=' ) ) {
					$required = $min;
				}
			}
		}
		if ( '' !== $required && version_compare( $php, $required, '<' ) ) {
			/* translators: 1: WordPress version, 2: PHP version, 3: PHP version */
			return sprintf( __( 'WordPress %1$s needs PHP %2$s or newer, and this site uses PHP %3$s.', 'cpkamra-restore' ), $wp, $required, $phpmm );
		}
		return '';
	}

	/**
	 * What may go wrong with WordPress $wp on PHP $php, for people; '' when
	 * WordPress supports the two together, or the table does not know. The
	 * site can have run like this, as after an update that failed, so it is
	 * no reason to refuse.
	 */
	public static function warning( string $wp, string $php ): string {
		$wpmm  = self::major_minor( $wp );
		$phpmm = self::major_minor( $php );
		$known = array_keys( self::FIRST_WP_FOR_PHP );
		$top   = (string) end( $known );
		$first = self::FIRST_WP_FOR_PHP[ version_compare( $phpmm, $top, '>' ) ? $top : $phpmm ] ?? '';
		if ( '' === $wpmm || '' === $first || version_compare( $wpmm, $first, '>=' ) ) {
			return '';
		}
		/* translators: 1: PHP version, 2: WordPress version, 3: WordPress version */
		return sprintf( __( 'WordPress supports PHP %1$s only from version %2$s on, and this site uses it. If the site did not run like this at the time of the backup, WordPress %3$s may show errors or not start at all.', 'cpkamra-restore' ), $phpmm, $first, $wp );
	}

	/**
	 * Whether two WordPresses are of one branch, as 6.9 and 6.9.1: these run
	 * on the same PHP.
	 */
	public static function same_branch( string $one, string $two ): bool {
		return '' !== self::major_minor( $one ) && self::major_minor( $one ) === self::major_minor( $two );
	}

	private static function major_minor( string $version ): string {
		return 1 === preg_match( '/^(\d+)\.(\d+)/', $version, $m ) ? $m[1] . '.' . $m[2] : '';
	}
}
