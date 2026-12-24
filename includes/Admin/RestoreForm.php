<?php
/**
 * What was posted to the Restore screen: its one form, with a button for
 * everything it can do.
 *
 * @package CPKamra
 */

namespace CPKamra\Admin;

defined( 'ABSPATH' ) || exit;

use CPKamra\Agent\Point;
use CPKamra\Site\Path;

/**
 * The fields, read once, where the nonce is checked.
 */
final class RestoreForm {

	const NONCE = 'cpkamra_restore';

	/** @var string what the pressed button does: restore, download, cancel, open, page or remove */
	public $does = '';
	/** @var string|null the path the button is for; '' when it is for none, null when it cannot be read */
	public $path = '';
	/** @var string the id of the backup */
	public $point = '';
	/** @var string "everything", "files", "database", "paths" or '' */
	public $scope = '';
	/** @var string the folder that was open */
	public $folder = '';
	/** @var int the page of that folder to show, from 1 */
	public $page = 1;
	/** @var Choice|null null when it cannot be read */
	public $choice;
	/** @var bool whether the form was that of the step "Choose what to restore" */
	public $choosing = false;
	/** @var bool */
	public $sure = false;
	/** @var bool */
	public $other_core = false;
	/** @var int */
	public $job = 0;

	/**
	 * Null when nothing was posted. Ends the request when the nonce is not
	 * right.
	 *
	 * All fields are lower-case letters, digits, - and _, which is just what
	 * sanitize_key() leaves; file names are in hex.
	 */
	public static function posted(): ?self {
		if ( ! isset( $_POST['cpkamra_do'] ) ) {
			return null;
		}
		check_admin_referer( self::NONCE );
		$form             = new self();
		$do               = explode( '-', sanitize_key( wp_unslash( $_POST['cpkamra_do'] ) ), 2 );
		$point            = isset( $_POST['cpkamra_point'] ) ? sanitize_key( wp_unslash( $_POST['cpkamra_point'] ) ) : '';
		$folder           = isset( $_POST['cpkamra_folder'] ) ? sanitize_key( wp_unslash( $_POST['cpkamra_folder'] ) ) : '';
		$kept             = isset( $_POST['cpkamra_chosen'] ) ? sanitize_key( wp_unslash( $_POST['cpkamra_chosen'] ) ) : '';
		$added            = isset( $_POST['cpkamra_add'] ) && is_array( $_POST['cpkamra_add'] ) ? array_map( 'sanitize_key', wp_unslash( $_POST['cpkamra_add'] ) ) : array();
		$form->scope      = isset( $_POST['cpkamra_scope'] ) ? sanitize_key( wp_unslash( $_POST['cpkamra_scope'] ) ) : '';
		$form->job        = isset( $_POST['cpkamra_job'] ) ? absint( $_POST['cpkamra_job'] ) : 0;
		$form->sure       = ! empty( $_POST['cpkamra_sure'] );
		$form->other_core = ! empty( $_POST['cpkamra_other_core'] );
		$form->choosing   = isset( $_POST['cpkamra_chosen'] );

		$form->does   = $do[0];
		$form->point  = 1 === preg_match( Point::ID, $point ) ? $point : '';
		$form->folder = Path::from_hex( $folder );
		$form->choice = Choice::from( $kept, $added );
		if ( 'page' === $form->does ) {
			$form->page = max( 1, absint( $do[1] ?? 1 ) );
		} else {
			$hex        = $do[1] ?? '';
			$form->path = Path::from_hex( $hex );
			if ( '' !== $hex && '' === $form->path ) {
				$form->path = null;
			}
		}
		return $form;
	}

	/**
	 * A button of the form.
	 *
	 * @param string $does  What it does, a word of $does with "-" and its value.
	 * @param string $label Its text.
	 * @param string $kind  Its classes.
	 * @param string $aria  Its name for a screen reader, when the text alone does not say enough.
	 */
	public static function button( string $does, string $label, string $kind = 'button', string $aria = '' ): void {
		echo '<button type="submit" name="cpkamra_do" value="' . esc_attr( $does ) . '" class="' . esc_attr( $kind ) . '"';
		if ( '' !== $aria ) {
			echo ' aria-label="' . esc_attr( $aria ) . '"';
		}
		if ( 'restore' !== $does ) {
			echo ' formnovalidate'; // the confirmation is for the restore only
		}
		echo '>' . esc_html( $label ) . '</button>';
	}

	/**
	 * The form around what $body prints.
	 *
	 * @param array<string,string> $fields Hidden fields.
	 * @param callable():void      $body
	 */
	public static function render( array $fields, callable $body ): void {
		echo '<form method="post" action="' . esc_url( Admin::url( RestorePage::SLUG ) ) . '">';
		wp_nonce_field( self::NONCE );
		foreach ( $fields as $name => $value ) {
			echo '<input type="hidden" name="' . esc_attr( 'cpkamra_' . $name ) . '" value="' . esc_attr( $value ) . '" />';
		}
		$body();
		echo '</form>';
	}
}
