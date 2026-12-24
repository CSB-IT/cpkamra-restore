<?php
/**
 * Bootstrap: registers the WordPress hooks and builds the agent's client on
 * demand. One instance, created by cpkamra-restore.php and captured by the
 * hooks; no static state.
 *
 * @package CPKamra
 */

namespace CPKamra;

defined( 'ABSPATH' ) || exit;

use CPKamra\Agent\Api;
use CPKamra\Agent\ProcessOwner;
use CPKamra\Agent\Socket;
use CPKamra\Agent\State;
use CPKamra\Backup\Backups;
use CPKamra\Backup\PreUpdateHook;
use CPKamra\Restore\Marker;
use CPKamra\Site\Roots;
use CPKamra\Site\Site;
use CPKamra\Site\WpEnvironment;

/**
 * The plugin.
 */
final class Plugin {

	/** @var string */
	private $file;
	/** @var Socket|null */
	private $socket;
	/** @var State|null the agent's state, asked for once per request */
	private $state;

	/**
	 * @param Socket|null $socket The agent's client (the tests give one with another path).
	 */
	public function __construct( string $file, ?Socket $socket = null ) {
		$this->file   = $file;
		$this->socket = $socket;
	}

	public function file(): string {
		return $this->file;
	}

	/**
	 * A visitor's request costs one look for a file and three hooks: that of
	 * the REST route, and two that only automatic updates call, as
	 * WordPress can run its cron, and its updates with it, in any request.
	 */
	public function register(): void {
		$marker = new Marker( dirname( $this->file ) );
		if ( $marker->waits() ) {
			$marker->work(
				array( $this, 'api' ),
				static function (): array {
					return ( new Roots( new WpEnvironment() ) )->roots();
				}
			);
		}
		if ( Access::site_supported() ) {
			( new PreUpdateHook( $this ) )->register();
			// where the plugin has something to say; a visitor needs no translations
			add_action( is_admin() ? 'init' : 'rest_api_init', array( $this, 'load_textdomain' ) );
			add_action( 'rest_api_init', array( new Rest\JobRoute( $this ), 'register' ) );
		}
		if ( is_admin() && Access::site_supported() ) {
			( new Admin\Admin( $this ) )->register();
		}
	}

	/**
	 * The plugin's own translations, until translate.wordpress.org has them:
	 * hosting providers install the plugin from elsewhere too.
	 */
	public function load_textdomain(): void {
		load_plugin_textdomain( 'cpkamra-restore', false, dirname( plugin_basename( $this->file ) ) . '/languages' ); // phpcs:ignore PluginCheck.CodeAnalysis.DiscouragedFunctions.load_plugin_textdomainFound -- the plugin ships its translations, see above
	}

	public function socket(): Socket {
		if ( null === $this->socket ) {
			$this->socket = new Socket( new ProcessOwner( ABSPATH ), CPKAMRA_VERSION );
		}
		return $this->socket;
	}

	/**
	 * The backups that the plugin asks for.
	 */
	public function backups(): Backups {
		return new Backups( $this->socket(), self::site() );
	}

	/**
	 * The agent's routes for this site.
	 */
	public function api(): Api {
		return new Api( $this->socket(), self::site() );
	}

	private static function site(): Site {
		return Site::current( new Roots( new WpEnvironment() ) );
	}

	/**
	 * What the agent says about this account. A page asks once, however many
	 * of its parts show it, so an agent that does not answer delays the page
	 * by one time limit only.
	 */
	public function state(): State {
		if ( null === $this->state ) {
			$this->state = State::read( $this->socket() );
		}
		return $this->state;
	}

	/**
	 * Whether this server has cpKamra. Asks the agent only when its socket
	 * cannot be seen from PHP (open_basedir).
	 */
	public function has_agent(): bool {
		return $this->socket()->seen() || ( ! $this->socket()->absent() && $this->state()->agent_seen() );
	}
}
