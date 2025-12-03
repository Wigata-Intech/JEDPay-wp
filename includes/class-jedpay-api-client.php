<?php
/**
 * JEDPay API Client Class
 *
 * @package JEDPayPaymentGateway
 */

defined( 'ABSPATH' ) || exit;

/**
 * API Client for JEDPay Payment Gateway
 */
class JEDPay_API_Client {

	/**
	 * Staging API base URL
	 */
	const API_BASE_URL_STAGING = 'https://api-stg.wigataintech.com/monolithic/api/v1';

	/**
	 * Production API base URL
	 */
	const API_BASE_URL_PRODUCTION = 'https://api.wigataintech.com/monolithic/api/v1';

	/**
	 * Access token endpoint
	 */
	const TOKEN_ENDPOINT = '/access-token';

	/**
	 * Payment session endpoint
	 */
	const PAYMENT_ENDPOINT = '/payment';

	/**
	 * Merchant ID
	 *
	 * @var string
	 */
	protected $merchant_id;

	/**
	 * API key
	 *
	 * @var string
	 */
	protected $api_key;

	/**
	 * Environment (staging or production)
	 *
	 * @var string
	 */
	protected $environment;

	/**
	 * Logger instance
	 *
	 * @var JEDPay_Logger
	 */
	protected $logger;

	/**
	 * Constructor
	 *
	 * @param string $merchant_id Merchant ID.
	 * @param string $api_key API key.
	 * @param JEDPay_Logger $logger Logger instance.
	 * @param string $environment Environment (staging or production). Default is staging.
	 */
	public function __construct( $merchant_id, $api_key, $logger = null, $environment = 'staging' ) {
		$this->merchant_id   = $merchant_id;
		$this->api_key       = $api_key;
		$this->logger        = $logger ? $logger : new JEDPay_Logger( false );
		$this->environment   = in_array( $environment, array( 'staging', 'production' ), true ) ? $environment : 'staging';
	}

	/**
	 * Get the API base URL for current environment
	 *
	 * @return string
	 */
	protected function get_api_base_url() {
		return 'production' === $this->environment ? self::API_BASE_URL_PRODUCTION : self::API_BASE_URL_STAGING;
	}

	/**
	 * Get access token
	 *
	 * @return array|WP_Error
	 */
	public function get_access_token() {
		// Check cache first.
		$cached_token = get_transient( 'jedpay_pg_access_token' );
		if ( false !== $cached_token ) {
			return array(
				'success'      => true,
				'access_token' => $cached_token['access_token'],
				'expires_in'   => $cached_token['expires_in'],
			);
		}

		// Request new token.
		$response = wp_remote_post(
			$this->get_api_base_url() . self::TOKEN_ENDPOINT,
			array(
				'timeout' => 10,
				'headers' => array(
					'X-Merchant-ID' => $this->merchant_id,
					'X-API-Key'     => $this->api_key,
					'Content-Type'    => 'application/json',
				),
				'body'    => wp_json_encode(
					array(
						'grant_type' => 'client_credentials',
					)
				),
			)
		);

		// Check for errors.
		if ( is_wp_error( $response ) ) {
			return $response;
		}

		$status_code = wp_remote_retrieve_response_code( $response );
		$body        = wp_remote_retrieve_body( $response );
		$data        = json_decode( $body, true );

		// Check status code.
		if ( 200 !== $status_code ) {
			$error_message = isset( $data['message'] ) ? $data['message'] : 'Unknown error';
			return new WP_Error( 'token_request_failed', $error_message );
		}

		// Check response code.
		if ( ! isset( $data['code'] ) || 'OK' !== $data['code'] ) {
			$error_message = isset( $data['message'] ) ? $data['message'] : 'Invalid response code';
			return new WP_Error( 'token_invalid_code', $error_message );
		}

		// Extract token data.
		if ( ! isset( $data['data']['access_token'] ) ) {
			return new WP_Error( 'token_missing_fields', 'Access token response is invalid.' );
		}

		$access_token = $data['data']['access_token'];

		$expires_at = isset( $data['data']['access_expired_at'] ) ? strtotime( $data['data']['access_expired_at'] ) : 0;
		$expires_in = $expires_at ? max( $expires_at - time(), 60 ) : 900;

		// Cache the token (subtract 60 seconds for safety margin).
		$cache_duration = max( $expires_in - 60, 60 );
		set_transient(
			'jedpay_pg_access_token',
			array(
				'access_token' => $access_token,
				'expires_in'   => $expires_in,
			),
			$cache_duration
		);

		return array(
			'success'      => true,
			'access_token' => $access_token,
			'expires_in'   => $expires_in,
		);
	}

	/**
	 * Check payment status
	 *
	 * @param string $session_id Payment session ID.
	 * @return array|WP_Error
	 */
	public function check_payment_status( $session_id ) {
		// Get access token first.
		$token_result = $this->get_access_token();
		if ( is_wp_error( $token_result ) ) {
			return $token_result;
		}

		$access_token = $token_result['access_token'];

		// Check payment status.
		$response = wp_remote_get(
			$this->get_api_base_url() . self::PAYMENT_ENDPOINT . '/' . $session_id,
			array(
				'timeout' => 10,
				'headers' => array(
					'Authorization' => 'Bearer ' . $access_token,
				),
			)
		);

		// Check for errors.
		if ( is_wp_error( $response ) ) {
			return $response;
		}

		$status_code = wp_remote_retrieve_response_code( $response );
		$body        = wp_remote_retrieve_body( $response );
		$data        = json_decode( $body, true );

		// Check status code.
		if ( 200 !== $status_code ) {
			$error_message = isset( $data['message'] ) ? $data['message'] : 'Unknown error';
			return new WP_Error( 'payment_status_check_failed', $error_message );
		}

		// Check response code.
		if ( ! isset( $data['code'] ) || 'OK' !== $data['code'] ) {
			$error_message = isset( $data['message'] ) ? $data['message'] : 'Invalid response code';
			return new WP_Error( 'payment_status_invalid', $error_message );
		}

		// Validate response data.
		if ( ! isset( $data['data']['id'] ) || ! isset( $data['data']['status'] ) ) {
			return new WP_Error( 'payment_status_missing_fields', 'Payment status response is invalid.' );
		}

		return array(
			'success' => true,
			'data'    => $data['data'],
		);
	}

	/**
	 * Create payment session
	 *
	 * @param array $payment_data Payment data.
	 * @return array|WP_Error
	 */
	public function create_payment_session( $payment_data ) {
		// Get access token first.
		$token_result = $this->get_access_token();
		if ( is_wp_error( $token_result ) ) {
			return $token_result;
		}

		$access_token = $token_result['access_token'];

		// Create payment session.
		$response = wp_remote_post(
			$this->get_api_base_url() . self::PAYMENT_ENDPOINT,
			array(
				'timeout' => 15,
				'headers' => array(
					'Content-Type'  => 'application/json',
					'Authorization' => 'Bearer ' . $access_token,
				),
				'body'    => wp_json_encode( $payment_data ),
			)
		);

		// Check for errors.
		if ( is_wp_error( $response ) ) {
			return $response;
		}

		$status_code = wp_remote_retrieve_response_code( $response );
		$body        = wp_remote_retrieve_body( $response );
		$data        = json_decode( $body, true );

		// Check status code.
		if ( 200 !== $status_code && 201 !== $status_code ) {
			$error_message = isset( $data['message'] ) ? $data['message'] : 'Unknown error';
			return new WP_Error(
				'payment_session_failed',
				$error_message,
				array(
					'status_code' => $status_code,
					'body'        => $body,
					'data'        => $data,
					'request'     => $payment_data,
				)
			);
		}

		// Check response code.
		if ( ! isset( $data['code'] ) || 'OK' !== $data['code'] ) {
			$error_message = isset( $data['message'] ) ? $data['message'] : 'Invalid response code';
			return new WP_Error(
				'payment_invalid_code',
				$error_message,
				array(
					'status_code' => $status_code,
					'body'        => $body,
					'data'        => $data,
					'request'     => $payment_data,
				)
			);
		}

		// Validate response data.
		if ( ! isset( $data['data']['id'] ) || ! isset( $data['data']['status'] ) ) {
			return new WP_Error(
				'payment_missing_fields',
				'Payment session response is invalid.',
				array(
					'status_code' => $status_code,
					'body'        => $body,
					'data'        => $data,
					'request'     => $payment_data,
				)
			);
		}

		return array(
			'success' => true,
			'data'    => $data['data'],
		);
	}
}
