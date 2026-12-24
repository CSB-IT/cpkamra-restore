<?php
/**
 * Why a call to the agent has no answer.
 *
 * @package CPKamra
 */

namespace CPKamra\Agent;

defined( 'ABSPATH' ) || exit;

/**
 * Its message is a code, never a text: the screens turn it into one
 * (Admin\Labels::failure()). The codes:
 *
 *  - no_socket: this server has no cpKamra;
 *  - no_function: stream_socket_client() or stream_select() is disabled;
 *  - not_owner, as_root, owner_unknown: PHP does not run as the owner of the
 *    site's files, runs as root, or cannot tell;
 *  - connect: the socket is there, but nothing accepts the connection;
 *  - send, timeout: the request was not taken, or not answered in time;
 *  - bad_response, too_large: the answer is not one of the agent's;
 *  - bad_request: the plugin made a request that cannot be sent;
 *  - no_file: a download's file is not there, or is not the agent's;
 *  - refused: the agent answered with an error (Refusal).
 */
class Failure extends \RuntimeException {

	public function reason(): string {
		return $this->getMessage();
	}
}
