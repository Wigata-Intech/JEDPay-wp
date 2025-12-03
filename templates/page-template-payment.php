<?php
/**
 * Template Name: JEDPay Payment Full Page
 * Template Post Type: page
 * Description: Full page template for JEDPay payment (no header/footer)
 *
 * @package JEDPayPaymentGateway
 */

defined( 'ABSPATH' ) || exit;
?>
<!DOCTYPE html>
<html <?php language_attributes(); ?>>
<head>
	<meta charset="<?php bloginfo( 'charset' ); ?>">
	<meta name="viewport" content="width=device-width, initial-scale=1.0">
	<meta name="robots" content="noindex, nofollow">
	<title><?php echo esc_html( get_the_title() ); ?> - <?php bloginfo( 'name' ); ?></title>
	<?php
	// Enqueue payment page styles and scripts.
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
	
	// Get order data if available.
	// phpcs:ignore WordPress.Security.NonceVerification.Recommended
	$order_id = isset( $_GET['order_id'] ) ? absint( $_GET['order_id'] ) : 0;
	// phpcs:ignore WordPress.Security.NonceVerification.Recommended
	$order_key = isset( $_GET['key'] ) ? sanitize_text_field( wp_unslash( $_GET['key'] ) ) : '';
	
	if ( $order_id && $order_key ) {
		$order = wc_get_order( $order_id );
		if ( $order && $order->get_order_key() === $order_key ) {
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
		}
	}
	
	wp_head();
	?>
	<style>
		/* Reset & Base */
		* {
			margin: 0;
			padding: 0;
			box-sizing: border-box;
		}

		body {
			font-family: -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, Oxygen, Ubuntu, Cantarell, sans-serif;
			min-height: 100vh;
			display: flex;
			align-items: center;
			justify-content: center;
			padding: 20px;
			color: #333;
		}

		/* Hide admin bar for cleaner look */
		#wpadminbar {
			display: none !important;
		}

		html {
			margin-top: 0 !important;
		}

		/* Payment Container */
		/* .harsya-payment-fullpage {
			width: 100%;
			max-width: 900px;
			margin: 0 auto;
		}

		.harsya-payment-header {
			text-align: center;
			margin-bottom: 32px;
			color: #fff;
		}

		.harsya-payment-header h1 {
			font-size: 32px;
			font-weight: 700;
			margin-bottom: 8px;
			text-shadow: 0 2px 4px rgba(0, 0, 0, 0.2);
		}

		.harsya-payment-header p {
			font-size: 16px;
			opacity: 0.9;
		}

		.harsya-payment-content {
			background: transparent;
			border-radius: 0;
			box-shadow: none;
			overflow: visible;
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

		.harsya-payment-body {
			padding: 0;
		}

		/* Override template wrapper styles to not interfere with blocks */
		.harsya-payment-body .harsya-payment-wrapper {
			max-width: none;
			margin: 0;
			padding: 0;
		}

		/* Powered by footer */
		.harsya-payment-footer {
			text-align: center;
			margin-top: 24px;
			color: #fff;
			opacity: 0.8;
			font-size: 14px;
		}

		.harsya-payment-footer a {
			color: #fff;
			text-decoration: none;
			font-weight: 600;
		}

		.harsya-payment-footer a:hover {
			text-decoration: underline;
		}

		/* Mobile responsive */
		@media (max-width: 768px) {
			body {
				padding: 0;
				align-items: flex-start;
			}

			.harsya-payment-fullpage {
				max-width: 100%;
			}

			.harsya-payment-header {
				margin-bottom: 20px;
				padding: 20px;
			}

			.harsya-payment-header h1 {
				font-size: 24px;
			}
		}

		/* Override theme styles that might interfere */
		.harsya-payment-fullpage * {
			max-width: none;
		}

		/* Make blocks full width */
		.harsya-payment-body > * {
			width: 100%;
		} */
	</style>
</head>
<body <?php body_class( 'jedpay-payment-page' ); ?>>

<div class="jedpay-payment-fullpage">
	<!-- Main Content -->
	<div class="jedpay-payment-content">
		<div class="jedpay-payment-body">
			<?php
			while ( have_posts() ) :
				the_post();
				the_content();
			endwhile;
			?>
		</div>
	</div>

	<!-- Footer -->
	<div class="jedpay-payment-footer">
		<?php
		/* translators: %s: JEDPay link */
		printf(
			esc_html__( 'Powered by %s', 'jedpay-pg' ),
			'<a href="https://jedpay.com" target="_blank" rel="noopener">JEDPay Payments</a>'
		);
		?>
	</div>
</div>

<?php wp_footer(); ?>
</body>
</html>

