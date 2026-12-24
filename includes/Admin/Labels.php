<?php
/**
 * The words for the agent's state, in one place for the Status screen, the
 * dashboard widget and the Site Health test.
 *
 * @package CPKamra
 */

namespace CPKamra\Admin;

defined( 'ABSPATH' ) || exit;

use CPKamra\Agent\Failure;
use CPKamra\Agent\Info;
use CPKamra\Agent\Messages;
use CPKamra\Agent\Refusal;
use CPKamra\Agent\State;

/**
 * Texts, not escaped.
 */
final class Labels {

	/**
	 * The state in one line.
	 */
	public static function headline( State $state ): string {
		switch ( $state->kind() ) {
			case State::ABSENT:
				return __( 'There is no cpKamra on this server', 'cpkamra-restore' );
			case State::UNSUITABLE:
				return __( 'PHP cannot ask cpKamra on this server', 'cpkamra-restore' );
			case State::DOWN:
				return __( 'cpKamra does not answer at the moment', 'cpkamra-restore' );
			case State::OFF:
				return __( 'Your hosting provider has not turned this on for this account', 'cpkamra-restore' );
			default:
				return __( 'cpKamra is ready on this account', 'cpkamra-restore' );
		}
	}

	/**
	 * What the state means for the site's owner.
	 */
	public static function explanation( State $state ): string {
		switch ( $state->kind() ) {
			case State::ABSENT:
				return __( 'This plugin works on cPanel servers where the hosting provider runs cpKamra. Nothing is wrong with your site; without cpKamra the plugin has nothing to do and can be removed.', 'cpkamra-restore' );
			case State::UNSUITABLE:
				return self::failure( $state->reason() );
			case State::DOWN:
				return __( 'It may be restarting. Your site is not affected; look again in a few minutes.', 'cpkamra-restore' );
			case State::OFF:
				return __( 'cpKamra runs on this server, but restoring from WordPress is not turned on for this account. Your site is not affected.', 'cpkamra-restore' );
			default:
				return __( 'The backups of this account are made by your hosting provider with cpKamra.', 'cpkamra-restore' );
		}
	}

	/**
	 * What to ask the hosting provider for; '' when there is nothing to ask.
	 */
	public static function ask( State $state ): string {
		switch ( $state->kind() ) {
			case State::ABSENT:
				return __( 'Does this server run cpKamra 1.3 or later? If it does, please make its socket available to the PHP of this account.', 'cpkamra-restore' );
			case State::UNSUITABLE:
				if ( 'no_function' === $state->reason() ) {
					return __( 'Please allow the PHP functions stream_socket_client and stream_select for this site (disable_functions in the PHP settings).', 'cpkamra-restore' );
				}
				return __( 'Please let the PHP of this site run as the user of the cPanel account, for example with PHP-FPM, LSAPI or suPHP.', 'cpkamra-restore' );
			case State::DOWN:
				return __( 'If this does not change: please check whether the cpKamra service (cpkamrad) runs on this server, and its log.', 'cpkamra-restore' );
			case State::OFF:
				/* translators: 1: name of a setting, 2: name of a cPanel feature */
				return sprintf( __( 'Please turn on restoring from WordPress in cpKamra (the setting %1$s of the server), and check that this account may use cpKamra (the feature %2$s in the Feature Manager of WHM). It needs cpKamra 1.3 or later.', 'cpkamra-restore' ), 'wordpress.enabled', 'cpkamra' ); // phpcs:ignore WordPress.WP.CapitalPDangit.MisspelledInText -- the name of a setting
			default:
				return '';
		}
	}

	/**
	 * What the agent itself said; '' when it said nothing.
	 */
	public static function agent_text( State $state ): string {
		$text = $state->agent_text();
		return null === $text ? '' : Messages::render( $text );
	}

	/**
	 * A Failure's code for people.
	 */
	public static function failure( string $reason ): string {
		switch ( $reason ) {
			case 'no_socket':
				return __( 'The socket of cpKamra is not on this server, or PHP cannot see it.', 'cpkamra-restore' );
			case 'no_function':
				return __( 'The PHP function stream_socket_client or stream_select is disabled.', 'cpkamra-restore' );
			case 'not_owner':
				return __( 'PHP runs as another user than the owner of the files of this site. cpKamra recognizes the account by that user, so the plugin does not ask it.', 'cpkamra-restore' );
			case 'as_root':
				return __( 'PHP runs as root here. The plugin does not ask cpKamra then: it must act as the account only.', 'cpkamra-restore' );
			case 'owner_unknown':
				return __( 'PHP cannot tell which user it runs as, so the plugin does not ask cpKamra.', 'cpkamra-restore' );
			case 'connect':
			case 'send':
				return __( 'cpKamra does not accept connections.', 'cpkamra-restore' );
			case 'timeout':
				return __( 'cpKamra did not answer in time.', 'cpkamra-restore' );
			case 'refused':
				return __( 'cpKamra answered with an error.', 'cpkamra-restore' );
			case 'no_file':
				return __( 'The file is no longer there: a download is deleted after some days.', 'cpkamra-restore' );
			default:
				return __( 'cpKamra gave an answer that this plugin does not understand.', 'cpkamra-restore' );
		}
	}

	/**
	 * Why a call failed: what the agent said, else what the plugin knows.
	 */
	public static function refusal( Failure $e ): string {
		$said = $e instanceof Refusal ? $e->text() : null;
		return null === $said
			? self::failure( $e->reason() )
			/* translators: %s: a message of cpKamra */
			: sprintf( __( 'cpKamra says: %s', 'cpkamra-restore' ), Messages::render( $said ) );
	}

	/**
	 * The account's last backup.
	 */
	public static function last_backup( Info $info ): string {
		if ( 0 === $info->last_run() ) {
			return __( 'None yet', 'cpkamra-restore' );
		}
		if ( $info->last_failed() ) {
			return 0 === $info->last_good()
				/* translators: %s: when, e.g. "5 hours ago (December 24, 2026 2:00 am)" */
				? sprintf( __( '%s: it failed', 'cpkamra-restore' ), self::when( $info->last_run() ) )
				/* translators: 1, 2: when, e.g. "5 hours ago (December 24, 2026 2:00 am)" */
				: sprintf( __( '%1$s: it failed. The one before: %2$s', 'cpkamra-restore' ), self::when( $info->last_run() ), self::when( $info->last_good() ) );
		}
		if ( $info->last_partial() ) {
			/* translators: %s: when, e.g. "5 hours ago (December 24, 2026 2:00 am)" */
			return sprintf( __( '%s: some parts of the account could not be saved', 'cpkamra-restore' ), self::when( $info->last_run() ) );
		}
		return self::when( $info->last_run() );
	}

	public static function date( int $time ): string {
		return (string) wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), $time );
	}

	public static function ago( int $time ): string {
		/* translators: %s: time span, e.g. "5 hours" */
		return sprintf( __( '%s ago', 'cpkamra-restore' ), human_time_diff( $time ) );
	}

	/**
	 * How long ago, and the date.
	 */
	public static function when( int $time ): string {
		/* translators: 1: time span, e.g. "5 hours", 2: date and time */
		return sprintf( __( '%1$s ago (%2$s)', 'cpkamra-restore' ), human_time_diff( $time ), self::date( $time ) );
	}
}
