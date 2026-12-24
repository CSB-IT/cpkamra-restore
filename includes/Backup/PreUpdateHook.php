<?php
/**
 * The WordPress side of the backup before automatic updates: the action
 * pre_auto_update, which WordPress calls before each update that it starts by
 * itself. "Update now" in wp-admin and WP-CLI's update commands do not call
 * it, so they are not covered.
 *
 * And no automatic updates while the site is being restored: they would write
 * into the files that the restore puts back.
 *
 * @package CPKamra
 */

namespace CPKamra\Backup;

defined( 'ABSPATH' ) || exit;

use CPKamra\Admin\SettingsPage;
use CPKamra\Agent\State;
use CPKamra\Plugin;

/**
 * One per request: the first update of a run asks, the others follow its
 * backup.
 */
final class PreUpdateHook {

	/**
	 * The updates it runs for. Not translations: they come with nearly every
	 * update and change no code and no data of the site, only the files of a
	 * language pack that WordPress can fetch again, and they would use up the
	 * day's backups before updates.
	 */
	const TYPES = array( 'core', 'plugin', 'theme' );

	/** @var Plugin */
	private $plugin;
	/** @var bool */
	private $asked = false;
	/** @var bool|null whether a restore of the site waits or runs, asked for once per request */
	private $restoring;

	public function __construct( Plugin $plugin ) {
		$this->plugin = $plugin;
	}

	public function register(): void {
		add_action( 'pre_auto_update', array( $this, 'before' ) );
		add_filter( 'automatic_updater_disabled', array( $this, 'disabled' ) );
	}

	/**
	 * Whether WordPress leaves out this run of its automatic updates: also
	 * when a restore of the site waits or runs. The next run is within a day.
	 * WordPress asks this on its screens too, which are about the setting and
	 * get no other answer.
	 *
	 * @param mixed $disabled
	 * @return mixed $disabled, or true
	 */
	public function disabled( $disabled ) {
		if ( $disabled || ! doing_action( 'wp_maybe_auto_update' ) ) {
			return $disabled;
		}
		if ( null === $this->restoring ) {
			$this->restoring = $this->restoring();
		}
		return $this->restoring ? true : $disabled;
	}

	private function restoring(): bool {
		try {
			return State::READY === $this->plugin->state()->kind() && null !== $this->plugin->api()->site()->active_restore();
		} catch ( \Throwable $e ) {
			return false; // an agent that does not answer stops no update
		}
	}

	/**
	 * Before an automatic update.
	 *
	 * @param mixed $type 'core', 'plugin', 'theme' or 'translation'
	 */
	public function before( $type ): void {
		if ( $this->asked || ! in_array( $type, self::TYPES, true ) ) {
			return;
		}
		$this->asked = true;
		try {
			$start = microtime( true );
			if ( ! SettingsPage::get( 'pre_update' ) || State::READY !== $this->plugin->state()->kind() ) {
				return;
			}
			$wait = TimeBudget::wait(
				PreUpdate::WAIT - ( microtime( true ) - $start ),
				(int) ini_get( 'max_execution_time' ),
				array( TimeBudget::class, 'elapsed' ),
				array( TimeBudget::class, 'raise' )
			);
			( new PreUpdate(
				$this->plugin->backups(),
				static function () {
					return microtime( true );
				},
				static function ( float $seconds ) {
					usleep( (int) ( $seconds * 1000000 ) );
				}
			) )->run( $wait );
		} catch ( \Throwable $e ) {
			unset( $e ); // an update never fails because of its backup
		}
	}
}
