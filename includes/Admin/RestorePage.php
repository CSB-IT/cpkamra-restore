<?php
/**
 * cpKamra → Restore: the backups of the site, one backup with what can be
 * restored of it, the step "Choose what to restore", and a job.
 *
 * Works without JavaScript: every step is a page or a posted form, and a
 * job's page loads itself again. The agent is asked, and a form is carried
 * out, before the page starts, so that a job's page can be redirected to: its
 * address holds the job's id, the one thing that must outlive the restore of
 * the database.
 *
 * @package CPKamra
 */

namespace CPKamra\Admin;

defined( 'ABSPATH' ) || exit;

use CPKamra\Access;
use CPKamra\Agent\Api;
use CPKamra\Agent\Failure;
use CPKamra\Agent\Job;
use CPKamra\Agent\Point;
use CPKamra\Agent\Refusal;
use CPKamra\Agent\SiteInfo;
use CPKamra\Agent\State;
use CPKamra\Plugin;
use CPKamra\Restore\Opcache;
use CPKamra\Restore\Order;

/**
 * Restore screen.
 */
final class RestorePage {

	const SLUG = 'cpkamra-restore';

	/** @var Plugin */
	private $plugin;
	/** @var Api */
	private $api;
	/** @var string what went wrong, for the top of the page */
	private $error = '';
	/** @var callable():void|null what the page shows */
	private $view;

	public function __construct( Plugin $plugin ) {
		$this->plugin = $plugin;
	}

	/**
	 * What the address asks for. These only choose a view, so there is no
	 * nonce: the login after a restore leads here too.
	 *
	 * @return array{job:int,point:string,files:bool}
	 */
	public static function address(): array {
		$get = static function ( string $name, string $form ): string {
			$value = filter_input( INPUT_GET, $name, FILTER_VALIDATE_REGEXP, array( 'options' => array( 'regexp' => $form ) ) );
			return is_string( $value ) ? $value : '';
		};
		return array(
			'job'   => (int) $get( 'job', '/^[1-9][0-9]{0,15}$/D' ),
			'point' => $get( 'point', Point::ID ),
			'files' => '1' === $get( 'files', '/^1$/D' ),
		);
	}

	/**
	 * The address of a job's page.
	 */
	public static function job_url( int $id ): string {
		return Admin::url( self::SLUG, array( 'job' => (string) $id ) );
	}

	/**
	 * Whether WordPress lets a plugin change files. A restore writes PHP
	 * files.
	 */
	public static function may_write(): bool {
		return (bool) wp_is_file_mod_allowed( 'cpkamra_restore' );
	}

	/**
	 * Before the page starts.
	 *
	 * @param array{job:int,point:string,files:bool} $address
	 */
	public function load( array $address ): void {
		if ( ! Access::allowed() || State::READY !== $this->plugin->state()->kind() ) {
			return;
		}
		$this->api = $this->plugin->api();
		$form      = RestoreForm::posted();
		try {
			if ( null !== $form ) {
				$this->act( $form );
			} elseif ( $address['job'] > 0 ) {
				$this->show_job( $address['job'] );
			} elseif ( '' !== $address['point'] ) {
				$form           = new RestoreForm();
				$form->point    = $address['point'];
				$form->choosing = $address['files'];
				$form->choice   = new Choice();
				$this->show_point( $form, $this->site() );
			} else {
				$this->show_points( $this->site() );
			}
		} catch ( Failure $e ) {
			$this->error = Labels::refusal( $e );
		}
	}

	public function render(): void {
		if ( ! Access::allowed() ) {
			return;
		}
		echo '<div class="wrap"><h1>' . esc_html__( 'Restore', 'cpkamra-restore' ) . '</h1>';
		$state = $this->plugin->state();
		if ( State::READY !== $state->kind() ) {
			Admin::postbox(
				Labels::headline( $state ),
				static function () use ( $state ) {
					echo '<p>' . esc_html( Labels::explanation( $state ) ) . '</p>';
					echo '<p><a class="button" href="' . esc_url( Admin::url( Admin::SLUG ) ) . '">' . esc_html__( 'See what is missing', 'cpkamra-restore' ) . '</a></p>';
				}
			);
		}
		if ( '' !== $this->error ) {
			echo '<div class="notice notice-error" role="alert"><p>' . esc_html( $this->error ) . '</p></div>';
			if ( null === $this->view ) {
				echo '<p><a href="' . esc_url( Admin::url( self::SLUG ) ) . '">' . esc_html__( '← All backups', 'cpkamra-restore' ) . '</a></p>';
			}
		}
		if ( null !== $this->view ) {
			( $this->view )();
		}
		echo '</div>';
	}

	/**
	 * What the agent says about the site. A restore that waits or runs
	 * already is all this screen is about then, on a page with its id.
	 *
	 * @throws Failure As Api.
	 */
	private function site(): SiteInfo {
		$site   = $this->api->site();
		$active = $site->active_restore();
		if ( null !== $active ) {
			self::go_to( $active->id() );
		}
		return $site;
	}

	private static function go_to( int $job ): void {
		wp_safe_redirect( self::job_url( $job ) );
		exit;
	}

	/**
	 * Carry out a posted form.
	 *
	 * @throws Failure As Api, when there is nothing to show without the answer.
	 */
	private function act( RestoreForm $form ): void {
		if ( 'cancel' === $form->does ) {
			$this->cancel( $form->job );
			return;
		}
		$site = $this->site();
		if ( '' === $form->point ) {
			$this->show_points( $site );
			return;
		}
		if ( 'remove' === $form->does && null !== $form->choice ) {
			$form->choice->remove( (string) $form->path );
		} elseif ( 'open' === $form->does ) {
			$form->folder = (string) $form->path;
		}
		$starts = 'restore' === $form->does || 'download' === $form->does;
		$this->show_point( $form, $site, $starts ? $this->start( $form, $site ) : null );
	}

	/**
	 * Cancel the job. Its page is shown here, with the error, when the agent
	 * refuses.
	 *
	 * @throws Failure As Api, when there is no answer.
	 */
	private function cancel( int $job ): void {
		try {
			$this->api->cancel( $job );
			self::go_to( $job );
		} catch ( Refusal $e ) {
			$this->error = Labels::refusal( $e );
		}
		$this->show_job( $job );
	}

	/**
	 * Queue the restore or the download and go to its page. When that is
	 * refused, the error is to be shown with the backup, which is returned.
	 *
	 * @throws Failure As Api, when there is no backup to show.
	 */
	private function start( RestoreForm $form, SiteInfo $site ): Point {
		$point = $this->api->point( $form->point );
		try {
			$job = 'restore' === $form->does ? $this->restore( $form, $site, $point ) : $this->download( $form, $point );
			if ( null !== $job ) {
				self::go_to( $job->id() );
			}
		} catch ( Failure $e ) {
			$this->error = Labels::refusal( $e );
		}
		return $point;
	}

	/**
	 * Queue the restore. Null, with the error to show, when the form is not
	 * complete.
	 *
	 * @throws Failure As Api.
	 */
	private function restore( RestoreForm $form, SiteInfo $site, Point $point ): ?Job {
		$order       = new Order( $site, $point, $this->plugin->file() );
		$paths       = null === $form->choice ? array() : $form->choice->paths();
		$this->error = self::may_write() ? $order->problem( $form->scope, $paths ) : __( 'WordPress does not allow plugins to change files here, so nothing can be restored from this screen.', 'cpkamra-restore' );
		if ( null === $form->choice ) {
			$this->error = __( 'The choice of files could not be read, so nothing was started. Choose again.', 'cpkamra-restore' );
		}
		if ( '' === $this->error && ! $form->sure ) {
			$this->error = __( 'Nothing was started: confirm first that the present content will be overwritten.', 'cpkamra-restore' );
		}
		if ( '' === $this->error && $order->changes_core( $form->scope ) && ! $form->other_core ) {
			/* translators: %s: WordPress version */
			$this->error = sprintf( __( 'Nothing was started: this backup has another WordPress. Confirm that WordPress %s is to be put back.', 'cpkamra-restore' ), $point->wordpress() );
		}
		if ( '' !== $this->error ) {
			return null;
		}
		// a compiled .maintenance of an earlier update would let visitors in
		// where PHP does not look at the files again
		Opcache::invalidate( $site->roots()[0] . '/.maintenance' );
		return $this->api->restore( $order->request( $form->scope, $paths ) );
	}

	/**
	 * Queue the download of the database, or of a file or folder.
	 *
	 * @throws Failure As Api.
	 */
	private function download( RestoreForm $form, Point $point ): ?Job {
		if ( null === $form->path ) { // not the database instead
			$this->error = __( 'The choice of files could not be read, so nothing was started. Choose again.', 'cpkamra-restore' );
			return null;
		}
		$snapshot = '' === $form->path ? $point->database() : $point->files();
		if ( '' === $snapshot ) {
			$this->error = __( 'This backup does not hold that.', 'cpkamra-restore' );
			return null;
		}
		return $this->api->download( $snapshot, $form->path );
	}

	/**
	 * @throws Failure As Api.
	 */
	private function show_points( SiteInfo $site ): void {
		$points     = $this->api->points();
		$this->view = static function () use ( $points, $site ) {
			echo '<p>' . esc_html__( 'These are the backups that your hosting provider made of this site. Choose one to see what can be restored from it; nothing changes before you confirm it.', 'cpkamra-restore' ) . '</p>';
			PointView::not_offered( $site );
			$table = new PointsTable( $points, self::may_write() && $site->can( 'restore' ) );
			$table->prepare_items();
			$table->display();
		};
	}

	/**
	 * One backup, or a folder of it.
	 *
	 * @param Point|null $point When it was asked for already.
	 * @throws Failure As Api.
	 */
	private function show_point( RestoreForm $form, SiteInfo $site, ?Point $point = null ): void {
		$point = $point ?? $this->api->point( $form->point );
		$order = new Order( $site, $point, $this->plugin->file() );
		if ( ! $form->choosing || '' === $point->files() ) {
			$this->view = array( new PointView( $form, $site, $point, $order ), 'render' );
			return;
		}
		if ( null === $form->choice ) {
			$form->choice = new Choice();
		}
		$roots = $site->roots();
		if ( '' === $form->folder && 1 === count( $roots ) ) {
			$form->folder = $roots[0];
		}
		$entries = null;
		if ( '' !== $form->folder ) {
			try {
				$entries = $this->api->browse( $point->files(), $form->folder );
			} catch ( Failure $e ) {
				$this->error = '' === $this->error ? Labels::refusal( $e ) : $this->error;
				$entries     = array();
			}
		}
		$this->view = array( new ChooserView( $form, $site, $point, $order, $entries ), 'render' );
	}

	/**
	 * @throws Failure When the agent does not know the job.
	 */
	private function show_job( int $id ): void {
		$job = null;
		try {
			$job = $this->api->job( $id );
		} catch ( Failure $e ) {
			if ( $e instanceof Refusal && 404 === $e->status() ) {
				throw $e;
			}
			$this->error = Labels::refusal( $e ); // it is looked for again
		}
		$view = new JobView( $id, $job, $this->plugin );
		$view->load();
		$this->view = array( $view, 'render' );
	}
}
