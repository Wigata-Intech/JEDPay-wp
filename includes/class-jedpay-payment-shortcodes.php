<?php
/**
 * JEDPay Payment Shortcodes
 *
 * @package JEDPayPaymentGateway
 */

defined( 'ABSPATH' ) || exit;

/**
 * JEDPay Payment Shortcodes Class
 */
class JEDPay_Payment_Shortcodes {

	/**
	 * Get order from URL parameters
	 *
	 * @return WC_Order|false
	 */
	public static function get_order_from_url() {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$order_id = isset( $_GET['order_id'] ) ? absint( $_GET['order_id'] ) : 0;
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$order_key = isset( $_GET['key'] ) ? sanitize_text_field( wp_unslash( $_GET['key'] ) ) : '';

		if ( ! $order_id || ! $order_key ) {
			return false;
		}

		$order = wc_get_order( $order_id );

		if ( ! $order || $order->get_order_key() !== $order_key ) {
			return false;
		}

		// Check if order uses JEDPay payment.
		if ( 'jedpay_qris' !== $order->get_payment_method() ) {
			return false;
		}

		return $order;
	}

	/**
	 * Full payment page shortcode
	 *
	 * @param array $atts Shortcode attributes.
	 * @return string
	 */
	public static function payment_page( $atts ) {
		$order = self::get_order_from_url();

		if ( ! $order ) {
			return '<div class="woocommerce-error">' . esc_html__( 'Invalid payment link.', 'jedpay-pg' ) . '</div>';
		}

		// Check if order is already paid.
		if ( in_array( $order->get_status(), array( 'processing', 'completed' ), true ) ) {
			wp_safe_redirect( $order->get_checkout_order_received_url() );
			exit;
		}

		// Enqueue payment page assets.
		wp_enqueue_style(
			'jedpay-pg-payment',
			JEDPAY_PG_PLUGIN_URL . 'assets/css/payment-page.css',
			array(),
			JEDPAY_PG_VERSION
		);

		wp_enqueue_script(
			'jedpay-pg-payment',
			JEDPAY_PG_PLUGIN_URL . 'assets/js/payment-page.js',
			array( 'jquery' ),
			JEDPAY_PG_VERSION,
			true
		);

		wp_localize_script(
			'jedpay-pg-payment',
			'jedpayPaymentData',
			array(
				'ajaxUrl'     => admin_url( 'admin-ajax.php' ),
				'orderId'     => $order->get_id(),
				'orderKey'    => $order->get_order_key(),
				'qrExpiry'    => $order->get_meta( '_jedpay_qr_expiry' ),
				'sessionId'   => $order->get_meta( '_jedpay_payment_session_id' ),
				'checkUrl'    => $order->get_checkout_order_received_url(),
				'failedUrl'   => wc_get_checkout_url(),
			)
		);

		ob_start();
		?>
		<div class="jedpay-payment-wrapper">
			<?php echo do_shortcode( '[jedpay_payment_info]' ); ?>
			<?php echo do_shortcode( '[jedpay_payment_timer]' ); ?>
			<?php echo do_shortcode( '[jedpay_payment_status]' ); ?>
			<?php echo do_shortcode( '[jedpay_payment_qr]' ); ?>
			<?php echo do_shortcode( '[jedpay_payment_instructions]' ); ?>
			
			<div class="jedpay-payment-actions">
				<button type="button" class="button jedpay-cancel-btn" id="jedpay-cancel-order">
					<?php esc_html_e( 'Cancel Payment', 'jedpay-pg' ); ?>
				</button>
				<button type="button" class="button button-primary jedpay-refresh-btn" id="jedpay-refresh-status">
					<?php esc_html_e( 'Check Payment Status', 'jedpay-pg' ); ?>
				</button>
			</div>
		</div>
		<?php
		return ob_get_clean();
	}

	/**
	 * Payment info shortcode
	 *
	 * @param array $atts Shortcode attributes.
	 * @return string
	 */
	public static function payment_info( $atts ) {
		$order = self::get_order_from_url();

		if ( ! $order ) {
			return '';
		}

		ob_start();
		?>
		<div class="jedpay-payment-info">
			<h3><?php esc_html_e( 'Order Information', 'jedpay-pg' ); ?></h3>
			<p>
				<strong><?php esc_html_e( 'Order Number:', 'jedpay-pg' ); ?></strong>
				#<?php echo esc_html( $order->get_order_number() ); ?>
			</p>
			<p>
				<strong><?php esc_html_e( 'Total Amount:', 'jedpay-pg' ); ?></strong>
				<?php echo wp_kses_post( $order->get_formatted_order_total() ); ?>
			</p>
		</div>
		<style>
			.jedpay-payment-info {
				background: #fff;
				border: 1px solid #e0e0e0;
				border-radius: 8px;
				padding: 24px;
				margin: 24px 0;
				box-shadow: 0 2px 8px rgba(0, 0, 0, 0.1);
			}
			.jedpay-payment-info h3 {
				margin: 0 0 16px 0;
				font-size: 20px;
				font-weight: 600;
				color: #333;
			}
			.jedpay-payment-info p {
				margin: 8px 0;
				font-size: 14px;
				color: #666;
				line-height: 1.6;
			}
			.jedpay-payment-info p strong {
				color: #333;
				font-weight: 600;
			}
		</style>
		<?php
		return ob_get_clean();
	}

	/**
	 * Payment method display shortcode (QR, VA, etc)
	 *
	 * @param array $atts Shortcode attributes.
	 * @return string
	 */
	public static function payment_qr( $atts ) {
		$order = self::get_order_from_url();

		if ( ! $order ) {
			return '';
		}

		// Determine payment method type.
		$payment_method = $order->get_meta( '_jedpay_payment_method' );
		if ( empty( $payment_method ) ) {
			$payment_method = 'QRIS';
		}
		$card_acs_url = $order->get_meta( '_jedpay_card_acs_url' );

		ob_start();

		if ( 'QRIS' === $payment_method || 'QR' === $payment_method ) {
			// Display QR Code based on settings.
			$settings   = get_option( 'woocommerce_jedpay_qris_settings', array() );
			$qr_source  = isset( $settings['qris_qr_source'] ) ? $settings['qris_qr_source'] : 'provider_url';
			$qr_url     = $order->get_meta( '_jedpay_qr_url' );
			$qr_content = $order->get_meta( '_jedpay_qr_content' );
			$qr_data_uri = $order->get_meta( '_jedpay_qr_data_uri' );
			$img_src    = '';
			$generation_error = '';

			// Decide QR image source with fallback logic.
			if ( 'content_local' === $qr_source && ! empty( $qr_content ) ) {
				// Try to generate QR code from content.
				require_once JEDPAY_PG_PLUGIN_DIR . 'includes/class-jedpay-qr-generator-local.php';

				try {
					$gen = new JEDPay_QR_Generator_Local();
					$res = $gen->generate_qr_code( $qr_content, 280 );

					// Check if generation was successful and data_url is not empty
					if ( isset( $res['success'] ) && true === $res['success'] && ! empty( $res['data_url'] ) ) {
						$img_src = $res['data_url'];
					} else {
						$generation_error = isset( $res['error'] ) ? $res['error'] : 'QR generation failed';
						// Fallback to provider URL if generation fails.
						if ( ! empty( $qr_url ) ) {
							$img_src = $qr_url;
						}
					}
				} catch ( Exception $e ) {
					$generation_error = 'Exception: ' . $e->getMessage();
					// If generation fails, fallback to provider URL.
					if ( ! empty( $qr_url ) ) {
						$img_src = $qr_url;
					}
				}
			} else {
				// Use provider URL directly or qrContent is empty.
				if ( ! empty( $qr_url ) ) {
					$img_src = $qr_url;
				} elseif ( ! empty( $qr_data_uri ) ) {
					$img_src = $qr_data_uri;
				}
			}

			// Final fallback: if still empty, try to use qrContent or data URI.
			if ( empty( $img_src ) && ! empty( $qr_data_uri ) ) {
				$img_src = $qr_data_uri;
			}

			if ( 'content_local' === $qr_source && empty( $img_src ) && ! empty( $qr_content ) ) {
				require_once JEDPAY_PG_PLUGIN_DIR . 'includes/class-jedpay-qr-generator-local.php';
				try {
					$gen = new JEDPay_QR_Generator_Local();
					$res = $gen->generate_qr_code( $qr_content, 280 );
					if ( isset( $res['success'] ) && true === $res['success'] && ! empty( $res['data_url'] ) ) {
						$img_src = $res['data_url'];
					} else {
						$generation_error = isset( $res['error'] ) ? $res['error'] : 'QR generation failed';
					}
				} catch ( Exception $e ) {
					$generation_error = 'Exception: ' . $e->getMessage();
				}
			}
			?>
			<div class="jedpay-payment-qr">
				<?php if ( $img_src ) : ?>
					<div class="jedpay-qr-wrapper">
						<img src="<?php echo esc_attr( $img_src ); ?>" alt="<?php esc_attr_e( 'QRIS Payment Code', 'jedpay-pg' ); ?>" id="jedpay-qr-image" onerror="this.style.display='none'; this.nextElementSibling.style.display='block';" />
						<p style="display:none;"><?php esc_html_e( 'QR code not available', 'jedpay-pg' ); ?></p>
					</div>
				<?php else : ?>
					<p><?php esc_html_e( 'QR code not available', 'jedpay-pg' ); ?></p>
				<?php endif; ?>
			</div>
			<?php
		} elseif ( 'CARD' === $payment_method ) {
			?>
			<div class="jedpay-payment-card">
				<h3><?php esc_html_e( 'Credit Card', 'jedpay-pg' ); ?></h3>
				<p><?php esc_html_e( 'You will be redirected to a secure 3DS page to finish payment.', 'jedpay-pg' ); ?></p>
				<?php if ( $card_acs_url ) : ?>
					<a class="button" href="<?php echo esc_url( $card_acs_url ); ?>"><?php esc_html_e( 'Continue to Card Payment', 'jedpay-pg' ); ?></a>
				<?php else : ?>
					<p><?php esc_html_e( 'Payment link is not available. Please refresh or contact support.', 'jedpay-pg' ); ?></p>
				<?php endif; ?>
			</div>
				<style>
					.jedpay-payment-card { margin: 24px 0; padding: 24px; background: #fff; border-radius: 8px; box-shadow: 0 2px 8px rgba(0,0,0,0.1); }
					.jedpay-payment-card h3 { margin: 0 0 12px 0; font-size: 20px; }
					.jedpay-payment-card .button { margin-top: 8px; }
				</style>
			<?php
		} elseif ( 'VA' === $payment_method || 'VIRTUAL_ACCOUNT' === $payment_method ) {
			// Display VA Number.
			$va_number = $order->get_meta( '_jedpay_va_number' );
			$bank      = $order->get_meta( '_jedpay_va_bank' );

			// Bank logo mapping.
			$bank_logos = array(
				'BCA'     => 'bca.svg',
				'BRI'     => 'briva.svg',
				'MANDIRI' => 'mandiri.svg',
				'PERMATA' => 'permata.svg',
			);

			$bank_logo_url = isset( $bank_logos[ $bank ] ) ? JEDPAY_PG_PLUGIN_URL . 'assets/img/' . $bank_logos[ $bank ] : '';

			if ( $va_number ) :
				?>
				<div class="jedpay-payment-va">
					<h3><?php esc_html_e( 'Virtual Account Number', 'jedpay-pg' ); ?></h3>
					<?php if ( $bank ) : ?>
						<div class="jedpay-va-bank">
							<?php if ( $bank_logo_url ) : ?>
								<img src="<?php echo esc_url( $bank_logo_url ); ?>" alt="<?php echo esc_attr( $bank ); ?>" class="jedpay-va-bank-logo" />
							<?php endif; ?>
							<strong><?php echo esc_html( strtoupper( $bank ) ); ?></strong>
						</div>
					<?php endif; ?>
					<div class="jedpay-va-code">
						<input type="text" readonly value="<?php echo esc_attr( $va_number ); ?>" onclick="this.select();" />
						<button class="jedpay-copy-btn" onclick="navigator.clipboard.writeText('<?php echo esc_js( $va_number ); ?>'); alert('<?php esc_attr_e( 'Copied!', 'jedpay-pg' ); ?>');">
							<?php esc_html_e( 'Copy', 'jedpay-pg' ); ?>
						</button>
					</div>
				</div>
				<?php
			endif;
		}

		return ob_get_clean();
	}

	/**
	 * Payment timer shortcode
	 *
	 * @param array $atts Shortcode attributes.
	 * @return string
	 */
	public static function payment_timer( $atts ) {
		$order = self::get_order_from_url();

		if ( ! $order ) {
			return '';
		}

		$qr_expiry        = $order->get_meta( '_jedpay_qr_expiry' );
		$expiry_timestamp = strtotime( $qr_expiry );
		$current_time     = current_time( 'timestamp' );
		$time_remaining   = max( 0, $expiry_timestamp - $current_time );

		ob_start();
		?>
		<div class="jedpay-payment-timer">
			<p class="jedpay-timer-label"><?php esc_html_e( 'Time Remaining', 'jedpay-pg' ); ?></p>
			<div class="jedpay-countdown" id="jedpay-countdown" data-expiry="<?php echo esc_attr( $expiry_timestamp ); ?>">
				<span class="jedpay-time-value"><?php echo esc_html( gmdate( 'H:i:s', $time_remaining ) ); ?></span>
			</div>
		</div>
		<style>
			.jedpay-payment-timer {
				background: #fff;
				border: 1px solid #e0e0e0;
				border-radius: 8px;
				padding: 32px;
				margin: 24px 0;
				box-shadow: 0 2px 8px rgba(0, 0, 0, 0.1);
				text-align: center;
			}
			.jedpay-timer-label {
				margin: 0 0 16px 0;
				font-size: 14px;
				color: #666;
				text-transform: uppercase;
				letter-spacing: 1px;
				font-weight: 500;
			}
			.jedpay-countdown {
				font-size: 48px;
				font-weight: 700;
				color: #667eea;
				font-variant-numeric: tabular-nums;
				letter-spacing: 2px;
			}
			.jedpay-countdown.warning {
				color: #f39c12;
				animation: pulse 1s infinite;
			}
			.jedpay-countdown.expired {
				color: #e74c3c;
			}
			@keyframes pulse {
				0%, 100% { opacity: 1; }
				50% { opacity: 0.6; }
			}
		</style>
		<?php
		return ob_get_clean();
	}

	/**
	 * Payment status shortcode
	 *
	 * @param array $atts Shortcode attributes.
	 * @return string
	 */
	public static function payment_status( $atts ) {
		$atts = shortcode_atts(
			array(
				'alignment'        => 'center',
				'background_color' => '#fff3cd',
				'text_color'       => '#856404',
				'border_width'     => '1',
				'border_color'     => '#ffc107',
			),
			$atts,
			'jedpay_payment_status'
		);

		$align_class  = 'align-' . esc_attr( $atts['alignment'] );
		$border_width = absint( $atts['border_width'] );

		ob_start();
		?>
		<div class="jedpay-payment-status-wrapper <?php echo esc_attr( $align_class ); ?>">
			<div class="jedpay-payment-status pending" id="jedpay-payment-status" 
				style="background-color: <?php echo esc_attr( $atts['background_color'] ); ?>; color: <?php echo esc_attr( $atts['text_color'] ); ?>; border: <?php echo esc_attr( $border_width ); ?>px solid <?php echo esc_attr( $atts['border_color'] ); ?>;">
				<?php esc_html_e( 'Waiting for payment...', 'jedpay-pg' ); ?>
			</div>
		</div>
		<style>
			.jedpay-payment-status-wrapper { margin: 24px 0; }
			.jedpay-payment-status-wrapper.align-left { text-align: left; }
			.jedpay-payment-status-wrapper.align-left .jedpay-payment-status { margin-left: 0; margin-right: auto; }
			.jedpay-payment-status-wrapper.align-center { text-align: center; }
			.jedpay-payment-status-wrapper.align-center .jedpay-payment-status { margin-left: auto; margin-right: auto; }
			.jedpay-payment-status-wrapper.align-right { text-align: right; }
			.jedpay-payment-status-wrapper.align-right .jedpay-payment-status { margin-left: auto; margin-right: 0; }
			.jedpay-payment-status {
				display: inline-block;
				padding: 16px 24px;
				border-radius: 8px;
				font-size: 14px;
				font-weight: 500;
				max-width: 100%;
				box-shadow: 0 2px 4px rgba(0, 0, 0, 0.1);
			}
			.jedpay-payment-status.success {
				background-color: #d4edda !important;
				color: #155724 !important;
				border: 2px solid #28a745 !important;
			}
			.jedpay-payment-status.expired {
				background-color: #f8d7da !important;
				color: #721c24 !important;
				border: 2px solid #dc3545 !important;
			}
		</style>
		<?php
		return ob_get_clean();
	}

	/**
	 * Payment instructions shortcode
	 *
	 * @param array $atts Shortcode attributes.
	 * @return string
	 */
	public static function payment_instructions( $atts ) {
		$order = self::get_order_from_url();

		// Determine payment method.
		$payment_method = 'QRIS'; // Default.
		if ( $order ) {
			$payment_method = $order->get_meta( '_jedpay_payment_method' );
			if ( empty( $payment_method ) ) {
				$payment_method = 'QRIS';
			}
		}

		ob_start();
		?>
		<div class="jedpay-payment-instructions">
			<h3><?php esc_html_e( 'How to Pay', 'jedpay-pg' ); ?></h3>
			
			<?php if ( 'QRIS' === $payment_method || 'QR' === $payment_method ) : ?>
				<ol>
					<li><?php esc_html_e( 'Open your e-wallet app (GoPay, OVO, Dana, ShopeePay, etc.)', 'jedpay-pg' ); ?></li>
					<li><?php esc_html_e( 'Select "Scan QR" or QRIS payment option', 'jedpay-pg' ); ?></li>
					<li><?php esc_html_e( 'Scan the QR code above', 'jedpay-pg' ); ?></li>
					<li><?php esc_html_e( 'Confirm the payment in your app', 'jedpay-pg' ); ?></li>
				</ol>
			<?php elseif ( 'VA' === $payment_method || 'VIRTUAL_ACCOUNT' === $payment_method ) : ?>
				<ol>
					<li><?php esc_html_e( 'Open your mobile banking or internet banking app', 'jedpay-pg' ); ?></li>
					<li><?php esc_html_e( 'Select "Transfer" or "Virtual Account" menu', 'jedpay-pg' ); ?></li>
					<li><?php esc_html_e( 'Enter the virtual account number above', 'jedpay-pg' ); ?></li>
					<li><?php esc_html_e( 'Verify the payment amount and merchant name', 'jedpay-pg' ); ?></li>
					<li><?php esc_html_e( 'Complete the transfer', 'jedpay-pg' ); ?></li>
					<li><?php esc_html_e( 'Payment will be confirmed automatically', 'jedpay-pg' ); ?></li>
				</ol>
			<?php endif; ?>
		</div>
		<style>
			.jedpay-payment-instructions {
				background: #fff;
				border: 1px solid #e0e0e0;
				border-radius: 8px;
				padding: 24px;
				margin: 24px 0;
				box-shadow: 0 2px 8px rgba(0, 0, 0, 0.1);
			}
			.jedpay-payment-instructions h3 {
				margin: 0 0 16px 0;
				font-size: 18px;
				font-weight: 600;
				color: #333;
			}
			.jedpay-payment-instructions ol {
				margin: 0;
				padding-left: 24px;
				text-align: left;
			}
			.jedpay-payment-instructions li {
				padding: 8px 0;
				color: #666;
				line-height: 1.6;
			}
		</style>
		<?php
		return ob_get_clean();
	}
}
