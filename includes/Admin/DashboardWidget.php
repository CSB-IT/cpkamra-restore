<?php
/**
 * The dashboard widget: whether cpKamra answers, the account's last backup
 * and "Back up now". A server without cpKamra has no widget.
 *
 * @package CPKamra
 */

namespace CPKamra\Admin;

defined( 'ABSPATH' ) || exit;

use CPKamra\Access;
use CPKamra\Agent\State;
use CPKamra\Plugin;

/**
 * Dashboard widget.
 */
final class DashboardWidget {

	/** @var Plugin */
	private $plugin;

	public function __construct( Plugin $plugin ) {
		$this->plugin = $plugin;
	}

	public function register(): void {
		if ( Access::allowed() && $this->plugin->has_agent() ) {
			wp_add_dashboard_widget( 'cpkamra_status', __( 'cpKamra backups', 'cpkamra-restore' ), array( $this, 'render' ) );
		}
	}

	public function render(): void {
		if ( ! Access::allowed() ) {
			return;
		}
		$state = $this->plugin->state();
		$info  = $state->info();
		if ( null !== $info ) {
			echo '<p>' . esc_html__( 'Last backup of the account:', 'cpkamra-restore' ) . ' <strong>' . esc_html( Labels::last_backup( $info ) ) . '</strong></p>';
		}
		if ( State::READY !== $state->kind() ) {
			echo '<p>' . esc_html( Labels::headline( $state ) ) . '</p>';
		} elseif ( null !== $info && null !== $info->backup_now() ) {
			BackupBox::render( $info );
		}
		echo '<p><a class="button" href="' . esc_url( StatusPage::url() ) . '">' . esc_html__( 'cpKamra status', 'cpkamra-restore' ) . '</a></p>';
	}
}
