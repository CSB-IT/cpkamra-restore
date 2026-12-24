<?php
/**
 * "Back up now", as the Status screen and the dashboard widget show it: the
 * account's backup that runs or waits, else the button with what the agent
 * says is left for the day.
 *
 * @package CPKamra
 */

namespace CPKamra\Admin;

defined( 'ABSPATH' ) || exit;

use CPKamra\Agent\BackupNow;
use CPKamra\Agent\Info;

/**
 * The button's form goes to the Status screen (StatusPage::load()).
 */
final class BackupBox {

	/** The form's nonce action, and the name of its button. */
	const ACTION = 'cpkamra_backup';

	public static function render( Info $info ): void {
		$now = $info->backup_now();
		if ( null === $now ) {
			echo '<p>' . esc_html__( 'Your hosting provider has not turned on starting backups for this account.', 'cpkamra-restore' ) . '</p>';
			return;
		}
		if ( '' !== $now->active() ) {
			echo '<p>' . esc_html(
				'running' === $now->active()
					? __( 'A backup of this account is running.', 'cpkamra-restore' )
					: __( 'A backup of this account waits for its turn.', 'cpkamra-restore' )
			) . '</p>';
			echo '<p><a class="button" href="' . esc_url( StatusPage::url() ) . '">' . esc_html__( 'Refresh', 'cpkamra-restore' ) . '</a></p>';
			return;
		}
		if ( $now->left() < 1 ) {
			echo '<p>' . esc_html( self::none_left( $now ) ) . '</p>';
			return;
		}
		echo '<form method="post" action="' . esc_url( StatusPage::url() ) . '">';
		wp_nonce_field( self::ACTION );
		echo '<p><button type="submit" class="button button-primary" name="' . esc_attr( self::ACTION ) . '" value="1">' . esc_html__( 'Back up now', 'cpkamra-restore' ) . '</button></p>';
		/* translators: 1: number of backups left, 2: number of backups a day */
		echo '<p class="description">' . esc_html( sprintf( __( 'Saves the whole account, not only this site. Left in 24 hours: %1$d of %2$d.', 'cpkamra-restore' ), $now->left(), $now->per_day() ) ) . '</p></form>';
	}

	private static function none_left( BackupNow $now ): string {
		if ( 0 === $now->next() ) {
			return __( 'No backup can be started now.', 'cpkamra-restore' );
		}
		/* translators: %s: date and time */
		return sprintf( __( 'The next backup can be started from %s.', 'cpkamra-restore' ), Labels::date( $now->next() ) );
	}
}
