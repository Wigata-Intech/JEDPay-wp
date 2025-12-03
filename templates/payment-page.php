<?php
/**
 * JEDPay QRIS Payment Page Template
 *
 * @package JEDPayPaymentGateway
 */

defined( 'ABSPATH' ) || exit;

// Get order data.
$payment_method = $order->get_meta( '_jedpay_payment_method' );
if ( empty( $payment_method ) ) {
	$payment_method = 'QRIS';
}
$payment_method = strtoupper( $payment_method );

$card_acs_url = $order->get_meta( '_jedpay_card_acs_url' );

$qr_url       = $order->get_meta( '_jedpay_qr_url' );
$qr_content   = $order->get_meta( '_jedpay_qr_content' );
$qr_data_uri  = $order->get_meta( '_jedpay_qr_data_uri' );
$settings     = get_option( 'woocommerce_jedpay_qris_settings', array() );
$qr_source    = isset( $settings['qris_qr_source'] ) ? $settings['qris_qr_source'] : 'provider_url';

$qr_img_src = '';
$generation_error = '';
$card_redirect_url = ( 'CARD' === $payment_method && ! empty( $card_acs_url ) ) ? $card_acs_url : '';

if ( 'CARD' !== $payment_method ) {
	// Decide QR image source.
	if ( 'content_local' === $qr_source && ! empty( $qr_content ) ) {
		// Try to generate QR code from content.
		require_once JEDPAY_PG_PLUGIN_DIR . 'includes/class-jedpay-qr-generator-local.php';
		
		try {
			$gen = new JEDPay_QR_Generator_Local();
			$res = $gen->generate_qr_code( $qr_content, 280 );
			
			if ( ! empty( $res['data_url'] ) && $res['success'] ) {
				$qr_img_src = $res['data_url'];
			} else {
				$generation_error = $res['error'] ?? 'QR generation failed';
				// Fallback to provider URL if generation fails.
				if ( ! empty( $qr_url ) ) {
					$qr_img_src = $qr_url;
				}
			}
		} catch ( Exception $e ) {
			$generation_error = 'Exception: ' . $e->getMessage();
			// If generation fails, fallback to provider URL.
			if ( ! empty( $qr_url ) ) {
				$qr_img_src = $qr_url;
			}
		}
	} else {
		// Use provider URL directly.
		if ( ! empty( $qr_url ) ) {
			$qr_img_src = $qr_url;
		} elseif ( ! empty( $qr_data_uri ) ) {
			$qr_img_src = $qr_data_uri;
		}
	}

	// Final fallback: if still empty, try to use qrContent anyway.
	if ( 'content_local' === $qr_source && empty( $qr_img_src ) && ! empty( $qr_content ) ) {
		require_once JEDPAY_PG_PLUGIN_DIR . 'includes/class-jedpay-qr-generator-local.php';
		try {
			$gen = new JEDPay_QR_Generator_Local();
			$res = $gen->generate_qr_code( $qr_content, 280 );
			if ( ! empty( $res['data_url'] ) && $res['success'] ) {
				$qr_img_src = $res['data_url'];
			} else {
				$generation_error = $res['error'] ?? 'QR generation failed';
			}
		} catch ( Exception $e ) {
			$generation_error = 'Exception: ' . $e->getMessage();
		}
	}
}
$qr_expiry    = $order->get_meta( '_jedpay_qr_expiry' );
$order_total  = $order->get_total();
$currency     = $order->get_currency();

// Calculate expiry timestamp.
$expiry_timestamp = strtotime( $qr_expiry );
$current_time     = current_time( 'timestamp' );
$time_remaining   = max( 0, $expiry_timestamp - $current_time );

// Check if order is already paid.
$is_paid = in_array( $order->get_status(), array( 'processing', 'completed' ), true );

if ( $is_paid ) {
	wp_safe_redirect( $order->get_checkout_order_received_url() );
	exit;
}

// Use default styling for the payment page.
$page_title     = __( 'Complete Your Payment', 'jedpay-pg' );
$bg_color_start = '#667eea';
$bg_color_end   = '#764ba2';
$primary_color  = '#667eea';
?>
<!DOCTYPE html>
<html <?php language_attributes(); ?>>
<head>
	<meta charset="<?php bloginfo( 'charset' ); ?>">
	<meta name="viewport" content="width=device-width, initial-scale=1.0">
	<meta name="robots" content="noindex, nofollow">
	<title><?php esc_html_e( 'Complete Your Payment', 'jedpay-pg' ); ?> - <?php bloginfo( 'name' ); ?></title>
	<?php wp_head(); ?>
	<style>
		* {
			margin: 0;
			padding: 0;
			box-sizing: border-box;
		}

		body {
			font-family: -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, Oxygen, Ubuntu, Cantarell, sans-serif;
			background: linear-gradient(135deg, <?php echo esc_attr( $bg_color_start ); ?> 0%, <?php echo esc_attr( $bg_color_end ); ?> 100%);
			min-height: 100vh;
			display: flex;
			align-items: center;
			justify-content: center;
			padding: 20px;
			color: #333;
		}

		.payment-container {
			background: #fff;
			border-radius: 20px;
			box-shadow: 0 20px 60px rgba(0, 0, 0, 0.3);
			max-width: 500px;
			width: 100%;
			overflow: hidden;
			animation: slideUp 0.5s ease-out;
		}

		@keyframes slideUp {
			from {
				opacity: 0;
				transform: translateY(30px);
			}
			to {
				opacity: 1;
				transform: translateY(0);
			}
		}

		.payment-header {
			background: linear-gradient(135deg, <?php echo esc_attr( $bg_color_start ); ?> 0%, <?php echo esc_attr( $bg_color_end ); ?> 100%);
			color: #fff;
			padding: 30px;
			text-align: center;
		}

		.payment-header h1 {
			font-size: 24px;
			font-weight: 600;
			margin-bottom: 8px;
		}

		.payment-header p {
			font-size: 14px;
			opacity: 0.9;
		}

		.payment-body {
			padding: 40px 30px;
		}

		.order-info {
			background: #f8f9fa;
			border-radius: 12px;
			padding: 20px;
			margin-bottom: 30px;
		}

		.order-info-row {
			display: flex;
			justify-content: space-between;
			align-items: center;
			margin-bottom: 12px;
		}

		.order-info-row:last-child {
			margin-bottom: 0;
			padding-top: 12px;
			border-top: 2px solid #e0e0e0;
		}

		.order-info-label {
			font-size: 14px;
			color: #666;
		}

		.order-info-value {
			font-size: 16px;
			font-weight: 600;
			color: #333;
		}

		.order-amount {
			font-size: 24px !important;
			font-weight: 700 !important;
			color: <?php echo esc_attr( $primary_color ); ?> !important;
		}

		.countdown-timer {
			text-align: center;
			margin-bottom: 30px;
		}

		.countdown-label {
			font-size: 14px;
			color: #666;
			margin-bottom: 8px;
		}

		.countdown-display {
			font-size: 48px;
			font-weight: 700;
			color: <?php echo esc_attr( $primary_color ); ?>;
			font-variant-numeric: tabular-nums;
			letter-spacing: 2px;
		}

		.countdown-display.warning {
			color: #f39c12;
			animation: pulse 1s infinite;
		}

		.countdown-display.danger {
			color: #e74c3c;
			animation: pulse 0.5s infinite;
		}

		@keyframes pulse {
			0%, 100% { opacity: 1; }
			50% { opacity: 0.6; }
		}

		.qr-code-section {
			text-align: center;
			margin-bottom: 30px;
		}

		.qr-code-label {
			font-size: 16px;
			font-weight: 600;
			color: #333;
			margin-bottom: 16px;
		}

		.qr-code-wrapper {
			display: inline-block;
			padding: 20px;
			background: #fff;
			border: 3px solid #e0e0e0;
			border-radius: 16px;
			box-shadow: 0 4px 12px rgba(0, 0, 0, 0.1);
		}

		.qr-code-wrapper img {
			display: block;
			max-width: 280px;
			width: 100%;
			height: auto;
            margin: 0 auto;
		}

		.payment-instructions {
			background: #e8f4fd;
			border-left: 4px solid #2196f3;
			border-radius: 8px;
			padding: 16px;
			margin-bottom: 20px;
		}

		.payment-instructions h3 {
			font-size: 14px;
			font-weight: 600;
			color: #1976d2;
			margin-bottom: 12px;
		}

		.payment-instructions ol {
			margin-left: 20px;
			font-size: 14px;
			color: #555;
			line-height: 1.6;
		}

		.payment-instructions li {
			margin-bottom: 8px;
		}

		.payment-status {
			text-align: center;
			padding: 16px;
			border-radius: 8px;
			margin-bottom: 20px;
			font-size: 14px;
			font-weight: 500;
		}

		.payment-status.checking {
			background: #fff3cd;
			color: #856404;
			border: 1px solid #ffc107;
		}

		.payment-status.success {
			background: #d4edda;
			color: #155724;
			border: 1px solid #28a745;
		}

		.payment-status.expired {
			background: #f8d7da;
			color: #721c24;
			border: 1px solid #dc3545;
		}

		.button-group {
			display: flex;
			gap: 12px;
		}

		.button {
			flex: 1;
			padding: 14px 20px;
			border: none;
			border-radius: 8px;
			font-size: 15px;
			font-weight: 600;
			cursor: pointer;
			transition: all 0.3s ease;
			text-decoration: none;
			display: inline-block;
			text-align: center;
		}

		.button-primary {
			background: <?php echo esc_attr( $primary_color ); ?>;
			color: #fff;
		}

		.button-primary:hover {
			background: <?php echo esc_attr( $primary_color ); ?>dd;
			transform: translateY(-2px);
			box-shadow: 0 4px 12px rgba(102, 126, 234, 0.4);
		}

		.button-secondary {
			background: #f8f9fa;
			color: #333;
			border: 2px solid #e0e0e0;
		}

		.button-secondary:hover {
			background: #e9ecef;
			border-color: #ccc;
		}

		.loading-spinner {
			display: inline-block;
			width: 16px;
			height: 16px;
			border: 3px solid rgba(255,255,255,0.3);
			border-radius: 50%;
			border-top-color: #fff;
			animation: spin 0.8s linear infinite;
			margin-right: 8px;
			vertical-align: middle;
		}

		@keyframes spin {
			to { transform: rotate(360deg); }
		}

		.hidden {
			display: none !important;
		}

		/* Mobile responsive */
		@media (max-width: 600px) {
			.payment-container {
				border-radius: 0;
				max-width: 100%;
			}

			.payment-header {
				padding: 24px 20px;
			}

			.payment-header h1 {
				font-size: 20px;
			}

			.payment-body {
				padding: 30px 20px;
			}

			.countdown-display {
				font-size: 36px;
			}

			.qr-code-wrapper img {
				max-width: 240px;
			}

			.button-group {
				flex-direction: column;
			}
		}

</style>
</head>
<body>
	<?php if ( 'CARD' === $payment_method && $card_redirect_url ) : ?>
		<script>
			window.addEventListener('load', function() {
				window.location.href = <?php echo wp_json_encode( $card_redirect_url ); ?>;
			});
		</script>
	<?php endif; ?>
	<div class="payment-container">
		<div class="payment-header">
			<h1><?php echo esc_html( $page_title ); ?></h1>
			<p><?php echo esc_html( sprintf( __( 'Order #%s', 'jedpay-pg' ), $order_id ) ); ?></p>
		</div>

		<div class="payment-body">
			<div class="order-info">
				<div class="order-info-row">
					<span class="order-info-label"><?php esc_html_e( 'Order Number', 'jedpay-pg' ); ?></span>
					<span class="order-info-value">#<?php echo esc_html( $order_id ); ?></span>
				</div>
				<div class="order-info-row">
					<span class="order-info-label"><?php esc_html_e( 'Total Amount', 'jedpay-pg' ); ?></span>
					<span class="order-info-value order-amount"><?php echo wp_kses_post( wc_price( $order_total, array( 'currency' => $currency ) ) ); ?></span>
				</div>
			</div>

			<div class="countdown-timer">
				<div class="countdown-label"><?php esc_html_e( 'Time Remaining', 'jedpay-pg' ); ?></div>
				<div class="countdown-display" id="countdown-display">
					<span id="minutes">00</span>:<span id="seconds">00</span>
				</div>
			</div>

			<div class="payment-status checking" id="payment-status">
				<span class="loading-spinner"></span>
				<?php esc_html_e( 'Waiting for payment...', 'jedpay-pg' ); ?>
			</div>

			<?php if ( 'CARD' === $payment_method ) : ?>
				<div class="qr-code-section" id="qr-section">
					<div class="qr-code-label"><?php esc_html_e( 'Complete your payment', 'jedpay-pg' ); ?></div>
					<div class="qr-code-wrapper">
						<?php if ( $card_redirect_url ) : ?>
							<p><?php esc_html_e( 'You will be redirected to a secure 3DS page. If not redirected, click the button below.', 'jedpay-pg' ); ?></p>
							<a class="button button-primary" href="<?php echo esc_url( $card_redirect_url ); ?>" style="margin-top:12px; display:inline-block;"><?php esc_html_e( 'Continue to Card Payment', 'jedpay-pg' ); ?></a>
						<?php else : ?>
							<p><?php esc_html_e( 'Payment link is not available. Please contact support or try again.', 'jedpay-pg' ); ?></p>
						<?php endif; ?>
					</div>
				</div>
			<?php else : ?>
				<div class="qr-code-section" id="qr-section">
					<div class="qr-code-label"><?php esc_html_e( 'Scan with your e-wallet app', 'jedpay-pg' ); ?></div>
					<div class="qr-code-wrapper">
						<?php if ( $qr_img_src ) : ?>
							<img src="<?php echo esc_attr( $qr_img_src ); ?>" alt="<?php esc_attr_e( 'QRIS Payment Code', 'jedpay-pg' ); ?>" id="qr-image" onerror="this.style.display='none'; this.nextElementSibling.style.display='block';">
							<p style="display:none;"><?php esc_html_e( 'QR code not available', 'jedpay-pg' ); ?></p>
						<?php else : ?>
							<p><?php esc_html_e( 'QR code not available', 'jedpay-pg' ); ?></p>
						<?php endif; ?>
					</div>
				</div>
			<?php endif; ?>

		<div class="payment-instructions">
			<h3><?php esc_html_e( 'How to Pay', 'jedpay-pg' ); ?></h3>
			<?php if ( 'CARD' === $payment_method ) : ?>
				<ol>
					<li><?php esc_html_e( 'Click the button above to open the secure card payment page.', 'jedpay-pg' ); ?></li>
					<li><?php esc_html_e( 'Complete 3D Secure authentication with your bank.', 'jedpay-pg' ); ?></li>
					<li><?php esc_html_e( 'Return to this page to see the payment status.', 'jedpay-pg' ); ?></li>
				</ol>
			<?php else : ?>
				<ol>
					<li><?php esc_html_e( 'Open your e-wallet app (GoPay, OVO, Dana, ShopeePay, etc.)', 'jedpay-pg' ); ?></li>
					<li><?php esc_html_e( 'Select "Scan QR" or QRIS payment option', 'jedpay-pg' ); ?></li>
					<li><?php esc_html_e( 'Scan the QR code above', 'jedpay-pg' ); ?></li>
					<li><?php esc_html_e( 'Confirm the payment in your app', 'jedpay-pg' ); ?></li>
				</ol>
			<?php endif; ?>
		</div>

			<div class="button-group">
				<button type="button" class="button button-secondary" id="cancel-order">
					<?php esc_html_e( 'Cancel', 'jedpay-pg' ); ?>
				</button>
				<button type="button" class="button button-primary" id="refresh-status" disabled>
					<?php esc_html_e( 'Check Payment Status', 'jedpay-pg' ); ?>
				</button>
			</div>
		</div>
	</div>

	<script>
		(function() {
			const orderId = <?php echo (int) $order_id; ?>;
			const orderKey = '<?php echo esc_js( $order->get_order_key() ); ?>';
			const expiryTime = <?php echo (int) $expiry_timestamp; ?>;
			const currentTime = <?php echo (int) $current_time; ?>;
			const ajaxUrl = '<?php echo esc_js( admin_url( 'admin-ajax.php' ) ); ?>';

			let countdownInterval;
			let statusCheckInterval;
			let timeRemaining = expiryTime - currentTime;

			// Countdown timer
			function updateCountdown() {
				if (timeRemaining <= 0) {
					clearInterval(countdownInterval);
					handleExpired();
					return;
				}

				const minutes = Math.floor(timeRemaining / 60);
				const seconds = timeRemaining % 60;

				document.getElementById('minutes').textContent = String(minutes).padStart(2, '0');
				document.getElementById('seconds').textContent = String(seconds).padStart(2, '0');

				const display = document.getElementById('countdown-display');
				if (timeRemaining <= 60) {
					display.classList.add('danger');
					display.classList.remove('warning');
				} else if (timeRemaining <= 300) {
					display.classList.add('warning');
				}

				timeRemaining--;
			}

			// Check payment status
			function checkPaymentStatus() {
				fetch(ajaxUrl, {
					method: 'POST',
					headers: {
						'Content-Type': 'application/x-www-form-urlencoded',
					},
					body: new URLSearchParams({
						action: 'jedpay_pg_check_payment_status',
						order_id: orderId,
						order_key: orderKey
					})
				})
				.then(response => response.json())
				.then(data => {
					if (data.success && data.data.is_paid) {
						handlePaymentSuccess(data.data.redirect_url);
					}
				})
				.catch(error => {
					console.error('Payment status check failed:', error);
				});
			}

			// Handle payment success
			function handlePaymentSuccess(redirectUrl) {
				clearInterval(countdownInterval);
				clearInterval(statusCheckInterval);

				const statusEl = document.getElementById('payment-status');
				statusEl.className = 'payment-status success';
				statusEl.innerHTML = '✓ <?php esc_html_e( 'Payment received! Redirecting...', 'jedpay-pg' ); ?>';

				const qrSection = document.getElementById('qr-section');
				if (qrSection) {
					qrSection.classList.add('hidden');
				}
				
				setTimeout(() => {
					window.location.href = redirectUrl;
				}, 2000);
			}

			// Handle expiration
			function handleExpired() {
				clearInterval(countdownInterval);
				clearInterval(statusCheckInterval);

				const statusEl = document.getElementById('payment-status');
				statusEl.className = 'payment-status expired';
				statusEl.innerHTML = '✖ <?php esc_html_e( 'Payment time expired. Please try again.', 'jedpay-pg' ); ?>';

				const qrImage = document.getElementById('qr-image');
				if (qrImage) {
					qrImage.style.opacity = '0.3';
					qrImage.style.filter = 'grayscale(100%)';
				}
			}

			// Manual status check
			document.getElementById('refresh-status').addEventListener('click', function() {
				this.disabled = true;
				this.innerHTML = '<span class="loading-spinner"></span><?php esc_html_e( 'Checking...', 'jedpay-pg' ); ?>';
				
				checkPaymentStatus();
				
				setTimeout(() => {
					this.disabled = false;
					this.textContent = '<?php esc_html_e( 'Check Payment Status', 'jedpay-pg' ); ?>';
				}, 3000);
			});

			// Cancel order
			document.getElementById('cancel-order').addEventListener('click', function() {
				if (!confirm('<?php esc_html_e( 'Are you sure you want to cancel this order?', 'jedpay-pg' ); ?>')) {
					return;
				}

				this.disabled = true;
				this.innerHTML = '<span class="loading-spinner"></span><?php esc_html_e( 'Cancelling...', 'jedpay-pg' ); ?>';

				fetch(ajaxUrl, {
					method: 'POST',
					headers: {
						'Content-Type': 'application/x-www-form-urlencoded',
					},
					body: new URLSearchParams({
						action: 'jedpay_pg_cancel_order',
						order_id: orderId,
						order_key: orderKey
					})
				})
				.then(response => response.json())
				.then(data => {
					if (data.success) {
						clearInterval(countdownInterval);
						clearInterval(statusCheckInterval);

						const statusEl = document.getElementById('payment-status');
						statusEl.className = 'payment-status expired';
						statusEl.innerHTML = '<?php esc_html_e( 'Order cancelled. Redirecting...', 'jedpay-pg' ); ?>';

						setTimeout(() => {
							window.location.href = data.data.redirect_url;
						}, 1500);
					} else {
						alert(data.data.message || '<?php esc_html_e( 'Failed to cancel order.', 'jedpay-pg' ); ?>');
						this.disabled = false;
						this.textContent = '<?php esc_html_e( 'Cancel', 'jedpay-pg' ); ?>';
					}
				})
				.catch(error => {
					console.error('Cancel order failed:', error);
					alert('<?php esc_html_e( 'Failed to cancel order.', 'jedpay-pg' ); ?>');
					this.disabled = false;
					this.textContent = '<?php esc_html_e( 'Cancel', 'jedpay-pg' ); ?>';
				});
			});

			// Initialize
			updateCountdown();
			countdownInterval = setInterval(updateCountdown, 1000);
			statusCheckInterval = setInterval(checkPaymentStatus, 5000); // Check every 5 seconds

			// Enable manual check after 10 seconds
			setTimeout(() => {
				document.getElementById('refresh-status').disabled = false;
			}, 10000);

			// Initial status check
			setTimeout(checkPaymentStatus, 2000);
		})();
	</script>
	<?php wp_footer(); ?>
</body>
</html>
