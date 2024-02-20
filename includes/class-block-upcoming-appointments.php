<?php
/**
 * Simply Schedule Appointments Block Upcoming Appointments.
 *
 * @since   3.2.0
 * @package Simply_Schedule_Appointments
 */

/**
 * Simply Schedule Appointments Block Upcoming Appointments.
 *
 * @since 3.2.0
 */
class SSA_Block_Upcoming_Appointments {
	/**
	 * Parent plugin class.
	 *
	 * @since 3.2.0
	 *
	 * @var   Simply_Schedule_Appointments
	 */
	protected $plugin = null;

	/**
	 * Constructor.
	 *
	 * @since  3.2.0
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
	 * @since  3.2.0
	 */
	public function hooks() {
		add_action( 'init', array( $this, 'register_upcoming_appointment_block' ) );
	}

	/**
	 * Register the block
	 *
	 * @since  3.2.0
	 */
	public function register_upcoming_appointment_block() {
		if ( function_exists( 'register_block_type' ) ) {
			wp_register_script(
				'ssa-upcoming-appointments-block-js',
				$this->plugin->url( 'assets/js/block-upcoming-appointments.js' ),
				array( 'wp-blocks', 'wp-element', 'wp-components', 'wp-editor' ),
				Simply_Schedule_Appointments::VERSION
			);

			wp_register_style(
				'ssa-booking-block-css',
				$this->plugin->url( 'assets/css/block-booking.css' )
			);

			$is_resources_installed = $this->plugin->settings_installed->is_installed( 'resources' );
			$is_resources_enabled = $this->plugin->settings_installed->is_enabled( 'resources' );

			if( $is_resources_enabled ) {

				$is_resources_initialized = $this->plugin->resource_group_model->query( array(
					'status' => 'publish'
				));
				
				if (is_array($is_resources_initialized) && count($is_resources_initialized) > 0) {
					$ssa_resource_key_values = wp_list_pluck( $is_resources_initialized, 'title', 'description' );
					asort( $ssa_resource_key_values );
					
					wp_localize_script('ssa-upcoming-appointments-block-js', 'ssaResources', [
						'enabled' => true,
						'types' => $ssa_resource_key_values
					]);
				} else {
					wp_localize_script('ssa-upcoming-appointments-block-js', 'ssaResources', [
						'enabled' => true,
						'types' => []
					]);
				}
			}else {
				wp_localize_script('ssa-upcoming-appointments-block-js', 'ssaResources', [
					'enabled' => false,
					'types' => []
				]);
			}

			$is_staff_installed = $this->plugin->settings_installed->is_installed( 'staff' );
			$is_staff_enabled = $this->plugin->settings_installed->is_enabled( 'staff' );

			if( $is_staff_enabled ) {

				$is_staff_initialized = $this->plugin->staff_model->query( array(
					'status' => 'publish',
				));
				
				if (is_array($is_staff_initialized) && count($is_staff_initialized) > 0) {
					$is_staff_initialized = true;
					wp_localize_script('ssa-upcoming-appointments-block-js', 'staff', [
						'enabled' => $is_staff_initialized,
						'types' => []
					]);
				} else {
					$is_staff_initialized = false;
					wp_localize_script('ssa-upcoming-appointments-block-js', 'staff', [
						'enabled' => $is_staff_initialized,
						'types' => []
					]);
				}
			}else {

				wp_localize_script('ssa-upcoming-appointments-block-js', 'staff', [
					'enabled' => false,
					'types' => []
				]);
			}

			$show_settings_block = false;

			if ( $is_staff_installed && $is_resources_installed ) {
				$show_settings_block = true;
			}

			wp_localize_script('ssa-upcoming-appointments-block-js', 'showBlock', [
				'enabled' => $show_settings_block,
				'types' => []
			]);

			register_block_type( 'ssa/upcoming-appointments', array(
				'editor_script' => 'ssa-upcoming-appointments-block-js',
				'keywords' => array( 'ssa', 'appointments', 'simply' ),
				'attributes' => array (
					'no_results_message' => array (
						'type' => 'string',
						'default' => __( 'No upcoming appointments', 'simply-schedule-appointments' ),
					),
					'resourceTypes' => array (
						'type' => 'array',
						'default' => [] ,
					),
					'memberInfo' => array (
						'type' => 'array',
						'default' => array(
							array(
								'value' => 'Display Team Members',
								'label' => 'Disable',
								'checked' => true,
							),
							array(
								'value' => 'Display Member Names',
								'label' => 'Team Member Names',
								'checked' => false,
							),
							array(
								'value' => 'Display Member Images',
								'label' => 'Team Member Images',
								'checked' => false,
							),
						),
					),
					'appointmentDisplay' => array (
						'type' => 'array',
						'default' => array(
							array(
								'value' => 'Display Appointment Types',
								'label' => 'Appointment Types',
								'checked' => false,
							),
							array(
								'value' => 'Display Team Members',
								'label' => 'Team Members',
								'checked' => false,
							),
						)
					),
					'resourceOptions' => array (
						'type' => 'array',
						'default' => array(
							array(
								'value' => 'Display Resources',
								'label' => 'Disable',
								'checked' => true,
							),
						),
					)
				),

				'render_callback' => array( $this, 'render' ),
			) );
		}
	}

	/**
	 * Render the shortcode
	 *
	 * @since  3.2.0
	 */
	// public function render( $atts ) {
	// 	return $this->plugin->shortcodes->ssa_upcoming_appointments( $atts );
	// }
	public function render( $settings ) {
		$attrs = array();
		if ( ! empty( $settings['resourceTypes'] ) ) {
			if( in_array( 'All', $settings['resourceTypes'] ) ) {
				$settings['resourceTypes'] = [];
				$attrs['resourceTypes'] = 'All';
			} else {
				$attrs['resourceTypes'] = $settings['resourceTypes'] ;
			}
		} else {
			$attrs['resourceTypes'] = [];
		}
		if( ! empty($settings['memberInfo'])){
			if( in_array( 'All', $settings['memberInfo'] ) ) {
				$attrs['memberInformation'] = '';
			} else {
				$attrs['memberInformation'] = $settings['memberInfo'];
			}
		}
		if( ! empty($settings['appointmentDisplay'])){
				if( in_array( 'All', $settings['appointmentDisplay'] ) ) {
					$attrs['appointmentDisplay'] = '';
				} else {
					$attrs['appointmentDisplay'] = $settings['appointmentDisplay'];
				}
		}
		if( ! empty($settings['resourceOptions'])){
			$attrs['resourceDisplay'] = $settings['resourceOptions'];
		}
		
		return $this->plugin->shortcodes->ssa_upcoming_appointments( array('block_settings' => $attrs) );
	}

}