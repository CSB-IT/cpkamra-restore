<?php
/**
 * One backup: what it holds, and the form that restores everything, the
 * files or the database of it.
 *
 * @package CPKamra
 */

namespace CPKamra\Admin;

defined( 'ABSPATH' ) || exit;

use CPKamra\Agent\Messages;
use CPKamra\Agent\Point;
use CPKamra\Agent\SiteInfo;
use CPKamra\Restore\Opcache;
use CPKamra\Restore\Order;
use CPKamra\Site\Path;

/**
 * The view of one backup.
 */
final class PointView {

	/** @var RestoreForm */
	private $form;
	/** @var SiteInfo */
	private $site;
	/** @var Point */
	private $point;
	/** @var Order */
	private $order;

	public function __construct( RestoreForm $form, SiteInfo $site, Point $point, Order $order ) {
		$this->form  = $form;
		$this->site  = $site;
		$this->point = $point;
		$this->order = $order;
	}

	/**
	 * Why nothing can be restored on this site at all, if so.
	 */
	public static function not_offered( SiteInfo $site ): void {
		$text = '';
		if ( ! RestorePage::may_write() ) {
			$text = __( 'WordPress does not allow plugins to change files here (DISALLOW_FILE_MODS in wp-config.php, or another plugin). A restore writes files, so it is not offered. You can look into the backups and download from them.', 'cpkamra-restore' );
		} elseif ( ! $site->can( 'restore' ) ) {
			$reason = $site->reason( 'restore' );
			$text   = null === $reason ? __( 'cpKamra does not offer this for this site.', 'cpkamra-restore' ) : Messages::render( $reason );
		}
		if ( '' !== $text ) {
			echo '<div class="notice notice-info inline"><p>' . esc_html( $text ) . '</p></div>';
		}
	}

	/**
	 * The way back to the list, and which backup this is.
	 */
	public static function heading( Point $point ): void {
		echo '<p><a href="' . esc_url( Admin::url( RestorePage::SLUG ) ) . '">' . esc_html__( '← All backups', 'cpkamra-restore' ) . '</a></p>';
		/* translators: %s: date and time of a backup */
		echo '<h2>' . esc_html( sprintf( __( 'Backup of %s', 'cpkamra-restore' ), Labels::date( $point->time() ) ) ) . '</h2>';
		$warning = $point->warning();
		if ( null !== $warning ) {
			echo '<div class="notice notice-warning inline"><p>' . esc_html( Messages::render( $warning ) ) . '</p></div>';
		}
	}

	public function render(): void {
		self::heading( $this->point );
		$this->facts();
		self::not_offered( $this->site );
		$offered = RestorePage::may_write() && $this->site->can( 'restore' );
		$limit   = $this->site->restore_limit();
		if ( $offered && null !== $limit ) {
			/* translators: 1: number of restores left, 2: number of restores allowed, 3: number of hours */
			echo '<p class="description">' . esc_html( vsprintf( __( 'Restores you can still start: %1$d. Your hosting provider allows %2$d within %3$d hours.', 'cpkamra-restore' ), $limit ) ) . '</p>';
		}
		RestoreForm::render(
			array( 'point' => $this->point->id() ),
			function () use ( $offered ) {
				if ( $offered ) {
					Admin::postbox( __( 'Restore the site', 'cpkamra-restore' ), array( $this, 'restore' ) );
				}
				Admin::postbox( $offered ? __( 'Or only a part of it', 'cpkamra-restore' ) : __( 'Look into the backup', 'cpkamra-restore' ), array( $this, 'parts' ) );
			}
		);
	}

	private function facts(): void {
		$rows = array( __( 'What it holds', 'cpkamra-restore' ) => RestoreText::content( $this->point ) );
		if ( RestoreText::files_differ( $this->point ) ) {
			/* translators: %s: date and time */
			$rows[ __( 'Files', 'cpkamra-restore' ) ] = sprintf( __( 'Saved on %s: the backups after it found no change in them, or no longer have them.', 'cpkamra-restore' ), Labels::date( $this->point->files_time() ) );
		}
		if ( RestoreText::sizes( $this->point ) ) {
			$rows[ __( 'Size', 'cpkamra-restore' ) ] = implode( ', ', RestoreText::sizes( $this->point ) );
		}
		if ( '' !== $this->point->wordpress() ) {
			$rows['WordPress'] = $this->order->other_core()
				/* translators: 1: WordPress version of the backup, 2: WordPress version of the site */
				? sprintf( __( '%1$s (the site has %2$s now)', 'cpkamra-restore' ), $this->point->wordpress(), $this->point->wordpress_now() )
				/* translators: %s: WordPress version */
				: sprintf( __( '%s, as the site has now', 'cpkamra-restore' ), $this->point->wordpress() );
		}
		if ( '' !== RestoreText::label( $this->point ) ) {
			$rows[ __( 'Note', 'cpkamra-restore' ) ] = RestoreText::label( $this->point );
		}
		echo '<table class="widefat striped"><tbody>';
		foreach ( $rows as $name => $text ) {
			echo '<tr><th scope="row">' . esc_html( $name ) . '</th><td>' . esc_html( $text ) . '</td></tr>';
		}
		echo '</tbody></table>';
	}

	/**
	 * The box with the three scopes, what they do and the confirmation.
	 */
	public function restore(): void {
		$scopes = array(
			Order::EVERYTHING => array( __( 'Everything', 'cpkamra-restore' ), __( 'The files and the database: the site as it was.', 'cpkamra-restore' ) ),
			Order::DATABASE   => array( __( 'Only the database', 'cpkamra-restore' ), __( 'Posts, pages, comments, orders, users and settings. The files stay.', 'cpkamra-restore' ) ),
			Order::FILES      => array( __( 'Only the files', 'cpkamra-restore' ), __( 'WordPress, plugins, themes and uploads. The database stays.', 'cpkamra-restore' ) ),
		);
		$why    = array_map( array( $this->order, 'problem' ), array_combine( array_keys( $scopes ), array_keys( $scopes ) ) );
		$free   = array_keys( $why, '', true );
		$picked = in_array( $this->form->scope, $free, true ) ? $this->form->scope : ( $free[0] ?? '' );
		echo '<fieldset><legend class="screen-reader-text">' . esc_html__( 'What to restore', 'cpkamra-restore' ) . '</legend>';
		foreach ( $scopes as $scope => list( $label, $text ) ) {
			$id = 'cpkamra-scope-' . $scope;
			echo '<p><label for="' . esc_attr( $id ) . '"><input type="radio" id="' . esc_attr( $id ) . '" name="cpkamra_scope" value="' . esc_attr( $scope ) . '" aria-describedby="' . esc_attr( $id ) . '-text"' . checked( $picked, $scope, false ) . disabled( '' !== $why[ $scope ], true, false ) . ' /> <strong>' . esc_html( $label ) . '</strong></label><br />';
			echo '<span class="description" id="' . esc_attr( $id ) . '-text">' . esc_html( '' === $why[ $scope ] ? $text : $why[ $scope ] ) . '</span></p>';
		}
		echo '</fieldset>';
		if ( ! $free ) {
			return;
		}
		/* translators: %s: date and time of a backup */
		echo '<div class="notice notice-warning inline"><p><strong>' . esc_html( sprintf( __( 'This overwrites the site. What was changed or added after %s is lost: posts, comments, orders, users, uploads, updates.', 'cpkamra-restore' ), Labels::date( $this->point->time() ) ) ) . '</strong></p></div>';
		echo '<ul class="ul-disc">';
		echo '<li>' . esc_html__( 'Visitors see a maintenance page while the site is being changed.', 'cpkamra-restore' ) . '</li>';
		echo '<li>' . esc_html__( 'Restoring the database ends your login. Log in again with the password you had at the time of the backup.', 'cpkamra-restore' ) . '</li>';
		echo '<li>' . esc_html__( 'These stay as they are: wp-config.php, this plugin, and what your hosting provider leaves out of the backups.', 'cpkamra-restore' ) . '</li>';
		$this->other_sites();
		if ( ! Opcache::settings()['validate_timestamps'] ) {
			echo '<li>' . esc_html__( 'PHP is set here not to look for changes of files (opcache.validate_timestamps is off). Some visitors may get the old site, or a mix of both, until the restore has ended.', 'cpkamra-restore' ) . '</li>';
		}
		echo '</ul>';
		$this->core_change( $why );
		echo '<p><label><input type="checkbox" name="cpkamra_sure" value="1" required /> ' . esc_html__( 'I understand that the present content of the site will be overwritten.', 'cpkamra-restore' ) . '</label></p><p>';
		RestoreForm::button( 'restore', __( 'Restore this backup', 'cpkamra-restore' ), 'button button-primary' );
		echo '</p>';
	}

	private function other_sites(): void {
		$names = array();
		foreach ( $this->site->other_sites() as $path => $domains ) {
			$name    = Path::below( (string) $path, $this->site->roots() );
			$names[] = $domains ? $name . ' (' . implode( ', ', $domains ) . ')' : $name;
		}
		if ( $names ) {
			/* translators: %s: comma-separated folders, some with their domains */
			echo '<li>' . esc_html( sprintf( __( 'Other sites below the folder of this site are not part of it and stay as they are: %s', 'cpkamra-restore' ), implode( ', ', $names ) ) ) . '</li>';
		}
		$cut = $this->site->other_sites_cut();
		if ( null !== $cut ) {
			echo '<li>' . esc_html( Messages::render( $cut ) ) . '</li>';
		}
	}

	/**
	 * Another WordPress needs a word of its own, and a confirmation.
	 *
	 * @param array<string,string> $why The scopes that cannot be restored, and why.
	 */
	private function core_change( array $why ): void {
		if ( ! $this->order->other_core() ) {
			return;
		}
		$old = $this->point->wordpress();
		$now = $this->point->wordpress_now();
		echo '<div class="notice notice-warning inline"><p><strong>';
		/* translators: 1: WordPress version of the backup, 2: WordPress version of the site */
		echo esc_html( sprintf( __( 'The backup has WordPress %1$s, the site has %2$s.', 'cpkamra-restore' ), $old, $now ) ) . '</strong></p><ul class="ul-disc">';
		if ( version_compare( $old, $now, '<' ) ) {
			echo '<li>' . esc_html__( 'Only the database: WordPress asks for an update of the database at the next login.', 'cpkamra-restore' ) . '</li>';
			echo '<li>' . esc_html__( 'Only the files: the older WordPress then runs with the database of the newer one, which may not work. Restore everything instead.', 'cpkamra-restore' ) . '</li>';
		} else {
			echo '<li>' . esc_html__( 'Only the database: the older WordPress then runs with the database of a newer one, which may not work. Restore everything instead.', 'cpkamra-restore' ) . '</li>';
		}
		$files   = '' === $why[ Order::EVERYTHING ] || '' === $why[ Order::FILES ];
		$warning = $files ? $this->order->core_warning() : '';
		if ( '' !== $warning ) {
			echo '<li>' . esc_html( $warning ) . '</li>';
		}
		echo '</ul>';
		if ( $files ) {
			/* translators: %s: WordPress version */
			echo '<p><label><input type="checkbox" name="cpkamra_other_core" value="1" /> ' . esc_html( sprintf( __( 'With the files, put back WordPress %s too.', 'cpkamra-restore' ), $old ) ) . '</label></p>';
		}
		echo '</div>';
	}

	/**
	 * The box for single files and folders, and the database as a file.
	 */
	public function parts(): void {
		$snapshot = $this->point->files();
		if ( '' !== $snapshot ) {
			$url = Admin::url(
				RestorePage::SLUG,
				array(
					'point' => $this->point->id(),
					'files' => '1',
				)
			);
			echo '<p>' . esc_html__( 'Single files and folders, for example one plugin or the uploads of a month: restore them, or download them as they were.', 'cpkamra-restore' ) . '</p>';
			echo '<p><a class="button" href="' . esc_url( $url ) . '">' . esc_html__( 'Choose files and folders…', 'cpkamra-restore' ) . '</a></p>';
		}
		if ( '' !== $this->point->database() && $this->site->can( 'download' ) ) {
			echo '<p>' . esc_html__( 'The database as a file (.sql.gz), for a look at it elsewhere. It holds all data of the site, the users too: keep it safe.', 'cpkamra-restore' ) . '</p><p>';
			RestoreForm::button( 'download', __( 'Download the database', 'cpkamra-restore' ) );
			echo '</p>';
		}
	}
}
