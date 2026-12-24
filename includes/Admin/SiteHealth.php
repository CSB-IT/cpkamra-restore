<?php
/**
 * The Site Health test: cpKamra's answer and the age of the last backup.
 *
 * It never blames the site's owner for what only the hosting provider can
 * change: without cpKamra on the server there is no test, and everything the
 * provider has to do is "recommended" at most. Only the age of the backups
 * can be critical.
 *
 * @package CPKamra
 */

namespace CPKamra\Admin;

defined( 'ABSPATH' ) || exit;

use CPKamra\Access;
use CPKamra\Agent\Info;
use CPKamra\Agent\State;
use CPKamra\Plugin;

/**
 * Site Health integration.
 */
final class SiteHealth {

	/** Seconds: a backup up to this old is good. */
	const GOOD_AGE = 2 * 86400;
	/** Seconds: from good to this old is worth a look, older is critical. */
	const RECOMMENDED_AGE = 7 * 86400;

	/** @var Plugin */
	private $plugin;

	public function __construct( Plugin $plugin ) {
		$this->plugin = $plugin;
	}

	/**
	 * @param array<string,mixed> $tests
	 * @return array<string,mixed>
	 */
	public function register( $tests ) {
		if ( Access::allowed() && $this->plugin->has_agent() ) {
			$tests['direct']['cpkamra_backup'] = array(
				'label' => __( 'cpKamra backups', 'cpkamra-restore' ),
				'test'  => array( $this, 'test' ),
			);
		}
		return $tests;
	}

	/**
	 * @return array<string,mixed>
	 */
	public function test(): array {
		$state = $this->plugin->state();
		$info  = $state->info();
		if ( State::READY === $state->kind() && null !== $info ) {
			return self::backups( $info );
		}
		return self::result( 'recommended', Labels::headline( $state ), Labels::explanation( $state ) . ' ' . __( 'Only your hosting provider can change this.', 'cpkamra-restore' ) );
	}

	/**
	 * The result by the age of the last backup that saved something.
	 *
	 * @return array<string,mixed>
	 */
	private static function backups( Info $info ): array {
		/* translators: %s: when, e.g. "5 hours ago (December 24, 2026 2:00 am)" */
		$text = sprintf( __( 'Last backup of the account: %s.', 'cpkamra-restore' ), Labels::last_backup( $info ) );
		if ( 0 === $info->last_run() ) {
			return self::result( 'recommended', __( 'This account has no backup yet', 'cpkamra-restore' ), __( 'The hosting provider makes the backups on a schedule; a new account gets its first one with the next run.', 'cpkamra-restore' ) );
		}
		$age = time() - $info->last_good();
		if ( $age <= self::GOOD_AGE ) {
			return self::result( 'good', __( 'Your hosting provider backs up this account with cpKamra', 'cpkamra-restore' ), $text );
		}
		return self::result(
			$age <= self::RECOMMENDED_AGE ? 'recommended' : 'critical',
			__( 'The last backup of this account is old', 'cpkamra-restore' ),
			$text . ' ' . __( 'Ask your hosting provider why there is no newer one.', 'cpkamra-restore' )
		);
	}

	/**
	 * @return array<string,mixed>
	 */
	private static function result( string $status, string $label, string $text ): array {
		return array(
			'label'       => $label,
			'status'      => $status,
			'badge'       => array(
				'label' => __( 'Backups', 'cpkamra-restore' ),
				'color' => 'blue',
			),
			'description' => '<p>' . esc_html( $text ) . '</p>',
			'actions'     => '<p><a href="' . esc_url( Admin::url( Admin::SLUG ) ) . '">' . esc_html__( 'cpKamra status', 'cpkamra-restore' ) . '</a></p>',
			'test'        => 'cpkamra_backup',
		);
	}
}
