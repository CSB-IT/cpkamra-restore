<?php
/**
 * The words for backups and jobs that the Restore screen, its table, the
 * REST route and assets/restore.js share.
 *
 * @package CPKamra
 */

namespace CPKamra\Admin;

defined( 'ABSPATH' ) || exit;

use CPKamra\Agent\Job;
use CPKamra\Agent\Json;
use CPKamra\Agent\Point;

/**
 * Texts, not escaped.
 */
final class RestoreText {

	/** Seconds: a run saves the files shortly before the database. */
	const SAME_TIME = 3600;

	/**
	 * What a backup holds of the site.
	 */
	public static function content( Point $point ): string {
		if ( '' === $point->database() ) {
			return __( 'Files only', 'cpkamra-restore' );
		}
		return '' === $point->files() ? __( 'Database only', 'cpkamra-restore' ) : __( 'Files and database', 'cpkamra-restore' );
	}

	/**
	 * Whether the time of the files is worth a word of its own.
	 */
	public static function files_differ( Point $point ): bool {
		return '' !== $point->files() && abs( $point->time() - $point->files_time() ) > self::SAME_TIME;
	}

	/**
	 * The sizes of a backup. The agent knows the size of the account's whole
	 * home directory only, so that is what the text says.
	 *
	 * @return string[]
	 */
	public static function sizes( Point $point ): array {
		$out = array();
		if ( $point->database_size() > 0 ) {
			/* translators: %s: size, e.g. "50 MB" */
			$out[] = sprintf( __( 'Database: %s', 'cpkamra-restore' ), (string) size_format( $point->database_size() ) );
		}
		if ( $point->home_size() > 0 ) {
			/* translators: %s: size, e.g. "2 GB" */
			$out[] = sprintf( __( 'Whole hosting account: %s', 'cpkamra-restore' ), (string) size_format( $point->home_size() ) );
		}
		return $out;
	}

	/**
	 * How the backup stands to an update of WordPress; '' for the others.
	 */
	public static function label( Point $point ): string {
		switch ( $point->label() ) {
			case 'before_update':
				return __( 'Before an update', 'cpkamra-restore' );
			case 'during_update':
				return __( 'During an update: its files can be partly old and partly new', 'cpkamra-restore' );
			default:
				return '';
		}
	}

	/**
	 * What a job is, for a heading.
	 */
	public static function kind( Job $job ): string {
		if ( $job->is_backup() ) {
			return __( 'Backup', 'cpkamra-restore' );
		}
		return $job->is_download() ? __( 'Download', 'cpkamra-restore' ) : __( 'Restore', 'cpkamra-restore' );
	}

	/**
	 * Where a job stands, in one line.
	 */
	public static function line( Job $job ): string {
		switch ( $job->state() ) {
			case Job::QUEUED:
				return self::queued( $job );
			case Job::RUNNING:
				return self::running( $job );
			case Job::DONE:
				return self::done( $job );
			case Job::CANCELED:
				return __( 'It was canceled. Nothing was changed.', 'cpkamra-restore' );
			default:
				return self::failed( $job );
		}
	}

	private static function running( Job $job ): string {
		if ( $job->is_backup() ) {
			return __( 'The backup is running.', 'cpkamra-restore' );
		}
		if ( $job->is_download() ) {
			return __( 'The file is being made from the backup.', 'cpkamra-restore' );
		}
		return $job->is_site_restore() && ! $job->cancelable()
			? __( 'The restore is running and is changing the site now.', 'cpkamra-restore' )
			: __( 'The restore is running. It is reading the backup.', 'cpkamra-restore' );
	}

	private static function done( Job $job ): string {
		if ( $job->is_backup() ) {
			return __( 'The backup has finished.', 'cpkamra-restore' );
		}
		if ( $job->is_download() ) {
			return __( 'The file is ready.', 'cpkamra-restore' );
		}
		return $job->clean()
			? __( 'The restore has finished.', 'cpkamra-restore' )
			: __( 'The restore has finished, but something needs your attention.', 'cpkamra-restore' );
	}

	private static function failed( Job $job ): string {
		if ( $job->is_backup() ) {
			return __( 'The backup failed.', 'cpkamra-restore' );
		}
		return $job->is_download()
			? __( 'The file could not be made.', 'cpkamra-restore' )
			: __( 'The restore failed.', 'cpkamra-restore' );
	}

	private static function queued( Job $job ): string {
		switch ( $job->waiting() ) {
			case '':
				return __( 'Queued. It starts as soon as the server gets to it.', 'cpkamra-restore' );
			case 'maintenance':
				return __( 'Queued. It waits for the end of a maintenance of the backups.', 'cpkamra-restore' );
			case 'backup':
				return __( 'Queued. It waits for the end of a backup of this account.', 'cpkamra-restore' );
			case Json::WORDPRESS:
				return __( 'Queued. It waits for the end of a WordPress restore of this account.', 'cpkamra-restore' );
			default:
				return __( 'Queued. It waits for other work on the server.', 'cpkamra-restore' );
		}
	}

	/**
	 * What assets/restore.js says by itself: when it gets no answer.
	 *
	 * @return array<string,string>
	 */
	public static function script(): array {
		return array(
			'maintenance' => __( 'The site is in maintenance while it is being changed. This page goes on by itself.', 'cpkamra-restore' ),
			'loggedOut'   => __( 'Your login has ended. That is normal when the database is restored: the logins in it are those of the backup. Log in again to see the result, with the password you had at the time of the backup.', 'cpkamra-restore' ),
			'logIn'       => __( 'Log in and see the result', 'cpkamra-restore' ),
			'retry'       => __( 'There is no answer from the site right now. Trying again.', 'cpkamra-restore' ),
			'lost'        => __( 'The site has not answered for some minutes. This page goes on trying. The restore does not need this page, and the backup screen in cPanel shows it too.', 'cpkamra-restore' ),
		);
	}
}
