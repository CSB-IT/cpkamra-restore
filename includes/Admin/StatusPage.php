<?php
/**
 * cpKamra → Status: whether the plugin can work on this server, the
 * account's backups, "Back up now", the checks one by one, and what to ask the hosting
 * provider for.
 *
 * @package CPKamra
 */

namespace CPKamra\Admin;

defined( 'ABSPATH' ) || exit;

use CPKamra\Access;
use CPKamra\Agent\Failure;
use CPKamra\Agent\Messages;
use CPKamra\Agent\ProcessOwner;
use CPKamra\Agent\Refusal;
use CPKamra\Agent\State;
use CPKamra\Plugin;
use CPKamra\Site\Roots;
use CPKamra\Site\WpEnvironment;

/**
 * Status screen.
 */
final class StatusPage {

	/** @var Plugin */
	private $plugin;
	/** @var string why "Back up now" was not taken, '' otherwise */
	private $refused = '';

	public function __construct( Plugin $plugin ) {
		$this->plugin = $plugin;
	}

	public static function url(): string {
		return Admin::url( Admin::SLUG );
	}

	/**
	 * Before the screen is printed: "Back up now" was pressed. A backup that
	 * was taken shows after a redirect, so that a reload does not ask again;
	 * a refusal shows on this very page, as nothing is stored to show it
	 * later.
	 */
	public function load(): void {
		if ( ! isset( $_POST[ BackupBox::ACTION ] ) || ! Access::allowed() ) {
			return;
		}
		check_admin_referer( BackupBox::ACTION );
		try {
			$this->plugin->backups()->start();
		} catch ( Failure $e ) {
			$text          = $e instanceof Refusal ? $e->text() : null;
			$this->refused = null === $text
				? Labels::failure( $e->reason() )
				/* translators: %s: the message of cpKamra */
				: sprintf( __( 'cpKamra did not start a backup. It says: %s', 'cpkamra-restore' ), Messages::render( $text ) );
			return;
		}
		wp_safe_redirect( self::url() );
		exit;
	}

	public function render(): void {
		if ( ! Access::allowed() ) {
			return;
		}
		$state = $this->plugin->state();
		echo '<div class="wrap"><h1>' . esc_html__( 'cpKamra status', 'cpkamra-restore' ) . '</h1>';
		if ( '' !== $this->refused ) {
			echo '<div class="notice notice-error" role="alert"><p>' . esc_html( $this->refused ) . '</p></div>';
		}
		Admin::postbox(
			Labels::headline( $state ),
			static function () use ( $state ) {
				self::summary( $state );
			}
		);
		$info = $state->info();
		if ( State::READY === $state->kind() && null !== $info ) {
			Admin::postbox(
				__( 'Start a backup', 'cpkamra-restore' ),
				static function () use ( $info ) {
					BackupBox::render( $info );
				}
			);
		}
		$this->checks( $state );
		echo '</div>';
	}

	private static function summary( State $state ): void {
		echo '<p>' . esc_html( Labels::explanation( $state ) ) . '</p>';
		$info = $state->info();
		if ( null !== $info ) {
			echo '<p><strong>' . esc_html__( 'Last backup of the account:', 'cpkamra-restore' ) . '</strong> ' . esc_html( Labels::last_backup( $info ) ) . '</p>';
			if ( $info->next() > time() ) {
				echo '<p><strong>' . esc_html__( 'Next scheduled backup:', 'cpkamra-restore' ) . '</strong> ' . esc_html( Labels::date( $info->next() ) ) . '</p>';
			}
		}
		$ask = Labels::ask( $state );
		if ( '' !== $ask ) {
			echo '<h3>' . esc_html__( 'What to ask your hosting provider', 'cpkamra-restore' ) . '</h3><p>' . esc_html( $ask ) . '</p>';
		}
	}

	private function checks( State $state ): void {
		$checks = new Checks( $state, new ProcessOwner( ABSPATH ), new Roots( new WpEnvironment() ), wp_is_file_mod_allowed( 'cpkamra_restore' ) );
		echo '<h2>' . esc_html__( 'Checks', 'cpkamra-restore' ) . '</h2>';
		echo '<table class="widefat striped"><thead><tr><th scope="col">' . esc_html__( 'Check', 'cpkamra-restore' ) . '</th><th scope="col">' . esc_html__( 'Result', 'cpkamra-restore' ) . '</th><th scope="col">' . esc_html__( 'Details', 'cpkamra-restore' ) . '</th></tr></thead><tbody>';
		$results = array(
			Checks::OK      => array( 'yes-alt', __( 'OK', 'cpkamra-restore' ) ),
			Checks::PROBLEM => array( 'warning', __( 'Problem', 'cpkamra-restore' ) ),
			Checks::NOTE    => array( 'info', __( 'Note', 'cpkamra-restore' ) ),
			Checks::SKIPPED => array( 'minus', __( 'Not checked', 'cpkamra-restore' ) ),
		);
		foreach ( $checks->rows() as list( $name, $result, $text ) ) {
			list( $icon, $label ) = $results[ $result ];
			echo '<tr><th scope="row">' . esc_html( $name ) . '</th><td><span class="dashicons dashicons-' . esc_attr( $icon ) . '" aria-hidden="true"></span> ' . esc_html( $label ) . '</td><td>' . esc_html( $text ) . '</td></tr>';
		}
		echo '</tbody></table>';
	}
}
