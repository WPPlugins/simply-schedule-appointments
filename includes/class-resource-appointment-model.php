<?php
/**
 * Simply Schedule Appointments Resource Appointment Model.
 *
 * @since   4.0.5
 * @package Simply_Schedule_Appointments
 */

/**
 * Simply Schedule Appointments Resource Appointment Model.
 *
 * @since 4.0.5
 */
class SSA_Resource_Appointment_Model extends SSA_Db_Model {
    protected $slug = 'resource_appointment';
    protected $version = '2.0.1';
    public $api_enabled = false;

    /**
     * Parent plugin class.
     *
     * @since 0.0.2
     *
     * @var   Simply_Schedule_Appointments
     */
    protected $plugin = null;

    /**
     * Constructor.
     *
     * @since  0.0.2
     *
     * @param  Simply_Schedule_Appointments $plugin Main plugin object.
     */
    public function __construct( $plugin ) {
        // $this->version = $this->version.'.'.time(); // dev mode
        parent::__construct( $plugin );

        $this->hooks();
    }

    /**
     * Initiate our hooks.
     *
     * @since  0.0.2
     */
    public function hooks() {
        add_action( 'ssa/appointment/after_insert', array( $this, 'update_resources_after_inserting_appointment' ), 10, 2 );
        add_action( 'ssa/appointment/after_update', array( $this, 'update_resources_after_updating_appointment' ), 10, 3 );

        add_filter( 'query_appointment_db_where_conditions', array( $this, 'filter_query_by_resource_ids' ), 10, 2 );
    }

    public function update_resources_after_inserting_appointment( $appointment_id, $data ) {
        if ( ! isset( $data['selected_resources'] ) ) {
            return;
        }

        $this->set_resources( $appointment_id, $data['selected_resources'] );
    }

    public function update_resources_after_updating_appointment( $appointment_id, $data, $data_before = array() ) {
        if ( ! isset( $data['selected_resources'] ) || false === $data['selected_resources'] ) {
            return;
        }

        if ( ! isset( $data_before['selected_resources'] ) ) {
            return;
        }

        if ( $data['selected_resources'] == $data_before['selected_resources'] ) {
            return; // nothing changed
        }

        sort($data['selected_resources']);
        sort($data_before['selected_resources']);
        if ( $data['selected_resources'] == $data_before['selected_resources'] ) {
            return; // nothing changed
        }

        $this->set_resources( $appointment_id, $data['selected_resources'] );
    }

    public function filter_query_by_resource_ids( $where, $args ) {
        if ( !empty( $args['resource_ids_any'] ) ) {
            if ( is_array( $args['resource_ids_any'] ) ) {
                $resource_ids_csv = implode( ',', $args['resource_ids_any'] );
                $where .= ' AND id IN (SELECT appointment_id FROM ' . $this->get_table_name() . ' WHERE resource_id IN('.$resource_ids_csv.'))';
            }
        }

        return $where;
    }

    public function rest_api_init() {
        // No API Endpoints for this model
        // All manipulations should be done through an Appointment
        // $this->register_routes();
    }

    public function belongs_to() {
        return array(
            // 'Author' => array(
            //  'model' => 'WP_User_Model',
            //  'foreign_key' => 'author_id',
            // ),
            // 'AppointmentType' => array(
            //  'model' => $this->plugin->appointment_type_model,
            //  'foreign_key' => 'appointment_type_id',
            // ),
        );
    }

    protected $schema = array(
        'resource_quantity' => array( // For MVP both 1, eventually identifiable only would be 1
            'field' => 'resource_quantity',
            'label' => 'Resource Quantity',
            'default_value' => 1,
            'format' => '%d',
            'mysql_type' => 'BIGINT',
            'mysql_length' => 20,
            'mysql_unsigned' => true,
            'mysql_allow_null' => false,
            'mysql_extra' => '',
            'cache_key' => false,
        ),
        'resource_id' => array( //interchangeable would be 0
            'field' => 'resource_id',
            'label' => 'Resource ID',
            'default_value' => 0,
            'format' => '%d',
            'mysql_type' => 'BIGINT',
            'mysql_length' => 20,
            'mysql_unsigned' => true,
            'mysql_allow_null' => false,
            'mysql_extra' => '',
            'cache_key' => false,
        ),
        'resource_group_id' => array(
            'field' => 'resource_group_id',
            'label' => 'Resource Group ID',
            'default_value' => 0,
            'format' => '%d',
            'mysql_type' => 'BIGINT',
            'mysql_length' => 20,
            'mysql_unsigned' => true,
            'mysql_allow_null' => false,
            'mysql_extra' => '',
            'cache_key' => false,
        ),
        'appointment_id' => array(
            'field' => 'appointment_id',
            'label' => 'Appointment ID',
            'default_value' => 0,
            'format' => '%d',
            'mysql_type' => 'BIGINT',
            'mysql_length' => 20,
            'mysql_unsigned' => true,
            'mysql_allow_null' => false,
            'mysql_extra' => '',
            'cache_key' => false,
        ),
    );

    public $indexes = array(
        'resource_id' => [ 'resource_id' ],
        'resource_group_id' => [ 'resource_group_id' ],
        'appointment_id' => [ 'appointment_id' ],
    );

    public function filter_where_conditions( $where, $args ) {
        if ( !empty( $args['appointment_id'] ) ) {
            $where .= ' AND appointment_id='.$args['appointment_id'];
        }

        if ( !empty( $args['resource_id'] ) ) {
            $where .= ' AND resource_id='.$args['resource_id'];
        }

        if ( !empty( $args['resource_group_id'] ) ) {
            $where .= ' AND resource_group_id='.$args['resource_group_id'];
        }

        return $where;
    }

    public function has_appointment_id( $resource_group_id, $resource_id, $appointment_id ) {
        
        $appointment_ids = $this->get_appointment_ids( $resource_id, $resource_group_id);

        if ( ! in_array( $appointment_id, $appointment_ids ) ) {
            return false;
        }

        return true;
    }

    public function get_appointment_ids( $resource_id, $resource_group_id) {
        global $wpdb;
        $sql = 'SELECT appointment_id FROM ' . $this->get_table_name() . ' WHERE resource_id = %d AND resource_group_id = %d;';
        $appointment_ids = $wpdb->get_col( $wpdb->prepare(
            $sql,
            $resource_id,
            $resource_group_id
        ) );
        $appointment_ids = array_map( 'intval', $appointment_ids );

        return $appointment_ids;
    }

    public function set_resources( $appointment_id, $resource_groups ) {
        global $wpdb;

        /* Delete existing relationships */
        $sql = 'DELETE FROM ' . $this->get_table_name() . ' WHERE appointment_id = %d;';
        $wpdb->query( $wpdb->prepare(
            $sql,
            $appointment_id
        ) );

        if ( empty( $resource_groups ) ) {
            return;
        }

        // Check if Not Array of Arrays
        if ( !isset($resource_groups[0]) ) {
            $resource_groups = array( $resource_groups );
        }

        /* Insert new relationships */
        foreach ($resource_groups as $resource_group) {
            $sql = 'INSERT INTO ' . $this->get_table_name() . ' (resource_quantity, resource_id, resource_group_id, appointment_id) VALUES (%d, %d, %d, %d);';
            $wpdb->query( $wpdb->prepare(
                $sql,
                $resource_group["resource_quantity"],
                $resource_group["resource_id"],
                $resource_group["resource_group_id"],
                $appointment_id
            ) );
        }
    }

    public function get_resources( $appointment_id ) {
        global $wpdb;
        $sql = 'SELECT resource_group_id, resource_id, resource_quantity FROM ' . $this->get_table_name() . ' WHERE appointment_id = %d;';
        $sql = $wpdb->prepare(
            $sql,
            $appointment_id
        );
        
        $resources = $wpdb->get_results( $sql, ARRAY_A );
        return $resources;
    }
}
