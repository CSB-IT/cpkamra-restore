<?php
/**
 * wp-admin integration: the top-level "cpKamra" menu, the download of a file
 * from a backup, the settings group, the dashboard widget and the Site Health
 * test. WordPress's own markup and classes only; nothing is shown outside
 * these places.
 *
 * @package CPKamra
 */

namespace CPKamra\Admin;

defined( 'ABSPATH' ) || exit;

use CPKamra\Access;
use CPKamra\Plugin;

/**
 * Admin hooks.
 */
final class Admin {

	/** The menu's slug, and the Status screen's. */
	const SLUG = 'cpkamra';

	/** @var Plugin */
	private $plugin;

	public function __construct( Plugin $plugin ) {
		$this->plugin = $plugin;
	}

	public function register(): void {
		$settings = new SettingsPage( $this->plugin );
		// one object for both entries of the screen: with two, WordPress
		// would call both and print the screen twice
		$page    = new StatusPage( $this->plugin );
		$status  = array( $page, 'render' );
		$restore = new RestorePage( $this->plugin );
		$absent  = $this->plugin->socket()->absent();
		add_action(
			'admin_menu',
			static function () use ( $settings, $status, $page, $restore, $absent ) {
				$hook = add_menu_page( __( 'cpKamra status', 'cpkamra-restore' ), 'cpKamra', Access::cap(), self::SLUG, $status, 'dashicons-backup', 81 );
				add_submenu_page( self::SLUG, __( 'cpKamra status', 'cpkamra-restore' ), __( 'Status', 'cpkamra-restore' ), Access::cap(), self::SLUG, $status );
				add_action( 'load-' . $hook, array( $page, 'load' ) );
				if ( ! $absent ) {
					// first, so the menu itself opens it: people come to restore.
					// When that is not possible, it says so and leads to Status.
					// Nothing to restore from on a server without cpKamra.
					$screen = add_submenu_page( self::SLUG, __( 'Restore from a backup', 'cpkamra-restore' ), __( 'Restore', 'cpkamra-restore' ), Access::cap(), RestorePage::SLUG, array( $restore, 'render' ), 0 );
					add_action(
						'load-' . $screen,
						static function () use ( $restore ) {
							$restore->load( RestorePage::address() );
						}
					);
				}
				if ( SettingsPage::DEFAULTS ) {
					add_submenu_page( self::SLUG, __( 'cpKamra settings', 'cpkamra-restore' ), __( 'Settings', 'cpkamra-restore' ), Access::cap(), SettingsPage::SLUG, array( $settings, 'render' ) );
				}
			}
		);
		add_action( 'admin_init', array( $settings, 'register' ) );
		// options.php saves a settings group with manage_options unless told
		// otherwise: on a network, a site's administrator could save it
		add_filter( 'option_page_capability_' . SettingsPage::GROUP, array( Access::class, 'cap' ) );
		add_action( 'admin_post_' . DownloadAction::ACTION, array( new DownloadAction( $this->plugin ), 'run' ) );
		add_action( 'wp_dashboard_setup', array( new DashboardWidget( $this->plugin ), 'register' ) );
		add_filter( 'site_status_tests', array( new SiteHealth( $this->plugin ), 'register' ) );
		add_filter(
			'plugin_action_links_' . plugin_basename( $this->plugin->file() ),
			static function ( $links ) {
				if ( Access::allowed() ) {
					array_unshift( $links, '<a href="' . esc_url( self::url( self::SLUG ) ) . '">' . esc_html__( 'Status', 'cpkamra-restore' ) . '</a>' );
				}
				return $links;
			}
		);
	}

	/**
	 * The address of a screen.
	 *
	 * @param array<string,string> $args
	 */
	public static function url( string $slug, array $args = array() ): string {
		return add_query_arg( array_merge( array( 'page' => $slug ), $args ), admin_url( 'admin.php' ) );
	}

	/**
	 * A postbox (WordPress's own box markup, not sortable) titled $title,
	 * around what $body prints.
	 *
	 * @param callable():void $body
	 */
	public static function postbox( string $title, callable $body ): void {
		echo '<div class="metabox-holder"><div class="postbox"><div class="postbox-header"><h2 class="hndle is-non-sortable">' . esc_html( $title ) . '</h2></div><div class="inside">';
		$body();
		echo '</div></div></div>';
	}
}
