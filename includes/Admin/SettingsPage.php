<?php
/**
 * The plugin's settings: one option, saved through the Settings API.
 *
 * @package CPKamra
 */

namespace CPKamra\Admin;

defined( 'ABSPATH' ) || exit;

use CPKamra\Access;
use CPKamra\Agent\Failure;
use CPKamra\Agent\Messages;
use CPKamra\Agent\State;
use CPKamra\Plugin;

/**
 * The option and its screen.
 */
final class SettingsPage {

	const OPTION = 'cpkamra_settings';
	const GROUP  = 'cpkamra';
	const SLUG   = 'cpkamra-settings';

	/**
	 * Every setting, all of them on or off, with its default. Never a secret
	 * here: the option is in every backup of the database, and comes back
	 * with a restore.
	 */
	const DEFAULTS = array(
		'pre_update' => true, // ask for a backup before an automatic update
	);

	/** Seconds the screen waits for the agent in all, which may read the list of the backups. */
	const TIMEOUT = 8.0;

	/** @var Plugin */
	private $plugin;

	public function __construct( Plugin $plugin ) {
		$this->plugin = $plugin;
	}

	/**
	 * A setting; its default as long as nothing was saved.
	 */
	public static function get( string $name ): bool {
		$saved = get_option( self::OPTION );
		return is_array( $saved ) && isset( $saved[ $name ] ) ? (bool) $saved[ $name ] : self::DEFAULTS[ $name ];
	}

	public function register(): void {
		register_setting(
			self::GROUP,
			self::OPTION,
			array(
				'type'              => 'array',
				'sanitize_callback' => array( $this, 'sanitize' ),
				'default'           => self::DEFAULTS,
				'show_in_rest'      => false,
			)
		);
		add_settings_section( 'cpkamra_updates', __( 'Automatic updates', 'cpkamra-restore' ), '__return_null', self::SLUG );
		add_settings_field( 'cpkamra_pre_update', __( 'Backup before updates', 'cpkamra-restore' ), array( $this, 'pre_update' ), self::SLUG, 'cpkamra_updates' );
	}

	/**
	 * Only the known settings, each as a boolean. One that the form did not
	 * send stays as it is: the screen offers no box for a setting that is not
	 * available, and it must be on again when the provider makes it so.
	 *
	 * @param mixed $in
	 * @return array<string,bool>
	 */
	public function sanitize( $in ): array {
		$out = array();
		foreach ( array_keys( self::DEFAULTS ) as $name ) {
			$out[ $name ] = is_array( $in ) && isset( $in[ $name ] ) ? ! empty( $in[ $name ] ) : self::get( $name );
		}
		return $out;
	}

	/**
	 * The backup before automatic updates: the box, what it covers, and what
	 * the last such backup did, as the agent has it.
	 */
	public function pre_update(): void {
		$end = microtime( true ) + self::TIMEOUT;
		$off = $this->pre_update_off( $end );
		echo '<fieldset><legend class="screen-reader-text"><span>' . esc_html__( 'Backup before updates', 'cpkamra-restore' ) . '</span></legend>';
		if ( null === $off ) {
			// the unchecked box sends nothing, so that this says "off"
			echo '<input type="hidden" name="' . esc_attr( self::OPTION ) . '[pre_update]" value="0">';
		}
		echo '<label for="cpkamra_pre_update"><input type="checkbox" id="cpkamra_pre_update" name="' . esc_attr( self::OPTION ) . '[pre_update]" value="1" aria-describedby="cpkamra_pre_update_about"';
		checked( null === $off && self::get( 'pre_update' ) );
		disabled( null !== $off );
		echo '> ' . esc_html__( 'Back up the account before WordPress updates itself, a plugin or a theme automatically', 'cpkamra-restore' ) . '</label>';
		if ( null !== $off ) {
			echo '<p id="cpkamra_pre_update_about"><strong>' . esc_html__( 'Not available:', 'cpkamra-restore' ) . '</strong> ' . esc_html( $off ) . '</p></fieldset>';
			return;
		}
		echo '<p class="description" id="cpkamra_pre_update_about">'
			. esc_html__( 'The update waits for the backup, 2 minutes at most, and then goes ahead in any case: also when the backup fails, takes longer or cannot be started.', 'cpkamra-restore' ) . ' '
			. esc_html__( 'Updates that you start yourself, with “Update now” for example, are not covered: press “Back up now” on the Status screen first.', 'cpkamra-restore' ) . '</p>';
		if ( State::READY === $this->plugin->state()->kind() ) {
			echo '<p class="description">' . esc_html( $this->last_before_update( self::left( $end ) ) ) . '</p>';
		}
		echo '</fieldset>';
	}

	/**
	 * Why there can be no backup before an update; null when there can be, or
	 * when the agent cannot say it now.
	 */
	private function pre_update_off( float $end ): ?string {
		$state = $this->plugin->state();
		if ( State::DOWN === $state->kind() ) {
			return null;
		}
		if ( State::READY !== $state->kind() ) {
			$said = Labels::agent_text( $state );
			return '' === $said ? Labels::headline( $state ) : $said;
		}
		try {
			$site = $this->plugin->api()->site( self::left( $end ) );
		} catch ( Failure $e ) {
			return null;
		}
		if ( $site->can( 'pre_update' ) ) {
			return null;
		}
		$reason = $site->reason( 'pre_update' );
		return null === $reason ? __( 'Your hosting provider has not turned this on for this account', 'cpkamra-restore' ) : Messages::render( $reason );
	}

	private static function left( float $end ): float {
		return max( 0.1, $end - microtime( true ) );
	}

	private function last_before_update( float $timeout ): string {
		try {
			$points = $this->plugin->api()->points( $timeout );
		} catch ( Failure $e ) {
			return __( 'The last backup before an update cannot be read at the moment.', 'cpkamra-restore' );
		}
		foreach ( $points as $point ) { // the newest first
			if ( 'before_update' === $point->label() ) {
				/* translators: %s: when, e.g. "5 hours ago (December 24, 2026 2:00 am)" */
				return sprintf( __( 'Last backup before an update: %s.', 'cpkamra-restore' ), Labels::when( $point->time() ) );
			}
			if ( 'during_update' === $point->label() ) {
				/* translators: %s: when, e.g. "5 hours ago (December 24, 2026 2:00 am)" */
				return sprintf( __( 'Last backup before an update: %s. It ended after the update had gone ahead, so it may hold parts of both versions.', 'cpkamra-restore' ), Labels::when( $point->time() ) );
			}
		}
		return __( 'There is no backup from before an update yet.', 'cpkamra-restore' );
	}

	public function render(): void {
		if ( ! Access::allowed() ) {
			return;
		}
		echo '<div class="wrap"><h1>' . esc_html__( 'cpKamra settings', 'cpkamra-restore' ) . '</h1>';
		// options.php files its "Settings saved." under 'general' and prints
		// it by itself only on the screens below Settings
		settings_errors( 'general' );
		settings_errors( self::GROUP );
		echo '<form method="post" action="options.php">';
		settings_fields( self::GROUP );
		do_settings_sections( self::SLUG );
		submit_button();
		echo '</form></div>';
	}
}
