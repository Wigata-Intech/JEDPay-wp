<?php
/**
 * JEDPay Logger Class
 *
 * @package JEDPayPaymentGateway
 */

defined( 'ABSPATH' ) || exit;

/**
 * Logger with automatic sensitive data redaction
 */
class JEDPay_Logger {

	/**
	 * Debug mode enabled
	 *
	 * @var bool
	 */
	protected $debug_mode;

	/**
	 * WooCommerce logger instance
	 *
	 * @var WC_Logger
	 */
	protected $logger;

	/**
	 * Log source identifier
	 *
	 * @var string
	 */
	protected $source = 'jedpay-payment-gateway';

	/**
	 * Sensitive keys to redact
	 *
	 * @var array
	 */
	protected $sensitive_keys = array(
		'client_secret',
		'secret',
		'password',
		'token',
		'access_token',
		'refresh_token',
		'authorization',
		'api_key',
		'apikey',
		'private_key',
		'privatekey',
	);

	/**
	 * Constructor
	 *
	 * @param bool $debug_mode Whether debug mode is enabled.
	 */
	public function __construct( $debug_mode = false ) {
		$this->debug_mode = $debug_mode;

		if ( $this->debug_mode && function_exists( 'wc_get_logger' ) ) {
			$this->logger = wc_get_logger();
		}
	}

	/**
	 * Log a message
	 *
	 * @param string $message Log message.
	 * @param mixed  $context Additional context (will be redacted).
	 * @param string $level Log level (debug, info, notice, warning, error, critical, alert, emergency).
	 */
	public function log( $message, $context = array(), $level = 'info' ) {
		if ( ! $this->debug_mode || ! $this->logger ) {
			return;
		}

		// Redact sensitive data from context.
		if ( ! empty( $context ) ) {
			$context = $this->redact_sensitive_data( $context );
		}

		// Format the log entry.
		$log_entry = $message;
		if ( ! empty( $context ) ) {
			$log_entry .= ' | Context: ' . wp_json_encode( $context, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES );
		}

		// Log based on level.
		switch ( $level ) {
			case 'emergency':
			case 'alert':
			case 'critical':
			case 'error':
				$this->logger->error( $log_entry, array( 'source' => $this->source ) );
				break;
			case 'warning':
				$this->logger->warning( $log_entry, array( 'source' => $this->source ) );
				break;
			case 'notice':
				$this->logger->notice( $log_entry, array( 'source' => $this->source ) );
				break;
			case 'debug':
				$this->logger->debug( $log_entry, array( 'source' => $this->source ) );
				break;
			case 'info':
			default:
				$this->logger->info( $log_entry, array( 'source' => $this->source ) );
				break;
		}
	}

	/**
	 * Log debug message
	 *
	 * @param string $message Log message.
	 * @param mixed  $context Additional context.
	 */
	public function debug( $message, $context = array() ) {
		$this->log( $message, $context, 'debug' );
	}

	/**
	 * Log info message
	 *
	 * @param string $message Log message.
	 * @param mixed  $context Additional context.
	 */
	public function info( $message, $context = array() ) {
		$this->log( $message, $context, 'info' );
	}

	/**
	 * Log warning message
	 *
	 * @param string $message Log message.
	 * @param mixed  $context Additional context.
	 */
	public function warning( $message, $context = array() ) {
		$this->log( $message, $context, 'warning' );
	}

	/**
	 * Log error message
	 *
	 * @param string $message Log message.
	 * @param mixed  $context Additional context.
	 */
	public function error( $message, $context = array() ) {
		$this->log( $message, $context, 'error' );
	}

	/**
	 * Redact sensitive data from arrays and objects
	 *
	 * @param mixed $data Data to redact.
	 * @return mixed
	 */
	protected function redact_sensitive_data( $data ) {
		if ( is_array( $data ) ) {
			return $this->redact_array( $data );
		} elseif ( is_object( $data ) ) {
			return $this->redact_array( (array) $data );
		} elseif ( is_string( $data ) ) {
			return $this->redact_string( $data );
		}

		return $data;
	}

	/**
	 * Redact sensitive data from array
	 *
	 * @param array $array Array to redact.
	 * @return array
	 */
	protected function redact_array( $array ) {
		$redacted = array();

		foreach ( $array as $key => $value ) {
			// Check if key is sensitive.
			if ( $this->is_sensitive_key( $key ) ) {
				$redacted[ $key ] = $this->mask_value( $value );
			} elseif ( is_array( $value ) ) {
				// Recursively redact nested arrays.
				$redacted[ $key ] = $this->redact_array( $value );
			} elseif ( is_object( $value ) ) {
				// Recursively redact nested objects.
				$redacted[ $key ] = $this->redact_array( (array) $value );
			} else {
				$redacted[ $key ] = $value;
			}
		}

		return $redacted;
	}

	/**
	 * Redact sensitive patterns from string
	 *
	 * @param string $string String to redact.
	 * @return string
	 */
	protected function redact_string( $string ) {
		// Redact common patterns like Authorization headers.
		$string = preg_replace( '/("?(?:authorization|token|api[-_]?key)"?\s*:\s*)"[^"]*"/i', '$1"[REDACTED]"', $string );
		$string = preg_replace( '/("?(?:authorization|token|api[-_]?key)"?\s*:\s*)[^\s,}]+/i', '$1[REDACTED]', $string );

		// Redact Bearer tokens.
		$string = preg_replace( '/Bearer\s+[A-Za-z0-9\-._~+\/]+=*/i', 'Bearer [REDACTED]', $string );

		return $string;
	}

	/**
	 * Check if a key is sensitive
	 *
	 * @param string $key Key to check.
	 * @return bool
	 */
	protected function is_sensitive_key( $key ) {
		$key_lower = strtolower( (string) $key );

		foreach ( $this->sensitive_keys as $sensitive ) {
			if ( false !== strpos( $key_lower, $sensitive ) ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * Mask a value for logging
	 *
	 * @param mixed $value Value to mask.
	 * @return string
	 */
	protected function mask_value( $value ) {
		if ( empty( $value ) ) {
			return '[EMPTY]';
		}

		if ( is_string( $value ) ) {
			$length = strlen( $value );
			if ( $length <= 4 ) {
				return '[REDACTED]';
			}

			// Show first 2 and last 2 characters.
			return substr( $value, 0, 2 ) . str_repeat( '*', min( 8, $length - 4 ) ) . substr( $value, -2 );
		}

		return '[REDACTED]';
	}

	/**
	 * Check if debug mode is enabled
	 *
	 * @return bool
	 */
	public function is_debug_mode() {
		return $this->debug_mode;
	}
}

