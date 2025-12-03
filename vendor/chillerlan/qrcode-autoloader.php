<?php
/**
 * Simple PSR-4 autoloader for chillerlan/php-qrcode and dependencies
 * This allows using the QR code library without Composer
 *
 * @package JEDPayPaymentGateway
 */

spl_autoload_register( function ( $class ) {
	// Map of namespaces to their paths
	$namespaces = array(
		'chillerlan\\QRCode'   => __DIR__ . '/qrcode',
		'chillerlan\\Settings' => __DIR__ . '/settings',
	);

	// Check if this is a chillerlan namespace class
	foreach ( $namespaces as $namespace => $base_path ) {
		if ( 0 !== strpos( $class, $namespace ) ) {
			continue;
		}

		// Remove namespace prefix to get relative class path
		$relative_class = substr( $class, strlen( $namespace ) + 1 );

		// Convert namespace to file path (e.g., "Output\QRGdImagePNG" => "Output/QRGdImagePNG.php")
		$file = $base_path . '/' . str_replace( '\\', '/', $relative_class ) . '.php';

		// Check if file exists and include it
		if ( file_exists( $file ) ) {
			require_once $file;
		}
		break;
	}
} );
