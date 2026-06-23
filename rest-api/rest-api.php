<?php
if ( !defined( 'ABSPATH' ) ) { exit; } // Exit if accessed directly.

/**
 * REST proxy for the What3Words API.
 *
 * These endpoints keep the What3Words API key server-side: the browser calls
 * these routes (authenticated via the WordPress REST nonce) and this class
 * forwards the request to What3Words with the configured key.
 *
 * Namespace: dt-what3words/v1
 *   GET /autosuggest?input=...            -> 3-word-address suggestions
 *   GET /convert-to-coordinates?words=... -> { coordinates: { lat, lng }, words, ... }
 *   GET /convert-to-3wa?lat=..&lng=..     -> { words, coordinates: { lat, lng }, ... }
 */
class DT_What3Words_Endpoints
{
    public $namespace = 'dt-what3words/v1';

    public function add_api_routes() {
        register_rest_route(
            $this->namespace, '/autosuggest', [
                'methods'             => WP_REST_Server::READABLE,
                'callback'            => [ $this, 'autosuggest' ],
                'permission_callback' => [ $this, 'has_permission' ],
            ]
        );

        register_rest_route(
            $this->namespace, '/convert-to-coordinates', [
                'methods'             => WP_REST_Server::READABLE,
                'callback'            => [ $this, 'convert_to_coordinates' ],
                'permission_callback' => [ $this, 'has_permission' ],
            ]
        );

        register_rest_route(
            $this->namespace, '/convert-to-3wa', [
                'methods'             => WP_REST_Server::READABLE,
                'callback'            => [ $this, 'convert_to_3wa' ],
                'permission_callback' => [ $this, 'has_permission' ],
            ]
        );
    }

    public function autosuggest( WP_REST_Request $request ) {
        $input = trim( (string) $request->get_param( 'input' ) );
        if ( $input === '' ) {
            return new WP_Error( 'dt_what3words_bad_request', __( 'Missing "input" parameter.', 'dt-what3words' ), [ 'status' => 400 ] );
        }

        $args = [];
        $focus = $request->get_param( 'focus' );
        if ( ! empty( $focus ) ) {
            $args['focus'] = sanitize_text_field( $focus );
        }
        $n_results = $request->get_param( 'n_results' );
        if ( ! empty( $n_results ) ) {
            $args['n-results'] = (int) $n_results;
        }

        return $this->respond( DT_What3Words_API::autosuggest( $input, $args ) );
    }

    public function convert_to_coordinates( WP_REST_Request $request ) {
        $words = trim( (string) $request->get_param( 'words' ) );
        // Allow a leading slashes prefix (e.g. ///filled.count.soap)
        $words = ltrim( $words, '/' );
        if ( $words === '' ) {
            return new WP_Error( 'dt_what3words_bad_request', __( 'Missing "words" parameter.', 'dt-what3words' ), [ 'status' => 400 ] );
        }

        return $this->respond( DT_What3Words_API::convert_to_coordinates( $words ) );
    }

    public function convert_to_3wa( WP_REST_Request $request ) {
        $lat = $request->get_param( 'lat' );
        $lng = $request->get_param( 'lng' );
        if ( ! is_numeric( $lat ) || ! is_numeric( $lng ) ) {
            return new WP_Error( 'dt_what3words_bad_request', __( 'Missing or invalid "lat"/"lng" parameters.', 'dt-what3words' ), [ 'status' => 400 ] );
        }

        return $this->respond( DT_What3Words_API::convert_to_3wa( (float) $lat, (float) $lng ) );
    }

    /**
     * Return the API result, or pass through a WP_Error so the REST layer emits the right status.
     * @param array|WP_Error $result
     * @return array|WP_Error
     */
    private function respond( $result ) {
        if ( is_wp_error( $result ) ) {
            return $result;
        }
        return rest_ensure_response( $result );
    }

    /**
     * Any logged-in Disciple.Tools user may use the geocoding proxy. Requiring
     * authentication prevents anonymous abuse of the (metered) What3Words key.
     */
    public function has_permission() {
        return is_user_logged_in();
    }

    private static $_instance = null;
    public static function instance() {
        if ( is_null( self::$_instance ) ) {
            self::$_instance = new self();
        }
        return self::$_instance;
    } // End instance()

    public function __construct() {
        add_action( 'rest_api_init', [ $this, 'add_api_routes' ] );
    }
}
DT_What3Words_Endpoints::instance();
