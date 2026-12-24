<?php
/**
 * The site's backups, newest first, as a native WP_List_Table.
 *
 * @package CPKamra
 */

namespace CPKamra\Admin;

defined( 'ABSPATH' ) || exit;

use CPKamra\Agent\Messages;
use CPKamra\Agent\Point;

if ( ! class_exists( 'WP_List_Table' ) ) {
	require_once ABSPATH . 'wp-admin/includes/class-wp-list-table.php';
}

/**
 * List of backups.
 */
final class PointsTable extends \WP_List_Table {

	/** @var Point[] */
	private $points;
	/** @var bool */
	private $restores;

	/**
	 * @param Point[] $points
	 * @param bool    $restores Whether a restore can be offered; a download always can.
	 */
	public function __construct( array $points, bool $restores ) {
		parent::__construct(
			array(
				'singular' => 'backup',
				'plural'   => 'backups',
				'ajax'     => false,
			)
		);
		$this->points   = $points;
		$this->restores = $restores;
	}

	public function get_columns() {
		return array(
			'time'    => __( 'Backup', 'cpkamra-restore' ),
			'content' => __( 'What it holds', 'cpkamra-restore' ),
			'size'    => __( 'Size', 'cpkamra-restore' ),
			'note'    => __( 'Note', 'cpkamra-restore' ),
		);
	}

	protected function get_primary_column_name() {
		return 'time';
	}

	public function prepare_items() {
		$this->_column_headers = array( $this->get_columns(), array(), array(), 'time' );
		$this->items           = $this->points;
	}

	public function no_items() {
		esc_html_e( 'There is no backup of this site yet. Your hosting provider makes the backups on a schedule.', 'cpkamra-restore' );
	}

	/**
	 * @param Point $item
	 */
	protected function column_time( $item ) {
		$date    = Labels::date( $item->time() );
		$url     = Admin::url( RestorePage::SLUG, array( 'point' => $item->id() ) );
		$actions = array();
		if ( $this->restores ) {
			/* translators: %s: date and time of a backup */
			$actions['restore'] = '<a href="' . esc_url( $url ) . '" aria-label="' . esc_attr( sprintf( __( 'Restore the backup of %s', 'cpkamra-restore' ), $date ) ) . '">' . esc_html__( 'Restore…', 'cpkamra-restore' ) . '</a>';
		}
		if ( '' !== $item->files() ) {
			/* translators: %s: date and time of a backup */
			$actions['files'] = '<a href="' . esc_url( add_query_arg( 'files', '1', $url ) ) . '" aria-label="' . esc_attr( sprintf( __( 'Choose files and folders in the backup of %s', 'cpkamra-restore' ), $date ) ) . '">' . esc_html__( 'Files and folders…', 'cpkamra-restore' ) . '</a>';
		}
		echo '<strong><a class="row-title" href="' . esc_url( $url ) . '">' . esc_html( $date ) . '</a></strong><br />' . esc_html( Labels::ago( $item->time() ) );
		echo $this->row_actions( $actions, true ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- built from escaped parts
	}

	/**
	 * @param Point $item
	 */
	protected function column_content( $item ) {
		echo esc_html( RestoreText::content( $item ) );
		if ( RestoreText::files_differ( $item ) ) {
			/* translators: %s: date and time */
			echo '<br /><span class="description">' . esc_html( sprintf( __( 'Files from %s', 'cpkamra-restore' ), Labels::date( $item->files_time() ) ) ) . '</span>';
		}
	}

	/**
	 * @param Point $item
	 */
	protected function column_size( $item ) {
		$lines = array_map( 'esc_html', RestoreText::sizes( $item ) );
		echo $lines ? implode( '<br />', $lines ) : '—'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- each line is escaped above
	}

	/**
	 * @param Point $item
	 */
	protected function column_note( $item ) {
		echo esc_html( RestoreText::label( $item ) );
		$warning = $item->warning();
		if ( null !== $warning ) {
			echo '' === RestoreText::label( $item ) ? '' : '<br />';
			echo '<span class="dashicons dashicons-warning" aria-hidden="true"></span> ' . esc_html( Messages::render( $warning ) );
		}
	}
}
