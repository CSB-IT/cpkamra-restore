<?php
/**
 * Reads one HTTP answer of the agent, strictly: anything that is not exactly
 * an answer the agent gives is refused, never guessed at.
 *
 * @package CPKamra
 */

namespace CPKamra\Agent;

defined( 'ABSPATH' ) || exit;

/**
 * Fed with the bytes as they come.
 */
final class HttpAnswer {

	/** Bytes of the status line and the headers together. */
	const MAX_HEAD = 16384;

	/** @var int */
	private $max_body;
	/** @var string what was fed and is not a parsed head */
	private $buffer = '';
	/** @var int 0 until the head is there */
	private $status = 0;
	/** @var int|null Content-Length; null: the body ends with the connection */
	private $length;

	public function __construct( int $max_body ) {
		$this->max_body = $max_body;
	}

	/**
	 * Take the next bytes.
	 *
	 * @return bool Whether the answer is whole (a body without a length never is: finish()).
	 * @throws Failure When it is no answer of the agent, or too large.
	 */
	public function feed( string $bytes ): bool {
		$this->buffer .= $bytes;
		if ( 0 === $this->status ) {
			$end = strpos( $this->buffer, "\r\n\r\n" );
			if ( self::MAX_HEAD < ( false === $end ? strlen( $this->buffer ) : $end ) ) {
				throw new Failure( 'too_large' );
			}
			if ( false === $end ) {
				return false;
			}
			$this->head( substr( $this->buffer, 0, $end ) );
			$this->buffer = (string) substr( $this->buffer, $end + 4 );
		}
		if ( strlen( $this->buffer ) > $this->max_body || (int) $this->length > $this->max_body ) {
			throw new Failure( 'too_large' );
		}
		return null !== $this->length && strlen( $this->buffer ) >= $this->length;
	}

	/**
	 * The connection ended.
	 *
	 * @throws Failure When the answer is not whole.
	 */
	public function finish(): void {
		if ( 0 === $this->status || ( null !== $this->length && strlen( $this->buffer ) !== $this->length ) ) {
			throw new Failure( 'bad_response' );
		}
	}

	public function status(): int {
		return $this->status;
	}

	/**
	 * The body's JSON, an object or a list; null when it is something else.
	 *
	 * @return array<int|string,mixed>|null
	 */
	public function json(): ?array {
		$value = json_decode( $this->buffer, true, 64 );
		return is_array( $value ) ? $value : null;
	}

	/**
	 * @throws Failure When the head is not one of HTTP/1.0 or 1.1.
	 */
	private function head( string $head ): void {
		$lines = explode( "\r\n", $head );
		if ( 1 !== preg_match( '#^HTTP/1\.[01] ([2-5][0-9]{2})(?: [\x20-\x7e]*)?$#D', (string) array_shift( $lines ), $status ) ) {
			throw new Failure( 'bad_response' );
		}
		foreach ( $lines as $line ) {
			if ( 1 !== preg_match( '/^([A-Za-z0-9-]+):[ \t]*([^\x00-\x08\x0a-\x1f\x7f]*)$/D', $line, $m ) ) {
				throw new Failure( 'bad_response' );
			}
			$name = strtolower( $m[1] );
			// the request is HTTP/1.0, so the agent never sends chunks
			if ( 'transfer-encoding' === $name ) {
				throw new Failure( 'bad_response' );
			}
			if ( 'content-length' === $name ) {
				$value = rtrim( $m[2], " \t" );
				if ( null !== $this->length || 1 !== preg_match( '/^[0-9]{1,15}$/D', $value ) ) {
					throw new Failure( 'bad_response' );
				}
				$this->length = (int) $value;
			}
		}
		$this->status = (int) $status[1];
	}
}
