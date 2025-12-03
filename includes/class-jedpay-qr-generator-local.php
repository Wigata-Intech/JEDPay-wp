<?php
/**
 * JEDPay QR Code Generator - Local/Bundled PHP Library
 *
 * Generates QR codes using the bundled chillerlan/php-qrcode library.
 * No external API calls, no Composer dependency, works on shared hosting.
 *
 * @package JEDPayPaymentGateway
 */

defined( 'ABSPATH' ) || exit;

// Load the bundled QRCode library autoloader
require_once JEDPAY_PG_PLUGIN_DIR . 'vendor/chillerlan/qrcode-autoloader.php';

use chillerlan\QRCode\QRCode;
use chillerlan\QRCode\QROptions;
use chillerlan\QRCode\Output\QRGdImagePNG;

/**
 * Local QR code generator using bundled php-qrcode library
 */
class JEDPay_QR_Generator_Local {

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
	 * Uses the bundled chillerlan/php-qrcode library to generate QR codes.
	 * First tries PNG output, falls back to SVG. Saves SVG as file URL instead
	 * of data URL for browser compatibility.
	 *
	 * @param string $qr_content QR code content (QRIS data).
	 * @param int    $size Size of QR code in pixels (default 280).
	 * @return array {
	 *     @type bool   'success' Whether generation was successful.
	 *     @type string 'data_url' URL for the QR code image (data URL or file URL).
	 *     @type string 'method' Always 'local' for this implementation.
	 *     @type string 'error' Error message if failed.
	 * }
	 */
	public function generate_qr_code( $qr_content, $size = 280 ) {
		if ( empty( $qr_content ) ) {
			return array(
				'success'  => false,
				'error'    => 'QR content is empty',
				'data_url' => '',
				'method'   => 'local',
			);
		}

		// Check if GD extension is available (required for PNG generation)
		if ( ! extension_loaded( 'gd' ) ) {
			$error_msg = 'GD extension is not available. PNG QR code generation requires GD extension.';
			error_log( 'JEDPay QR (Local): ' . $error_msg );
			return array(
				'success'  => false,
				'error'    => $error_msg,
				'data_url' => '',
				'method'   => 'local',
			);
		}

		try {
			// Configure QR code options with PNG output
			$options = new QROptions( array(
				'outputType'       => QRGdImagePNG::class,  // Use PNG output module
				'imageBase64'      => true,                 // Base64 encode
				'scale'            => 4,                    // Scale factor (higher = better quality)
				'margin'           => 2,                    // Quiet zone margin
				'imageTransparent' => false,                 // No transparency
			) );

			// Generate QR code
			$qr = new QRCode( $options );
			$data_url = $qr->render( $qr_content );


			// Verify we got a valid data URL
			if ( empty( $data_url ) || ( false === strpos( $data_url, 'data:image' ) && false === strpos( $data_url, 'data:text/html' ) ) ) {
				throw new Exception( 'Failed to render QR code data' );
			}

			// Check if SVG was generated instead of PNG (library fallback)
			// SVG data URLs are too large and unreliable in img tags
			// Save SVG as a file instead and return file URL
			if ( false !== strpos( $data_url, 'data:image/svg+xml' ) ) {
				$data_url_size = strlen( $data_url );

				// Extract base64 data
				if ( preg_match( '/data:image\/svg\+xml;base64,(.+)/', $data_url, $matches ) ) {
					$svg_data = base64_decode( $matches[1] );
				} else {
					// Try direct SVG (non-base64)
					$svg_data = $data_url;
				}

				// Ensure SVG has proper dimensions for img tag display
				// If SVG doesn't have width/height, add them based on size parameter
				if ( ! preg_match( '/width\s*=|height\s*=/', $svg_data ) ) {
					// SVG has no dimensions, add them
					$size_for_svg = intval( $size );
					if ( $size_for_svg <= 0 ) {
						$size_for_svg = 280; // Default size
					}

					// Add width and height attributes to the SVG tag
					$svg_data = preg_replace(
						'/<svg\s+/',
						'<svg width="' . $size_for_svg . '" height="' . $size_for_svg . '" ',
						$svg_data,
						1
					);
				}

				// Save SVG to file in uploads directory
				$upload_dir = wp_upload_dir();
				$qr_dir = $upload_dir['basedir'] . '/jedpay-qr/';

				// Create directory if it doesn't exist
				if ( ! is_dir( $qr_dir ) ) {
					wp_mkdir_p( $qr_dir );
				}

				// Generate unique filename based on content hash
				$filename = 'qr-' . md5( $qr_content ) . '.svg';
				$filepath = $qr_dir . $filename;

				// Write SVG to file
				if ( file_put_contents( $filepath, $svg_data ) ) {
					// Return file URL instead of data URL
					$file_url = $upload_dir['baseurl'] . '/jedpay-qr/' . $filename;

					return array(
						'success'  => true,
						'error'    => '',
						'data_url' => $file_url,
						'method'   => 'local',
					);
				} else {
					throw new Exception( 'Failed to save QR code file to uploads directory' );
				}
			}

			$this->logger->log(
				'QR code generated successfully using local library',
				array( 'size' => $size, 'content_length' => strlen( $qr_content ), 'data_url_length' => strlen( $data_url ) ),
				'info'
			);


			return array(
				'success'  => true,
				'error'    => '',
				'data_url' => $data_url,
				'method'   => 'local',
			);

		} catch ( Exception $e ) {
			$error_msg = 'QR code generation failed: ' . $e->getMessage();

			$this->logger->log(
				$error_msg,
				array( 'exception' => get_class( $e ), 'trace' => $e->getTraceAsString() ),
				'error'
			);

			error_log( 'JEDPay QR (Local): ' . $error_msg );

			return array(
				'success'  => false,
				'error'    => $error_msg,
				'data_url' => '',
				'method'   => 'local',
			);
		}
	}

	/**
	 * Test QR generation with example content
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
			'data_url_len'  => strlen( $result['data_url'] ?? '' ),
			'error'         => $result['error'],
			'qr_content'    => $qr_content,
		);
	}
}
