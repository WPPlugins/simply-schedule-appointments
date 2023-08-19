<?php
/**
 * Simply Schedule Appointments Resource Model.
 *
 * @since   3.5.3
 * @package Simply_Schedule_Appointments
 */

/**
 * Simply Schedule Appointments Resource Model.
 *
 * @since 3.5.3
 */
class SSA_Resource_Model extends SSA_Db_Model {
    protected $slug = 'resource';
    protected $version = '2.0.1';

    /**
     * Parent plugin class.
     *
     * @since 0.0.2
     *
     * @var   Simply_Schedule_Appointments
     */
    protected $plugin = null;

    public function get_pluralized_slug() {
        return 'resources';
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
        // add_action( 'ssa/resource/after_insert', array( $this, 'upsert_appointment_types' ), 10, 2 );
        // add_action( 'ssa/resource/after_update', array( $this, 'upsert_appointment_types' ), 10, 2 );

        add_action( 'rest_api_init', array( $this, 'register_routes' ) );
    }

    public function register_routes() {
        parent::register_routes();
        
        $version = '1';
        $namespace = 'ssa/v' . $version;
        $base = 'resource';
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
        // $resource = new SSA_Resource_Object();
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

    /**
	 * Create item from the collection
	 *
	 * @param WP_REST_Request $request Full data about the request.
	 * @return WP_Error|WP_REST_Response
	 */
	public function create_item( $request ) {
		$params = $request->get_params();

        $autogenerate_resources = isset( $params["autogenerate_resources"] ) ? $params["autogenerate_resources"] : null;

        if( !$autogenerate_resources ) {
            return parent::create_item( $request );
        }

        $all_data = array();
        foreach($autogenerate_resources as $resource) {
		    $request->set_body_params( $resource );
            $response = parent::create_item( $request );
            array_push($all_data, $response->data["data"]);
        }

        $response = array(
            'response_code' => 200,
            'error' => '',
            'data' => $all_data,
        );

        return new WP_REST_Response( $response, 200 );
	}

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
        if ( current_user_can( 'ssa_manage_resource' ) ) {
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
}

