<?php
/**
 * The step "Choose what to restore": the files of the site in one backup,
 * folder by folder, to tick for a restore or to download. It only shows
 * names, sizes and times. Nothing here changes a file by itself, or shows
 * what is in one.
 *
 * Every folder is a button of the form, so that the choice goes along
 * without JavaScript.
 *
 * @package CPKamra
 */

namespace CPKamra\Admin;

defined( 'ABSPATH' ) || exit;

use CPKamra\Agent\Entry;
use CPKamra\Agent\Point;
use CPKamra\Agent\SiteInfo;
use CPKamra\Restore\Order;
use CPKamra\Site\Path;

/**
 * The view of one folder.
 */
final class ChooserView {

	/**
	 * Entries on one page. Each has a tick box, and PHP drops the fields of a
	 * form above max_input_vars (1000) without a word.
	 */
	const PER_PAGE = 200;

	/** @var RestoreForm */
	private $form;
	/** @var SiteInfo */
	private $site;
	/** @var Point */
	private $point;
	/** @var Order */
	private $order;
	/** @var Entry[]|null */
	private $entries;
	/** @var bool */
	private $restores;

	/**
	 * @param Entry[]|null $entries Of the form's folder; null for the list of the site's folders.
	 */
	public function __construct( RestoreForm $form, SiteInfo $site, Point $point, Order $order, ?array $entries ) {
		$this->form     = $form;
		$this->site     = $site;
		$this->point    = $point;
		$this->order    = $order;
		$this->entries  = $entries;
		$this->restores = RestorePage::may_write() && $site->can( 'restore' );
	}

	public function render(): void {
		PointView::heading( $this->point );
		echo '<p><a href="' . esc_url( Admin::url( RestorePage::SLUG, array( 'point' => $this->point->id() ) ) ) . '">' . esc_html__( '← Restore the whole site from this backup instead', 'cpkamra-restore' ) . '</a></p>';
		PointView::not_offered( $this->site );
		$pages = max( 1, (int) ceil( count( (array) $this->entries ) / self::PER_PAGE ) );
		$page  = min( $this->form->page, $pages );
		$shown = array_slice( (array) $this->entries, ( $page - 1 ) * self::PER_PAGE, self::PER_PAGE );
		$boxes = array();
		foreach ( $shown as $entry ) {
			if ( $this->has_box( $entry ) ) {
				$boxes[] = $entry->path();
			}
		}
		RestoreForm::render(
			array(
				'point'  => $this->point->id(),
				'scope'  => Order::PATHS,
				'folder' => bin2hex( $this->form->folder ),
				'chosen' => $this->form->choice->field( $boxes ),
			),
			function () use ( $shown, $page, $pages ) {
				echo '<h3>' . esc_html__( 'Choose what to restore', 'cpkamra-restore' ) . '</h3>';
				$this->way();
				if ( null === $this->entries ) {
					$this->folders();
				} else {
					$this->table( $shown );
					$this->pages( $page, $pages );
				}
				if ( $this->restores ) {
					$this->chosen();
				}
			}
		);
	}

	/**
	 * The folders above the open one, each a button.
	 */
	private function way(): void {
		$folder = $this->form->folder;
		$roots  = $this->site->roots();
		if ( '' === $folder ) {
			return;
		}
		$steps = array();
		if ( count( $roots ) > 1 ) {
			$steps[''] = __( 'Folders of the site', 'cpkamra-restore' );
		}
		foreach ( $roots as $root ) {
			if ( ! Path::inside( $folder, $root ) ) {
				continue;
			}
			$steps[ $root ] = Path::printable( $root );
			$at             = $root;
			foreach ( array_filter( explode( '/', substr( $folder, strlen( $root ) ) ), 'strlen' ) as $name ) {
				$at          .= '/' . $name;
				$steps[ $at ] = Path::printable( $name );
			}
			break;
		}
		echo '<p>' . esc_html__( 'Folder:', 'cpkamra-restore' ) . ' ';
		foreach ( $steps as $path => $name ) {
			if ( (string) $path === $folder ) {
				echo '<strong>' . esc_html( $name ) . '</strong>';
			} else {
				RestoreForm::button( 'open-' . bin2hex( (string) $path ), $name, 'button-link' );
				echo ' / ';
			}
		}
		echo '</p>';
	}

	/**
	 * The site's folders, when it has more than one.
	 */
	private function folders(): void {
		echo '<ul>';
		foreach ( $this->site->roots() as $root ) {
			echo '<li>';
			RestoreForm::button( 'open-' . bin2hex( $root ), Path::printable( $root ), 'button-link' );
			echo '</li>';
		}
		echo '</ul>';
	}

	/**
	 * Whether the entry has a tick box of its own: it can be restored by
	 * itself, and is not in a folder that is chosen already.
	 */
	private function has_box( Entry $entry ): bool {
		return $this->restores && '' === $this->order->stays( $entry->path(), $entry->other_site() ) && in_array( $this->form->choice->holder( $entry->path() ), array( '', $entry->path() ), true );
	}

	/**
	 * @param Entry[] $shown
	 */
	private function table( array $shown ): void {
		if ( ! $shown ) {
			echo '<p>' . esc_html__( 'There is nothing to show in this folder.', 'cpkamra-restore' ) . '</p>';
			return;
		}
		echo '<table class="wp-list-table widefat striped"><thead><tr>';
		if ( $this->restores ) {
			echo '<td class="manage-column check-column"><span class="screen-reader-text">' . esc_html__( 'Restore', 'cpkamra-restore' ) . '</span></td>';
		}
		echo '<th scope="col">' . esc_html__( 'Name', 'cpkamra-restore' ) . '</th><th scope="col">' . esc_html__( 'Size', 'cpkamra-restore' ) . '</th><th scope="col">' . esc_html__( 'Last changed', 'cpkamra-restore' ) . '</th><th scope="col">' . esc_html__( 'Download', 'cpkamra-restore' ) . '</th></tr></thead><tbody>';
		foreach ( $shown as $entry ) {
			$this->row( $entry );
		}
		echo '</tbody></table>';
	}

	private function row( Entry $entry ): void {
		$hex   = bin2hex( $entry->path() );
		$name  = $entry->name();
		$other = $entry->other_site() || $this->order->in_other_site( $entry->path() );
		$note  = $this->restores ? $this->order->stays( $entry->path(), $entry->other_site() ) : '';
		echo '<tr>';
		if ( $this->restores ) {
			echo '<th scope="row" class="check-column">';
			if ( '' === $note ) {
				$chosen = '' !== $this->form->choice->holder( $entry->path() );
				/* translators: %s: name of a file or folder */
				echo '<input type="checkbox" name="cpkamra_add[]" value="' . esc_attr( $hex ) . '" aria-label="' . esc_attr( sprintf( __( 'Restore %s', 'cpkamra-restore' ), $name ) ) . '"' . checked( $chosen, true, false ) . disabled( $this->has_box( $entry ), false, false ) . ' />';
			}
			echo '</th>';
		}
		echo '<td><span class="dashicons dashicons-' . ( $entry->is_dir() ? 'category' : 'media-default' ) . '" aria-hidden="true"></span> ';
		if ( $entry->is_dir() && ! $other ) {
			/* translators: %s: name of a folder */
			RestoreForm::button( 'open-' . $hex, $name, 'button-link', sprintf( __( 'Open the folder %s', 'cpkamra-restore' ), $name ) );
		} else {
			echo esc_html( $name );
		}
		if ( 'symlink' === $entry->type() ) {
			echo ' <span class="description">' . esc_html__( '(a link)', 'cpkamra-restore' ) . '</span>';
		}
		if ( '' !== $note ) {
			echo '<br /><span class="description">' . esc_html( $note ) . '</span>';
		}
		echo '</td><td>' . esc_html( 'file' === $entry->type() ? (string) size_format( $entry->size() ) : '—' ) . '</td>';
		echo '<td>' . esc_html( $entry->time() > 0 ? Labels::date( $entry->time() ) : '—' ) . '</td><td>';
		if ( ! $other && in_array( $entry->type(), array( 'dir', 'file' ), true ) && $this->order->downloads( $entry->path() ) ) {
			/* translators: %s: name of a file or folder */
			RestoreForm::button( 'download-' . $hex, _x( 'Download', 'verb', 'cpkamra-restore' ), 'button button-small', sprintf( __( 'Download %s', 'cpkamra-restore' ), $name ) );
		}
		echo '</td></tr>';
	}

	private function pages( int $page, int $pages ): void {
		if ( $pages < 2 ) {
			return;
		}
		echo '<p>';
		if ( $page > 1 ) {
			RestoreForm::button( 'page-' . ( $page - 1 ), __( '← Previous page', 'cpkamra-restore' ) );
		}
		/* translators: 1: number of this page, 2: number of pages, 3: number of files and folders */
		echo ' ' . esc_html( sprintf( __( 'Page %1$s of %2$s (%3$s files and folders)', 'cpkamra-restore' ), number_format_i18n( $page ), number_format_i18n( $pages ), number_format_i18n( count( (array) $this->entries ) ) ) ) . ' ';
		if ( $page < $pages ) {
			RestoreForm::button( 'page-' . ( $page + 1 ), __( 'Next page →', 'cpkamra-restore' ) );
		}
		echo '</p>';
	}

	/**
	 * What was chosen in this and the other folders, and the restore of it.
	 */
	private function chosen(): void {
		$paths = $this->form->choice->paths();
		Admin::postbox(
			__( 'Restore the chosen files and folders', 'cpkamra-restore' ),
			function () use ( $paths ) {
				echo '<p>' . esc_html__( 'Tick files and folders above. The choice stays while you open other folders.', 'cpkamra-restore' ) . '</p>';
				if ( $paths ) {
					echo '<p>' . esc_html__( 'Chosen so far:', 'cpkamra-restore' ) . '</p><ul class="ul-disc">';
					foreach ( $paths as $path ) {
						$name = Path::below( $path, $this->site->roots() );
						echo '<li><code>' . esc_html( $name ) . '</code> ';
						/* translators: %s: path of a file or folder */
						RestoreForm::button( 'remove-' . bin2hex( $path ), __( 'Remove', 'cpkamra-restore' ), 'button-link', sprintf( __( 'Remove %s from the choice', 'cpkamra-restore' ), $name ) );
						echo '</li>';
					}
					echo '</ul>';
				}
				/* translators: %s: date and time */
				echo '<div class="notice notice-warning inline"><p>' . esc_html( sprintf( __( 'The chosen files are overwritten. A chosen folder becomes what it was on %s: what was changed or added in it since then is lost. The database stays as it is.', 'cpkamra-restore' ), Labels::date( $this->point->files_time() ) ) ) . '</p></div>';
				echo '<p><label><input type="checkbox" name="cpkamra_sure" value="1" required /> ' . esc_html__( 'I understand that the present content of these files and folders will be overwritten.', 'cpkamra-restore' ) . '</label></p><p>';
				RestoreForm::button( 'restore', __( 'Restore the chosen files and folders', 'cpkamra-restore' ), 'button button-primary' );
				echo '</p>';
			}
		);
	}
}
