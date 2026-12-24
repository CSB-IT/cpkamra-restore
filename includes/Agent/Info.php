<?php
/**
 * What GET /v1/u/info says about the account, as far as the plugin uses it.
 *
 * @package CPKamra
 */

namespace CPKamra\Agent;

defined( 'ABSPATH' ) || exit;

/**
 * Keys it does not know are ignored, and a missing one means "not said": the
 * agent may be older or newer than the plugin.
 */
final class Info {

	/** @var string */
	private $account;
	/** @var string */
	private $home;
	/** @var string[] */
	private $capabilities = array();
	/** @var Text|null */
	private $off_reason;
	/** @var int */
	private $last_run = 0;
	/** @var string */
	private $last_status = '';
	/** @var int */
	private $last_good = 0;
	/** @var int */
	private $next = 0;
	/** @var BackupNow|null */
	private $backup_now;

	private function __construct( string $account, string $home ) {
		$this->account = $account;
		$this->home    = $home;
	}

	/**
	 * @param array<int|string,mixed> $json
	 * @throws Failure When it is not that answer.
	 */
	public static function from( array $json ): self {
		if ( ! isset( $json['account'], $json['home'] ) || ! is_string( $json['account'] ) || ! is_string( $json['home'] ) || '' === $json['account'] ) {
			throw new Failure( 'bad_response' );
		}
		$info             = new self( $json['account'], $json['home'] );
		$info->next       = Json::time( $json['next_backup'] ?? null );
		$info->off_reason = Text::from( $json['wordpress_off'] ?? null );
		if ( isset( $json['capabilities'] ) && is_array( $json['capabilities'] ) ) {
			$info->capabilities = array_values( array_filter( $json['capabilities'], 'is_string' ) );
		}
		if ( isset( $json['backup_now'] ) && is_array( $json['backup_now'] ) ) {
			$info->backup_now = new BackupNow( $json['backup_now'] );
		}
		if ( isset( $json['last_backup'] ) && is_array( $json['last_backup'] ) ) {
			$last              = $json['last_backup'];
			$info->last_run    = Json::time( $last['last_run_at'] ?? null );
			$info->last_status = isset( $last['last_status'] ) && is_string( $last['last_status'] ) ? $last['last_status'] : '';
			// after a run that saved nothing, the files' own times still say
			// how old the newest backup is
			$info->last_good = in_array( $info->last_status, array( 'ok', 'warning', 'partial' ), true )
				? $info->last_run
				: max( Json::time( $last['files_current_at'] ?? null ), Json::time( $last['files_ok_at'] ?? null ) );
		}
		return $info;
	}

	public function account(): string {
		return $this->account;
	}

	/**
	 * The account's home directory.
	 */
	public function home(): string {
		return $this->home;
	}

	public function has( string $capability ): bool {
		return in_array( $capability, $this->capabilities, true );
	}

	/**
	 * Why WordPress sites cannot be restored on this account, in the agent's
	 * words; null when it does not say.
	 */
	public function off_reason(): ?Text {
		return $this->off_reason;
	}

	/**
	 * When the account's last backup run started, however it ended; 0: never.
	 */
	public function last_run(): int {
		return $this->last_run;
	}

	/**
	 * Whether that run saved nothing.
	 */
	public function last_failed(): bool {
		return 'failed' === $this->last_status;
	}

	/**
	 * Whether that run saved only parts of the account.
	 */
	public function last_partial(): bool {
		return 'partial' === $this->last_status;
	}

	/**
	 * When the last run that saved something started; 0: none known.
	 */
	public function last_good(): int {
		return $this->last_good;
	}

	/**
	 * The next scheduled backup; 0: not said.
	 */
	public function next(): int {
		return $this->next;
	}

	/**
	 * Null when the account may not start backups.
	 */
	public function backup_now(): ?BackupNow {
		return $this->backup_now;
	}
}
