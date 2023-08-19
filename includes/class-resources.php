<?php
/**
 * Simply Schedule Appointments Resources.
 *
 * @since   0.8.0
 * @package Simply_Schedule_Appointments
 */
use League\Period\Period;

/**
 * Simply Schedule Appointments Resources.
 *
 * @since 0.8.0
 */
class SSA_Resources {
    /**
     * Parent plugin class.
     *
     * @since 0.8.0
     *
     * @var   Simply_Schedule_Appointments
     */
    protected $plugin = null;

    /**
     * Constructor.
     *
     * @since  0.8.0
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
     * @since  0.8.0
     */
    public function hooks() {
        add_filter( 'ssa/appointment/before_insert', array( $this, 'assign_appointment_to_resources' ), 1, 1);
		add_filter( 'ssa/templates/get_template_vars', array( $this, 'add_appointment_template_vars' ), 10, 2 );
    }

    public function add_appointment_template_vars( $vars, $template ) {
		// adding {{resource_group_title}}, {{resource_title}}, {{resource_quantity}} to template variables
		$resources_keys = array( 'group_title', 'title', 'quantity');

		$is_enabled = $this->plugin->settings_installed->is_enabled( 'resources' );
		if ( ! $is_enabled ) {
			return $vars;
		}
		if ( empty( $vars['appointment_id'] ) ) {
			return $vars;
		}

		$appointment_obj = $vars['Appointment'];
		$selected_resources = $appointment_obj['selected_resources'];

		if ( empty( $selected_resources ) ) {
			return $vars;
		}

		$vars['Resources'] = array();
		foreach ( $selected_resources as $selected_resource ) {
			try {
                $resource_group = new SSA_Resource_Group_Object( $selected_resource['resource_group_id'] );
                $resource = new SSA_Resource_Object( $selected_resource['resource_id'] );
                if ( $resource_group->resource_type === 'identifiable' ) {
                    $vars['Resources'][] = array(
                        'group_title' => $resource_group->title,
                        'title' => $resource->title,
                        'quantity' => $selected_resource['resource_quantity'],
                    );
                }
			} catch ( Exception $e ) {
				// do nothing
			}
		}

		foreach ( $resources_keys as $key ) {
			$has_non_empty_value = false;
			$values = array();
			foreach ( $vars['Resources'] as $resource ) {
				if ( empty( $resource[$key] ) ) {
					$values[] = '';
					continue;
				}
				$has_non_empty_value = true;
				$values[] = $resource[$key];
			}
			if ( ! $has_non_empty_value ) {
				$vars['resource_'.$key] = '';
				continue;
			}

			$vars['resource_'.$key] = implode( ', ', $values );
		}

		return $vars;
	}

    public function assign_appointment_to_resources( $data ) {
        $is_enabled = $this->plugin->settings_installed->is_enabled( 'resources' );
        if ( ! $is_enabled ) {
            return $data;
        }

        if ( empty( $data['appointment_type_id'] ) ) {
            return $data;
        }

        $appointment_type = SSA_Appointment_Type_Object::instance( $data['appointment_type_id'] );
        if ( empty( $appointment_type ) ) {
            return $data;
        }

        $appointment_type_resources_settings = $appointment_type->resources_settings;
        if ( empty( $appointment_type_resources_settings ) ) {
            return $data;
        }

        $appointment = SSA_Appointment_Factory::create( $appointment_type, array(
            'id' => 0,
            'start_date' => $data['start_date'],
        ) );

        $initial_selected_resources = isset( $data["selected_resources"] ) ? $data["selected_resources"] : array();

        $final_selected_resources = array();
        if ( !empty( $initial_selected_resources ) ){
            for ( $i=0; $i < count( $initial_selected_resources ); $i++ ) { 
                $initial_selected_resource = $initial_selected_resources[$i];

                // Ensure quantity is 1 for MVP
                $initial_selected_resource["resource_quantity"] = 1;
    
                // Ensure resource_id is valid for identifiable resources
                $associated_resource_group = new SSA_Resource_Group_Object( $initial_selected_resource["resource_group_id"] );
                if( $associated_resource_group->resource_type === "identifiable" && $initial_selected_resource["resource_id"] < 1 ) {
                    $selected_identifiable_resource = $this->assign_appointment_to_identifiable_resource( $associated_resource_group, $appointment_type, $appointment );
                    /* if resource available, then add to final selected resource */
                    if ( $selected_identifiable_resource ) {
                        array_push( $final_selected_resources, $selected_identifiable_resource );
                    }
                } else {
                    array_push( $final_selected_resources, $initial_selected_resource );
                }
            }

            // Check for any errors
            $data = $this->check_for_required_resources_errors( $final_selected_resources, $initial_selected_resources ,$data );
            return $data;
        }

        // Get Associated Resource Group IDs
        $associated_resource_group_ids = $appointment_type->resource_group_ids;
        if ( empty( $associated_resource_group_ids ) ) {
            static $_cache_associated_resource_group_ids_by_appointment_type_id;
            if( empty( $_cache_associated_resource_group_ids_by_appointment_type_id[$appointment_type->id] ) ) {
                $_cache_associated_resource_group_ids_by_appointment_type_id[$appointment_type->id] = $this->plugin->resource_group_appointment_type_model->get_resource_group_ids( $appointment_type->id );
            }
            $associated_resource_group_ids = $_cache_associated_resource_group_ids_by_appointment_type_id[$appointment_type->id];
        }

        // Get Selected Resources
        for ( $i=0; $i < count( $associated_resource_group_ids ); $i++ ) { 
            $selected_resource = array();
            $associated_resource_group = new SSA_Resource_Group_Object( $associated_resource_group_ids[$i] );

            /* if identical, check for resource group availability */
            if( $associated_resource_group->resource_type === "identical" ) {
                $selected_resource = $this->assign_appointment_to_identical_resource( $associated_resource_group, $appointment_type, $appointment );
            }

            /* if identifiable, check for resource availability and assign one randomly */
            elseif( $associated_resource_group->resource_type === "identifiable" ) {
                $selected_resource = $this->assign_appointment_to_identifiable_resource( $associated_resource_group, $appointment_type, $appointment );
            }

            /* if resource available, then add to final selected resource */
            if( $selected_resource ) {
                array_push( $final_selected_resources, $selected_resource );
            }
        }

        // Check for any errors
        $data = $this->check_for_required_resources_errors( $final_selected_resources, $associated_resource_group_ids ,$data );
        return $data;
    }

    public function check_for_required_resources_errors( $final_selected_resources, $associated_resources, $data ){
        if ( empty( $final_selected_resources ) || count($final_selected_resources) !== count($associated_resources)) {
            $data['error'] = array(
                'code' => 'no_resource_available',
                'message' => __('Sorry, that time is no longer available. Please choose another time.', 'simply-schedule-appointments' ),
                'admin_message' => __( 'Sorry, no team members are available for this appointment. Please choose another time.', 'simply-schedule-appointments' ),
            );
            $excluded_start_datetimes = ssa_cache_get('availability/appointment_type/' . $data['appointment_type_id'] . '/excluded_start_datetimes');
            if ( empty( $excluded_start_datetimes ) ) {
                $excluded_start_datetimes = array();
            }
            ssa_cache_set( 'availability/appointment_type/' . $data['appointment_type_id'] . '/excluded_start_datetimes', array_merge( $excluded_start_datetimes, array( $data['start_date'] ) ) );
        } else {
            $data['selected_resources'] = $final_selected_resources;
        }

        return $data;
    }

    public function assign_appointment_to_identifiable_resource( $identifiable_resource_group,  $appointment_type, $appointment) {
        $selected_identifiable_resource = array();

        // Randomize associated resources and loop 
        $associated_resource_ids = $identifiable_resource_group->resource_ids;
        $published_associated_resource_ids = array_filter($associated_resource_ids, function($resource_id) {
            $resource = new SSA_Resource_Object($resource_id);
            return $resource->status =="publish";
        });

        shuffle($published_associated_resource_ids);
        foreach ( $published_associated_resource_ids as $associated_resource_id ) {
            $associated_resource = new SSA_Resource_Object( $associated_resource_id );
            $associated_resource_schedule = $associated_resource->get_schedule( $appointment_type, $appointment->get_buffered_query_period() );

            /* if resource available, then assign as final selected resource and break */
            if ( $associated_resource_schedule->is_appointment_period_available( $appointment, $appointment_type ) ) {
                $selected_identifiable_resource = array(
                    "resource_group_id" => $identifiable_resource_group->id,
                    "resource_id" => $associated_resource->id,
                    "resource_quantity" => 1
                );
                break;
            }
        }

        return $selected_identifiable_resource;
    }

    public function assign_appointment_to_identical_resource( $identical_resource_group, $appointment_type, $appointment) {
        $selected_identical_resource = array();
        
        /* if resource group available, then assign it as the selected identical resource */
        $identical_resource_group_schedule = $identical_resource_group->get_schedule( $appointment_type, $appointment->get_buffered_query_period() );
        if ( $identical_resource_group_schedule->is_appointment_period_available( $appointment, $appointment_type ) ) {
            $selected_identical_resource = array(
                "resource_group_id" => $identical_resource_group->id,
                "resource_id" => 0,
                "resource_quantity" => 1
            );
        }

        return $selected_identical_resource;
    }

    public function get_schedule( SSA_Appointment_Type_Object $appointment_type, Period $query_period, $args ) {
        // Get resource group settings for appointment type
        $appointment_type_resources_settings = $appointment_type->resources_settings;
        if ( empty( $appointment_type_resources_settings ) ) {
            return new SSA_Availability_Schedule();
        }

        $resources_required_args = isset( $args['resources_required'] ) ? $args['resources_required'] : array();
        
        // Get resources required args with specific resource id
        $specific_resource_args = array();
        if( ! empty( $resources_required_args ) ) {
            $specific_resource_args = array_filter( $resources_required_args, function( $resource ) {
                $resource = shortcode_atts( array(
                    'resource_group_id' => 0,
                    'resource_id' => 0,
                    'resource_quantity' => 1,
                ), $resource );
                return ! empty($resource['resource_id']);
            });
        }

		// Check Availability Cache For Schedule
        $resource_schedule = ssa()->availability_cache->query( $appointment_type, $query_period, array_merge( $args, array(
            'type' => 'resource_group',
            'subtype' => 'all',
        ) ) );

        if ( !empty( $resource_schedule ) && ! $resource_schedule->is_empty() && empty( $specific_resource_args ) ) {
            return $resource_schedule;
        }

        // Get resource schedule
        if( empty( $resource_schedule ) ) {
            $resource_schedule = SSA_Availability_Schedule_Factory::available_for_period( $query_period, array(
                'capacity_available' => 0,
                'buffer_available' => 0,
            ) );
            $all_resource_schedule = new SSA_Availability_Schedule();

            // Get resource group ids
            $resource_group_ids = array();

            if( ! empty( $resources_required_args ) ) {
                $resource_group_ids = array_column( $resources_required_args, 'resource_group_id' );
            }

            if ( empty( $resource_group_ids ) ) {
                $resource_group_ids = $appointment_type->resource_group_ids;
            }

            // Get resource groups
            $resource_groups = array();
            foreach ($resource_group_ids as $resource_group_id) {
                $resource_groups[] = new SSA_Resource_Group_Object( $resource_group_id );
            }

            if( empty( $resource_groups ) ) {
                $resource_groups = $this->plugin->resource_group_appointment_type_model->get_resource_groups( $appointment_type );
            }

            foreach ( $resource_groups as $resource_group ) {
                $resource_group_schedule = $resource_group->get_schedule(
                    $appointment_type,
                    $query_period,
                    $args
                );
                $all_resource_schedule = $all_resource_schedule->merge_min( $resource_group_schedule );
            }
    
            $resource_schedule = $resource_schedule->merge_max( $all_resource_schedule );
    
            $resource_schedule = $resource_schedule->subrange( $query_period ); // cut off the edges
            ssa()->availability_cache->insert_schedule( $resource_schedule, array_merge( $args, array(
                'type' => 'resource_group',
                'subtype' => 'all',
                'appointment_type_id' => $appointment_type->id,
            ) ) );
        }

        // Get Specific Resource Schedule
        foreach ( $specific_resource_args as $resource ) {
            $specific_resource = new SSA_Resource_Object($resource["resource_id"]);
            $specific_resource_schedule = $specific_resource->get_schedule(
                $appointment_type,
                $query_period,
                $args
            );
            $resource_schedule = $resource_schedule->merge_min( $specific_resource_schedule );
        }

        return $resource_schedule;
    }
}

