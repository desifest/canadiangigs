<?php
/**
 * HeyGen API client.
 *
 * Thin wrapper around the HeyGen v1/v2 REST API. All calls go through
 * wp_remote_request() so they honour the WordPress HTTP API filters,
 * proxy settings and SSL handling.
 *
 * @package HeyGen_Integration
 */

defined( 'ABSPATH' ) || exit;

/**
 * Class HeyGen_API
 */
class HeyGen_API {

	/**
	 * Cached API key.
	 *
	 * @var string
	 */
	protected $api_key;

	/**
	 * Constructor.
	 *
	 * @param string $api_key Optional explicit API key. When omitted the
	 *                        key is read from the plugin settings.
	 */
	public function __construct( $api_key = '' ) {
		if ( ! empty( $api_key ) ) {
			$this->api_key = $api_key;
		} else {
			$settings      = get_option( HEYGEN_INTEGRATION_OPTION_KEY, array() );
			$this->api_key = isset( $settings['api_key'] ) ? (string) $settings['api_key'] : '';
		}
	}

	/**
	 * Whether an API key is configured.
	 *
	 * @return bool
	 */
	public function has_api_key() {
		return ! empty( $this->api_key );
	}

	/**
	 * List avatars (GET /v2/avatars).
	 *
	 * @return array|WP_Error Decoded payload or error.
	 */
	public function list_avatars() {
		return $this->request( 'GET', '/v2/avatars' );
	}

	/**
	 * List voices (GET /v2/voices).
	 *
	 * @return array|WP_Error
	 */
	public function list_voices() {
		return $this->request( 'GET', '/v2/voices' );
	}

	/**
	 * Generate a new video (POST /v2/video/generate).
	 *
	 * @param array $args {
	 *     Generation arguments.
	 *
	 *     @type string $avatar_id Avatar identifier.
	 *     @type string $voice_id  Voice identifier.
	 *     @type string $input_text Script to be spoken.
	 *     @type string $title     Optional video title.
	 *     @type int    $width     Optional dimension width (default 1280).
	 *     @type int    $height    Optional dimension height (default 720).
	 *     @type bool   $test      Optional test-mode flag.
	 *     @type string $background Optional solid colour background, e.g. "#008000".
	 * }
	 * @return array|WP_Error
	 */
	public function generate_video( $args ) {
		$defaults = array(
			'avatar_id'  => '',
			'voice_id'   => '',
			'input_text' => '',
			'title'      => '',
			'width'      => 1280,
			'height'     => 720,
			'test'       => true,
			'background' => '#ffffff',
		);
		$args = wp_parse_args( $args, $defaults );

		if ( empty( $args['avatar_id'] ) || empty( $args['voice_id'] ) || empty( $args['input_text'] ) ) {
			return new WP_Error(
				'heygen_missing_args',
				__( 'avatar_id, voice_id, and input_text are required to generate a video.', 'heygen-integration' )
			);
		}

		$body = array(
			'title'        => (string) $args['title'],
			'test'         => (bool) $args['test'],
			'dimension'    => array(
				'width'  => (int) $args['width'],
				'height' => (int) $args['height'],
			),
			'video_inputs' => array(
				array(
					'character'  => array(
						'type'         => 'avatar',
						'avatar_id'    => (string) $args['avatar_id'],
						'avatar_style' => 'normal',
					),
					'voice'      => array(
						'type'     => 'text',
						'voice_id' => (string) $args['voice_id'],
						'input_text' => (string) $args['input_text'],
					),
					'background' => array(
						'type'  => 'color',
						'value' => (string) $args['background'],
					),
				),
			),
		);

		return $this->request( 'POST', '/v2/video/generate', $body );
	}

	/**
	 * Get the status of a previously generated video (GET /v1/video_status.get).
	 *
	 * @param string $video_id The HeyGen video identifier.
	 * @return array|WP_Error
	 */
	public function get_video_status( $video_id ) {
		$video_id = (string) $video_id;
		if ( '' === $video_id ) {
			return new WP_Error( 'heygen_missing_video_id', __( 'A video_id is required.', 'heygen-integration' ) );
		}
		return $this->request( 'GET', '/v1/video_status.get', array( 'video_id' => $video_id ) );
	}

	/**
	 * Perform an authenticated HTTP request against the HeyGen API.
	 *
	 * @param string $method HTTP method (GET or POST).
	 * @param string $path   Path portion of the URL, beginning with a slash.
	 * @param array  $payload Body data for POST, or query args for GET.
	 *
	 * @return array|WP_Error Decoded JSON body on success.
	 */
	protected function request( $method, $path, $payload = array() ) {
		if ( ! $this->has_api_key() ) {
			return new WP_Error(
				'heygen_no_api_key',
				__( 'No HeyGen API key has been configured. Set one under Settings → HeyGen.', 'heygen-integration' )
			);
		}

		$method = strtoupper( $method );
		$url    = HEYGEN_INTEGRATION_API_BASE . $path;

		if ( 'GET' === $method && ! empty( $payload ) ) {
			$url = add_query_arg( $payload, $url );
		}

		$args = array(
			'method'  => $method,
			'timeout' => 30,
			'headers' => array(
				'X-Api-Key'    => $this->api_key,
				'Accept'       => 'application/json',
				'Content-Type' => 'application/json',
			),
		);

		if ( 'POST' === $method ) {
			$args['body'] = wp_json_encode( $payload );
		}

		$response = wp_remote_request( $url, $args );

		if ( is_wp_error( $response ) ) {
			return $response;
		}

		$code = wp_remote_retrieve_response_code( $response );
		$body = wp_remote_retrieve_body( $response );
		$data = json_decode( $body, true );

		if ( $code < 200 || $code >= 300 ) {
			$message = is_array( $data ) && isset( $data['message'] )
				? $data['message']
				: sprintf( /* translators: %d: HTTP status code */ __( 'HeyGen API request failed with status %d.', 'heygen-integration' ), $code );
			return new WP_Error( 'heygen_http_' . $code, $message, $data );
		}

		if ( null === $data && '' !== $body ) {
			return new WP_Error( 'heygen_invalid_json', __( 'HeyGen API returned an invalid JSON response.', 'heygen-integration' ), $body );
		}

		return is_array( $data ) ? $data : array();
	}
}
