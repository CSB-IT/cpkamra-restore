<?php
/**
 * The client of the cpKamra agent on this server: HTTP over its unix socket.
 * The only class of the plugin that opens a connection.
 *
 * @package CPKamra
 */

namespace CPKamra\Agent;

defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.WP.AlternativeFunctions.file_system_operations_fwrite, WordPress.WP.AlternativeFunctions.file_system_operations_fread, WordPress.WP.AlternativeFunctions.file_system_operations_fclose, WordPress.PHP.NoSilencedErrors.Discouraged -- a local unix socket, not a file and not a web address: WordPress's HTTP API and WP_Filesystem cannot reach one; a failed call is reported as a Failure instead of a PHP warning

/**
 * Asks the agent, within a time limit, and gives its JSON or a Failure.
 */
final class Socket {

	const PATH = '/usr/local/cpkamra/run/cpkamrad.sock';

	/** Seconds to connect, at most. */
	const CONNECT_TIMEOUT = 1.0;
	/** Seconds for a whole call, the connection included. */
	const TIMEOUT = 3.0;
	/** Bytes of an answer's body, unless a call allows more. */
	const MAX_BODY = 1048576;

	/** The errno of a path that does not exist. */
	const ENOENT = 2;

	/** @var ProcessOwner */
	private $owner;
	/** @var string */
	private $version;
	/** @var string */
	private $path;

	/**
	 * @param string $version The plugin's version, for the agent's records.
	 */
	public function __construct( ProcessOwner $owner, string $version, string $path = self::PATH ) {
		$this->owner   = $owner;
		$this->version = $version;
		$this->path    = $path;
	}

	/**
	 * Whether the socket is there for certain. Under open_basedir PHP cannot
	 * see it although a connection works: then neither this nor absent().
	 */
	public function seen(): bool {
		return '' === (string) ini_get( 'open_basedir' ) && file_exists( $this->path );
	}

	/**
	 * Whether there is no socket for certain.
	 */
	public function absent(): bool {
		return '' === (string) ini_get( 'open_basedir' ) && ! file_exists( $this->path );
	}

	/**
	 * Whether PHP has the functions for a connection (disable_functions).
	 */
	public static function possible(): bool {
		return function_exists( 'stream_socket_client' ) && function_exists( 'stream_select' );
	}

	/**
	 * GET $route.
	 *
	 * @param string                        $route    For example "/v1/u/info".
	 * @param array<string,string|string[]> $query    A list of values repeats the name.
	 * @param float                         $timeout  Seconds for the whole call.
	 * @param int                           $max_body Bytes of the answer's body, at most.
	 * @return array<int|string,mixed>
	 * @throws Failure When there is no usable answer.
	 */
	public function get( string $route, array $query = array(), float $timeout = self::TIMEOUT, int $max_body = self::MAX_BODY ): array {
		$pairs = array();
		foreach ( $query as $name => $values ) {
			foreach ( (array) $values as $value ) {
				$pairs[] = rawurlencode( $name ) . '=' . rawurlencode( $value );
			}
		}
		return $this->call( 'GET', $route, implode( '&', $pairs ), '', $timeout, $max_body );
	}

	/**
	 * POST $body as JSON to $route.
	 *
	 * @param array<string,mixed> $body
	 * @param float               $timeout Seconds for the whole call.
	 * @return array<int|string,mixed>
	 * @throws Failure When there is no usable answer.
	 */
	public function post( string $route, array $body = array(), float $timeout = self::TIMEOUT ): array {
		$json = wp_json_encode( (object) $body, JSON_UNESCAPED_SLASHES );
		if ( false === $json ) {
			throw new Failure( 'bad_request' );
		}
		return $this->call( 'POST', $route, '', $json, $timeout, self::MAX_BODY );
	}

	/**
	 * @return array<int|string,mixed>
	 * @throws Failure When there is no usable answer.
	 */
	private function call( string $method, string $route, string $query, string $body, float $timeout, int $max_body ): array {
		if ( 1 !== preg_match( '#^/v1/u(?:/[a-z0-9-]+)+$#D', $route ) ) {
			throw new Failure( 'bad_request' );
		}
		$deadline = self::now() + $timeout;
		$sock     = $this->connect( min( self::CONNECT_TIMEOUT, $timeout ) );
		try {
			self::send(
				$sock,
				$method . ' ' . $route . ( '' === $query ? '' : '?' . $query ) . " HTTP/1.0\r\n"
				. "Host: cpkamrad\r\nX-CPKamra-Client: wordpress/" . $this->version . "\r\n"
				. "Content-Type: application/json\r\nContent-Length: " . strlen( $body ) . "\r\n\r\n" . $body,
				$deadline
			);
			$answer = self::receive( $sock, $deadline, $max_body );
		} finally {
			fclose( $sock );
		}
		$json = $answer->json();
		if ( $answer->status() >= 400 ) {
			$text = null === $json ? null : ( Text::from( $json['msg'] ?? null ) ?? Text::from( $json['error'] ?? null ) );
			$e    = new Refusal( $answer->status(), $text ); // PHPCS takes what is passed in a throw for output
			throw $e;
		}
		if ( $answer->status() >= 300 || null === $json ) {
			throw new Failure( 'bad_response' );
		}
		return $json;
	}

	/**
	 * @return resource
	 * @throws Failure When there is no agent, PHP may not ask it, or it does not accept.
	 */
	private function connect( float $timeout ) {
		if ( $this->absent() ) {
			throw new Failure( 'no_socket' );
		}
		if ( ! self::possible() ) {
			throw new Failure( 'no_function' );
		}
		$this->owner->check();
		$errno = 0;
		$error = '';
		$sock  = @stream_socket_client( 'unix://' . $this->path, $errno, $error, $timeout );
		if ( false === $sock ) {
			if ( self::ENOENT === $errno ) {
				throw new Failure( 'no_socket' );
			}
			throw new Failure( 'connect' );
		}
		stream_set_blocking( $sock, false );
		return $sock;
	}

	/**
	 * Write all of $data. Only a positive byte count is a write: fwrite()
	 * gives false or 0 when it fails, and null under a PHP security extension
	 * that blocks it.
	 *
	 * @param resource $sock
	 * @throws Failure When the agent does not take it, or not in time.
	 */
	private static function send( $sock, string $data, float $deadline ): void {
		$size = strlen( $data );
		for ( $sent = 0; $sent < $size; $sent += $n ) {
			self::wait( $sock, true, $deadline );
			$n = @fwrite( $sock, substr( $data, $sent, 65536 ) );
			if ( ! is_int( $n ) || $n < 1 ) {
				throw new Failure( 'send' );
			}
		}
	}

	/**
	 * @param resource $sock
	 * @throws Failure When the answer is no answer of the agent, too large or late.
	 */
	private static function receive( $sock, float $deadline, int $max_body ): HttpAnswer {
		$answer = new HttpAnswer( $max_body );
		do {
			self::wait( $sock, false, $deadline );
			$bytes = @fread( $sock, 65536 );
			$whole = is_string( $bytes ) && '' !== $bytes && $answer->feed( $bytes );
		} while ( ! $whole && is_string( $bytes ) && ! feof( $sock ) );
		$answer->finish();
		return $answer;
	}

	/**
	 * Wait until the socket takes bytes ($write) or has some, or has ended.
	 * The socket itself never blocks: PHP's own time limit for a stream does
	 * not hold for a write on every system.
	 *
	 * @param resource $sock
	 * @throws Failure When that is not before $deadline.
	 */
	private static function wait( $sock, bool $write, float $deadline ): void {
		$left   = max( 0, $deadline - self::now() );
		$reads  = $write ? null : array( $sock );
		$writes = $write ? array( $sock ) : null;
		$others = null;
		if ( 1 !== @stream_select( $reads, $writes, $others, (int) $left, (int) ( ( $left - (int) $left ) * 1000000 ) ) ) {
			throw new Failure( 'timeout' );
		}
	}

	/**
	 * Seconds of a clock that never jumps.
	 */
	private static function now(): float {
		return hrtime( true ) / 1e9;
	}
}
