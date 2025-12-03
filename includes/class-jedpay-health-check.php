<?php
/**
 * JEDPay Health Check Class
 *
 * @package JEDPayPaymentGateway
 */

defined( 'ABSPATH' ) || exit;

/**
 * Health check functionality
 */
class JEDPay_Health_Check {

	/**
	 * Staging API endpoint for health check
	 *
	 * @var string
	 */
	const HEALTH_CHECK_URL_STAGING = 'https://api-stg.wigataintech.com/monolithic/api/v1/payment';

	/**
	 * Production API endpoint for health check
	 *
	 * @var string
	 */
	const HEALTH_CHECK_URL_PRODUCTION = 'https://api.wigataintech.com/monolithic/api/v1/payment';

	/**
	 * Request timeout in seconds
	 *
	 * @var int
	 */
	const TIMEOUT = 3;

	/**
	 * Cache duration in seconds
	 *
	 * @var int
	 */
	const CACHE_DURATION = 60;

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
	 * Constructor
	 *
	 * @param string $merchant_id Merchant ID.
	 * @param string $api_key API key.
	 * @param string $environment Environment (staging or production). Default is staging.
	 */
	public function __construct( $merchant_id = '', $api_key = '', $environment = 'staging' ) {
		$this->merchant_id = $merchant_id;
		$this->api_key     = $api_key;
		$this->environment = in_array( $environment, array( 'staging', 'production' ), true ) ? $environment : 'staging';
	}

	/**
	 * Get health check URL for current environment
	 *
	 * @return string
	 */
	protected function get_health_check_url() {
		return 'production' === $this->environment ? self::HEALTH_CHECK_URL_PRODUCTION : self::HEALTH_CHECK_URL_STAGING;
	}

	/**
	 * Perform health check
	 *
	 * @param bool $force_refresh Force refresh, bypass cache.
	 * @return array
	 */
	public function check( $force_refresh = false ) {
		// Check cache first unless force refresh.
		if ( ! $force_refresh ) {
			$cached = get_transient( 'jedpay_pg_health_check' );
			if ( false !== $cached ) {
				return $cached;
			}
		}

		// Perform the actual health check.
		$result = $this->perform_check();

		// Cache the result.
		set_transient( 'jedpay_pg_health_check', $result, self::CACHE_DURATION );

		// Log only on state change.
		$this->log_state_change( $result );

		return $result;
	}

	/**
	 * Perform the actual health check API call
	 *
	 * @return array
	 */
	protected function perform_check() {
		$services = array(
			'tokenEndpoint'   => false,
			'paymentEndpoint' => false,
		);

		if ( empty( $this->merchant_id ) || empty( $this->api_key ) ) {
			return $this->build_down_result( __( 'Missing Wigata credentials.', 'jedpay-pg' ), $services );
		}

		// Attempt to retrieve an access token.
		$api_client   = new JEDPay_API_Client( $this->merchant_id, $this->api_key, null, $this->environment );
		$token_result = $api_client->get_access_token();

		if ( is_wp_error( $token_result ) ) {
			return $this->build_down_result( sprintf( 'Token error: %s', $token_result->get_error_message() ), $services );
		}

		$services['tokenEndpoint'] = true;

		// Ping the payment endpoint with the freshly fetched token.
		$response = wp_remote_request(
			$this->get_health_check_url(),
			array(
				'method'      => 'GET',
				'timeout'     => self::TIMEOUT,
				'headers'     => array(
					'Authorization' => 'Bearer ' . $token_result['access_token'],
				),
				'data_format' => 'body',
			)
		);

		$reason = '';
		if ( is_wp_error( $response ) ) {
			$reason = $response->get_error_message();
		} else {
			$status_code = wp_remote_retrieve_response_code( $response );

			if ( $status_code >= 200 && $status_code < 500 ) {
				$services['paymentEndpoint'] = true;
			} else {
				$reason = sprintf( 'Payments API returned HTTP %d', $status_code );
			}
		}

		if ( $services['tokenEndpoint'] && $services['paymentEndpoint'] ) {
			return $this->build_healthy_result( $services );
		}

		if ( $services['tokenEndpoint'] || $services['paymentEndpoint'] ) {
			if ( empty( $reason ) ) {
				$reason = $services['tokenEndpoint']
					? __( 'Payments endpoint response could not be verified.', 'jedpay-pg' )
					: __( 'Token endpoint response could not be verified.', 'jedpay-pg' );
			}
			return $this->build_degraded_result( $services, $reason );
		}

		return $this->build_down_result( __( 'Wigata API is unreachable.', 'jedpay-pg' ), $services );
	}

	/**
	 * Build healthy result
	 *
	 * @param array $services Service availability data.
	 * @return array
	 */
	protected function build_healthy_result( $services ) {
		return array(
			'status'      => 'healthy',
			'status_text' => __( 'Healthy', 'jedpay-pg' ),
			'services'    => $this->normalize_services( $services ),
			'timestamp'   => current_time( 'timestamp' ),
		);
	}

	/**
	 * Build degraded result
	 *
	 * @param array  $services Service availability data.
	 * @param string $reason Optional reason text.
	 * @return array
	 */
	protected function build_degraded_result( $services, $reason = '' ) {
		return array(
			'status'      => 'degraded',
			'status_text' => __( 'Degraded', 'jedpay-pg' ),
			'services'    => $this->normalize_services( $services ),
			'reason'      => $reason,
			'timestamp'   => current_time( 'timestamp' ),
		);
	}

	/**
	 * Build down result
	 *
	 * @param string $reason Reason for down status.
	 * @param array  $services Service availability data.
	 * @return array
	 */
	protected function build_down_result( $reason, $services = array() ) {
		return array(
			'status'      => 'down',
			'status_text' => __( 'Down', 'jedpay-pg' ),
			'services'    => $this->normalize_services( $services ),
			'reason'      => $reason,
			'timestamp'   => current_time( 'timestamp' ),
		);
	}

	/**
	 * Normalize service list for admin UI
	 *
	 * @param array $services Service statuses.
	 * @return array
	 */
	protected function normalize_services( $services ) {
		$defaults = array(
			'tokenEndpoint'   => false,
			'paymentEndpoint' => false,
		);

		foreach ( $services as $key => $value ) {
			if ( array_key_exists( $key, $defaults ) ) {
				$defaults[ $key ] = (bool) $value;
			}
		}

		return $defaults;
	}

	/**
	 * Log state change
	 *
	 * @param array $current_result Current health check result.
	 */
	protected function log_state_change( $current_result ) {
		// Get previous state.
		$previous_state = get_option( 'jedpay_pg_last_health_state', '' );
		$current_state  = $current_result['status'];

		// Only log if state changed.
		if ( $previous_state !== $current_state ) {
			$logger = new JEDPay_Logger( true ); // Always log state changes.

			$message = sprintf(
				'Health status changed: %s → %s',
				$previous_state ? strtoupper( $previous_state ) : 'UNKNOWN',
				strtoupper( $current_state )
			);

			if ( isset( $current_result['reason'] ) ) {
				$message .= sprintf( ' (Reason: %s)', $current_result['reason'] );
			}

			$logger->info( $message );

		// Update stored state.
			update_option( 'jedpay_pg_last_health_state', $current_state, false );
		}
	}

	/**
	 * Get cached health status
	 *
	 * @return array|false
	 */
	public static function get_cached_status() {
		return get_transient( 'jedpay_pg_health_check' );
	}

	/**
	 * Clear health check cache
	 */
	public static function clear_cache() {
		delete_transient( 'jedpay_pg_health_check' );
	}
}
