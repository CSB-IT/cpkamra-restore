<?php
/**
 * An error the agent answered.
 *
 * @package CPKamra
 */

namespace CPKamra\Agent;

defined( 'ABSPATH' ) || exit;

/**
 * The HTTP status and the agent's text, as template and values, so that a
 * screen can translate it.
 */
final class Refusal extends Failure {

	/** @var int */
	private $status;
	/** @var Text|null */
	private $text;

	public function __construct( int $status, ?Text $text ) {
		parent::__construct( 'refused' );
		$this->status = $status;
		$this->text   = $text;
	}

	public function status(): int {
		return $this->status;
	}

	/**
	 * Null when the answer had none.
	 */
	public function text(): ?Text {
		return $this->text;
	}
}
