<?php
/**
 * [heygen_video] shortcode handler.
 *
 * Looks up a HeyGen video by id and renders an HTML5 player around the
 * resulting video URL. Successful lookups are cached in a transient so
 * we do not hammer the HeyGen API on every page view.
 *
 * Usage:
 *   [heygen_video id="abc123"]
 *   [heygen_video id="abc123" width="640" height="360" controls="true" autoplay="false"]
 *
 * @package HeyGen_Integration
 */

defined( 'ABSPATH' ) || exit;

/**
 * Class HeyGen_Shortcode
 */
class HeyGen_Shortcode {

	const TRANSIENT_PREFIX = 'heygen_video_';

	/**
	 * Singleton instance.
	 *
	 * @var HeyGen_Shortcode|null
	 */
	protected static $instance = null;

	/**
	 * Get the singleton instance.
	 *
	 * @return HeyGen_Shortcode
	 */
	public static function instance() {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	/**
	 * Constructor.
	 */
	protected function __construct() {
		add_shortcode( 'heygen_video', array( $this, 'render' ) );
	}

	/**
	 * Render the shortcode.
	 *
	 * @param array $atts Shortcode attributes.
	 * @return string HTML output.
	 */
	public function render( $atts ) {
		$atts = shortcode_atts(
			array(
				'id'       => '',
				'width'    => '640',
				'height'   => '360',
				'controls' => 'true',
				'autoplay' => 'false',
				'poster'   => '',
			),
			$atts,
			'heygen_video'
		);

		$video_id = sanitize_text_field( $atts['id'] );
		if ( '' === $video_id ) {
			return '';
		}

		$video = $this->lookup_video( $video_id );
		if ( is_wp_error( $video ) ) {
			if ( current_user_can( 'manage_options' ) ) {
				return '<p class="heygen-error">' . esc_html( $video->get_error_message() ) . '</p>';
			}
			return '';
		}

		if ( empty( $video['video_url'] ) ) {
			if ( current_user_can( 'manage_options' ) ) {
				$status = isset( $video['status'] ) ? $video['status'] : 'unknown';
				return '<p class="heygen-error">' . sprintf(
					/* translators: %s: video status returned by HeyGen */
					esc_html__( 'HeyGen video is not ready yet (status: %s).', 'heygen-integration' ),
					esc_html( $status )
				) . '</p>';
			}
			return '';
		}

		$attrs = array(
			'src'    => esc_url( $video['video_url'] ),
			'width'  => (int) $atts['width'],
			'height' => (int) $atts['height'],
		);
		if ( 'true' === strtolower( $atts['controls'] ) ) {
			$attrs['controls'] = 'controls';
		}
		if ( 'true' === strtolower( $atts['autoplay'] ) ) {
			$attrs['autoplay'] = 'autoplay';
			$attrs['muted']    = 'muted';
		}
		if ( ! empty( $atts['poster'] ) ) {
			$attrs['poster'] = esc_url( $atts['poster'] );
		} elseif ( ! empty( $video['thumbnail_url'] ) ) {
			$attrs['poster'] = esc_url( $video['thumbnail_url'] );
		}

		$html = '<video';
		foreach ( $attrs as $name => $value ) {
			$html .= ' ' . esc_attr( $name ) . '="' . esc_attr( $value ) . '"';
		}
		$html .= '></video>';

		return $html;
	}

	/**
	 * Fetch and cache the video status payload.
	 *
	 * @param string $video_id HeyGen video id.
	 * @return array|WP_Error
	 */
	protected function lookup_video( $video_id ) {
		$transient_key = self::TRANSIENT_PREFIX . md5( $video_id );
		$cached        = get_transient( $transient_key );
		if ( false !== $cached ) {
			return $cached;
		}

		$client   = new HeyGen_API();
		$response = $client->get_video_status( $video_id );
		if ( is_wp_error( $response ) ) {
			return $response;
		}

		$data = isset( $response['data'] ) && is_array( $response['data'] ) ? $response['data'] : $response;

		// Once the video is ready we can cache for an hour; otherwise re-check sooner.
		$ttl = ! empty( $data['video_url'] ) ? HOUR_IN_SECONDS : MINUTE_IN_SECONDS;
		set_transient( $transient_key, $data, $ttl );

		return $data;
	}
}
