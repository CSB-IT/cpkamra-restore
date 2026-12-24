<?php
/**
 * Where the plugin stands on this server, from one question to the agent.
 *
 * @package CPKamra
 */

namespace CPKamra\Agent;

defined( 'ABSPATH' ) || exit;

/**
 * One of five kinds, with what is known behind it.
 */
final class State {

	/** This server has no cpKamra. */
	const ABSENT = 'absent';
	/** PHP is set up so that the plugin cannot ask the agent. */
	const UNSUITABLE = 'unsuitable';
	/** The agent is there and gives no usable answer now. */
	const DOWN = 'down';
	/** The hosting provider has not turned it on for this account. */
	const OFF = 'off';
	/** Everything works. */
	const READY = 'ready';

	/** The capability that this plugin needs. */
	const CAPABILITY = 'wordpress-v1';

	/** The agent's text when it cannot read whether the account has it: not the same as turned off. */
	const UNREADABLE = 'the cPanel features of this account cannot be checked right now; the server administrator can see why in the cpkamrad log';

	/** @var string */
	private $kind;
	/** @var Failure|null */
	private $failure;
	/** @var Info|null */
	private $info;

	private function __construct( string $kind, ?Failure $failure, ?Info $info ) {
		$this->kind    = $kind;
		$this->failure = $failure;
		$this->info    = $info;
	}

	/**
	 * Ask the agent. Never throws.
	 */
	public static function read( Socket $socket ): self {
		try {
			$info = Info::from( $socket->get( '/v1/u/info' ) );
			return new self( $info->has( self::CAPABILITY ) ? self::READY : self::OFF, null, $info );
		} catch ( Failure $e ) {
			return new self( self::kind_of( $e ), $e, null );
		}
	}

	private static function kind_of( Failure $e ): string {
		if ( $e instanceof Refusal ) {
			$text = null === $e->text() ? '' : $e->text()->template();
			return 403 === $e->status() && self::UNREADABLE !== $text ? self::OFF : self::DOWN;
		}
		switch ( $e->reason() ) {
			case 'no_socket':
				return self::ABSENT;
			case 'no_function':
			case 'not_owner':
			case 'as_root':
			case 'owner_unknown':
				return self::UNSUITABLE;
			default:
				return self::DOWN;
		}
	}

	public function kind(): string {
		return $this->kind;
	}

	/**
	 * Whether the question itself showed that the server has an agent.
	 */
	public function agent_seen(): bool {
		return in_array( $this->kind, array( self::DOWN, self::OFF, self::READY ), true );
	}

	/**
	 * The Failure's code, '' when the agent answered.
	 */
	public function reason(): string {
		return null === $this->failure ? '' : $this->failure->reason();
	}

	/**
	 * What the agent itself says about a refusal, or about being turned off.
	 */
	public function agent_text(): ?Text {
		if ( $this->failure instanceof Refusal ) {
			return $this->failure->text();
		}
		return null === $this->info ? null : $this->info->off_reason();
	}

	/**
	 * Null unless the agent answered.
	 */
	public function info(): ?Info {
		return $this->info;
	}
}
