<?php
if ( ! defined( 'ABSPATH' ) ) { exit; } // Exit if accessed directly.

/**
 * Thin server-side wrapper around the What3Words v3 API.
 *
 * The API key is stored as a WordPress option and is never exposed to the browser;
 * all What3Words calls are proxied through this class (see rest-api/rest-api.php).
 *
 * @link https://developer.what3words.com/public-api/docs
 */
class DT_What3Words_API {

    const OPTION_KEY = 'dt_what3words_api_key';
    const BASE_URL   = 'https://api.what3words.com/v3';

    /**
     * Get the configured What3Words API key.
     * @return string
     */
    public static function get_key() {
        return (string) get_option( self::OPTION_KEY, '' );
    }

    /**
     * Store the What3Words API key.
     * @param string $key
     * @return bool
     */
    public static function update_key( $key ) {
        return update_option( self::OPTION_KEY, sanitize_text_field( $key ) );
    }

    /**
     * Whether a key has been configured.
     * @return bool
     */
    public static function has_key() {
        return self::get_key() !== '';
    }

    /**
     * Perform a GET request against the What3Words API.
     *
     * @param string $path Path beginning with a slash, e.g. '/autosuggest'.
     * @param array  $args Query args (the API key is added automatically).
     * @return array|WP_Error Decoded response body, or WP_Error on failure.
     */
    private static function request( $path, array $args ) {
        $key = self::get_key();
        if ( $key === '' ) {
            return new WP_Error(
                'dt_what3words_no_key',
                __( 'What3Words API key is not configured.', 'dt-what3words' ),
                [ 'status' => 400 ]
            );
        }

        $args['key'] = $key;
        $url = self::BASE_URL . $path . '?' . http_build_query( $args );

        $response = wp_remote_get( $url, [
            'timeout' => 15,
            'headers' => [ 'Accept' => 'application/json' ],
        ] );

        if ( is_wp_error( $response ) ) {
            return $response;
        }

        $code = (int) wp_remote_retrieve_response_code( $response );
        $body = json_decode( wp_remote_retrieve_body( $response ), true );

        // What3Words returns errors in an `error` object with `code` and `message`.
        if ( is_array( $body ) && isset( $body['error'] ) ) {
            $message = isset( $body['error']['message'] ) ? $body['error']['message'] : __( 'What3Words API error.', 'dt-what3words' );
            return new WP_Error(
                'dt_what3words_api_error',
                $message,
                [
                    'status'   => $code >= 400 ? $code : 502,
                    'w3w_code' => isset( $body['error']['code'] ) ? $body['error']['code'] : '',
                ]
            );
        }

        if ( $code < 200 || $code >= 300 || ! is_array( $body ) ) {
            return new WP_Error(
                'dt_what3words_http_error',
                /* translators: %d: HTTP status code */
                sprintf( __( 'What3Words API returned HTTP %d.', 'dt-what3words' ), $code ),
                [ 'status' => 502 ]
            );
        }

        return $body;
    }

    /**
     * Autosuggest possible 3-word addresses for a (partial) input.
     *
     * @param string $input
     * @param array  $args Optional extra args (e.g. 'focus' => 'lat,lng', 'n-results' => 5).
     * @return array|WP_Error
     */
    public static function autosuggest( $input, array $args = [] ) {
        return self::request( '/autosuggest', array_merge( [ 'input' => $input ], $args ) );
    }

    /**
     * Convert a 3-word address to coordinates.
     *
     * @param string $words e.g. 'filled.count.soap'
     * @return array|WP_Error
     */
    public static function convert_to_coordinates( $words ) {
        return self::request( '/convert-to-coordinates', [ 'words' => $words ] );
    }

    /**
     * Convert coordinates to a 3-word address.
     *
     * @param float|string $lat
     * @param float|string $lng
     * @param array        $args Optional extra args (e.g. 'language' => 'en').
     * @return array|WP_Error
     */
    public static function convert_to_3wa( $lat, $lng, array $args = [] ) {
        return self::request( '/convert-to-3wa', array_merge( [ 'coordinates' => $lat . ',' . $lng ], $args ) );
    }
}
