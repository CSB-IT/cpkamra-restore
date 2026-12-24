<?php
/**
 * The requirements of the plugin, checked one by one for the Status screen.
 *
 * @package CPKamra
 */

namespace CPKamra\Admin;

defined( 'ABSPATH' ) || exit;

use CPKamra\Agent\Failure;
use CPKamra\Agent\ProcessOwner;
use CPKamra\Agent\Socket;
use CPKamra\Agent\State;
use CPKamra\Site\Roots;

/**
 * Each check is a row: its name, its result and a sentence about it.
 */
final class Checks {

	const OK      = 'ok';
	const PROBLEM = 'problem';
	/** Something to know that stops nothing. */
	const NOTE = 'note';
	/** Another check has to pass first. */
	const SKIPPED = 'skipped';

	/** @var array<int,array{0:string,1:string,2:string}> */
	private $rows = array();

	/**
	 * @param bool $file_mods Whether WordPress lets plugins change files (wp_is_file_mod_allowed()).
	 */
	public function __construct( State $state, ProcessOwner $owner, Roots $roots, bool $file_mods ) {
		$this->server( $state );
		$this->php( $owner );
		$this->agent( $state );
		$this->site( $roots, $state );
		$this->add(
			__( 'Changes to files', 'cpkamra-restore' ),
			$file_mods ? self::OK : self::PROBLEM,
			$file_mods
				? __( 'WordPress allows plugins to change files.', 'cpkamra-restore' )
				: __( 'WordPress does not allow plugins to change files here (DISALLOW_FILE_MODS in wp-config.php, or another plugin). A restore writes files, so it is not offered.', 'cpkamra-restore' )
		);
	}

	/**
	 * @return array<int,array{0:string,1:string,2:string}> Name, result (a constant of this class), text.
	 */
	public function rows(): array {
		return $this->rows;
	}

	private function add( string $name, string $result, string $text ): void {
		$this->rows[] = array( $name, $result, $text );
	}

	private function server( State $state ): void {
		$name = __( 'cpKamra on this server', 'cpkamra-restore' );
		if ( State::ABSENT === $state->kind() ) {
			$this->add( $name, self::PROBLEM, Labels::failure( 'no_socket' ) );
		} elseif ( State::UNSUITABLE === $state->kind() ) {
			$this->add( $name, self::SKIPPED, __( 'Checked once PHP can ask it.', 'cpkamra-restore' ) );
		} else {
			$this->add( $name, self::OK, __( 'Found.', 'cpkamra-restore' ) );
		}
	}

	private function php( ProcessOwner $owner ): void {
		$can = Socket::possible();
		$this->add(
			__( 'PHP functions', 'cpkamra-restore' ),
			$can ? self::OK : self::PROBLEM,
			$can ? __( 'PHP can open the connection.', 'cpkamra-restore' ) : Labels::failure( 'no_function' )
		);
		$name = __( 'User of PHP', 'cpkamra-restore' );
		try {
			$owner->check();
			$this->add( $name, self::OK, __( 'PHP runs as the owner of the files of this site.', 'cpkamra-restore' ) );
		} catch ( Failure $e ) {
			$this->add( $name, self::PROBLEM, Labels::failure( $e->reason() ) );
		}
	}

	private function agent( State $state ): void {
		$answer  = __( 'Answer of cpKamra', 'cpkamra-restore' );
		$account = __( 'Turned on for this account', 'cpkamra-restore' );
		if ( ! $state->agent_seen() ) {
			$this->add( $answer, self::SKIPPED, __( 'Checked once the connection is possible.', 'cpkamra-restore' ) );
			$this->add( $account, self::SKIPPED, __( 'Checked once cpKamra answers.', 'cpkamra-restore' ) );
			return;
		}
		$said = Labels::agent_text( $state );
		if ( State::DOWN === $state->kind() ) {
			$text = '' === $state->reason() ? Labels::failure( 'refused' ) : Labels::failure( $state->reason() );
			/* translators: 1: what is wrong, 2: the message of cpKamra */
			$this->add( $answer, self::PROBLEM, '' === $said ? $text : sprintf( __( '%1$s It says: %2$s', 'cpkamra-restore' ), $text, $said ) );
			$this->add( $account, self::SKIPPED, __( 'Checked once cpKamra answers.', 'cpkamra-restore' ) );
			return;
		}
		$this->add( $answer, self::OK, __( 'cpKamra answers.', 'cpkamra-restore' ) );
		if ( State::READY === $state->kind() ) {
			$this->add( $account, self::OK, __( 'Restoring from WordPress is turned on.', 'cpkamra-restore' ) );
			return;
		}
		$text = __( 'Restoring from WordPress is not turned on.', 'cpkamra-restore' );
		/* translators: 1: what is wrong, 2: the message of cpKamra */
		$this->add( $account, self::PROBLEM, '' === $said ? $text : sprintf( __( '%1$s It says: %2$s', 'cpkamra-restore' ), $text, $said ) );
	}

	private function site( Roots $roots, State $state ): void {
		$name    = __( 'Folders of the site', 'cpkamra-restore' );
		$list    = implode( ', ', $roots->roots() );
		$info    = $state->info();
		$outside = null === $info ? array() : $roots->outside( $info->home() );
		if ( $outside ) {
			/* translators: 1: comma-separated folders, 2: the home directory of the account */
			$this->add( $name, self::PROBLEM, sprintf( __( 'Not below the home directory of the account (%2$s), so cpKamra cannot restore them: %1$s', 'cpkamra-restore' ), implode( ', ', $outside ), $info->home() ) );
		} elseif ( $roots->left_out() ) {
			/* translators: 1: comma-separated folders of the site, 2: comma-separated folders elsewhere */
			$this->add( $name, self::NOTE, sprintf( __( '%1$s. WordPress also uses folders elsewhere, which a restore leaves as they are: %2$s', 'cpkamra-restore' ), $list, implode( ', ', $roots->left_out() ) ) );
		} else {
			$this->add( $name, self::OK, $list );
		}
	}
}
