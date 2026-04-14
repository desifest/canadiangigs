<?php
/**
 * WP-CLI commands for the HeyGen integration.
 *
 * Exposes the HeyGen v2 API through `wp heygen <subcommand>` so the
 * service can be driven from the terminal alongside other WP-CLI tasks.
 *
 * @package HeyGen_Integration
 */

defined( 'ABSPATH' ) || exit;

if ( ! class_exists( 'WP_CLI' ) ) {
	return;
}

/**
 * Manage HeyGen avatar videos from the command line.
 */
class HeyGen_CLI {

	/**
	 * List available HeyGen avatars.
	 *
	 * ## OPTIONS
	 *
	 * [--format=<format>]
	 * : Output format (table, csv, json, yaml, ids). Default: table.
	 *
	 * [--fields=<fields>]
	 * : Comma-separated list of fields to display.
	 *
	 * ## EXAMPLES
	 *
	 *     wp heygen avatars
	 *     wp heygen avatars --format=json
	 *     wp heygen avatars --fields=avatar_id,avatar_name,gender
	 *
	 * @when after_wp_load
	 *
	 * @param array $args       Positional arguments (unused).
	 * @param array $assoc_args Associative arguments.
	 */
	public function avatars( $args, $assoc_args ) {
		$client   = new HeyGen_API();
		$response = $client->list_avatars();
		$this->bail_on_error( $response );

		$avatars = array();
		if ( isset( $response['data']['avatars'] ) && is_array( $response['data']['avatars'] ) ) {
			$avatars = $response['data']['avatars'];
		} elseif ( isset( $response['avatars'] ) && is_array( $response['avatars'] ) ) {
			$avatars = $response['avatars'];
		}

		if ( empty( $avatars ) ) {
			WP_CLI::warning( 'No avatars returned by the HeyGen API.' );
			return;
		}

		$format = isset( $assoc_args['format'] ) ? $assoc_args['format'] : 'table';
		$fields = isset( $assoc_args['fields'] )
			? array_map( 'trim', explode( ',', $assoc_args['fields'] ) )
			: array( 'avatar_id', 'avatar_name', 'gender' );

		WP_CLI\Utils\format_items( $format, $avatars, $fields );
	}

	/**
	 * List available HeyGen voices.
	 *
	 * ## OPTIONS
	 *
	 * [--format=<format>]
	 * : Output format (table, csv, json, yaml, ids). Default: table.
	 *
	 * [--fields=<fields>]
	 * : Comma-separated list of fields to display.
	 *
	 * [--language=<language>]
	 * : Filter voices to those matching the given language code.
	 *
	 * ## EXAMPLES
	 *
	 *     wp heygen voices
	 *     wp heygen voices --language=en
	 *
	 * @when after_wp_load
	 *
	 * @param array $args       Positional arguments (unused).
	 * @param array $assoc_args Associative arguments.
	 */
	public function voices( $args, $assoc_args ) {
		$client   = new HeyGen_API();
		$response = $client->list_voices();
		$this->bail_on_error( $response );

		$voices = array();
		if ( isset( $response['data']['voices'] ) && is_array( $response['data']['voices'] ) ) {
			$voices = $response['data']['voices'];
		} elseif ( isset( $response['voices'] ) && is_array( $response['voices'] ) ) {
			$voices = $response['voices'];
		}

		if ( ! empty( $assoc_args['language'] ) ) {
			$language = strtolower( $assoc_args['language'] );
			$voices   = array_values(
				array_filter(
					$voices,
					function ( $voice ) use ( $language ) {
						$lang = isset( $voice['language'] ) ? strtolower( $voice['language'] ) : '';
						return false !== strpos( $lang, $language );
					}
				)
			);
		}

		if ( empty( $voices ) ) {
			WP_CLI::warning( 'No voices returned by the HeyGen API.' );
			return;
		}

		$format = isset( $assoc_args['format'] ) ? $assoc_args['format'] : 'table';
		$fields = isset( $assoc_args['fields'] )
			? array_map( 'trim', explode( ',', $assoc_args['fields'] ) )
			: array( 'voice_id', 'language', 'gender', 'name' );

		WP_CLI\Utils\format_items( $format, $voices, $fields );
	}

	/**
	 * Generate a new avatar video.
	 *
	 * ## OPTIONS
	 *
	 * --avatar=<avatar_id>
	 * : Avatar identifier. Defaults to the value saved on the settings page.
	 *
	 * --voice=<voice_id>
	 * : Voice identifier. Defaults to the value saved on the settings page.
	 *
	 * --text=<input_text>
	 * : Script to be spoken. Cannot be combined with --text-file.
	 *
	 * [--text-file=<path>]
	 * : Path to a file whose contents will be used as the spoken script.
	 *
	 * [--title=<title>]
	 * : Optional video title.
	 *
	 * [--width=<pixels>]
	 * : Frame width. Defaults to the value saved on the settings page (or 1280).
	 *
	 * [--height=<pixels>]
	 * : Frame height. Defaults to the value saved on the settings page (or 720).
	 *
	 * [--background=<color>]
	 * : Solid colour background hex value. Default: #ffffff.
	 *
	 * [--test=<bool>]
	 * : Set to false to consume credits and produce a final video. Default: true.
	 *
	 * [--wait]
	 * : Poll the status endpoint until the video is ready.
	 *
	 * [--timeout=<seconds>]
	 * : Maximum number of seconds to wait when --wait is used. Default: 600.
	 *
	 * [--porcelain]
	 * : Print only the resulting video_id (handy for shell pipelines).
	 *
	 * ## EXAMPLES
	 *
	 *     wp heygen generate --avatar=Anna --voice=en_us_001 --text="Welcome to Canadian Gigs!"
	 *     wp heygen generate --avatar=Anna --voice=en_us_001 --text-file=script.txt --wait
	 *     ID=$(wp heygen generate --avatar=Anna --voice=en_us_001 --text="Hi" --porcelain)
	 *
	 * @when after_wp_load
	 *
	 * @param array $args       Positional arguments (unused).
	 * @param array $assoc_args Associative arguments.
	 */
	public function generate( $args, $assoc_args ) {
		$settings = get_option( HEYGEN_INTEGRATION_OPTION_KEY, array() );

		$avatar = isset( $assoc_args['avatar'] ) ? $assoc_args['avatar'] : ( isset( $settings['default_avatar'] ) ? $settings['default_avatar'] : '' );
		$voice  = isset( $assoc_args['voice'] ) ? $assoc_args['voice'] : ( isset( $settings['default_voice'] ) ? $settings['default_voice'] : '' );

		if ( empty( $avatar ) ) {
			WP_CLI::error( 'No avatar specified. Pass --avatar=<id> or set a default in Settings → HeyGen.' );
		}
		if ( empty( $voice ) ) {
			WP_CLI::error( 'No voice specified. Pass --voice=<id> or set a default in Settings → HeyGen.' );
		}

		$text = '';
		if ( isset( $assoc_args['text-file'] ) ) {
			if ( ! is_readable( $assoc_args['text-file'] ) ) {
				WP_CLI::error( sprintf( 'Cannot read --text-file %s', $assoc_args['text-file'] ) );
			}
			$text = (string) file_get_contents( $assoc_args['text-file'] );
		} elseif ( isset( $assoc_args['text'] ) ) {
			$text = (string) $assoc_args['text'];
		}

		if ( '' === trim( $text ) ) {
			WP_CLI::error( 'No script provided. Use --text or --text-file.' );
		}

		$payload = array(
			'avatar_id'  => $avatar,
			'voice_id'   => $voice,
			'input_text' => $text,
			'title'      => isset( $assoc_args['title'] ) ? $assoc_args['title'] : '',
			'width'      => isset( $assoc_args['width'] ) ? (int) $assoc_args['width'] : (int) ( isset( $settings['default_width'] ) ? $settings['default_width'] : 1280 ),
			'height'     => isset( $assoc_args['height'] ) ? (int) $assoc_args['height'] : (int) ( isset( $settings['default_height'] ) ? $settings['default_height'] : 720 ),
			'background' => isset( $assoc_args['background'] ) ? $assoc_args['background'] : '#ffffff',
			'test'       => $this->parse_bool( isset( $assoc_args['test'] ) ? $assoc_args['test'] : ( ! empty( $settings['test_mode'] ) ) ),
		);

		$client   = new HeyGen_API();
		$response = $client->generate_video( $payload );
		$this->bail_on_error( $response );

		$video_id = '';
		if ( isset( $response['data']['video_id'] ) ) {
			$video_id = $response['data']['video_id'];
		} elseif ( isset( $response['video_id'] ) ) {
			$video_id = $response['video_id'];
		}

		if ( empty( $video_id ) ) {
			WP_CLI::error( 'HeyGen did not return a video_id. Raw response: ' . wp_json_encode( $response ) );
		}

		if ( isset( $assoc_args['porcelain'] ) ) {
			WP_CLI::line( $video_id );
		} else {
			WP_CLI::success( sprintf( 'Video submitted. video_id=%s', $video_id ) );
		}

		if ( isset( $assoc_args['wait'] ) ) {
			$timeout = isset( $assoc_args['timeout'] ) ? (int) $assoc_args['timeout'] : 600;
			$this->wait_for_video( $video_id, $timeout, isset( $assoc_args['porcelain'] ) );
		}
	}

	/**
	 * Show the status of a previously-generated video.
	 *
	 * ## OPTIONS
	 *
	 * <video_id>
	 * : The HeyGen video identifier.
	 *
	 * [--format=<format>]
	 * : Output format (table, json, yaml). Default: table.
	 *
	 * ## EXAMPLES
	 *
	 *     wp heygen status abcdef123456
	 *     wp heygen status abcdef123456 --format=json
	 *
	 * @when after_wp_load
	 *
	 * @param array $args       Positional arguments.
	 * @param array $assoc_args Associative arguments.
	 */
	public function status( $args, $assoc_args ) {
		list( $video_id ) = $args;
		$client           = new HeyGen_API();
		$response         = $client->get_video_status( $video_id );
		$this->bail_on_error( $response );

		$data = isset( $response['data'] ) && is_array( $response['data'] ) ? $response['data'] : $response;

		$format = isset( $assoc_args['format'] ) ? $assoc_args['format'] : 'table';
		if ( 'json' === $format ) {
			WP_CLI::line( wp_json_encode( $data, JSON_PRETTY_PRINT ) );
			return;
		}
		if ( 'yaml' === $format ) {
			WP_CLI\Utils\format_items( 'yaml', array( $data ), array_keys( $data ) );
			return;
		}

		$rows = array();
		foreach ( $data as $key => $value ) {
			$rows[] = array(
				'field' => $key,
				'value' => is_scalar( $value ) ? $value : wp_json_encode( $value ),
			);
		}
		WP_CLI\Utils\format_items( 'table', $rows, array( 'field', 'value' ) );
	}

	/**
	 * Block until a HeyGen video is ready (or fails).
	 *
	 * ## OPTIONS
	 *
	 * <video_id>
	 * : The HeyGen video identifier.
	 *
	 * [--timeout=<seconds>]
	 * : Maximum number of seconds to wait. Default: 600.
	 *
	 * [--interval=<seconds>]
	 * : Seconds between polls. Default: 5.
	 *
	 * [--porcelain]
	 * : Print only the final video_url.
	 *
	 * ## EXAMPLES
	 *
	 *     wp heygen wait abcdef123456 --timeout=900
	 *
	 * @when after_wp_load
	 *
	 * @param array $args       Positional arguments.
	 * @param array $assoc_args Associative arguments.
	 */
	public function wait( $args, $assoc_args ) {
		list( $video_id ) = $args;
		$timeout          = isset( $assoc_args['timeout'] ) ? (int) $assoc_args['timeout'] : 600;
		$this->wait_for_video( $video_id, $timeout, isset( $assoc_args['porcelain'] ), isset( $assoc_args['interval'] ) ? (int) $assoc_args['interval'] : 5 );
	}

	/**
	 * Poll until the video is in a terminal state.
	 *
	 * @param string $video_id  HeyGen video id.
	 * @param int    $timeout   Max seconds to wait.
	 * @param bool   $porcelain Whether to suppress chatter.
	 * @param int    $interval  Poll interval seconds.
	 */
	protected function wait_for_video( $video_id, $timeout = 600, $porcelain = false, $interval = 5 ) {
		$client   = new HeyGen_API();
		$deadline = time() + max( 1, $timeout );
		$interval = max( 1, $interval );

		while ( time() < $deadline ) {
			$response = $client->get_video_status( $video_id );
			$this->bail_on_error( $response );
			$data   = isset( $response['data'] ) && is_array( $response['data'] ) ? $response['data'] : $response;
			$status = isset( $data['status'] ) ? strtolower( $data['status'] ) : '';

			if ( 'completed' === $status || ! empty( $data['video_url'] ) ) {
				if ( $porcelain ) {
					WP_CLI::line( isset( $data['video_url'] ) ? $data['video_url'] : '' );
				} else {
					WP_CLI::success( sprintf( 'Video ready: %s', isset( $data['video_url'] ) ? $data['video_url'] : '(no url)' ) );
				}
				return;
			}

			if ( 'failed' === $status || 'error' === $status ) {
				$message = isset( $data['error'] ) ? wp_json_encode( $data['error'] ) : 'unknown error';
				WP_CLI::error( sprintf( 'HeyGen video generation failed: %s', $message ) );
			}

			if ( ! $porcelain ) {
				WP_CLI::log( sprintf( 'Status: %s — sleeping %ds…', $status ? $status : 'pending', $interval ) );
			}
			sleep( $interval );
		}

		WP_CLI::error( sprintf( 'Timed out after %d seconds waiting for video %s', $timeout, $video_id ) );
	}

	/**
	 * Convert mixed truthy/falsy CLI input to a real bool.
	 *
	 * @param mixed $value Input value.
	 * @return bool
	 */
	protected function parse_bool( $value ) {
		if ( is_bool( $value ) ) {
			return $value;
		}
		$value = strtolower( (string) $value );
		return ! in_array( $value, array( '0', 'false', 'no', 'off', '' ), true );
	}

	/**
	 * Convert WP_Error responses into WP_CLI errors.
	 *
	 * @param mixed $response Possible WP_Error.
	 */
	protected function bail_on_error( $response ) {
		if ( is_wp_error( $response ) ) {
			WP_CLI::error( $response->get_error_message() );
		}
	}
}
