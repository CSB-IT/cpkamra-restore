<?php
/**
 * One job of the account: how far it is, and its result. assets/restore.js
 * follows it; without JavaScript the page loads itself again.
 *
 * @package CPKamra
 */

namespace CPKamra\Admin;

defined( 'ABSPATH' ) || exit;

use CPKamra\Agent\DownloadFile;
use CPKamra\Agent\Failure;
use CPKamra\Agent\Job;
use CPKamra\Agent\Messages;
use CPKamra\Plugin;
use CPKamra\Rest\JobRoute;
use CPKamra\Restore\Opcache;

/**
 * The view of a job.
 */
final class JobView {

	const SCRIPT = 'cpkamra-restore';

	/** Seconds until a page without JavaScript loads itself again. */
	const REFRESH = 15;

	/** @var int */
	private $id;
	/** @var Job|null null when the agent gave no answer */
	private $job;
	/** @var Plugin */
	private $plugin;

	public function __construct( int $id, ?Job $job, Plugin $plugin ) {
		$this->id     = $id;
		$this->job    = $job;
		$this->plugin = $plugin;
	}

	/**
	 * What belongs into the page's head.
	 */
	public function load(): void {
		add_action( 'admin_enqueue_scripts', array( $this, 'script' ) );
		if ( ! $this->ended() ) {
			add_action(
				'admin_head',
				function () {
					echo '<noscript><meta http-equiv="refresh" content="' . esc_attr( self::REFRESH . ';url=' . esc_url_raw( RestorePage::job_url( $this->id ) ) ) . '" /></noscript>' . "\n";
				}
			);
		}
	}

	private function ended(): bool {
		return null !== $this->job && $this->job->finished();
	}

	public function script(): void {
		wp_enqueue_script( self::SCRIPT, plugins_url( 'assets/restore.js', $this->plugin->file() ), array( 'wp-a11y', 'wp-api-fetch' ), CPKAMRA_VERSION, true );
		wp_localize_script(
			self::SCRIPT,
			'cpkamraRestore',
			array(
				'path'     => JobRoute::path( $this->id ),
				'pageUrl'  => RestorePage::job_url( $this->id ),
				'loginUrl' => wp_login_url( RestorePage::job_url( $this->id ) ),
				'text'     => RestoreText::script(),
			)
		);
	}

	public function render(): void {
		if ( null === $this->job ) {
			$this->progress( __( 'cpKamra does not answer at the moment', 'cpkamra-restore' ), __( 'It may be restarting. A restore goes on without this page.', 'cpkamra-restore' ), false );
		} elseif ( ! $this->job->finished() ) {
			$this->progress( RestoreText::kind( $this->job ), RestoreText::line( $this->job ), $this->job->cancelable() );
		} else {
			$this->result( $this->job );
		}
		echo '<p><a href="' . esc_url( Admin::url( RestorePage::SLUG ) ) . '">' . esc_html__( '← All backups', 'cpkamra-restore' ) . '</a></p>';
	}

	private function progress( string $title, string $line, bool $cancelable ): void {
		$restore = null !== $this->job && $this->job->is_site_restore();
		Admin::postbox(
			$title,
			function () use ( $line, $cancelable, $restore ) {
				echo '<p id="cpkamra-line">' . esc_html( $line ) . '</p>';
				echo '<p><progress id="cpkamra-progress" aria-labelledby="cpkamra-line"></progress></p>';
				echo '<div id="cpkamra-notice"></div>';
				if ( $restore ) {
					echo '<p>' . esc_html__( 'You can leave this page: the server does the restore. Visitors see a maintenance page while the site is being changed. If your login ends, log in again and this page shows the result. The backup screen in cPanel shows it too.', 'cpkamra-restore' ) . '</p>';
				}
				echo '<div style="display:flex;gap:8px;margin-bottom:1em"><a class="button" href="' . esc_url( RestorePage::job_url( $this->id ) ) . '">' . esc_html__( 'Refresh', 'cpkamra-restore' ) . '</a>';
				if ( $cancelable ) {
					echo '<div id="cpkamra-cancel">';
					RestoreForm::render(
						array( 'job' => (string) $this->id ),
						static function () {
							RestoreForm::button( 'cancel', __( 'Cancel', 'cpkamra-restore' ) );
						}
					);
					echo '</div>';
				}
				echo '</div>';
			}
		);
	}

	private function result( Job $job ): void {
		$type = 'error';
		if ( Job::DONE === $job->state() ) {
			$type = $job->clean() ? 'success' : 'warning';
		} elseif ( Job::CANCELED === $job->state() ) {
			$type = 'info';
		}
		echo '<div id="cpkamra-result" class="notice notice-' . esc_attr( $type ) . ' inline"><p><strong>' . esc_html( RestoreText::line( $job ) ) . '</strong></p>';
		$error = $job->error();
		if ( null !== $error ) {
			echo '<p>' . esc_html( Messages::render( $error ) ) . '</p>';
		}
		self::messages( $job );
		echo '</div>';
		if ( Job::DONE === $job->state() && $job->is_download() ) {
			$this->file( $job );
		} elseif ( $job->is_site_restore() ) {
			self::after_restore( $job );
		}
	}

	/**
	 * What the agent says about the job, apart from its error.
	 */
	private static function messages( Job $job ): void {
		$messages = $job->messages();
		if ( ! $messages ) {
			return;
		}
		if ( Job::FAILED === $job->state() && $job->is_site_restore() ) {
			echo '<p>' . esc_html__( 'What it did before that:', 'cpkamra-restore' ) . '</p>';
		}
		echo '<ul class="ul-disc">';
		foreach ( $messages as $text ) {
			echo '<li>' . esc_html( Messages::render( $text ) ) . '</li>';
		}
		echo '</ul>';
	}

	/**
	 * What to do after a restore of the site that has ended.
	 */
	private static function after_restore( Job $job ): void {
		if ( Job::CANCELED !== $job->state() && Opcache::blocked() ) {
			echo '<p>' . esc_html__( 'PHP does not let this plugin clear its cache of compiled files here. If the site goes on with old code, ask your hosting provider to reload PHP.', 'cpkamra-restore' ) . '</p>';
		}
		if ( Job::DONE === $job->state() ) {
			echo '<p>' . esc_html__( 'Look at the site now. A page cache (a caching plugin, the web server or a CDN) may still show old pages: clear it if you use one.', 'cpkamra-restore' ) . '</p>';
			echo '<p><a class="button" href="' . esc_url( home_url( '/' ) ) . '">' . esc_html__( 'Open the site', 'cpkamra-restore' ) . '</a></p>';
		} elseif ( Job::FAILED === $job->state() ) {
			echo '<p>' . esc_html__( 'You can start the restore again, or ask your hosting provider for help. The backup screen in cPanel shows this restore too.', 'cpkamra-restore' ) . '</p>';
		}
	}

	/**
	 * The button that sends the file of a download.
	 */
	private function file( Job $job ): void {
		$info = $this->plugin->state()->info();
		try {
			$size = DownloadFile::open( null === $info ? '' : $info->home(), $job->file() )->size();
		} catch ( Failure $e ) {
			echo '<p>' . esc_html( Labels::failure( $e->reason() ) ) . '</p>';
			return;
		}
		echo '<p><code>' . esc_html( $job->file() ) . '</code> (' . esc_html( (string) size_format( $size ) ) . ')</p>';
		DownloadAction::form( $this->id );
		echo '<p class="description">' . esc_html__( 'The file stays on the server for some days and counts against your disk quota until it is deleted.', 'cpkamra-restore' ) . '</p>';
	}
}
