<?php
/**
 * A text of the agent: an English template with {name} placeholders, and the
 * values that fill them. The template is the key of its translation.
 *
 * @package CPKamra
 */

namespace CPKamra\Agent;

defined( 'ABSPATH' ) || exit;

/**
 * The JSON forms: {"t": template, "a": {name: value}, "s": {name: text}},
 * where s holds the values that are texts themselves (a has their English
 * too), or a plain string, which is shown as it is.
 */
final class Text {

	/** @var string */
	private $template;
	/** @var array<string,string> */
	private $values = array();
	/** @var array<string,Text> */
	private $texts = array();

	private function __construct( string $template ) {
		$this->template = $template;
	}

	/**
	 * The text in $json (decoded JSON), or null when it holds none.
	 *
	 * @param mixed $json
	 */
	public static function from( $json ): ?self {
		if ( is_string( $json ) ) {
			return '' === $json ? null : new self( $json );
		}
		if ( ! is_array( $json ) || ! isset( $json['t'] ) || ! is_string( $json['t'] ) || '' === $json['t'] ) {
			return null;
		}
		$text = new self( $json['t'] );
		foreach ( isset( $json['a'] ) && is_array( $json['a'] ) ? $json['a'] : array() as $name => $value ) {
			if ( is_string( $value ) ) {
				$text->values[ (string) $name ] = $value;
			}
		}
		foreach ( isset( $json['s'] ) && is_array( $json['s'] ) ? $json['s'] : array() as $name => $value ) {
			$inner = self::from( $value );
			if ( null !== $inner ) {
				$text->texts[ (string) $name ] = $inner;
			}
		}
		return $text;
	}

	public function template(): string {
		return $this->template;
	}

	/**
	 * @return array<string,string>
	 */
	public function values(): array {
		return $this->values;
	}

	/**
	 * The text with its values, not escaped. A placeholder without a value
	 * stays as it is, as in the agent's own English.
	 *
	 * @param callable(string):string $translate The translation of a template, or the template itself.
	 */
	public function render( callable $translate ): string {
		return (string) preg_replace_callback(
			'/\{([A-Za-z0-9_]+)\}/',
			function ( $m ) use ( $translate ) {
				if ( isset( $this->texts[ $m[1] ] ) ) {
					return $this->texts[ $m[1] ]->render( $translate );
				}
				return isset( $this->values[ $m[1] ] ) ? $this->values[ $m[1] ] : $m[0];
			},
			$translate( $this->template )
		);
	}
}
