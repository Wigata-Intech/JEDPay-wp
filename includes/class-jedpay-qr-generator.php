<?php
/**
 * JEDPay QR Code Generator - Server-Side
 *
 * Generates QR codes server-side as a bulletproof alternative to
 * JavaScript-based generation. Avoids all JavaScript library issues.
 *
 * @package JEDPayPaymentGateway
 */

defined( 'ABSPATH' ) || exit;

/**
 * Server-side QR code generator using external API with caching
 */
class JEDPay_QR_Generator {

	/**
	 * QR Code API endpoint
	 */
	const QR_API_URL = 'https://api.qrserver.com/v1/create-qr-code/';

	/**
	 * Cache duration (24 hours)
	 */
	const CACHE_DURATION = 86400;

	/**
	 * Logger instance
	 *
	 * @var JEDPay_Logger
	 */
	protected $logger;

	/**
	 * Constructor
	 *
	 * @param JEDPay_Logger $logger Logger instance.
	 */
	public function __construct( $logger = null ) {
		$this->logger = $logger ? $logger : new JEDPay_Logger( false );
	}

	/**
	 * Generate QR code image from content
	 *
	 * Returns either:
	 * 1. Cached data URL (fast)
	 * 2. Generated data URL from API (medium)
	 * 3. Fallback to external URL (slow but always works)
	 *
	 * @param string $qr_content QR code content (QRIS data).
	 * @param int    $size Size of QR code (default 280).
	 * @return array {
	 *     @type bool   'success' Whether generation was successful.
	 *     @type string 'data_url' Data URL for the QR code image (for <img> tag).
	 *     @type string 'external_url' External URL for the QR code.
	 *     @type string 'method' Which method was used ('cache', 'api', or 'external').
	 *     @type string 'error' Error message if failed.
	 * }
	 */
	public function generate_qr_code( $qr_content, $size = 280 ) {
		if ( empty( $qr_content ) ) {
			return array(
				'success'      => false,
				'error'        => 'QR content is empty',
				'data_url'     => '',
				'external_url' => '',
				'method'       => '',
			);
		}

		// Step 1: Try to get from cache
		$cache_key = 'jedpay_qr_' . md5( $qr_content . $size );
		$cached_qr = get_transient( $cache_key );

		if ( $cached_qr ) {
			return array(
				'success'      => true,
				'data_url'     => $cached_qr['data_url'],
				'external_url' => $cached_qr['external_url'],
				'method'       => 'cache',
				'error'        => '',
			);
		}

		// Step 2: Try to generate from API and convert to data URL
		$data_url = $this->generate_qr_data_url( $qr_content, $size );

		if ( $data_url ) {
			// Store in cache for 24 hours
			set_transient( $cache_key, array(
				'data_url'     => $data_url,
				'external_url' => $this->get_qr_external_url( $qr_content, $size ),
			), self::CACHE_DURATION );

			return array(
				'success'      => true,
				'data_url'     => $data_url,
				'external_url' => $this->get_qr_external_url( $qr_content, $size ),
				'method'       => 'api',
				'error'        => '',
			);
		}

		// Step 3: Fallback to external URL (always works if internet available)
		$external_url = $this->get_qr_external_url( $qr_content, $size );

		return array(
			'success'      => true,
			'data_url'     => '',
			'external_url' => $external_url,
			'method'       => 'external',
			'error'        => 'Cached as external URL',
		);
	}

	/**
	 * Generate QR code as data URL
	 *
	 * Fetches QR image from API and converts to data URL
	 * for embedding directly in HTML without image requests.
	 *
	 * @param string $qr_content QR code content.
	 * @param int    $size QR code size.
	 * @return string|bool Data URL or false if failed.
	 */
	protected function generate_qr_data_url( $qr_content, $size = 280 ) {
		$url = $this->get_qr_external_url( $qr_content, $size );

		// Fetch the image
		$response = wp_remote_get(
			$url,
			array(
				'timeout'   => 5,
				'sslverify' => false, // Allow self-signed certs in Docker
			)
		);

		if ( is_wp_error( $response ) ) {
			$this->logger->log(
				'QR code generation failed: ' . $response->get_error_message(),
				array( 'url' => $url ),
				'error'
			);
			error_log( 'JEDPay QR: wp_remote_get failed - ' . $response->get_error_message() );
			return false;
		}

		$body = wp_remote_retrieve_body( $response );
		$code = wp_remote_retrieve_response_code( $response );

		if ( 200 !== $code || empty( $body ) ) {
			$this->logger->log(
				'QR code API returned status ' . $code,
				array( 'url' => $url ),
				'error'
			);
			error_log( 'JEDPay QR: API returned status ' . $code . ', body length: ' . strlen( (string) $body ) );
			return false;
		}

		// Encode as data URL
		$data_url = 'data:image/png;base64,' . base64_encode( $body );

		return $data_url;
	}

	/**
	 * Get external QR code URL
	 *
	 * @param string $qr_content QR code content.
	 * @param int    $size QR code size.
	 * @return string External URL to QR code image.
	 */
	protected function get_qr_external_url( $qr_content, $size = 280 ) {
		return add_query_arg(
			array(
				'size' => $size . 'x' . $size,
				'data' => $qr_content,
			),
			self::QR_API_URL
		);
	}

	/**
	 * Clear QR code cache for an order
	 *
	 * @param string $qr_content QR code content.
	 * @param int    $size QR code size.
	 * @return bool True if cache was cleared.
	 */
	public function clear_cache( $qr_content, $size = 280 ) {
		$cache_key = 'jedpay_qr_' . md5( $qr_content . $size );
		return delete_transient( $cache_key );
	}

	/**
	 * Clear all QR code caches
	 *
	 * @return int Number of caches cleared.
	 */
	public function clear_all_caches() {
		global $wpdb;
		$count = $wpdb->query(
			$wpdb->prepare(
				"DELETE FROM {$wpdb->options}
				WHERE option_name LIKE %s",
				'_transient_jedpay_qr_%'
			)
		);
		return $count;
	}

	/**
	 * Test QR generation
	 *
	 * @param string $qr_content QR code content to test.
	 * @return array Test result with success status and details.
	 */
	public function test_qr_generation( $qr_content = null ) {
		// Use example QRIS content if not provided
		if ( empty( $qr_content ) ) {
			$qr_content = '00020101021226740025ID.CO.BANKNEOCOMMERCE.WWW011893600490591008051102120005500010210303UMI51550025ID.CO.BANKNEOCOMMERCE.WWW0215BNC2409104413870303UMI5204076353033605405100005802ID5902BG6012TOBA SAMOSIR6105651466233012230019849921050336092170703A0163048F67';
		}

		$result = $this->generate_qr_code( $qr_content, 280 );

		return array(
			'success'       => $result['success'],
			'method'        => $result['method'],
			'has_data_url'  => ! empty( $result['data_url'] ),
			'has_ext_url'   => ! empty( $result['external_url'] ),
			'data_url_len'  => strlen( $result['data_url'] ?? '' ),
			'external_url'  => $result['external_url'],
			'error'         => $result['error'],
			'qr_content'    => $qr_content,
		);
	}
}
