<?php
/**
 * Admin settings page for the HeyGen integration.
 *
 * Adds an "HeyGen" submenu under Settings where the API key and
 * default avatar/voice/dimension preferences are stored. Performs
 * a lightweight connectivity test on save.
 *
 * @package HeyGen_Integration
 */

defined( 'ABSPATH' ) || exit;

/**
 * Class HeyGen_Admin
 */
class HeyGen_Admin {

	/**
	 * Singleton instance.
	 *
	 * @var HeyGen_Admin|null
	 */
	protected static $instance = null;

	/**
	 * Get the singleton instance.
	 *
	 * @return HeyGen_Admin
	 */
	public static function instance() {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	/**
	 * Hook the admin actions.
	 */
	protected function __construct() {
		add_action( 'admin_menu', array( $this, 'register_menu' ) );
		add_action( 'admin_init', array( $this, 'register_settings' ) );
	}

	/**
	 * Register the Settings → HeyGen submenu.
	 */
	public function register_menu() {
		add_options_page(
			__( 'HeyGen Integration', 'heygen-integration' ),
			__( 'HeyGen', 'heygen-integration' ),
			'manage_options',
			'heygen-integration',
			array( $this, 'render_settings_page' )
		);
	}

	/**
	 * Register settings, sections and fields.
	 */
	public function register_settings() {
		register_setting(
			'heygen_integration',
			HEYGEN_INTEGRATION_OPTION_KEY,
			array(
				'type'              => 'array',
				'sanitize_callback' => array( $this, 'sanitize_settings' ),
				'default'           => array(),
			)
		);

		add_settings_section(
			'heygen_integration_main',
			__( 'API credentials', 'heygen-integration' ),
			function () {
				echo '<p>' . esc_html__( 'Generate an API token from HeyGen → Settings → API and paste it below.', 'heygen-integration' ) . '</p>';
			},
			'heygen-integration'
		);

		$this->add_field( 'api_key', __( 'API key', 'heygen-integration' ), 'password' );
		$this->add_field( 'default_avatar', __( 'Default avatar ID', 'heygen-integration' ), 'text' );
		$this->add_field( 'default_voice', __( 'Default voice ID', 'heygen-integration' ), 'text' );
		$this->add_field( 'default_width', __( 'Default width', 'heygen-integration' ), 'number' );
		$this->add_field( 'default_height', __( 'Default height', 'heygen-integration' ), 'number' );
		$this->add_field( 'test_mode', __( 'Test mode (no credit usage)', 'heygen-integration' ), 'checkbox' );
	}

	/**
	 * Helper to register a single field.
	 *
	 * @param string $key   Settings key.
	 * @param string $label Field label.
	 * @param string $type  Input type (text, password, number, checkbox).
	 */
	protected function add_field( $key, $label, $type ) {
		add_settings_field(
			'heygen_' . $key,
			$label,
			array( $this, 'render_field' ),
			'heygen-integration',
			'heygen_integration_main',
			array(
				'key'  => $key,
				'type' => $type,
			)
		);
	}

	/**
	 * Render an individual setting field.
	 *
	 * @param array $args Field args provided by add_settings_field.
	 */
	public function render_field( $args ) {
		$settings = get_option( HEYGEN_INTEGRATION_OPTION_KEY, array() );
		$key      = $args['key'];
		$type     = $args['type'];
		$value    = isset( $settings[ $key ] ) ? $settings[ $key ] : '';
		$name     = sprintf( '%s[%s]', HEYGEN_INTEGRATION_OPTION_KEY, $key );

		if ( 'checkbox' === $type ) {
			printf(
				'<input type="checkbox" id="%1$s" name="%1$s" value="1" %2$s />',
				esc_attr( $name ),
				checked( ! empty( $value ), true, false )
			);
			return;
		}

		printf(
			'<input type="%1$s" id="%2$s" name="%2$s" value="%3$s" class="regular-text" autocomplete="off" />',
			esc_attr( $type ),
			esc_attr( $name ),
			esc_attr( $value )
		);
	}

	/**
	 * Sanitize the submitted settings.
	 *
	 * @param array $input Raw input.
	 * @return array
	 */
	public function sanitize_settings( $input ) {
		$clean = array(
			'api_key'        => isset( $input['api_key'] ) ? sanitize_text_field( $input['api_key'] ) : '',
			'default_avatar' => isset( $input['default_avatar'] ) ? sanitize_text_field( $input['default_avatar'] ) : '',
			'default_voice'  => isset( $input['default_voice'] ) ? sanitize_text_field( $input['default_voice'] ) : '',
			'default_width'  => isset( $input['default_width'] ) ? max( 16, (int) $input['default_width'] ) : 1280,
			'default_height' => isset( $input['default_height'] ) ? max( 16, (int) $input['default_height'] ) : 720,
			'test_mode'      => ! empty( $input['test_mode'] ) ? 1 : 0,
		);

		// Run a lightweight connectivity check so the admin gets immediate feedback.
		if ( ! empty( $clean['api_key'] ) ) {
			$client = new HeyGen_API( $clean['api_key'] );
			$ping   = $client->list_voices();
			if ( is_wp_error( $ping ) ) {
				add_settings_error(
					'heygen_integration',
					'heygen_connectivity',
					sprintf(
						/* translators: %s: error message */
						__( 'HeyGen credentials saved, but the test request failed: %s', 'heygen-integration' ),
						$ping->get_error_message()
					),
					'warning'
				);
			} else {
				add_settings_error(
					'heygen_integration',
					'heygen_connectivity',
					__( 'HeyGen credentials saved and verified.', 'heygen-integration' ),
					'updated'
				);
			}
		}

		return $clean;
	}

	/**
	 * Render the settings page wrapper.
	 */
	public function render_settings_page() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		?>
		<div class="wrap">
			<h1><?php esc_html_e( 'HeyGen Integration', 'heygen-integration' ); ?></h1>
			<p><?php esc_html_e( 'Connect this site to HeyGen to generate avatar videos for gigs and listings. Use the [heygen_video] shortcode or the wp heygen WP-CLI command set once your API key is configured.', 'heygen-integration' ); ?></p>
			<form method="post" action="options.php">
				<?php
				settings_fields( 'heygen_integration' );
				do_settings_sections( 'heygen-integration' );
				submit_button();
				?>
			</form>
			<h2><?php esc_html_e( 'WP-CLI quick reference', 'heygen-integration' ); ?></h2>
			<pre style="background:#f6f7f7;padding:12px;border:1px solid #dcdcde;overflow:auto;">
wp heygen avatars
wp heygen voices
wp heygen generate --avatar=&lt;id&gt; --voice=&lt;id&gt; --text="Hello Canada" --title="Demo"
wp heygen status &lt;video_id&gt;
wp heygen wait &lt;video_id&gt; --timeout=600</pre>
		</div>
		<?php
	}
}
