<?php
/**
 * Simply Schedule Appointments Resource Object Factory.
 *
 * @since   0.0.3
 * @package Simply_Schedule_Appointments
 */

/**
 * Simply Schedule Appointments Resource Object Factory.
 *
 * @since 0.0.3
 */
class SSA_Resource_Object_Factory extends SSA_Resource_Object {

    public static function create( array $data = array() ) {
        static $id = 0;
        $id++;

        $instance = new SSA_Resource_Object( $id );
        $fixture_data = array (
            'id' => '12',
            'title' => 'Resource Name',
            'description' => 'Resource Description',
            'status' => 0,
            'appointments_fixture' => array(),
        );

        $data = array_merge( $fixture_data, $data );

        $appointments_fixture = $data['appointments_fixture'];
        unset( $data['appointments_fixture'] );

        $instance->appointments_fixture = $appointments_fixture;

        $instance->data = $data;

        return $instance;
    }


    public static function create_random( array $data = array() ) {
        $title = self::generate_title();
        $slug = sanitize_title( $title );

        $fixture_data = array (
          'title' => $title,
          'slug' => $slug,
          'buffer_before' => rand(0,8) * 30,
          'duration' => rand(0,12) * 15,
          'buffer_after' => rand(0,8) * 30,
        );

        $data = array_merge( $fixture_data, $data );

        return self::create( $data );
    }

    public static function generate_title() {
        $choices = array(
            'Resource Name 1',
            'Resource Name 2',
            'Resource Name 3',
            'Resource Name 4',
            'Resource Name 5',
        );
        return $choices[array_rand( $choices )];
    }
}

