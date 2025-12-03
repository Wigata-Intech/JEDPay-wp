<?php
/**
 * Plugin Name: JEDPay Payment Gateway
 * Plugin URI: https://jedpay.com
 * Description: QRIS payment gateway integration for WooCommerce
 * Version: 1.0.2
 * Author: JEDPay
 * Author URI: https://jedpay.com
 * Text Domain: jedpay-pg
 * Domain Path: /languages
 * Requires at least: 6.0
 * Requires PHP: 7.4
 * WC requires at least: 7.0
 * WC tested up to: 9.0
 *
 * @package JEDPayPaymentGateway
 */

defined( 'ABSPATH' ) || exit;

// Define plugin constants.
define( 'JEDPAY_PG_VERSION', '1.0.2' );
define( 'JEDPAY_PG_PLUGIN_FILE', __FILE__ );
define( 'JEDPAY_PG_PLUGIN_DIR', plugin_dir_path( __FILE__ ) );
define( 'JEDPAY_PG_PLUGIN_URL', plugin_dir_url( __FILE__ ) );
define( 'JEDPAY_PG_PLUGIN_BASENAME', plugin_basename( __FILE__ ) );

/**
 * Check if WooCommerce is active
 */
function jedpay_pg_is_woocommerce_active() {
	return in_array( 'woocommerce/woocommerce.php', apply_filters( 'active_plugins', get_option( 'active_plugins' ) ), true );
}

/**
 * Initialize the payment gateway
 */
function jedpay_pg_init() {
	// Check if WooCommerce is active.
	if ( ! jedpay_pg_is_woocommerce_active() ) {
		add_action( 'admin_notices', 'jedpay_pg_woocommerce_missing_notice' );
		return;
	}

	// Include required files.
	require_once JEDPAY_PG_PLUGIN_DIR . 'includes/class-jedpay-logger.php';
	require_once JEDPAY_PG_PLUGIN_DIR . 'includes/class-jedpay-health-check.php';
	require_once JEDPAY_PG_PLUGIN_DIR . 'includes/class-jedpay-api-client.php';
	require_once JEDPAY_PG_PLUGIN_DIR . 'includes/class-jedpay-payment-gateway.php';
	require_once JEDPAY_PG_PLUGIN_DIR . 'includes/class-jedpay-payment-shortcodes.php';
	require_once JEDPAY_PG_PLUGIN_DIR . 'includes/class-jedpay-payment-blocks.php';

	// Register block support.
	add_action( 'woocommerce_blocks_loaded', 'jedpay_pg_register_block_support' );

	// Register AJAX handlers.
	add_action( 'wp_ajax_jedpay_pg_health_check', 'jedpay_pg_ajax_health_check' );
	add_action( 'wp_ajax_jedpay_pg_flush_token_cache', 'jedpay_pg_ajax_flush_token_cache' );
	add_action( 'wp_ajax_jedpay_pg_check_payment_status', 'jedpay_pg_ajax_check_payment_status' );
	add_action( 'wp_ajax_nopriv_jedpay_pg_check_payment_status', 'jedpay_pg_ajax_check_payment_status' );
	add_action( 'wp_ajax_jedpay_pg_cancel_order', 'jedpay_pg_ajax_cancel_order' );
	add_action( 'wp_ajax_nopriv_jedpay_pg_cancel_order', 'jedpay_pg_ajax_cancel_order' );

	// Add custom endpoint for payment page.
	add_action( 'init', 'jedpay_pg_add_endpoints' );
	add_filter( 'query_vars', 'jedpay_pg_add_query_vars' );
	add_action( 'template_redirect', 'jedpay_pg_payment_page_template' );

	// Register shortcodes.
	add_shortcode( 'jedpay_payment_page', 'jedpay_pg_payment_page_shortcode' );
	add_shortcode( 'jedpay_payment_qr', 'jedpay_pg_payment_qr_shortcode' );
	add_shortcode( 'jedpay_payment_info', 'jedpay_pg_payment_info_shortcode' );
	add_shortcode( 'jedpay_payment_timer', 'jedpay_pg_payment_timer_shortcode' );
	add_shortcode( 'jedpay_payment_status', 'jedpay_pg_payment_status_shortcode' );
	add_shortcode( 'jedpay_payment_instructions', 'jedpay_pg_payment_instructions_shortcode' );

	// Register page templates.
	add_filter( 'theme_page_templates', 'jedpay_pg_add_page_template' );
	add_filter( 'template_include', 'jedpay_pg_load_page_template' );

	// Add payment page label to admin page list.
	add_filter( 'display_post_states', 'jedpay_pg_add_payment_page_label', 10, 2 );

	// Add payment method info to order admin.
	add_action( 'woocommerce_admin_order_data_after_shipping_address', 'jedpay_pg_display_order_payment_method' );
	add_action( 'admin_footer', 'jedpay_pg_move_payment_method_section_js' );

	// Add payment method filter to orders list.
	add_action( 'woocommerce_order_list_table_restrict_manage_orders', 'jedpay_pg_add_payment_method_filter' );
	add_filter( 'woocommerce_order_list_table_prepare_items_query_args', 'jedpay_pg_filter_orders_by_payment_method', 10, 1 );
	add_action( 'restrict_manage_posts', 'jedpay_pg_add_payment_method_filter_legacy', 20 );
	add_action( 'pre_get_posts', 'jedpay_pg_filter_orders_by_payment_method_legacy' );

	// Schedule order expiry check.
	if ( ! wp_next_scheduled( 'jedpay_pg_check_expired_orders' ) ) {
		wp_schedule_event( time(), 'hourly', 'jedpay_pg_check_expired_orders' );
	}
	add_action( 'jedpay_pg_check_expired_orders', 'jedpay_pg_cancel_expired_orders' );
}
add_action( 'plugins_loaded', 'jedpay_pg_init', 0 );

/**
 * Add the gateway to WooCommerce
 *
 * @param array $gateways WooCommerce payment gateways.
 * @return array
 */
function jedpay_pg_add_gateway( $gateways ) {
	$gateways[] = 'JEDPay_Payment_Gateway';
	return $gateways;
}
add_filter( 'woocommerce_payment_gateways', 'jedpay_pg_add_gateway' );

/**
 * Declare compatibility with WooCommerce features
 */
function jedpay_pg_declare_compatibility() {
	// Declare HPOS compatibility.
	if ( class_exists( '\Automattic\WooCommerce\Utilities\FeaturesUtil' ) ) {
		\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'custom_order_tables', JEDPAY_PG_PLUGIN_FILE, true );
		\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'cart_checkout_blocks', JEDPAY_PG_PLUGIN_FILE, true );
	}
}
add_action( 'before_woocommerce_init', 'jedpay_pg_declare_compatibility' );

/**
 * Register block support for WooCommerce Blocks
 */
function jedpay_pg_register_block_support() {
	if ( ! class_exists( 'Automattic\WooCommerce\Blocks\Payments\Integrations\AbstractPaymentMethodType' ) ) {
		return;
	}

	// Include the block support class.
	require_once JEDPAY_PG_PLUGIN_DIR . 'includes/class-jedpay-blocks-support.php';

	// Register the payment method.
	add_action(
		'woocommerce_blocks_payment_method_type_registration',
		function( $payment_method_registry ) {
			$payment_method_registry->register( new JEDPay_Blocks_Support() );
		}
	);
}

/**
 * Add custom page template to the page template dropdown
 *
 * @param array $templates Array of page templates.
 * @return array
 */
function jedpay_pg_add_page_template( $templates ) {
	$templates[ JEDPAY_PG_PLUGIN_DIR . 'templates/page-template-payment.php' ] = __( 'JEDPay Payment Full Page', 'jedpay-pg' );
	return $templates;
}

/**
 * Load custom page template
 *
 * @param string $template The path of the template to include.
 * @return string
 */
function jedpay_pg_load_page_template( $template ) {
	global $post;

	if ( ! $post ) {
		return $template;
	}

	// Get the page template slug.
	$page_template = get_post_meta( $post->ID, '_wp_page_template', true );

	// Check if it's our custom template.
	if ( strpos( $page_template, 'page-template-payment.php' ) !== false ) {
		$custom_template = JEDPAY_PG_PLUGIN_DIR . 'templates/page-template-payment.php';
		
		if ( file_exists( $custom_template ) ) {
			return $custom_template;
		}
	}

	return $template;
}

/**
 * Add payment page label to admin page list
 *
 * @param array   $post_states An array of post display states.
 * @param WP_Post $post The current post object.
 * @return array
 */
function jedpay_pg_add_payment_page_label( $post_states, $post ) {
	// Only apply to pages.
	if ( 'page' !== $post->post_type ) {
		return $post_states;
	}

	// Get the gateway settings.
	$gateway_settings = get_option( 'woocommerce_jedpay_qris_settings', array() );
	$payment_page_id  = isset( $gateway_settings['payment_page_id'] ) ? absint( $gateway_settings['payment_page_id'] ) : 0;

	// Check if this page is set as the payment page.
	if ( $payment_page_id && $payment_page_id === $post->ID ) {
		$post_states['jedpay_payment_page'] = __( 'Payment Page PG', 'jedpay-pg' );
	}

	return $post_states;
}

/**
 * Add payment method filter dropdown to orders list (HPOS)
 */
function jedpay_pg_add_payment_method_filter() {
	// This hook only fires for HPOS orders, so no screen check needed.

	// Get current filter value.
	$selected = isset( $_GET['jedpay_payment_method'] ) ? sanitize_text_field( wp_unslash( $_GET['jedpay_payment_method'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended

	?>
	<select name="jedpay_payment_method" id="jedpay_payment_method" class="postform">
		<option value=""><?php esc_html_e( 'All payment methods', 'jedpay-pg' ); ?></option>
		<option value="QRIS" <?php selected( $selected, 'QRIS' ); ?>><?php esc_html_e( 'QRIS', 'jedpay-pg' ); ?></option>
		<option value="VA" <?php selected( $selected, 'VA' ); ?>><?php esc_html_e( 'Virtual Account', 'jedpay-pg' ); ?></option>
	</select>
	<?php
}

/**
 * Filter orders by payment method (HPOS)
 *
 * @param array $query_args Query arguments.
 * @return array
 */
function jedpay_pg_filter_orders_by_payment_method( $query_args ) {
	// Only filter if payment method is selected.
	if ( ! isset( $_GET['jedpay_payment_method'] ) || empty( $_GET['jedpay_payment_method'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		return $query_args;
	}

	$payment_method = sanitize_text_field( wp_unslash( $_GET['jedpay_payment_method'] ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended

	// Set payment method filter.
	$query_args['payment_method'] = 'jedpay_qris';

	// Add meta query to filter by payment method.
	if ( ! isset( $query_args['meta_query'] ) ) {
		$query_args['meta_query'] = array();
	}

	$query_args['meta_query'][] = array(
		'key'     => '_jedpay_payment_method',
		'value'   => $payment_method,
		'compare' => '=',
	);

	return $query_args;
}

/**
 * Add payment method filter dropdown to orders list (Legacy)
 */
function jedpay_pg_add_payment_method_filter_legacy( $post_type ) {
	// Only show on shop_order post type.
	if ( 'shop_order' !== $post_type ) {
		return;
	}

	// Get current filter value.
	$selected = isset( $_GET['jedpay_payment_method'] ) ? sanitize_text_field( wp_unslash( $_GET['jedpay_payment_method'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended

	?>
	<select name="jedpay_payment_method" id="jedpay_payment_method" class="postform">
		<option value=""><?php esc_html_e( 'All payment methods', 'jedpay-pg' ); ?></option>
		<option value="QRIS" <?php selected( $selected, 'QRIS' ); ?>><?php esc_html_e( 'QRIS', 'jedpay-pg' ); ?></option>
		<option value="VA" <?php selected( $selected, 'VA' ); ?>><?php esc_html_e( 'Virtual Account', 'jedpay-pg' ); ?></option>
	</select>
	<?php
}

/**
 * Filter orders by payment method (Legacy)
 *
 * @param WP_Query $query WP_Query object.
 */
function jedpay_pg_filter_orders_by_payment_method_legacy( $query ) {
	global $typenow, $pagenow;

	// Only filter in admin area on shop_order post type.
	if ( ! is_admin() || 'edit.php' !== $pagenow || 'shop_order' !== $typenow || ! $query->is_main_query() ) {
		return;
	}

	// Only filter if payment method is selected.
	if ( ! isset( $_GET['jedpay_payment_method'] ) || empty( $_GET['jedpay_payment_method'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		return;
	}

	$payment_method = sanitize_text_field( wp_unslash( $_GET['jedpay_payment_method'] ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended

	// Add meta query to filter by payment method.
	$meta_query = $query->get( 'meta_query' );
	if ( ! is_array( $meta_query ) ) {
		$meta_query = array();
	}

	$meta_query[] = array(
		'relation' => 'AND',
		array(
			'key'   => '_payment_method',
			'value' => 'jedpay_qris',
			'compare' => '=',
		),
		array(
			'key'   => '_jedpay_payment_method',
			'value' => $payment_method,
			'compare' => '=',
		),
	);

	$query->set( 'meta_query', $meta_query );
}

/**
 * Move payment method section to full width below columns using JavaScript
 */
function jedpay_pg_move_payment_method_section_js() {
	// Only run on order edit pages.
	$screen = get_current_screen();
	if ( ! $screen ) {
		return;
	}
	
	// Check for both classic orders and HPOS orders.
	$is_order_page = in_array( $screen->id, array( 'shop_order', 'woocommerce_page_wc-orders' ), true );
	if ( ! $is_order_page ) {
		return;
	}

	?>
	<script type="text/javascript">
	jQuery(document).ready(function($) {
		var $paymentSection = $('.jedpay-payment-method-details');
		var $columnContainer = $('.order_data_column_container');
		
		if ($paymentSection.length && $columnContainer.length) {
			// Wait a bit to ensure DOM is fully rendered
			setTimeout(function() {
				// Move the payment section after the column container
				$columnContainer.after($paymentSection);
				// Ensure it's full width and properly positioned
				$paymentSection.css({
					'width': '100%',
					'clear': 'both',
					'margin-top': '20px',
					'float': 'none',
					'margin-left': '0',
					'margin-right': '0'
				}).show();
			}, 100);
		}
	});
	</script>
	<?php
}

/**
 * Display payment method information in order admin
 *
 * @param WC_Order $order The order object.
 */
function jedpay_pg_display_order_payment_method( $order ) {
	// Only display for JEDPay Payment Gateway orders.
	if ( 'jedpay_qris' !== $order->get_payment_method() ) {
		return;
	}

	// Get payment method details.
	$payment_method = $order->get_meta( '_jedpay_payment_method' );
	$va_bank        = $order->get_meta( '_jedpay_va_bank' );

	// Determine payment method display.
	$method_display = '';
	$method_icon    = '';

	if ( 'VA' === $payment_method || 'VIRTUAL_ACCOUNT' === $payment_method ) {
		$method_display = __( 'Virtual Account', 'jedpay-pg' );
		
		// Bank logo mapping.
		$bank_logos = array(
			'BCA'     => 'bca.svg',
			'BRI'     => 'briva.svg',
			'MANDIRI' => 'mandiri.svg',
			'PERMATA' => 'permata.svg',
		);

		if ( $va_bank ) {
			$method_display .= ' - ' . strtoupper( $va_bank );
			if ( isset( $bank_logos[ $va_bank ] ) ) {
				$method_icon = JEDPAY_PG_PLUGIN_URL . 'assets/img/' . $bank_logos[ $va_bank ];
			}
		}
	} else {
		$method_display = __( 'QRIS', 'jedpay-pg' );
		$method_icon    = JEDPAY_PG_PLUGIN_URL . 'assets/img/qris.svg';
	}

	// Display the payment method information as a new full-width column.
	?>
	<div class="jedpay-payment-method-details order_data_column" style="width: 100%; clear: both;">
		<div style="background: #fff; border: 1px solid #ccd0d4; padding: 12px; box-shadow: 0 1px 1px rgba(0,0,0,.04);">
			<h3 style="margin: 0 0 12px 0; padding: 0; font-size: 14px; line-height: 1.4;"><?php esc_html_e( 'Payment Method Details', 'jedpay-pg' ); ?></h3>
			<div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(250px, 1fr)); gap: 12px;">
				<!-- Payment Method -->
				<div class="jedpay-payment-field">
					<p class="form-field form-field-wide" style="margin: 0; padding: 0;">
						<strong style="display: block; margin-bottom: 4px; color: #555;"><?php esc_html_e( 'Method:', 'jedpay-pg' ); ?></strong>
						<span class="jedpay-payment-method-info" style="display: flex; align-items: center; gap: 8px;">
							<?php if ( $method_icon ) : ?>
								<img src="<?php echo esc_url( $method_icon ); ?>" alt="<?php echo esc_attr( 'VA' === $payment_method || 'VIRTUAL_ACCOUNT' === $payment_method ? $va_bank : 'QRIS' ); ?>" style="height: 24px; width: auto; max-width: 70px; vertical-align: middle;" />
							<?php endif; ?>
							<span style="font-size: 14px;"><?php echo esc_html( $method_display ); ?></span>
						</span>
					</p>
				</div>

				<?php
				// Display VA number if available.
				if ( 'VA' === $payment_method || 'VIRTUAL_ACCOUNT' === $payment_method ) {
					$va_number = $order->get_meta( '_jedpay_va_number' );
					if ( $va_number ) :
						?>
						<div class="jedpay-payment-field">
							<p class="form-field form-field-wide" style="margin: 0; padding: 0;">
								<strong style="display: block; margin-bottom: 4px; color: #555;"><?php esc_html_e( 'VA Number:', 'jedpay-pg' ); ?></strong>
								<span style="font-family: monospace; font-size: 14px; font-weight: 600; color: #2271b1;"><?php echo esc_html( $va_number ); ?></span>
							</p>
						</div>
						<?php
					endif;
				}

				// Display Payment ID if available.
				$payment_id = $order->get_meta( '_jedpay_payment_session_id' );
				if ( $payment_id ) :
					?>
					<div class="jedpay-payment-field">
						<p class="form-field form-field-wide" style="margin: 0; padding: 0;">
							<strong style="display: block; margin-bottom: 4px; color: #555;"><?php esc_html_e( 'Payment ID:', 'jedpay-pg' ); ?></strong>
							<span style="font-family: monospace; font-size: 12px; color: #646970; word-break: break-all;"><?php echo esc_html( $payment_id ); ?></span>
						</p>
					</div>
					<?php
				endif;

				// Display charge ID if available.
				$charge_id = $order->get_meta( '_jedpay_charge_id' );
				if ( $charge_id ) :
					?>
					<div class="jedpay-payment-field">
						<p class="form-field form-field-wide" style="margin: 0; padding: 0;">
							<strong style="display: block; margin-bottom: 4px; color: #555;"><?php esc_html_e( 'Charge ID:', 'jedpay-pg' ); ?></strong>
							<span style="font-family: monospace; font-size: 12px; color: #646970; word-break: break-all;"><?php echo esc_html( $charge_id ); ?></span>
						</p>
					</div>
					<?php
				endif;

				// Display Client Reference ID if available.
				$client_ref_id = $order->get_meta( '_jedpay_client_reference_id' );
				if ( $client_ref_id ) :
					?>
					<div class="jedpay-payment-field">
						<p class="form-field form-field-wide" style="margin: 0; padding: 0;">
							<strong style="display: block; margin-bottom: 4px; color: #555;"><?php esc_html_e( 'Client Reference ID:', 'jedpay-pg' ); ?></strong>
							<span style="font-family: monospace; font-size: 14px; font-weight: 600; color: #2271b1;"><?php echo esc_html( $client_ref_id ); ?></span>
						</p>
					</div>
					<?php
				endif;

				// Display paid timestamp if available.
				$paid_at = $order->get_meta( '_jedpay_paid_at' );
				if ( $paid_at ) :
					?>
					<div class="jedpay-payment-field">
						<p class="form-field form-field-wide" style="margin: 0; padding: 0;">
							<strong style="display: block; margin-bottom: 4px; color: #555;"><?php esc_html_e( 'Paid At:', 'jedpay-pg' ); ?></strong>
							<span style="font-size: 14px; color: #2c3338;"><?php echo esc_html( date_i18n( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), strtotime( $paid_at ) ) ); ?></span>
						</p>
					</div>
					<?php
				endif;
				?>
			</div>
		</div>
	</div>
	<?php
}

/**
 * Plugin activation hook
 */
function jedpay_pg_activate() {
	// Set a flag to flush rewrite rules on next init.
	set_transient( 'jedpay_pg_flush_rewrite_rules', 1, 60 );
}
register_activation_hook( JEDPAY_PG_PLUGIN_FILE, 'jedpay_pg_activate' );

/**
 * Plugin deactivation hook
 */
function jedpay_pg_deactivate() {
	// Set a flag to flush rewrite rules on next init.
	set_transient( 'jedpay_pg_flush_rewrite_rules', 1, 60 );
	wp_clear_scheduled_hook( 'jedpay_pg_check_expired_orders' );
}
register_deactivation_hook( JEDPAY_PG_PLUGIN_FILE, 'jedpay_pg_deactivate' );

/**
 * Flush rewrite rules if needed
 */
function jedpay_pg_maybe_flush_rewrite_rules() {
	if ( get_transient( 'jedpay_pg_flush_rewrite_rules' ) ) {
		jedpay_pg_add_endpoints();
		flush_rewrite_rules();
		delete_transient( 'jedpay_pg_flush_rewrite_rules' );
	}
}
add_action( 'init', 'jedpay_pg_maybe_flush_rewrite_rules', 999 );

/**
 * Display admin notice if WooCommerce is not active
 */
function jedpay_pg_woocommerce_missing_notice() {
	/* translators: Plugin name */
	echo '<div class="error"><p><strong>' . esc_html( 'JEDPay Payment Gateway' ) . '</strong> ' . esc_html( 'requires WooCommerce to be installed and active.' ) . '</p></div>';
}

/**
 * Load plugin text domain for translations
 */
function jedpay_pg_load_textdomain() {
	load_plugin_textdomain( 'jedpay-pg', false, dirname( JEDPAY_PG_PLUGIN_BASENAME ) . '/languages' );
}
add_action( 'init', 'jedpay_pg_load_textdomain', 0 );

/**
 * Add settings link on plugin page
 *
 * @param array $links Plugin action links.
 * @return array
 */
function jedpay_pg_plugin_action_links( $links ) {
	$settings_link = '<a href="' . admin_url( 'admin.php?page=wc-settings&tab=checkout&section=jedpay_qris' ) . '">' . esc_html( 'Settings' ) . '</a>';
	array_unshift( $links, $settings_link );
	return $links;
}
add_filter( 'plugin_action_links_' . JEDPAY_PG_PLUGIN_BASENAME, 'jedpay_pg_plugin_action_links' );

/**
 * Enqueue admin scripts and styles
 */
function jedpay_pg_admin_enqueue_scripts( $hook ) {
	// Only load on WooCommerce settings page.
	if ( 'woocommerce_page_wc-settings' !== $hook ) {
		return;
	}

	wp_enqueue_style(
		'jedpay-pg-admin',
		JEDPAY_PG_PLUGIN_URL . 'assets/css/admin.css',
		array(),
		JEDPAY_PG_VERSION
	);

	wp_enqueue_script(
		'jedpay-pg-admin',
		JEDPAY_PG_PLUGIN_URL . 'assets/js/admin.js',
		array( 'jquery' ),
		JEDPAY_PG_VERSION,
		true
	);

	wp_localize_script(
		'jedpay-pg-admin',
		'jedpayPgAdmin',
		array(
			'ajaxUrl' => admin_url( 'admin-ajax.php' ),
			'nonce'   => wp_create_nonce( 'jedpay_pg_admin' ),
		)
	);
}
add_action( 'admin_enqueue_scripts', 'jedpay_pg_admin_enqueue_scripts' );

/**
 * Enqueue checkout styles
 */
function jedpay_pg_checkout_enqueue_scripts() {
	// Only load on checkout page.
	if ( ! is_checkout() ) {
		return;
	}

	wp_enqueue_style(
		'jedpay-pg-checkout',
		JEDPAY_PG_PLUGIN_URL . 'assets/css/checkout.css',
		array(),
		JEDPAY_PG_VERSION
	);
}
add_action( 'wp_enqueue_scripts', 'jedpay_pg_checkout_enqueue_scripts' );

/**
 * Handle AJAX health check request
 */
function jedpay_pg_ajax_health_check() {
	// Security checks.
	check_ajax_referer( 'jedpay_pg_admin', 'nonce' );

	if ( ! current_user_can( 'manage_woocommerce' ) ) {
		wp_send_json_error( array( 'message' => __( 'Permission denied.', 'jedpay-pg' ) ) );
	}

	// Get gateway settings.
	$gateway_settings = get_option( 'woocommerce_jedpay_qris_settings', array() );
	$merchant_id      = isset( $gateway_settings['merchant_id'] ) ? $gateway_settings['merchant_id'] : '';
	$api_key          = get_option( 'woocommerce_jedpay_qris_settings_api_key', '' );
	$environment      = isset( $gateway_settings['environment'] ) ? $gateway_settings['environment'] : 'staging';

	// Check if force refresh is requested.
	// phpcs:ignore WordPress.Security.NonceVerification.Missing
	$force_refresh = isset( $_POST['force_refresh'] ) && 'true' === sanitize_text_field( wp_unslash( $_POST['force_refresh'] ) );

	// Perform health check.
	$health_checker = new JEDPay_Health_Check( $merchant_id, $api_key, $environment );
	$result         = $health_checker->check( $force_refresh );

	wp_send_json_success( $result );
}

/**
 * Handle AJAX flush token cache request
 */
function jedpay_pg_ajax_flush_token_cache() {
	// Security checks.
	check_ajax_referer( 'jedpay_pg_admin', 'nonce' );

	if ( ! current_user_can( 'manage_woocommerce' ) ) {
		wp_send_json_error( array( 'message' => __( 'Permission denied.', 'jedpay-pg' ) ) );
	}

	// Flush token cache.
	delete_transient( 'jedpay_pg_access_token' );
	delete_transient( 'jedpay_pg_health_check' );

	// Log the action.
	wp_send_json_success( array( 'message' => __( 'Token cache flushed successfully.', 'jedpay-pg' ) ) );
}

/**
 * Add custom endpoints
 */
function jedpay_pg_add_endpoints() {
	add_rewrite_endpoint( 'jedpay-payment', EP_PAGES );
}

/**
 * Add query vars
 *
 * @param array $vars Query vars.
 * @return array
 */
function jedpay_pg_add_query_vars( $vars ) {
	$vars[] = 'jedpay-payment';
	return $vars;
}

/**
 * Handle payment page template
 */
function jedpay_pg_payment_page_template() {
	global $wp_query;

	if ( ! isset( $wp_query->query_vars['jedpay-payment'] ) ) {
		return;
	}

	$order_id = absint( $wp_query->query_vars['jedpay-payment'] );
	// phpcs:ignore WordPress.Security.NonceVerification.Recommended
	$order_key = isset( $_GET['key'] ) ? sanitize_text_field( wp_unslash( $_GET['key'] ) ) : '';

	// Validate order.
	$order = wc_get_order( $order_id );
	if ( ! $order || $order->get_order_key() !== $order_key ) {
		wp_die( esc_html__( 'Invalid order.', 'jedpay-pg' ) );
	}

	// Check if custom page is set.
	$gateway_settings = get_option( 'woocommerce_jedpay_qris_settings', array() );
	$custom_page_id   = isset( $gateway_settings['payment_page_id'] ) ? absint( $gateway_settings['payment_page_id'] ) : 0;

	if ( $custom_page_id ) {
		// Redirect to custom page with order parameters.
		$custom_page_url = get_permalink( $custom_page_id );
		$redirect_url    = add_query_arg(
			array(
				'order_id' => $order_id,
				'key'      => $order_key,
			),
			$custom_page_url
		);
		wp_safe_redirect( $redirect_url );
		exit;
	}

	// Load default template.
	include JEDPAY_PG_PLUGIN_DIR . 'templates/payment-page.php';
	exit;
}

/**
 * Shortcode wrapper functions
 */
function jedpay_pg_payment_page_shortcode( $atts ) {
	return JEDPay_Payment_Shortcodes::payment_page( $atts );
}

function jedpay_pg_payment_qr_shortcode( $atts ) {
	return JEDPay_Payment_Shortcodes::payment_qr( $atts );
}

function jedpay_pg_payment_info_shortcode( $atts ) {
	return JEDPay_Payment_Shortcodes::payment_info( $atts );
}

function jedpay_pg_payment_timer_shortcode( $atts ) {
	return JEDPay_Payment_Shortcodes::payment_timer( $atts );
}

function jedpay_pg_payment_status_shortcode( $atts ) {
	return JEDPay_Payment_Shortcodes::payment_status( $atts );
}

function jedpay_pg_payment_instructions_shortcode( $atts ) {
	return JEDPay_Payment_Shortcodes::payment_instructions( $atts );
}

/**
 * Handle AJAX payment status check
 */
function jedpay_pg_ajax_check_payment_status() {
	// Get order ID and key.
	// phpcs:ignore WordPress.Security.NonceVerification.Missing
	$order_id  = isset( $_POST['order_id'] ) ? absint( $_POST['order_id'] ) : 0;
	// phpcs:ignore WordPress.Security.NonceVerification.Missing
	$order_key = isset( $_POST['order_key'] ) ? sanitize_text_field( wp_unslash( $_POST['order_key'] ) ) : '';

	if ( ! $order_id || ! $order_key ) {
		wp_send_json_error( array( 'message' => __( 'Invalid request.', 'jedpay-pg' ) ) );
	}

	// Validate order.
	$order = wc_get_order( $order_id );
	if ( ! $order || $order->get_order_key() !== $order_key ) {
		wp_send_json_error( array( 'message' => __( 'Invalid order.', 'jedpay-pg' ) ) );
	}

	// Get order status first - if already paid, no need to check API.
	$order_status = $order->get_status();
	$is_paid      = in_array( $order_status, array( 'processing', 'completed' ), true );

	if ( $is_paid ) {
		wp_send_json_success(
			array(
				'is_paid'        => true,
				'payment_status' => 'PAID',
				'order_status'   => $order_status,
				'redirect_url'   => $order->get_checkout_order_received_url(),
			)
		);
	}

	// Get payment session ID.
	$session_id = $order->get_meta( '_jedpay_payment_session_id' );
	if ( ! $session_id ) {
		wp_send_json_error( array( 'message' => __( 'Payment session not found.', 'jedpay-pg' ) ) );
	}

	// Get gateway settings.
	$gateway_settings = get_option( 'woocommerce_jedpay_qris_settings', array() );
	$merchant_id      = isset( $gateway_settings['merchant_id'] ) ? $gateway_settings['merchant_id'] : '';
	$api_key          = get_option( 'woocommerce_jedpay_qris_settings_api_key', '' );
	$debug_mode       = isset( $gateway_settings['debug_mode'] ) && 'yes' === $gateway_settings['debug_mode'];
	$environment      = isset( $gateway_settings['environment'] ) ? $gateway_settings['environment'] : 'staging';

	// Check payment status via API.
	require_once JEDPAY_PG_PLUGIN_DIR . 'includes/class-jedpay-logger.php';
	require_once JEDPAY_PG_PLUGIN_DIR . 'includes/class-jedpay-api-client.php';

	$logger     = new JEDPay_Logger( $debug_mode );
	$api_client = new JEDPay_API_Client( $merchant_id, $api_key, $logger, $environment );
	$result     = $api_client->check_payment_status( $session_id );

	if ( is_wp_error( $result ) ) {
		// If API check fails, fallback to local status.
		wp_send_json_success(
			array(
				'is_paid'        => false,
				'payment_status' => 'REQUIRE_ACTION',
				'order_status'   => $order_status,
				'redirect_url'   => '',
			)
		);
	}

	$payment_data   = $result['data'];
	$payment_status = $payment_data['status'];

	// Only act on final statuses.
	$normalized_payment_status = strtoupper( $payment_status );
	if ( in_array( $normalized_payment_status, array( 'SUCCESS', 'PAID', 'CAPTURED', 'COMPLETED' ), true ) ) {
		// Payment successful!
		$order->update_meta_data( '_jedpay_payment_status', $payment_status );
		$order->save();

		// Determine order status based on product type.
		$new_order_status = 'processing';
		$has_virtual_only = true;

		foreach ( $order->get_items() as $item ) {
			$product = $item->get_product();
			if ( $product && ! $product->is_virtual() && ! $product->is_downloadable() ) {
				$has_virtual_only = false;
				break;
			}
		}

		if ( $has_virtual_only ) {
			$order_status_virtual  = isset( $gateway_settings['order_status_virtual'] ) ? $gateway_settings['order_status_virtual'] : 'completed';
			$new_order_status      = $order_status_virtual;
		} else {
			$order_status_physical = isset( $gateway_settings['order_status_physical'] ) ? $gateway_settings['order_status_physical'] : 'processing';
			$new_order_status      = $order_status_physical;
		}

	$order->payment_complete();
	$order->update_status( $new_order_status, __( 'Payment received via JEDPay QRIS.', 'jedpay-pg' ) );

	wp_send_json_success(
		array(
			'is_paid'        => true,
			'payment_status' => $payment_status,
			'order_status'   => $new_order_status,
			'redirect_url'   => $order->get_checkout_order_received_url(),
		)
	);
} elseif ( 'FAILED' === $payment_status || 'EXPIRED' === $payment_status || 'CANCELLED' === $payment_status ) {
	// Payment failed or expired.
	$order->update_meta_data( '_jedpay_payment_status', $payment_status );
	$order->save();
	$order->update_status( 'failed', sprintf( __( 'Payment %s.', 'jedpay-pg' ), strtolower( $payment_status ) ) );

	wp_send_json_success(
			array(
				'is_paid'        => false,
				'payment_status' => $payment_status,
				'order_status'   => 'failed',
				'redirect_url'   => wc_get_checkout_url(),
				'is_final'       => true,
			)
		);
	} else {
		// Still waiting (REQUIRE_ACTION, WAITING_FOR_USER_ACTION, etc.).
		wp_send_json_success(
			array(
				'is_paid'        => false,
				'payment_status' => $payment_status,
				'order_status'   => $order_status,
				'redirect_url'   => '',
			)
		);
	}
}

/**
 * Handle AJAX cancel order request
 */
function jedpay_pg_ajax_cancel_order() {
	// Get order ID and key.
	// phpcs:ignore WordPress.Security.NonceVerification.Missing
	$order_id  = isset( $_POST['order_id'] ) ? absint( $_POST['order_id'] ) : 0;
	// phpcs:ignore WordPress.Security.NonceVerification.Missing
	$order_key = isset( $_POST['order_key'] ) ? sanitize_text_field( wp_unslash( $_POST['order_key'] ) ) : '';

	if ( ! $order_id || ! $order_key ) {
		wp_send_json_error( array( 'message' => __( 'Invalid request.', 'jedpay-pg' ) ) );
	}

	// Validate order.
	$order = wc_get_order( $order_id );
	if ( ! $order || $order->get_order_key() !== $order_key ) {
		wp_send_json_error( array( 'message' => __( 'Invalid order.', 'jedpay-pg' ) ) );
	}

	// Only cancel if order is pending.
	if ( 'pending' === $order->get_status() ) {
		$order->update_status( 'cancelled', __( 'Order cancelled by customer.', 'jedpay-pg' ) );

		wp_send_json_success(
			array(
				'message'      => __( 'Order cancelled successfully.', 'jedpay-pg' ),
				'redirect_url' => wc_get_checkout_url(),
			)
		);
	} else {
		wp_send_json_error( array( 'message' => __( 'Order cannot be cancelled.', 'jedpay-pg' ) ) );
	}
}

/**
 * Cancel expired orders
 */
function jedpay_pg_cancel_expired_orders() {
	$args = array(
		'status'      => 'pending',
		'limit'       => 100,
		'payment_method' => 'jedpay_qris',
		'date_created' => '>' . ( time() - DAY_IN_SECONDS ),
	);

	$orders = wc_get_orders( $args );

	foreach ( $orders as $order ) {
		$qr_expiry = $order->get_meta( '_jedpay_qr_expiry' );
		
		if ( $qr_expiry ) {
			$expiry_timestamp = strtotime( $qr_expiry );
			$current_time     = current_time( 'timestamp' );
			
			// Cancel if expired.
			if ( $current_time > $expiry_timestamp ) {
				$order->update_status( 'cancelled', __( 'Payment expired.', 'jedpay-pg' ) );
			}
		}
	}
}
