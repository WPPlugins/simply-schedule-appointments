<?php
/**
 * Simply Schedule Appointments Resource Group Appointment Type Model.
 *
 * @since   4.0.4.beta1
 * @package Simply_Schedule_Appointments
 */

/**
 * Simply Schedule Appointments Resource Group Appointment Type Model.
 *
 * @since 4.0.4.beta1
 */
class SSA_Resource_Group_Appointment_Type_Model extends SSA_Db_Model {
    protected $slug = 'resource_group_appointment_type';
    protected $version = '2.0.0';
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
        add_action( 'ssa/resource_group/after_insert', array( $this, 'update_relations_after_inserting_resource_group' ), 10, 2 );
        add_action( 'ssa/resource_group/after_update', array( $this, 'update_relations_after_updating_resource_group' ), 10, 3 );

        add_action( 'ssa/resource_group/after_insert', array( $this, 'update_appointment_type_resources_settings_after_insert' ), 10, 2 );
        add_action( 'ssa/resource_group/after_update', array( $this, 'update_appointment_type_resources_settings_after_update' ), 10, 3 );

        add_action( 'ssa/resource_group/after_insert', array( $this, 'update_appointment_type_capacity_after_inserting_resource_group' ), 100, 2 );
        add_action( 'ssa/resource_group/after_update', array( $this, 'update_appointment_type_capacity_after_updating_resource_group' ), 100, 3 );

        add_action( 'ssa/appointment_type/after_insert', array( $this, 'update_relations_after_inserting_appointment_type' ), 10, 2 );
        add_action( 'ssa/appointment_type/after_update', array( $this, 'update_relations_after_updating_appointment_type' ), 10, 3 );

        add_filter( 'query_appointment_type_db_where_conditions', array( $this, 'filter_query_by_resource_group_ids' ), 10, 2 );
    }

    public function filter_query_by_resource_group_ids( $where, $args ) {
        if ( !empty( $args['resource_group_ids_any'] ) ) {
            if ( is_array( $args['resource_group_ids_any'] ) ) {
                $resource_group_ids_csv = implode( ',', $args['resource_group_ids_any'] );
                $where .= ' AND (
                    id IN (SELECT appointment_type_id FROM ' . $this->get_table_name() . ' WHERE resource_group_id IN('.$resource_group_ids_csv.'))
                )';
            }
        }

        return $where;
    }

    protected $schema = array(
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
        'appointment_type_id' => array(
            'field' => 'appointment_type_id',
            'label' => 'Appointment Type ID',
            'default_value' => 0,
            'format' => '%d',
            'mysql_type' => 'BIGINT',
            'mysql_length' => 20,
            'mysql_unsigned' => true,
            'mysql_allow_null' => false,
            'mysql_extra' => '',
            'cache_key' => false,
        ),
        'selectable' => array(
            'field' => 'selectable',
            'label' => 'Selectable',
            'default_value' => 0,
            'format' => '%d',
            'mysql_type' => 'TINYINT',
            'mysql_length' => 1,
            'mysql_unsigned' => true,
            'mysql_allow_null' => false,
            'mysql_extra' => '',
            'cache_key' => false,
        ),
    );

    public $indexes = array(
        'resource_group_id' => [ 'resource_group_id' ],
        'appointment_type_id' => [ 'appointment_type_id' ],
    );

    public function filter_where_conditions( $where, $args ) {
        if ( !empty( $args['appointment_type_id'] ) ) {
            $where .= ' AND appointment_type_id='.$args['appointment_type_id'];
        }

        if ( !empty( $args['resource_group_id'] ) ) {
            $where .= ' AND resource_group_id='.$args['resource_group_id'];
        }

        return $where;
    }

    public function update_appointment_type_resources_settings_after_update($resource_group_id, $data, $data_before = array() ) {
        if ( ! isset( $data['appointment_type_ids'] ) ) {
            return;
        }

        if ( ! isset( $data_before['appointment_type_ids'] ) ) {
            return;
        }

        if ( $data['appointment_type_ids'] == $data_before['appointment_type_ids'] ) {
            return; // nothing changed
        }

        sort($data['appointment_type_ids']);
        sort($data_before['appointment_type_ids']);
        if ( $data['appointment_type_ids'] == $data_before['appointment_type_ids'] ) {
            return; // nothing changed
        }

        $added_appointment_type_ids = array_diff( $data['appointment_type_ids'], $data_before['appointment_type_ids'] );
        $this->add_appointment_type_resources_settings( $added_appointment_type_ids, $resource_group_id );
        
        $removed_appointment_type_ids = array_diff( $data_before['appointment_type_ids'], $data['appointment_type_ids'] );
        $this->remove_appointment_type_resources_settings( $removed_appointment_type_ids, $resource_group_id );
    }

    public function update_appointment_type_resources_settings_after_insert($resource_group_id, $data ) {
        if ( ! isset( $data['appointment_type_ids'] ) ) {
            return;
        }

        $appointment_type_ids = $data['appointment_type_ids'];
        $this->add_appointment_type_resources_settings( $appointment_type_ids, $resource_group_id );
    }

    public function remove_appointment_type_resources_settings($appointment_type_ids, $resource_group_id) {
        foreach($appointment_type_ids as $appointment_type_id) {
            $appointment_type = new SSA_Appointment_Type_Object($appointment_type_id);
            $old_resource_settings = $appointment_type->resources_settings;

            $index = array_search($resource_group_id, array_column($old_resource_settings, 'resource_group_id'));
            unset($old_resource_settings[$index]);

            $new_resource_settings = array_values($old_resource_settings);

            $appointment_type_update_data = array(
                'resources_settings' => $new_resource_settings
            );

            $this->plugin->appointment_type_model->update( $appointment_type_id, $appointment_type_update_data );
        }
    }

    public function add_appointment_type_resources_settings($appointment_type_ids, $resource_group_id){
        foreach($appointment_type_ids as $appointment_type_id) {
            $appointment_type = new SSA_Appointment_Type_Object($appointment_type_id);
            $appointment_type_update_data = array(
                'resources_settings' => array_merge($appointment_type->resources_settings, array(
                    array(
                        "resource_group_id" => $resource_group_id,
                        "assigned_resource_id" => 0,
                        "resource_option" => "any"
                    )
                )),
            );
            $this->plugin->appointment_type_model->update( $appointment_type_id, $appointment_type_update_data );
        }
    }

    public function update_relations_after_inserting_resource_group( $resource_group_id, $data ) {
        if ( ! isset( $data['appointment_type_ids'] ) ) {
            return;
        }

        $appointment_type_ids = $data['appointment_type_ids'];
        $this->add_relations( $appointment_type_ids, $resource_group_id );
    }

    public function update_relations_after_updating_resource_group( $resource_group_id, $data, $data_before = array() ) {
        if ( ! isset( $data['appointment_type_ids'] ) ) {
            return;
        }

        if ( ! isset( $data_before['appointment_type_ids'] ) ) {
            return;
        }

        if ( $data['appointment_type_ids'] == $data_before['appointment_type_ids'] ) {
            return; // nothing changed
        }

        sort($data['appointment_type_ids']);
        sort($data_before['appointment_type_ids']);
        if ( $data['appointment_type_ids'] == $data_before['appointment_type_ids'] ) {
            return; // nothing changed
        }

        $added_appointment_type_ids = array_diff( $data['appointment_type_ids'], $data_before['appointment_type_ids'] );
        $this->add_relations( $added_appointment_type_ids, $resource_group_id );
        
        $removed_appointment_type_ids = array_diff( $data_before['appointment_type_ids'], $data['appointment_type_ids'] );
        $this->remove_relations( $removed_appointment_type_ids, $resource_group_id );
    }

    public function add_relations( $appointment_type_ids, $resource_group_id ) {
        if ( empty( $appointment_type_ids ) ) {
            return;
        }

        if ( ! is_array( $appointment_type_ids ) ) {
            $appointment_type_ids = array( $appointment_type_ids );
        }


        global $wpdb;
        foreach ( $appointment_type_ids as $appointment_type_id ) {
           if( $this->has_appointment_type_id( $appointment_type_id, $resource_group_id ) ) {
            continue;
           }

            $sql = 'INSERT INTO ' . $this->get_table_name() . ' (resource_group_id, appointment_type_id) VALUES (%d, %d);';
            $wpdb->query( $wpdb->prepare(
                $sql,
                $resource_group_id,
                $appointment_type_id
            ) );
            $this->plugin->availability_cache_invalidation->invalidate_appointment_type( $appointment_type_id );
        }

        $this->plugin->availability_cache_invalidation->invalidate_resource_group_id( $resource_group_id );
    }
    
    public function has_appointment_type_id( $appointment_type_id, $resource_group_id ) {
        
        $appointment_type_ids = $this->get_appointment_type_ids( $resource_group_id );
        if ( empty( $appointment_type_ids ) || ! is_array( $appointment_type_ids ) ) {
            return false;
        }

        if ( ! in_array( $appointment_type_id, $appointment_type_ids ) ) {
            return false;
        }

        return true;
    }

    public function get_appointment_type_ids( $resource_group_id ) {
        global $wpdb;
        $sql = 'SELECT appointment_type_id FROM ' . $this->get_table_name() . ' WHERE resource_group_id = %d;';
        $sql = $wpdb->prepare(
            $sql,
            $resource_group_id
        );
        $appointment_type_ids = $wpdb->get_col( $sql );
        $appointment_type_ids = array_map( 'intval', $appointment_type_ids );

        return $appointment_type_ids;
    }
    
    public function update_relations_after_inserting_appointment_type( $appointment_type_id, $data ) {
        if ( ! isset( $data['resource_group_ids'] ) ) {
            return;
        }

        $resource_group_ids = $data['resource_group_ids'];
        $this->add_resource_group_ids( $resource_group_ids, $appointment_type_id );
    }

    public function update_relations_after_updating_appointment_type( $appointment_type_id, $data, $data_before = array() ) {
        if ( ! isset( $data['resource_group_ids'] ) ) {
            return;
        }

        if ( ! isset( $data_before['resource_group_ids'] ) ) {
            return;
        }

        if ( $data['resource_group_ids'] == $data_before['resource_group_ids'] ) {
            return; // nothing changed
        }

        sort($data['resource_group_ids']);
        sort($data_before['resource_group_ids']);
        if ( $data['resource_group_ids'] == $data_before['resource_group_ids'] ) {
            return; // nothing changed
        }

        $added_resource_group_ids = array_diff( $data['resource_group_ids'], $data_before['resource_group_ids'] );
        $this->add_resource_group_ids( $added_resource_group_ids, $appointment_type_id );
        
        $removed_resource_group_ids = array_diff( $data_before['resource_group_ids'], $data['resource_group_ids'] );
        $this->remove_resource_group_ids( $removed_resource_group_ids, $appointment_type_id );
    }

    public function add_resource_group_ids( $resource_group_ids, $appointment_type_id ) {
        if ( empty( $resource_group_ids ) ) {
            return;
        }

        if ( ! is_array( $resource_group_ids ) ) {
            $resource_group_ids = array( $resource_group_ids );
        }

        global $wpdb;
        foreach ($resource_group_ids as $resource_group_id) {
            if( $this->has_resource_group_id( $resource_group_id, $appointment_type_id ) ) {
                continue;
            }

            $sql = 'INSERT INTO ' . $this->get_table_name() . ' (resource_group_id, appointment_type_id) VALUES (%d, %d);';
            $wpdb->query( $wpdb->prepare(
                $sql,
                $resource_group_id,
                $appointment_type_id
            ) );
            $this->plugin->availability_cache_invalidation->invalidate_resource_group_id( $resource_group_id );
        }

        $this->plugin->availability_cache_invalidation->invalidate_appointment_type( $appointment_type_id );
    }

    public function has_resource_group_id( $resource_group_id, $appointment_type_id ) {
        
        $resource_group_ids = $this->get_resource_group_ids( $appointment_type_id );
        if ( empty( $resource_group_ids ) || ! is_array( $resource_group_ids ) ) {
            return false;
        }

        if ( ! in_array( $resource_group_id, $resource_group_ids ) ) {
            return false;
        }

        return true;
    }

    public function get_resource_group_ids( $appointment_type_id, $status = 'publish' ) {
        global $wpdb;
        $resource_group_table = $this->plugin->resource_group_model->get_table_name();
        $resource_group_appointment_type_table = $this->plugin->resource_group_appointment_type_model->get_table_name();

        $sql = "SELECT resource_group.id FROM {$resource_group_table} AS resource_group WHERE resource_group.id IN (SELECT resource_group_id FROM {$resource_group_appointment_type_table} as resource_group_appointment_type WHERE resource_group_appointment_type.appointment_type_id=%d)";
        if ( ! empty( $status ) ) {
            $sql .= " AND resource_group.status='".$status."'";
        }
        $sql = $wpdb->prepare(
            $sql,
            $appointment_type_id
        );

        $resource_group_ids = $wpdb->get_col( $sql );
        $resource_group_ids = array_map( 'intval', $resource_group_ids );

        return $resource_group_ids;
    }

    public function remove_resource_group_ids( $resource_group_ids, $appointment_type_id ) {
        if ( empty( $resource_group_ids ) ) {
            return;
        }

        if ( ! is_array( $resource_group_ids ) ) {
            $resource_group_ids = array( $resource_group_ids );
        }

        $current_resource_group_ids = $this->get_resource_group_ids( $appointment_type_id );
        if ( empty( $current_resource_group_ids ) ) {
            return;
        }


        global $wpdb;
        foreach ($resource_group_ids as $resource_group_id) {
            if ( ! in_array( $resource_group_id, $current_resource_group_ids ) ) {
                continue;
            }

            $wpdb->delete(
                $this->get_table_name(),
                array(
                    'resource_group_id' => $resource_group_id,
                    'appointment_type_id' => $appointment_type_id,
                )
            );
            $this->plugin->availability_cache_invalidation->invalidate_resource_group_id( $resource_group_id );
        }

        $this->plugin->availability_cache_invalidation->invalidate_appointment_type( $appointment_type_id );
    }

    public function remove_relations( $appointment_type_ids, $resource_group_id ) {
        if ( empty( $appointment_type_ids ) ) {
            return;
        }

        if ( ! is_array( $appointment_type_ids ) ) {
            $appointment_type_ids = array( $appointment_type_ids );
        }

        $current_appointment_type_ids = $this->get_appointment_type_ids( $resource_group_id );
        if ( empty( $current_appointment_type_ids ) ) {
            return;
        }

        global $wpdb;
        foreach ($appointment_type_ids as $appointment_type_id) {
            if ( ! in_array( $appointment_type_id, $current_appointment_type_ids ) ) {
                continue;
            }

            $wpdb->delete(
                $this->get_table_name(),
                array(
                    'resource_group_id' => $resource_group_id,
                    'appointment_type_id' => $appointment_type_id,
                )
            );
            $this->plugin->availability_cache_invalidation->invalidate_appointment_type( $appointment_type_id );
        }

        $this->plugin->availability_cache_invalidation->invalidate_resource_group_id( $resource_group_id );
    }
    
    public function set_appointment_type_ids( $appointment_type_ids, $resource_group_id) {

        global $wpdb;

        /* Delete existing relationships */
        $sql = 'DELETE FROM ' . $this->get_table_name() . ' WHERE resource_group_id = %d;';
        $wpdb->query( $wpdb->prepare(
            $sql,
            $resource_group_id
        ) );

        if ( empty( $appointment_type_ids ) ) {
            return;
        }

        if ( ! is_array( $appointment_type_ids ) ) {
            $appointment_type_ids = array( $appointment_type_ids );
        }

        $this->add_relations( $appointment_type_ids, $resource_group_id );
    }

    public function get_resource_groups( SSA_Appointment_Type_Object $appointment_type ) {
        $resource_group_ids = $this->get_resource_group_ids( $appointment_type->id );
        $resource_groups = array();
        foreach ($resource_group_ids as $resource_group_id) {
            $resource_groups[] = SSA_Resource_Group_Object::instance( $resource_group_id );
        }

        return $resource_groups;
    }

    public function update_appointment_type_capacity_after_inserting_resource_group($resource_group_id, $data ) {
        if ( ! isset( $data['appointment_type_ids'] ) ) {
            return;
        }

        $appointment_type_ids = $data['appointment_type_ids'];
        foreach($appointment_type_ids as $appointment_type_id) {
            $appointment_type = new SSA_Appointment_Type_Object($appointment_type_id);
            $new_capacity = SSA_Constants::CAPACITY_MAX;

            if( count( $appointment_type->resources_settings ) > 0 && $appointment_type->capacity !== $new_capacity) {
                $appointment_type_update_data = array(
                    'capacity' => $new_capacity
                );
                $this->plugin->appointment_type_model->update( $appointment_type_id, $appointment_type_update_data );
            }
        }
    }

    public function update_appointment_type_capacity_after_updating_resource_group( $resource_group_id, $data, $data_before = array() ) {
        if ( ! isset( $data['appointment_type_ids'] ) ) {
            return;
        }

        if ( ! isset( $data_before['appointment_type_ids'] ) ) {
            return;
        }

        if ( $data['appointment_type_ids'] == $data_before['appointment_type_ids'] ) {
            return; // nothing changed
        }

        sort($data['appointment_type_ids']);
        sort($data_before['appointment_type_ids']);
        if ( $data['appointment_type_ids'] == $data_before['appointment_type_ids'] ) {
            return; // nothing changed
        }

        $added_appointment_type_ids = array_diff( $data['appointment_type_ids'], $data_before['appointment_type_ids'] );
        foreach($added_appointment_type_ids as $appointment_type_id) {
            $appointment_type = new SSA_Appointment_Type_Object($appointment_type_id);
            $new_capacity = SSA_Constants::CAPACITY_MAX;

            if( count( $appointment_type->resources_settings ) > 0 && $appointment_type->capacity !== $new_capacity) {
                $appointment_type_update_data = array(
                    'capacity' => $new_capacity
                );
                $this->plugin->appointment_type_model->update( $appointment_type_id, $appointment_type_update_data );
            }
        }

        $removed_appointment_type_ids = array_diff( $data_before['appointment_type_ids'], $data['appointment_type_ids'] );
        foreach($removed_appointment_type_ids as $appointment_type_id) {
            $appointment_type = new SSA_Appointment_Type_Object($appointment_type_id);
            $new_capacity = 1;

            if( count( $appointment_type->resources_settings ) < 1 && empty( $appointment_type->staff['required'] ) && $appointment_type->capacity !== $new_capacity ) {
                $appointment_type_update_data = array(
                    'capacity' => $new_capacity
                );
                $this->plugin->appointment_type_model->update( $appointment_type_id, $appointment_type_update_data );
            }
        }
    }
}
