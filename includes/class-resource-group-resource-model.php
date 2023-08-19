<?php
/**
 * Simply Schedule Appointments Resource Group Resource Model.
 *
 * @since   4.0.5
 * @package Simply_Schedule_Appointments
 */

/**
 * Simply Schedule Appointments Resource Group Resource Model.
 *
 * @since 4.0.5
 */
class SSA_Resource_Group_Resource_Model extends SSA_Db_Model {
    protected $slug = 'resource_group_resource';
    protected $version = '1.0.0';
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
        add_action( 'ssa/resource/after_insert', array( $this, 'update_relations_after_inserting_resource' ), 10, 2 );
        add_action( 'ssa/resource/after_update', array( $this, 'update_relations_after_updating_resource' ), 10, 3 );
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
    );

    public $indexes = array(
        'resource_id' => [ 'resource_id' ],
        'resource_group_id' => [ 'resource_group_id' ],
    );

    public function filter_where_conditions( $where, $args ) {
        if ( !empty( $args['resource_id'] ) ) {
            $where .= ' AND resource_id='.$args['resource_id'];
        }

        if ( !empty( $args['resource_group_id'] ) ) {
            $where .= ' AND resource_group_id='.$args['resource_group_id'];
        }

        return $where;
    }

    public function get_resource_ids( $resource_group_id ) {
        global $wpdb;

        $resource_table = $this->plugin->resource_model->get_table_name();
        $resource_group_resource_table = $this->plugin->resource_group_resource_model->get_table_name();

        $sql = "SELECT resource.id FROM {$resource_table} AS resource WHERE resource.id IN (SELECT resource_id FROM {$resource_group_resource_table} as resource_group_resource WHERE resource_group_resource.resource_group_id=%d)";
        $sql = $wpdb->prepare(
            $sql,
            $resource_group_id
        );

        $resource_ids = $wpdb->get_col( $sql );
        $resource_ids = array_map( 'intval', $resource_ids );

        return $resource_ids;
    }

    public function update_relations_after_inserting_resource( $resource_id, $data ) {
        if ( ! isset( $data['resource_group_id'] ) ) {
            return;
        }

        $resource_group_id = $data['resource_group_id'];
        $this->add_resource_group_id( $resource_group_id, $resource_id );
    }

    public function update_relations_after_updating_resource( $resource_id, $data, $data_before = array() ) {
        if ( ! isset( $data['resource_group_id'] ) ) {
            return;
        }

        if ( ! isset( $data_before['resource_group_id'] ) ) {
            return;
        }

        if ( $data['resource_group_id'] == $data_before['resource_group_id'] ) {
            return; // nothing changed
        }

        $added_resource_group_id = $data['resource_group_id'];
        $this->add_resource_group_id( $added_resource_group_id, $resource_id );
        
        $removed_resource_group_id = $data_before['resource_group_id'];
        $this->remove_resource_group_id( $removed_resource_group_id, $resource_id );
    }

    public function remove_resource_group_id( $resource_group_id, $resource_id ) {
        if ( empty( $resource_group_id ) ) {
            return;
        }

        $current_resource_group_ids = $this->get_resource_group_ids( $resource_id );
        if ( empty( $current_resource_group_ids ) ) {
            return;
        }

        if( !$this->has_resource_group_id( $resource_group_id, $resource_id ) ) {
            return;
        }

        global $wpdb;

        $wpdb->delete(
            $this->get_table_name(),
            array(
                'resource_group_id' => $resource_group_id,
                'resource_id' => $resource_id,
            )
        );
        $this->plugin->availability_cache_invalidation->invalidate_resource_group_id( $resource_group_id );
        $this->plugin->availability_cache_invalidation->invalidate_resource_id( $resource_id );
    }

    public function add_resource_group_id( $resource_group_id, $resource_id ) {
        if ( empty( $resource_group_id ) ) {
            return;
        }

        if( $this->has_resource_group_id( $resource_group_id, $resource_id ) ) {
            return;
        }

        global $wpdb;

        $sql = 'INSERT INTO ' . $this->get_table_name() . ' (resource_group_id, resource_id) VALUES (%d, %d);';
        $wpdb->query( $wpdb->prepare(
            $sql,
            $resource_group_id,
            $resource_id
        ) );
        $this->plugin->availability_cache_invalidation->invalidate_resource_group_id( $resource_group_id );
        $this->plugin->availability_cache_invalidation->invalidate_resource_id( $resource_id );
    }

    public function has_resource_group_id( $resource_group_id, $resource_id ) {
        
        $resource_group_ids = $this->get_resource_group_ids( $resource_id );
        if ( empty( $resource_group_ids ) || ! is_array( $resource_group_ids ) ) {
            return false;
        }

        if ( ! in_array( $resource_group_id, $resource_group_ids ) ) {
            return false;
        }

        return true;
    }

    public function get_resource_group_ids( $resource_id, $status = 'publish' ) {
        global $wpdb;
        $resource_group_table = $this->plugin->resource_group_model->get_table_name();
        $resource_group_resource_table = $this->plugin->resource_group_resource_model->get_table_name();

        $sql = "SELECT resource_group.id FROM {$resource_group_table} AS resource_group WHERE resource_group.id IN (SELECT resource_group_id FROM {$resource_group_resource_table} as resource_group_resource WHERE resource_group_resource.resource_id=%d)";
        if ( ! empty( $status ) ) {
            $sql .= " AND resource_group.status='".$status."'";
        }
        $sql = $wpdb->prepare(
            $sql,
            $resource_id
        );

        $resource_group_ids = $wpdb->get_col( $sql );
        $resource_group_ids = array_map( 'intval', $resource_group_ids );

        return $resource_group_ids;
    }
}
