<?php
/**
 * Sends the file of a finished download to the browser (admin-post.php). By
 * POST only: a link could be followed ahead by a browser or a scanner. The
 * file stays until the agent deletes it (download_keep_days): PHP cannot
 * tell whether the browser has got all of it.
 *
 * @package CPKamra
 */

namespace CPKamra\Admin;

defined( 'ABSPATH' ) || exit;

use CPKamra\Access;
use CPKamra\Agent\DownloadFile;
use CPKamra\Agent\Failure;
use CPKamra\Agent\Job;
use CPKamra\Plugin;

/**
 * The action.
 */
final class DownloadAction {

	const ACTION = 'cpkamra_download';

	/** @var Plugin */
	private $plugin;

	public function __construct( Plugin $plugin ) {
		$this->plugin = $plugin;
	}

	/**
	 * The form with its button.
	 */
	public static function form( int $job ): void {
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
		wp_nonce_field( self::ACTION );
		echo '<input type="hidden" name="action" value="' . esc_attr( self::ACTION ) . '" /><input type="hidden" name="cpkamra_job" value="' . esc_attr( (string) $job ) . '" />';
		echo '<button type="submit" class="button button-primary">' . esc_html__( 'Download the file', 'cpkamra-restore' ) . '</button></form>';
	}

	public function run(): void {
		if ( ! Access::allowed() ) {
			wp_die( esc_html__( 'You are not allowed to do this.', 'cpkamra-restore' ), '', array( 'response' => 403 ) );
		}
		check_admin_referer( self::ACTION );
		$id = isset( $_POST['cpkamra_job'] ) ? absint( $_POST['cpkamra_job'] ) : 0;
		try {
			$file = $this->open( $id );
		} catch ( Failure $e ) {
			wp_die(
				esc_html( Labels::refusal( $e ) ),
				'',
				array(
					'response'  => 404,
					'back_link' => true,
				)
			);
		}
		$this->send( ...$file );
		exit;
	}

	/**
	 * The file that the agent names for the job.
	 *
	 * @return array{0:string,1:DownloadFile}
	 * @throws Failure When there is none.
	 */
	private function open( int $id ): array {
		$info = $this->plugin->state()->info();
		$job  = $this->plugin->api()->job( $id );
		if ( null === $info || ! $job->is_download() || Job::DONE !== $job->state() ) {
			throw new Failure( 'no_file' );
		}
		return array( $job->file(), DownloadFile::open( $info->home(), $job->file() ) );
	}

	private function send( string $name, DownloadFile $file ): void {
		// what other plugins printed or buffer would be in the file
		do {
			$cleaned = ob_get_level() > 0 && ob_end_clean();
		} while ( $cleaned );
		if ( headers_sent() ) {
			wp_die( esc_html__( 'The file cannot be sent: another plugin has already sent something to the browser.', 'cpkamra-restore' ) );
		}
		if ( function_exists( 'set_time_limit' ) ) {
			set_time_limit( 0 ); // phpcs:ignore Squiz.PHP.DiscouragedFunctions.Discouraged -- a large file and a slow line take longer than any page
		}
		nocache_headers();
		header( 'Content-Type: application/octet-stream' );
		header( 'Content-Disposition: attachment; filename="' . $name . '"' );
		header( 'X-Content-Type-Options: nosniff' );
		if ( 0 === ob_get_level() && ! ini_get( 'zlib.output_compression' ) ) {
			header( 'Content-Length: ' . $file->size() ); // compressed on the way it would be wrong
		}
		$file->each(
			static function ( string $piece ): void {
				echo $piece; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- the bytes of the file, sent as a file
				flush();
			}
		);
	}
}
