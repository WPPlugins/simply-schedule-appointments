<?php
/**
 * Simply Schedule Appointments Resource Group Object.
 *
 * @since   3.9.10
 * @package Simply_Schedule_Appointments
 */

use League\Period\Period;

/**
 * Simply Schedule Appointments Resource Group Object.
 *
 * @since 3.9.10
 */
class SSA_Resource_Group_Object {
    protected $id = null;
    protected $model = null;
    protected $data = null;
    protected $appointment_types;
    protected $appointments;
    protected $recursive_fetched = -2;
    protected $appointments_fixture = array();
    protected $external_calendar_api;

    protected $status;

    /**
     * Parent plugin class.
     *
     * @since 4.0.0
     *
     * @var   Simply_Schedule_Appointments
     */
    protected $plugin = null;

    /**
     * Constructor.
     *
     * @since  4.0.0
     *
     * @param  Simply_Schedule_Appointments $plugin Main plugin object.
     */
    public function __construct( $id ) {
        if ( $id === 'transient' ) {        
            return;
        }

        $this->id = $id;
    }

    public static function instance( $resource_group ) {
        if ( $resource_group instanceof SSA_Resource_Group_Object ) {
            return $resource_group;
        }

        if ( is_array( $resource_group ) ) {
            $resource_group = new SSA_Resource_Group_Object( $resource_group['id'] );
            return $resource_group;
        }

        $resource_group = new SSA_Resource_Group_Object( $resource_group );
        return $resource_group;
    }

    /**
     * Magic getter for our object.
     *
     * @since  0.0.0
     *
     * @param  string $field Field to get.
     * @throws Exception     Throws an exception if the field is invalid.
     * @return mixed         Value of the field.
     */
    public function __get( $field ) {
        if ( empty( $this->data ) && $field !== 'id' ) {
            $this->get();
        }

        switch ( $field ) {
            case 'id':
            case 'data':
                return $this->$field;
            default:
                if ( isset( $this->data[$field] ) ) {
                    return $this->data[$field];
                }
                
                throw new Exception( 'Invalid ' . __CLASS__ . ' property: ' . $field );
        }
    }

    public function get( $recursive = -1 ) {
        if ( $recursive > $this->recursive_fetched ) {
            if ( null === $this->data ) {
                $this->data = array();
            }

            $this->data = array_merge( $this->data, ssa()->resource_group_model->get( $this->id, $recursive ) );
            $this->recursive_fetched = $recursive;
        }
    }

    public function is_appointment_period_available( SSA_Appointment_Object $appointment, SSA_Appointment_Type_Object $appointment_type, $args = array() ) {
        $schedule = $this->get_schedule( $appointment_type, $appointment->get_buffered_query_period(), $args );
        return $schedule->is_appointment_period_available( $appointment, $appointment_type );
    }

    public function get_schedule( SSA_Appointment_Type_Object $appointment_type, Period $query_period, $args = array() ) {
        $resource_group_schedule = ssa()->availability_cache->query( $appointment_type, $query_period, array_merge( $args, array(
            'type' => 'resource_group',
            'subtype' => 'single',
            'resource_group_id' => $this->id,
            'appointment_type_id' => $appointment_type->id,
        ) ) );

        if ( !empty( $resource_group_schedule ) && ! $resource_group_schedule->is_empty() ) {
            return $resource_group_schedule;
        }

        $schedule = new SSA_Availability_Schedule();

        $appointment_schedule =  $this->get_appointment_schedule( $appointment_type, $query_period, $args );
        if ( ! empty( $appointment_schedule ) ) {
            $schedule = $schedule->merge_min( $appointment_schedule );
        }

        // Add Resource Schedule if Identifiable, once we add the blackout dates, custom hours, google calendar for a specific resource
        $schedule = $schedule->subrange( $query_period ); // cut off the edges
        ssa()->availability_cache->insert_schedule( $schedule, array_merge( $args, array(
            'type' => 'resource_group',
            'subtype' => 'single',
            'resource_group_id' => $this->id,
            'appointment_type_id' => $appointment_type->id,
        ) ) );

        return $schedule;
    }

    public function get_capacity_schedule( SSA_Appointment_Type_Object $appointment_type, Period $period, $args = array() ) {
        $capacity_available = $this->get_capacity( $appointment_type );
        $buffer_available = $this->get_buffer_capacity_max( $appointment_type );

        $schedule = SSA_Availability_Schedule_Factory::available_for_period( $period, array(
            'capacity_available' => $capacity_available,
            'buffer_available' => $buffer_available,
        ) );

        return $schedule;
    }

    public function get_appointment_schedule( SSA_Appointment_Type_Object $appointment_type, Period $period, $args = array() ) {
        $schedule = $this->get_capacity_schedule( $appointment_type, $period, $args );

        $args = array_merge( array(
            'status' => SSA_Appointment_Model::get_unavailable_statuses(),
        ), $args );

        $appointments = $this->get_appointments( null, $period, $args ); // null is the first arg because a resource's schedule is always shared between appointment types so their schedule should exclude all appointments regardless of appointment type

        foreach ($appointments as $key => $appointment) {
			$appointment = SSA_Appointment_Object::instance( $appointment );
			if ( ! empty( $args['skip_appointment_id'] ) && $args['skip_appointment_id'] === $appointment->id ) {
				continue;
			}
			$block = SSA_Availability_Block_Factory::create_from_appointment( $appointment );
			$schedule = $schedule->add_block( $block );
			
			$buffered_block = SSA_Availability_Block_Factory::create_from_buffered_appointment( $appointment );
			$schedule = $schedule->add_block( $buffered_block );
		}

        return $schedule;
    }

    private function query_appointments( SSA_Appointment_Type_Object $appointment_type=null, Period $period=null, $args = array() ) {
        if ( ! empty( $period ) ) {
            $args = array_merge( $args, array(
                'intersects_period' => $period,
            ) );
        }

        if ( ! empty( $appointment_type ) ) {
            $args = array_merge( $args, array(
                'appointment_type_id' => $appointment_type->id,
            ) );
        }

        $args = array_merge( array(
            'number' => -1,
            'orderby' => 'start_date',
            'order' => 'ASC',
        ), $args );

        global $wpdb;
        $args['append_where_sql'] = $wpdb->prepare( ' AND id IN (SELECT appointment_id FROM ' . ssa()->resource_appointment_model->get_table_name() . ' WHERE resource_group_id = %d)', $this->id );

        $appointments = ssa()->appointment_model->query( $args );

        return $appointments;
    }

    public function get_appointments( SSA_Appointment_Type_Object $appointment_type=null, Period $period=null, $args = array() ) {
        if ( ! empty( $this->appointments_fixture ) ) {
            return $this->appointments_fixture;
        }

        $appointments = $this->query_appointments( $appointment_type, $period, $args );

        return $appointments;
    }

    public function get_capacity( SSA_Appointment_Type_Object $appointment_type ) {
        // Return Quantity if identical
        if ( $this->resource_type === 'identical' ) {
            return $this->quantity;
        }

        // Get Active Associated Resources
		$associated_resource_ids = ssa()->resource_group_resource_model->get_resource_ids( $this->id );
        $active_associated_resource_ids = array_filter( $associated_resource_ids, function( $resource_id ) {
            $associated_resource = new SSA_Resource_Object( $resource_id );
            return $associated_resource->status === 'publish';
        });

        return count($active_associated_resource_ids);
    }

    public function get_buffer_capacity_max( SSA_Appointment_Type_Object $appointment_type ) {
        $capacity = $this->get_capacity( $appointment_type );
        if ( SSA_Constants::CAPACITY_MAX == $capacity ) {
            return SSA_Constants::CAPACITY_MAX;
        }
        
        $buffer_before = $appointment_type->__get( 'buffer_before' );
        $buffer_after = $appointment_type->__get( 'buffer_after' );

        if ( $buffer_before && $buffer_after ) {
            $buffer_capacity = 2 * $capacity;
        } else if ( $buffer_before || $buffer_after ) {
            $buffer_capacity = $capacity;
        } else {
            $buffer_capacity = SSA_Constants::CAPACITY_MAX;
        }

        return $buffer_capacity;
    }

    public function get_datetimezone( $appointment_type ) {
        return ssa()->utils->get_datetimezone( $appointment_type->id );

        // TODO: resource-specific timezone
    }

}

