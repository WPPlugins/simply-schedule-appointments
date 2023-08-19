<?php
/**
 * Simply Schedule Appointments Resource Group Model.
 *
 * @since   3.5.3
 * @package Simply_Schedule_Appointments
 */

/**
 * Simply Schedule Appointments Resource Group Model.
 *
 * @since 3.5.3
 */
class SSA_Resource_Group_Model extends SSA_Db_Model {
    protected $slug = 'resource_group';
    protected $version = '2.0.2';

    /**
     * Parent plugin class.
     *
     * @since 0.0.2
     *
     * @var   Simply_Schedule_Appointments
     */
    protected $plugin = null;

    public function get_pluralized_slug() {
        return 'resource_groups';
    }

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
        add_action( 'ssa/resource/after_insert', array( $this, 'update_resource_group_quantity_after_inserting_resource' ), 10, 2 );
		add_action( 'ssa/resource/after_delete', array( $this, 'update_resource_group_quantity_after_deleting_resource'), 10, 3 );
        add_action( 'ssa/resource/after_update', array( $this, 'update_resource_group_quantity_after_updating_resource' ), 10, 2 );

        // add_action( 'ssa/resource_group/after_insert', array( $this, 'upsert_appointment_types' ), 10, 2 );
        // add_action( 'ssa/resource_group/after_update', array( $this, 'upsert_appointment_types' ), 10, 2 );

        add_action( 'rest_api_init', array( $this, 'register_routes' ) );
    }

    public function register_routes() {
        parent::register_routes();
        
        $version = '1';
        $namespace = 'ssa/v' . $version;
        $base = 'resource_group';
        register_rest_route( $namespace, '/' . $base . '/debug', array(
            array(
                'methods'         => WP_REST_Server::READABLE,
                'callback'        => array( $this, 'debug' ),
                'permission_callback' => '__return_true',
                'args'            => array(

                ),
            ),
        ) );
    }

    public function debug( $request ) {
        // $resource_group = new SSA_Resource_Group_Object();
    }

    protected $schema = array(
        'title' => array(
            'field' => 'title',
            'label' => 'Title',
            'default_value' => false,
            'format' => '%s',
            'mysql_type' => 'TINYTEXT',
            'mysql_length' => false,
            'mysql_unsigned' => false,
            'mysql_allow_null' => false,
            'mysql_extra' => '',
            'cache_key' => false,
        ),
        'description' => array(
            'field' => 'description',
            'label' => 'Description',
            'default_value' => false,
            'format' => '%s',
            'mysql_type' => 'LONGTEXT',
            'mysql_length' => false,
            'mysql_unsigned' => false,
            'mysql_allow_null' => false,
            'mysql_extra' => '',
            'cache_key' => false,
        ),
        'resource_type' => array(
            'field' => 'resource_type',
            'label' => 'Resource Type',
            'default_value' => false,
            'format' => '%s',
            'mysql_type' => 'VARCHAR', // identifiable, identical
            'mysql_length' => 12,
            'mysql_unsigned' => false,
            'mysql_allow_null' => false,
            'mysql_extra' => '',
            'cache_key' => false,
        ),
        'quantity' => array(
            'field' => 'quantity',
            'label' => 'Quantity',
            'default_value' => false,
            'format' => '%s',
            'mysql_type' => 'INT',
            'mysql_length' => 5,
            'mysql_unsigned' => false,
            'mysql_allow_null' => false,
            'mysql_extra' => '',
            'cache_key' => false,
            'required_capability' => 'ssa_manage_resources',
        ),
        'status' => array(
            'field' => 'status',
            'label' => 'Status',
			'default_value' => 'publish', // publish, draft, trash, delete
            'format' => '%s',
            'mysql_type' => 'VARCHAR',
            'mysql_length' => 8,
            'mysql_unsigned' => false,
            'mysql_allow_null' => false,
            'mysql_extra' => '',
            'cache_key' => false,
        ),
    );

    public $indexes = array(
    );

    public function delete_item_permissions_check( $request ) {
        if ( current_user_can( 'ssa_manage_resources' ) ) {
            return true;
        }

        return parent::delete_item_permissions_check( $request );
    }

    public function create_item_permissions_check( $request ) {
        if ( current_user_can( 'ssa_manage_resources' ) ) {
            return true;
        }

        return parent::create_item_permissions_check( $request );
    }

    /**
     * Check if a given request has access to update a specific item
     *
     * @param WP_REST_Request $request Full data about the request.
     * @return WP_Error|bool
     */
    public function update_item_permissions_check( $request ) {
        if ( current_user_can( 'ssa_manage_resources' ) ) {
            return true;
        }

        return parent::update_item_permissions_check( $request );
    }

    public function get_item_permissions_check( $request ) {
        return true; // open access to this endpoint, individual fields restricted by 'required_capability' defined in schema
    }

    public function get_items_permissions_check( $request ) {
        return true; // open access to this endpoint, individual fields restricted by 'required_capability' defined in schema
    }

    public function update_resource_group_quantity_after_inserting_resource( $resource_id, $data ) {
        if ( ! isset( $data['resource_group_id'] ) ) {
            return;
        }

        $resource_group_id = $data['resource_group_id'];
        $this->increment_resource_group_quantity( $resource_group_id );
    }

    public function update_resource_group_quantity_after_deleting_resource( $resource_id, $data ) {
        if ( ! isset( $data['resource_group_id'] ) ) {
            return;
        }

        $resource_group_id = $data['resource_group_id'];
        $this->decrement_resource_group_quantity( $resource_group_id );
    }

    public function update_resource_group_quantity_after_updating_resource( $resource_id, $data, $data_before = array() ) {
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
        $this->increment_resource_group_quantity( $added_resource_group_id );
        
        $removed_resource_group_id = $data_before['resource_group_id'];
        $this->decrement_resource_group_quantity( $removed_resource_group_id );
    }

    public function increment_resource_group_quantity( $resource_group_id ) {
        if ( empty( $resource_group_id ) ) {
            return;
        }

        // Get resource group to increment and update quantity
        $resource_group = $this->get($resource_group_id);
        ++$resource_group['quantity'];
		$this->update( $resource_group_id, $resource_group );
    }

    public function decrement_resource_group_quantity( $resource_group_id ) {
        if ( empty( $resource_group_id ) ) {
            return;
        }

        // Get resource group to increment and update quantity
        $resource_group = $this->get($resource_group_id);
        --$resource_group['quantity'];
		$this->update( $resource_group_id, $resource_group );
    }
    
    public function get_items( $request ) {
		$params = $request->get_params();
        $data = $this->query( $params );

        foreach ( $data as $key => $resource_group ) {
            if ( empty( $resource_group['appointment_type_ids'] ) ) {
                $data[ $key ]['appointment_type_ids'] = $this->plugin->resource_group_appointment_type_model->get_appointment_type_ids( $resource_group['id'] );
			}

            if($resource_group['resource_type'] === 'identical'){
                continue;
            }
    
            if(empty($resource_group['resource_ids'])){
                $data[ $key ]['resource_ids'] = $this->plugin->resource_group_resource_model->get_resource_ids( $resource_group['id'] );
            }
		}

		$response = array(
			'response_code' => 200,
			'error' => '',
			'data' => $data,
		);

		return new WP_REST_Response( $response, 200 );
    }

    public function get( $resource_group_id, $recursive=0 ) {
		$resource_group = parent::get( $resource_group_id, $recursive );

		if ( !is_array( $resource_group ) ) {
			return $resource_group;
		}

        if(empty($resource_group['appointment_type_ids'])){
            $resource_group['appointment_type_ids'] = $this->plugin->resource_group_appointment_type_model->get_appointment_type_ids( $resource_group_id );
        }

        if($resource_group['resource_type'] === 'identical'){
            return $resource_group;
        }

        if(empty($resource_group['resource_ids'])){
            $resource_group['resource_ids'] = $this->plugin->resource_group_resource_model->get_resource_ids( $resource_group_id );
        }

		return $resource_group;
	}
}
