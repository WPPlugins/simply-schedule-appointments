<?php
/**
 * Simply Schedule Appointments Debug.
 *
 * @since   4.0.1
 * @package Simply_Schedule_Appointments
 */

/**
 * Simply Schedule Appointments Debug.
 *
 * @since 4.0.1
 */
class SSA_Debug {
	/**
	 * Parent plugin class.
	 *
	 * @since 4.0.1
	 *
	 * @var   Simply_Schedule_Appointments
	 */
	protected $plugin = null;

	/**
	 * Constructor.
	 *
	 * @since  4.0.1
	 *
	 * @param  Simply_Schedule_Appointments $plugin Main plugin object.
	 */
	public function __construct( $plugin ) {
		$this->plugin = $plugin;
		$this->hooks();
	}

	/**
	 * Initiate our hooks.
	 *
	 * @since  4.0.1
	 */
	public function hooks() {
		add_action( 'admin_init', array( $this, 'debug_settings' ) );
		add_action( 'init', 	  array( $this, 'display_ssa_debug_logs' ) );
	}

	public function debug_settings() {
		if ( ! isset( $_GET['ssa-debug-settings'] ) ) {
			return;
		}

		if ( ! current_user_can( 'ssa_manage_site_settings' ) ) {
			return;
		}

		$settings = $this->plugin->settings->get();
		if ( ! empty( $_GET['ssa-debug-settings'] ) ) {
			if ( empty( $settings[esc_attr( $_GET['ssa-debug-settings'] )] ) ) {
				die( 'setting slug not found' ); // phpcs:ignore
			}
			$settings = $settings[esc_attr( $_GET['ssa-debug-settings'] )];
		}
		echo '<pre>'.print_r($settings, true).'</pre>'; // phpcs:ignore
		exit;
	}

	public function display_ssa_debug_logs() {
		if ( empty( $_GET['ssa-debug-logs'] )) {
			return;
		}

		if ( self::get_site_unique_hash_for_debug_logs() === esc_attr( $_GET['ssa-debug-logs'] ) ) {

			$path = $this->plugin->support_status->get_log_file_path( 'debug' );
			if ( file_exists( $path ) && is_readable( $path ) ) {
				$content = file_get_contents( $path );
				echo '<pre>'.print_r($content, true).'</pre>'; // phpcs:ignore
				exit;
			} 
		}

	}

	public static function get_site_unique_hash_for_debug_logs() {
		return SSA_Utils::site_unique_hash( 'ssa-debug-logs' );
	}
}
