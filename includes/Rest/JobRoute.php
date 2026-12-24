<?php
/**
 * GET cpkamra/v1/job/<id>: how far a job is, for assets/restore.js. For
 * administrators only, with WordPress's REST nonce, as every route that
 * uses the login cookie.
 *
 * @package CPKamra
 */

namespace CPKamra\Rest;

defined( 'ABSPATH' ) || exit;

use CPKamra\Access;
use CPKamra\Admin\Labels;
use CPKamra\Admin\RestoreText;
use CPKamra\Agent\Failure;
use CPKamra\Plugin;

/**
 * The one REST route of the plugin.
 */
final class JobRoute {

	const NAMESPACE_V1 = 'cpkamra/v1';

	/** @var Plugin */
	private $plugin;

	public function __construct( Plugin $plugin ) {
		$this->plugin = $plugin;
	}

	/**
	 * The path of a job for wp.apiFetch.
	 */
	public static function path( int $id ): string {
		return '/' . self::NAMESPACE_V1 . '/job/' . $id;
	}

	public function register(): void {
		register_rest_route(
			self::NAMESPACE_V1,
			'/job/(?P<id>[1-9][0-9]{0,15})',
			array(
				'methods'             => 'GET',
				'callback'            => array( $this, 'answer' ),
				'permission_callback' => array( Access::class, 'allowed' ),
				'args'                => array(
					'id' => array(
						'type'              => 'integer',
						'sanitize_callback' => 'absint',
					),
				),
			)
		);
	}

	/**
	 * A failure is an answer too, with the text for the page: an error
	 * status would look to the script like the maintenance or the logout.
	 *
	 * @param \ArrayAccess<string,mixed> $request
	 * @return array<string,mixed>
	 */
	public function answer( $request ): array {
		try {
			$job = $this->plugin->api()->job( (int) $request['id'] );
		} catch ( Failure $e ) {
			return array(
				'finished'   => false,
				'cancelable' => false,
				'text'       => Labels::refusal( $e ),
			);
		}
		return array(
			'finished'   => $job->finished(),
			'cancelable' => $job->cancelable(),
			'text'       => RestoreText::line( $job ),
		);
	}
}
