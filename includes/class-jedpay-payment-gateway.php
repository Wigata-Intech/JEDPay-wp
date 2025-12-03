<?php
/**
 * JEDPay Payment Gateway Class
 *
 * @package JEDPayPaymentGateway
 */

defined( 'ABSPATH' ) || exit;

/**
 * Main payment gateway class
 */
class JEDPay_Payment_Gateway extends WC_Payment_Gateway {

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
	 * Debug mode
	 *
	 * @var bool
	 */
	protected $debug_mode;

	/**
	 * Order status for physical products
	 *
	 * @var string
	 */
	protected $order_status_physical;

	/**
	 * Order status for virtual products
	 *
	 * @var string
	 */
	protected $order_status_virtual;

	/**
	 * Enable Virtual Account
	 *
	 * @var bool
	 */
	protected $enable_va;

	/**
	 * Supported VA banks
	 *
	 * @var array
	 */
	protected $va_banks;

	/**
	 * Enable Credit Card
	 *
	 * @var bool
	 */
	protected $enable_card;

	/**
	 * QR code source for QRIS display
	 *
	 * @var string
	 */
	protected $qris_qr_source;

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
	 */
	public function __construct() {
		$this->id                 = 'jedpay_qris';
		$this->icon               = $this->get_icon_html();
		$this->has_fields         = true;
		$this->method_title       = __( 'JEDPay Payments', 'jedpay-pg' );
		$this->method_description = __( 'Payment Solution for your business', 'jedpay-pg' );
		
		// Declare support for WooCommerce features.
		$this->supports = array(
			'products',
		);

	// Load the settings.
	$this->init_form_fields();
	$this->init_settings();

	// Get enabled payment methods.
	$enabled_methods = $this->get_option( 'enabled_methods', array() );
	if ( ! is_array( $enabled_methods ) ) {
		$enabled_methods = array();
	}

	// If no methods saved yet, default to QRIS enabled
	if ( empty( $enabled_methods ) ) {
		$enabled_methods = array( 'qris' );
		$this->update_option( 'enabled_methods', $enabled_methods );
	}

	// Gateway is enabled if we can load settings properly (regardless of methods selected)
	$this->enabled               = 'yes';
	$this->title                 = $this->get_option( 'title' ) ? $this->get_option( 'title' ) : 'JEDPay Payments';
	$this->description           = $this->get_option( 'description' ) ? $this->get_option( 'description' ) : 'Pay with QRIS, Virtual Account, or Credit Card (3DS redirect).';
	$this->environment           = $this->get_option( 'environment', 'staging' );
	$this->merchant_id           = $this->get_option( 'merchant_id' );
	$this->api_key               = $this->get_option( 'api_key' );
	$this->debug_mode            = 'yes' === $this->get_option( 'debug_mode', 'no' );
	$this->order_status_physical = $this->get_option( 'order_status_physical', 'processing' );
	$this->order_status_virtual  = $this->get_option( 'order_status_virtual', 'completed' );
	$this->enable_va             = in_array( 'va', $enabled_methods, true );
	$this->enable_card           = in_array( 'card', $enabled_methods, true );
	$this->va_banks              = $this->get_option( 'va_banks', array() );
	$this->qris_qr_source        = $this->get_option( 'qris_qr_source', 'provider_url' );
		
		// Force has_fields to true to ensure payment_fields() is called.
		$this->has_fields = true;

		// Initialize logger.
		$this->logger = new JEDPay_Logger( $this->debug_mode );

		// Actions.
		add_action( 'woocommerce_update_options_payment_gateways_' . $this->id, array( $this, 'process_admin_options' ) );
		add_action( 'woocommerce_api_jedpay_qris_callback', array( $this, 'handle_callback' ) );
		add_action( 'admin_notices', array( $this, 'admin_notices' ) );
		add_action( 'woocommerce_rest_checkout_process_payment_with_context', array( $this, 'store_blocks_payment_data' ), 10, 2 );
	}

	/**
	 * Store payment data from Blocks checkout
	 *
	 * @param PaymentContext $context Payment context.
	 * @param PaymentResult  $result Payment result.
	 */
	public function store_blocks_payment_data( $context, &$result ) {
		// Only process for our gateway.
		if ( $this->id !== $context->payment_method ) {
			return;
		}

		$data = $context->payment_data;
		
		if ( isset( $data['jedpay_payment_method'] ) && ! empty( $data['jedpay_payment_method'] ) ) {
			$order = $context->order;
			$order->update_meta_data( '_jedpay_payment_method_temp', sanitize_text_field( $data['jedpay_payment_method'] ) );
			
			if ( isset( $data['jedpay_va_bank'] ) && ! empty( $data['jedpay_va_bank'] ) ) {
				$order->update_meta_data( '_jedpay_va_bank_temp', sanitize_text_field( $data['jedpay_va_bank'] ) );
			}
			
			$order->save();
		}
	}

	/**
	 * Display admin notices
	 */
	public function admin_notices() {
		// Only show on the payment gateway settings page.
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		if ( ! isset( $_GET['page'] ) || 'wc-settings' !== $_GET['page'] ) {
			return;
		}
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		if ( ! isset( $_GET['tab'] ) || 'checkout' !== $_GET['tab'] ) {
			return;
		}
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		if ( ! isset( $_GET['section'] ) || $this->id !== $_GET['section'] ) {
		return;
	}

	// Check if VA is enabled but no banks selected.
		if ( $this->enable_va && empty( $this->va_banks ) ) {
			?>
			<div class="notice notice-warning">
				<p>
					<strong><?php esc_html_e( 'JEDPay Payments:', 'jedpay-pg' ); ?></strong>
					<?php esc_html_e( 'Virtual Account is enabled but no banks are selected. Please select at least one bank to allow customers to use Virtual Account payments.', 'jedpay-pg' ); ?>
				</p>
			</div>
			<?php
		}
	}

	/**
	 * Get payment method icon HTML
	 *
	 * @return string
	 */
	protected function get_icon_html() {
		$qris_icon_url = JEDPAY_PG_PLUGIN_URL . 'assets/img/qris.svg';
		$icons_html = '<span class="payment-method-icon">';
		
		// QRIS icon
		$icons_html .= '<img src="' . esc_url( $qris_icon_url ) . '" alt="QRIS" style="height: 32px; width: auto; max-width: 80px; vertical-align: middle;" />';
		
		$icons_html .= '</span>';
		
		return $icons_html;
	}

	/**
	 * Override default icon rendering to allow custom markup.
	 *
	 * @return string
	 */
	public function get_icon() {
		return apply_filters( 'woocommerce_gateway_icon', $this->get_icon_html(), $this->id );
	}

	/**
	 * Initialize Gateway Settings Form Fields
	 */
	public function init_form_fields() {
		$this->form_fields = array(
			'enabled_methods' => array(
				'title'       => __( 'Available Methods', 'jedpay-pg' ),
				'type'        => 'enabled_methods',
				'description' => '',
				'default'     => array(),
			),
			'environment'     => array(
				'title'       => __( 'Environment', 'jedpay-pg' ),
				'type'        => 'select',
				'description' => __( 'Select the Wigata API environment. Staging is for testing, Production is for live transactions.', 'jedpay-pg' ),
				'default'     => 'staging',
				'desc_tip'    => true,
				'options'     => array(
					'staging'    => __( 'Staging (Testing)', 'jedpay-pg' ),
					'production' => __( 'Production (Live)', 'jedpay-pg' ),
				),
			),
			'title'           => array(
				'title'       => __( 'Title', 'jedpay-pg' ),
				'type'        => 'text',
				'description' => __( 'This controls the title which the user sees during checkout.', 'jedpay-pg' ),
				'default'     => __( 'JEDPay Payments', 'jedpay-pg' ),
				'desc_tip'    => true,
				'placeholder' => __( 'JEDPay Payments', 'jedpay-pg' ),
			),
			'credentials_section'       => array(
				'title'       => __( 'API Credentials', 'jedpay-pg' ),
				'type'        => 'title',
				'description' => __( 'Enter your Wigata Merchant ID and API key.', 'jedpay-pg' ),
			),
			'merchant_id'               => array(
				'title'       => __( 'Merchant ID', 'jedpay-pg' ),
				'type'        => 'text',
				'description' => __( 'Your Wigata Merchant ID (X-Merchant-ID).', 'jedpay-pg' ),
				'default'     => '',
				'desc_tip'    => true,
			),
			'api_key'                   => array(
				'title'       => __( 'API Key', 'jedpay-pg' ),
				'type'        => 'password',
				'description' => __( 'Your Wigata API Key (X-API-Key).', 'jedpay-pg' ),
				'default'     => '',
				'desc_tip'    => true,
			),
			'webhook_url'               => array(
				'title'       => __( 'Webhook URL', 'jedpay-pg' ),
				'type'        => 'webhook_url',
				'description' => __( 'Copy this URL and register it in your Wigata dashboard to receive payment notifications.', 'jedpay-pg' ),
				'desc_tip'    => false,
			),
			'va_section'          => array(
				'title'       => __( 'Virtual Account Settings', 'jedpay-pg' ),
				'type'        => 'title',
				'description' => __( 'Configure the virtual account settings.', 'jedpay-pg' ),
			),
			'va_banks'                  => array(
				'title'       => __( 'Supported Banks', 'jedpay-pg' ),
				'type'        => 'multiselect',
				'class'       => 'wc-enhanced-select',
				'description' => __( 'Select which banks to support for Virtual Account payments. Hold Ctrl (Windows) or Cmd (Mac) to select multiple banks.', 'jedpay-pg' ),
				'default'     => array(),
				'desc_tip'    => false,
				'options'     => array(
					'BCA'     => __( 'BCA', 'jedpay-pg' ),
					'BRI'     => __( 'BRI', 'jedpay-pg' ),
					'MANDIRI' => __( 'Mandiri', 'jedpay-pg' ),
					'PERMATA' => __( 'Permata', 'jedpay-pg' ),
				),
			),
			'qris_section'          => array(
				'title'       => __( 'QRIS Settings', 'jedpay-pg' ),
				'type'        => 'title',
				'description' => __( 'Configure the QRIS settings.', 'jedpay-pg' ),
			),
			'qris_qr_source'           => array(
				'title'       => __( 'QR Code Source (QRIS)', 'jedpay-pg' ),
				'type'        => 'select',
				'description' => __( 'Choose how the QRIS code is displayed. If you choose "Provider image (qrUrl)", the QRIS code will be displayed as an image from the provider. If you choose "Generate from content (qrContent)", the QRIS code will be generated from the content.', 'jedpay-pg' ),
				'default'     => 'provider_url',
				'options'     => array(
					'provider_url'  => __( 'Provider image (qrUrl)', 'jedpay-pg' ),
					'content_local' => __( 'Generate from content (qrContent)', 'jedpay-pg' ),
				),
			),
			'payment_page_section'      => array(
				'title'       => __( 'Payment Page Settings', 'jedpay-pg' ),
				'type'        => 'title',
				'description' => __( 'Configure the payment page. You can use the default template or select a custom page.', 'jedpay-pg' ),
			),
			'payment_page_id'           => array(
				'title'       => __( 'Payment Page', 'jedpay-pg' ),
				'type'        => 'select',
				'description' => __( 'Select a page to use for payment display. Leave empty to use the default template. Add Gutenberg blocks [Payment QR/VA, Payment Status, Payment Timer, Payment Info, Payment Instructions] to customize the page.', 'jedpay-pg' ),
				'default'     => '',
				'options'     => $this->get_pages_options(),
				'desc_tip'    => false,
			),
			'behavior_section'          => array(
				'title'       => __( 'Order Behavior', 'jedpay-pg' ),
				'type'        => 'title',
				'description' => __( 'Configure how orders are handled after successful payment.', 'jedpay-pg' ),
			),
			'order_status_physical'     => array(
				'title'       => __( 'Physical Products Order Status', 'jedpay-pg' ),
				'type'        => 'select',
				'description' => __( 'Order status for physical products after payment.', 'jedpay-pg' ),
				'default'     => 'processing',
				'desc_tip'    => true,
				'options'     => array(
					'processing' => __( 'Processing', 'jedpay-pg' ),
					'completed'  => __( 'Completed', 'jedpay-pg' ),
				),
			),
			'order_status_virtual'      => array(
				'title'       => __( 'Virtual/Downloadable Products Order Status', 'jedpay-pg' ),
				'type'        => 'select',
				'description' => __( 'Order status for virtual/downloadable products after payment.', 'jedpay-pg' ),
				'default'     => 'completed',
				'desc_tip'    => true,
				'options'     => array(
					'processing' => __( 'Processing', 'jedpay-pg' ),
					'completed'  => __( 'Completed', 'jedpay-pg' ),
				),
			),
			'debug_section'             => array(
				'title'       => __( 'Debug Options', 'jedpay-pg' ),
				'type'        => 'title',
				'description' => __( 'Enable debug logging to troubleshoot issues. Sensitive data will be redacted.', 'jedpay-pg' ),
			),
			'debug_mode'                => array(
				'title'       => __( 'Debug Mode', 'jedpay-pg' ),
				'type'        => 'checkbox',
				'label'       => __( 'Enable debug logging', 'jedpay-pg' ),
				'default'     => 'no',
				'description' => sprintf(
					/* translators: %s: logs URL */
					__( 'Log events to %s', 'jedpay-pg' ),
					'<code>WooCommerce &gt; Status &gt; Logs</code>'
				),
			),
			'health_check_section'      => array(
				'title'       => __( 'Service Status', 'jedpay-pg' ),
				'type'        => 'title',
				'description' => '',
			),
			'health_check'              => array(
				'title' => __( 'Health Check', 'jedpay-pg' ),
				'type'  => 'health_check',
			),
		);
	}

	/**
	 * Validate va_banks field
	 *
	 * @param string $key Field key.
	 * @param mixed  $value Field value.
	 * @return array
	 */
	public function validate_va_banks_field( $key, $value ) {
		// Make sure we have an array.
		if ( ! is_array( $value ) ) {
			$value = array();
		}

		// Filter to only allowed banks.
		$allowed_banks = array( 'BCA', 'BRI', 'MANDIRI', 'PERMATA' );
		$value         = array_intersect( $value, $allowed_banks );

		return $value;
	}

	/**
	 * Get pages options for dropdown
	 *
	 * @return array
	 */
	protected function get_pages_options() {
		$pages   = get_pages(
			array(
				'sort_column'  => 'post_title',
				'sort_order'   => 'ASC',
				'hierarchical' => 0,
			)
		);
		$options = array( '' => __( 'Use default template', 'jedpay-pg' ) );

		foreach ( $pages as $page ) {
			$options[ $page->ID ] = $page->post_title;
		}

		return $options;
	}

	/**
	 * Display payment method selection on checkout
	 */
	public function payment_fields() {
		// Check if VA is enabled - simplified check.
		$has_banks = is_array( $this->va_banks ) && ! empty( $this->va_banks );

		$enabled_methods_setting = $this->get_option( 'enabled_methods', array() );
		if ( ! is_array( $enabled_methods_setting ) ) {
			$enabled_methods_setting = array();
		}
		$enable_qris            = empty( $enabled_methods_setting ) || in_array( 'qris', $enabled_methods_setting, true );
		$default_method         = $enable_qris ? 'QRIS' : ( $this->enable_card ? 'CARD' : ( $this->enable_va && $has_banks ? 'VA' : 'QRIS' ) );

		// If we are on the pay-for-order page, lock the payment method to whatever the order already has.
		$locked_order = null;
		$locked_method = '';
		$locked_bank   = '';
		if ( is_wc_endpoint_url( 'order-pay' ) ) {
			$order_id_param = get_query_var( 'order-pay' );
			$locked_order   = $order_id_param ? wc_get_order( absint( $order_id_param ) ) : null;
			if ( $locked_order && $locked_order->get_payment_method() === $this->id ) {
				$locked_method = $locked_order->get_meta( '_jedpay_payment_method', true );
				$locked_bank   = $locked_order->get_meta( '_jedpay_va_bank', true );
				if ( empty( $locked_method ) ) {
					$locked_method = 'QRIS';
				}
			}
		}

		// If locked, output hidden fields and a small notice, skip the interactive chooser.
		if ( $locked_order && $locked_method ) {
			$locked_label = 'QRIS' === $locked_method ? __( 'QRIS', 'jedpay-pg' ) : ( 'VA' === $locked_method ? __( 'Virtual Account', 'jedpay-pg' ) : __( 'Credit Card', 'jedpay-pg' ) );
			?>
			<div class="jedpay-payment-method-selection">
				<p><?php esc_html_e( 'Payment method for this order:', 'jedpay-pg' ); ?> <strong><?php echo esc_html( $locked_label ); ?></strong>
				<?php if ( $locked_bank ) : ?>
					&nbsp;<?php echo esc_html( '(' . $locked_bank . ')' ); ?>
				<?php endif; ?>
				</p>
				<input type="hidden" name="jedpay_payment_method" value="<?php echo esc_attr( $locked_method ); ?>" />
				<?php if ( $locked_bank ) : ?>
					<input type="hidden" name="jedpay_va_bank" value="<?php echo esc_attr( $locked_bank ); ?>" />
				<?php endif; ?>
			</div>
			<?php
			return;
		}
		
		// Always show payment selection if we got here.
		?>
		<div class="jedpay-payment-method-selection">
			<div class="jedpay-payment-options">
				<?php if ( $enable_qris ) : ?>
					<!-- QRIS Option -->
					<div class="jedpay-payment-option">
						<input 
							type="radio" 
							id="jedpay-payment-qris" 
							name="jedpay_payment_method" 
							value="QRIS" 
							<?php checked( 'QRIS', $default_method ); ?> 
							required
						/>
						<label for="jedpay-payment-qris" class="jedpay-payment-option-label">
							<span class="jedpay-radio-indicator" aria-hidden="true"></span>
							<span class="jedpay-payment-option-icon">
								<img src="<?php echo esc_url( JEDPAY_PG_PLUGIN_URL . 'assets/img/qris.svg' ); ?>" alt="QRIS" style="width: 40px; height: 40px; object-fit: contain;" />
							</span>
							<span class="jedpay-payment-option-text">
								<strong><?php esc_html_e( 'QRIS', 'jedpay-pg' ); ?></strong>
								<small><?php esc_html_e( 'Scan QR Code', 'jedpay-pg' ); ?></small>
							</span>
						</label>
					</div>
				<?php endif; ?>

				<!-- Virtual Account Option -->
				<?php if ( $this->enable_va && $has_banks ) : ?>
				<div class="jedpay-payment-option">
					<input 
						type="radio" 
						id="jedpay-payment-va" 
						name="jedpay_payment_method" 
						value="VA"
						<?php checked( 'VA', $default_method ); ?>
					/>
					<label for="jedpay-payment-va" class="jedpay-payment-option-label">
						<span class="jedpay-radio-indicator" aria-hidden="true"></span>
						<span class="jedpay-payment-option-icon">
							<svg width="24" height="24" viewBox="0 0 32 32" fill="none" xmlns="http://www.w3.org/2000/svg">
								<rect width="32" height="32" rx="4" fill="#FEF3E8"/>
								<path d="M6 10H26V12H6V10Z" fill="#E37400"/>
								<path d="M6 14H26V16H6V14Z" fill="#E37400"/>
								<path d="M6 18H16V20H6V18Z" fill="#E37400"/>
								<rect x="6" y="8" width="20" height="16" rx="2" stroke="#E37400" stroke-width="1.5" fill="none"/>
							</svg>
						</span>
						<span class="jedpay-payment-option-text">
							<strong><?php esc_html_e( 'Virtual Account', 'jedpay-pg' ); ?></strong>
							<small><?php esc_html_e( 'Bank Transfer', 'jedpay-pg' ); ?></small>
						</span>
					</label>
				</div>

				<!-- Bank Selection (shown when VA is selected) -->
				<div id="jedpay-va-bank-selection" class="jedpay-bank-selection" style="display: none;">
					<label for="jedpay-va-bank" class="jedpay-bank-label">
						<?php esc_html_e( 'Select Bank', 'jedpay-pg' ); ?> <span class="required">*</span>
					</label>
					<div class="jedpay-bank-options">
						<?php foreach ( $this->va_banks as $bank ) : 
							$bank_name = '';
							$bank_logo = '';
							switch ( $bank ) {
								case 'BCA':
									$bank_name = 'BCA';
									$bank_logo = 'bca.svg';
									break;
								case 'BRI':
									$bank_name = 'BRI';
									$bank_logo = 'briva.svg';
									break;
								case 'MANDIRI':
									$bank_name = 'Mandiri';
									$bank_logo = 'mandiri.svg';
									break;
								case 'PERMATA':
									$bank_name = 'Permata';
									$bank_logo = 'permata.svg';
									break;
								default:
									$bank_name = $bank;
									$bank_logo = '';
							}
							$logo_url = $bank_logo ? JEDPAY_PG_PLUGIN_URL . 'assets/img/' . $bank_logo : '';
						?>
						<div class="jedpay-bank-option">
							<input 
								type="radio" 
								id="jedpay-bank-<?php echo esc_attr( strtolower( $bank ) ); ?>" 
								name="jedpay_va_bank" 
								value="<?php echo esc_attr( $bank ); ?>"
								class="jedpay-bank-radio"
							/>
							<label for="jedpay-bank-<?php echo esc_attr( strtolower( $bank ) ); ?>" class="jedpay-bank-option-label">
								<?php if ( $logo_url ) : ?>
									<img src="<?php echo esc_url( $logo_url ); ?>" alt="<?php echo esc_attr( $bank_name ); ?>" class="jedpay-bank-logo" />
								<?php endif; ?>
								<span class="jedpay-bank-name"><?php echo esc_html( $bank_name ); ?></span>
							</label>
						</div>
						<?php endforeach; ?>
					</div>
				</div>
				<?php endif; ?>

				<!-- Credit Card Option -->
				<?php if ( $this->enable_card ) : ?>
				<div class="jedpay-payment-option">
					<input 
						type="radio" 
						id="jedpay-payment-card" 
						name="jedpay_payment_method" 
						value="CARD"
						<?php checked( 'CARD', $default_method ); ?>
					/>
					<label for="jedpay-payment-card" class="jedpay-payment-option-label">
						<span class="jedpay-radio-indicator" aria-hidden="true"></span>
						<span class="jedpay-payment-option-icon">
							<svg width="24" height="24" viewBox="0 0 32 32" fill="none" xmlns="http://www.w3.org/2000/svg">
								<rect x="4" y="8" width="24" height="16" rx="3" fill="#F0F4FF" stroke="#4B63D3" stroke-width="1.5"/>
								<rect x="7" y="12" width="18" height="2" rx="1" fill="#4B63D3"/>
								<rect x="7" y="18" width="6" height="2" rx="1" fill="#9DAAF2"/>
								<rect x="15" y="18" width="6" height="2" rx="1" fill="#9DAAF2"/>
							</svg>
						</span>
						<span class="jedpay-payment-option-text">
							<strong><?php esc_html_e( 'Credit Card', 'jedpay-pg' ); ?></strong>
							<small><?php esc_html_e( 'Redirect to secure 3DS page', 'jedpay-pg' ); ?></small>
						</span>
					</label>
				</div>
				<?php endif; ?>
			</div>
		</div>

		<style>
			.jedpay-payment-options {
				display: flex;
				flex-direction: column;
				gap: 12px;
			}

			.jedpay-payment-option {
				position: relative;
			}

			.jedpay-payment-option input[type="radio"] {
				position: absolute;
				opacity: 0;
				pointer-events: none;
			}

			.jedpay-payment-option-label {
				display: flex !important;
				align-items: center;
				gap: 12px;
				padding: 14px 16px;
				border: 2px solid #e5e7eb;
				border-radius: 8px;
				background: #fff;
				cursor: pointer;
				transition: all 0.2s ease;
				position: relative;
			}

			.jedpay-radio-indicator {
				width: 20px;
				height: 20px;
				display: block;
				border: 2px solid #d1d5db;
				border-radius: 50%;
				flex-shrink: 0;
				transition: all 0.2s ease;
				background: #fff;
			}

			.jedpay-payment-option input[type="radio"]:checked + .jedpay-payment-option-label {
				border-color: #667eea;
				background: #f8f9ff;
			}

			.jedpay-payment-option input[type="radio"]:checked + .jedpay-payment-option-label .jedpay-radio-indicator {
				border-color: #667eea;
				border-width: 6px;
			}

			.jedpay-payment-option-label:hover {
				border-color: #667eea;
			}

			.jedpay-payment-option-icon {
				display: flex;
				align-items: center;
				flex-shrink: 0;
			}

			.jedpay-payment-option-icon img,
			.jedpay-payment-option-icon svg {
				width: 40px;
				height: 40px;
				object-fit: contain;
				display: block;
			}

			.jedpay-payment-option-icon svg {
				width: 40px;
				height: 40px;
			}

			.jedpay-payment-option-text {
				display: flex;
				flex-direction: column;
				gap: 2px;
				flex: 1;
			}

			.jedpay-payment-option-text strong {
				font-size: 15px;
				font-weight: 600;
				color: #1f2937;
			}

			.jedpay-payment-option-text small {
				font-size: 13px;
				color: #6b7280;
			}

			.jedpay-bank-selection {
				margin-top: 12px;
				padding: 16px;
				background: #f9fafb;
				border-radius: 8px;
			}

			.jedpay-bank-label {
				display: block;
				font-size: 14px;
				font-weight: 600;
				color: #374151;
				margin-bottom: 12px;
			}

			.jedpay-bank-label .required {
				color: #ef4444;
			}

			.jedpay-bank-options {
				display: grid;
				grid-template-columns: repeat(2, 1fr);
				gap: 8px;
			}

			.jedpay-bank-option {
				position: relative;
			}

			.jedpay-bank-option input[type="radio"] {
				position: absolute;
				opacity: 0;
				pointer-events: none;
			}

			.jedpay-bank-option-label {
				display: flex;
				align-items: center;
				justify-content: center;
				gap: 8px;
				padding: 12px;
				border: 2px solid #e5e7eb;
				border-radius: 6px;
				background: #fff;
				font-weight: 600;
				font-size: 14px;
				color: #374151;
				cursor: pointer;
				transition: all 0.2s ease;
			}

			.jedpay-bank-option input[type="radio"]:checked + .jedpay-bank-option-label {
				border-color: #667eea;
				/*background: #667eea;*/
				color: #fff;
			}

			.jedpay-bank-option-label:hover {
				border-color: #667eea;
			}

			.jedpay-bank-logo {
				height: 24px;
				width: auto;
				max-width: 50px;
				object-fit: contain;
				flex-shrink: 0;
			}

			.jedpay-bank-name {
                flex: 1 1 0%;
				text-align: center;
                color: #000000;
			}

			@media (max-width: 480px) {
				.jedpay-bank-options {
					grid-template-columns: 1fr;
				}
			}
		</style>

		<script type="text/javascript">
		jQuery(function($) {
			var vaRadio = $('#jedpay-payment-va');
			var vaBank = $('#jedpay-va-bank-selection');
			var bankRadios = $('input[name="jedpay_va_bank"]');

			function toggleVaBank() {
				if (vaRadio.is(':checked')) {
					vaBank.slideDown(200);
					bankRadios.prop('required', true);
				} else {
					vaBank.slideUp(200);
					bankRadios.prop('required', false);
					bankRadios.prop('checked', false);
				}
			}

			$('input[name="jedpay_payment_method"]').on('change', toggleVaBank);
			toggleVaBank();
		});
		</script>
		<?php
	}

	/**
	 * Generate custom HTML for enabled methods (interactive cards)
	 *
	 * @param string $key Field key.
	 * @param array  $data Field data.
	 * @return string
	 */
	public function generate_enabled_methods_html( $key, $data ) {
		$field_key = $this->get_field_key( $key );
		$value     = $this->get_option( $key, array() );

		// Ensure value is an array.
		if ( ! is_array( $value ) ) {
			$value = array();
		}

		// Check which methods are enabled.
		$qris_enabled = in_array( 'qris', $value, true );
		$va_enabled   = in_array( 'va', $value, true );
		$card_enabled = in_array( 'card', $value, true );

		// Check if VA has banks configured.
		$va_banks = $this->get_option( 'va_banks', array() );
		$va_has_banks = ! empty( $va_banks );

		ob_start();
		?>
		<tr valign="top">
			<th scope="row" class="titledesc">
				<label><?php echo esc_html( $data['title'] ); ?></label>
			</th>
			<td class="forminp">
				<fieldset>
					<div class="jedpay-pg-payment-methods-grid">
						<!-- Hidden inputs for form submission -->
						<?php if ( $qris_enabled ) : ?>
							<input type="hidden" name="<?php echo esc_attr( $field_key ); ?>[]" value="qris" class="enabled-method-qris" />
						<?php endif; ?>
						<?php if ( $va_enabled ) : ?>
							<input type="hidden" name="<?php echo esc_attr( $field_key ); ?>[]" value="va" class="enabled-method-va" />
						<?php endif; ?>
						<?php if ( $card_enabled ) : ?>
							<input type="hidden" name="<?php echo esc_attr( $field_key ); ?>[]" value="card" class="enabled-method-card" />
						<?php endif; ?>

						<!-- QRIS Card -->
						<div class="payment-method-card <?php echo $qris_enabled ? 'enabled' : 'disabled'; ?>" data-method="qris" data-enabled="<?php echo $qris_enabled ? '1' : '0'; ?>">
							<span class="method-icon"><?php echo $qris_enabled ? '✓' : '○'; ?></span>
							<strong><?php esc_html_e( 'QRIS', 'jedpay-pg' ); ?></strong>
							<span class="method-status"><?php echo $qris_enabled ? esc_html__( 'Enabled', 'jedpay-pg' ) : esc_html__( 'Disabled', 'jedpay-pg' ); ?></span>
						</div>

						<!-- Virtual Account Card -->
						<div class="payment-method-card <?php echo $va_enabled ? 'enabled' : 'disabled'; ?>" data-method="va" data-enabled="<?php echo $va_enabled ? '1' : '0'; ?>">
							<span class="method-icon"><?php echo $va_enabled ? '✓' : '○'; ?></span>
							<strong><?php esc_html_e( 'Virtual Account', 'jedpay-pg' ); ?></strong>
							<span class="method-status"><?php echo $va_enabled ? esc_html__( 'Enabled', 'jedpay-pg' ) : esc_html__( 'Disabled', 'jedpay-pg' ); ?></span>
						</div>

						<!-- E-Wallet Card (Coming Soon) -->
						<div class="payment-method-card coming-soon disabled" data-method="ewallet">
							<span class="method-icon">⏸</span>
							<strong><?php esc_html_e( 'E-Wallet', 'jedpay-pg' ); ?></strong>
							<span class="method-status coming-soon-badge"><?php esc_html_e( 'Coming Soon', 'jedpay-pg' ); ?></span>
						</div>

						<!-- Credit Card -->
						<div class="payment-method-card <?php echo $card_enabled ? 'enabled' : 'disabled'; ?>" data-method="card" data-enabled="<?php echo $card_enabled ? '1' : '0'; ?>">
							<span class="method-icon"><?php echo $card_enabled ? '✓' : '○'; ?></span>
							<strong><?php esc_html_e( 'Credit Card', 'jedpay-pg' ); ?></strong>
							<span class="method-status"><?php echo $card_enabled ? esc_html__( 'Enabled', 'jedpay-pg' ) : esc_html__( 'Disabled', 'jedpay-pg' ); ?></span>
						</div>
					</div>
					<?php if ( ! empty( $data['description'] ) ) : ?>
						<p class="description"><?php echo wp_kses_post( $data['description'] ); ?></p>
					<?php endif; ?>
				</fieldset>
			</td>
		</tr>
		<style>
			.jedpay-pg-payment-methods-grid {
				display: grid;
				grid-template-columns: repeat(auto-fill, minmax(280px, 1fr));
				gap: 16px;
				margin: 10px 0;
			}

			.payment-method-card {
				display: flex;
				align-items: center;
				gap: 12px;
				padding: 16px 20px;
				border: 2px solid #e0e0e0;
				border-radius: 8px;
				background: #fff;
				cursor: pointer;
				transition: all 0.2s ease;
				position: relative;
			}

			.payment-method-card:not(.coming-soon):hover {
				border-color: #667eea;
				box-shadow: 0 2px 8px rgba(102, 126, 234, 0.15);
				transform: translateY(-1px);
			}

			.payment-method-card.enabled {
				border-color: #10b981;
				background: #f0fdf4;
			}

			.payment-method-card.coming-soon {
				opacity: 0.5;
				cursor: not-allowed;
				background: #f9fafb;
			}

			.payment-method-card .method-icon {
				font-size: 20px;
				font-weight: bold;
			}

			.payment-method-card.enabled .method-icon {
				color: #10b981;
			}

			.payment-method-card strong {
				flex: 1;
				font-size: 14px;
				font-weight: 600;
				color: #1f2937;
			}

			.payment-method-card .method-status {
				font-size: 12px;
				padding: 4px 12px;
				border-radius: 12px;
				font-weight: 600;
				background: #e5e7eb;
				color: #6b7280;
			}

			.payment-method-card.enabled .method-status {
				background: #10b981;
				color: #fff;
			}

			.payment-method-card .coming-soon-badge {
				background: #fbbf24;
				color: #fff;
			}

			@media (max-width: 768px) {
				.jedpay-pg-payment-methods-grid {
					grid-template-columns: 1fr;
				}
			}
		</style>
		<script>
		jQuery(function($) {
			$('.payment-method-card:not(.coming-soon)').on('click', function() {
				var $card = $(this);
				var method = $card.data('method');
				var isEnabled = $card.data('enabled') === 1;
				var $hiddenInput = $('.enabled-method-' + method);

				// Toggle enabled state
				if (isEnabled) {
					// Disable
					$card.removeClass('enabled').addClass('disabled');
					$card.data('enabled', 0);
					$card.find('.method-icon').text('○');
					$card.find('.method-status').text('<?php esc_html_e( 'Disabled', 'jedpay-pg' ); ?>');
					$hiddenInput.remove();
				} else {
					// Enable
					$card.removeClass('disabled').addClass('enabled');
					$card.data('enabled', 1);
					$card.find('.method-icon').text('✓');
					$card.find('.method-status').text('<?php esc_html_e( 'Enabled', 'jedpay-pg' ); ?>');
					
					// Add hidden input
					var fieldName = '<?php echo esc_js( $field_key ); ?>[]';
					$card.closest('fieldset').prepend('<input type="hidden" name="' + fieldName + '" value="' + method + '" class="enabled-method-' + method + '" />');
				}

				// Mark settings as changed
				$('.woocommerce-save-button').prop('disabled', false);
			});
		});
		</script>
		<?php
		return ob_get_clean();
	}

	/**
	 * Validate enabled methods field
	 *
	 * @param string $key Field key.
	 * @param mixed  $value Field value.
	 * @return array
	 */
	public function validate_enabled_methods_field( $key, $value ) {
		// Make sure we have an array.
		if ( ! is_array( $value ) ) {
			$value = array();
		}

		// Filter to only allowed methods.
		$allowed_methods = array( 'qris', 'va', 'card' );
		$value           = array_intersect( $value, $allowed_methods );

		return $value;
	}

	/**
	 * Generate webhook URL field HTML
	 *
	 * @param string $key Field key.
	 * @param array  $data Field data.
	 * @return string
	 */
	public function generate_webhook_url_html( $key, $data ) {
		$field_key = $this->get_field_key( $key );
		$webhook_url = WC()->api_request_url( 'jedpay_qris_callback' );

		ob_start();
		?>
		<tr valign="top">
			<th scope="row" class="titledesc">
				<label for="<?php echo esc_attr( $field_key ); ?>"><?php echo esc_html( $data['title'] ); ?></label>
			</th>
			<td class="forminp">
				<fieldset>
					<div class="jedpay-webhook-url-container" style="background: #f0f8ff; padding: 15px; border-radius: 5px; border: 2px solid #0073aa;">
						<div style="margin-bottom: 10px;">
							<input 
								type="text" 
								readonly 
								value="<?php echo esc_attr( $webhook_url ); ?>" 
								onclick="this.select();" 
								style="width: 100%; padding: 10px; font-family: monospace; font-size: 13px; background: #fff; border: 1px solid #ccc;"
							/>
						</div>
						<button 
							type="button" 
							class="button button-secondary" 
							onclick="navigator.clipboard.writeText('<?php echo esc_js( $webhook_url ); ?>'); this.innerText='Copied!'; setTimeout(() => { this.innerText='Copy URL'; }, 2000);"
							style="background: #0073aa; color: #fff; border: none; cursor: pointer;"
						>
							<?php esc_html_e( 'Copy URL', 'jedpay-pg' ); ?>
						</button>
					</div>
					<?php if ( ! empty( $data['description'] ) ) : ?>
						<p class="description"><?php echo wp_kses_post( $data['description'] ); ?></p>
					<?php endif; ?>
				</fieldset>
			</td>
		</tr>
		<?php
		return ob_get_clean();
	}

	/**
	 * Generate custom HTML for health check field
	 *
	 * @param string $key Field key.
	 * @param array  $data Field data.
	 * @return string
	 */
	public function generate_health_check_html( $key, $data ) {
		$field_key = $this->get_field_key( $key );

		// Get cached health check data.
		$health_data = get_transient( 'jedpay_pg_health_check' );
		$status      = 'unknown';
		$status_text = __( 'Not checked', 'jedpay-pg' );

		if ( $health_data ) {
			$status      = $health_data['status'];
			$status_text = $health_data['status_text'];
		}

		ob_start();
		?>
		<tr valign="top">
			<th scope="row" class="titledesc">
				<label for="<?php echo esc_attr( $field_key ); ?>"><?php echo esc_html( $data['title'] ); ?></label>
			</th>
			<td class="forminp">
				<fieldset>
					<div id="jedpay-health-check-container">
						<div class="jedpay-health-status">
							<span class="health-badge health-<?php echo esc_attr( $status ); ?>">
								<?php echo esc_html( $status_text ); ?>
							</span>
							<div class="health-actions">
								<button type="button" class="button" id="jedpay-run-health-check">
									<?php esc_html_e( 'Run Health Check', 'jedpay-pg' ); ?>
								</button>
								<button type="button" class="button" id="jedpay-flush-token-cache">
									<?php esc_html_e( 'Flush Token Cache', 'jedpay-pg' ); ?>
								</button>
							</div>
						</div>
						<?php if ( $health_data && isset( $health_data['services'] ) ) : ?>
							<div class="jedpay-health-table">
								<table class="widefat">
									<thead>
										<tr>
											<th><?php esc_html_e( 'Service', 'jedpay-pg' ); ?></th>
											<th><?php esc_html_e( 'Status', 'jedpay-pg' ); ?></th>
										</tr>
									</thead>
									<tbody>
										<?php foreach ( $health_data['services'] as $service => $available ) : ?>
											<tr>
												<td><?php echo esc_html( ucfirst( str_replace( 'Available', '', $service ) ) ); ?></td>
												<td>
													<span class="service-status <?php echo $available ? 'available' : 'unavailable'; ?>">
														<?php echo $available ? '✔' : '✖'; ?>
													</span>
												</td>
											</tr>
										<?php endforeach; ?>
									</tbody>
								</table>
							</div>
						<?php endif; ?>
						<div id="jedpay-health-loading" style="display: none;">
							<span class="spinner is-active"></span>
							<?php esc_html_e( 'Checking service status...', 'jedpay-pg' ); ?>
						</div>
					</div>
				</fieldset>
			</td>
		</tr>
		<?php
		return ob_get_clean();
	}

	/**
	 * Validate payment methods field (no validation needed, display only)
	 *
	 * @param string $key Field key.
	 * @param mixed  $value Field value.
	 * @return string
	 */
	public function validate_payment_methods_field( $key, $value ) {
		return '';
	}

	/**
	 * Validate health check field (no validation needed, display only)
	 *
	 * @param string $key Field key.
	 * @param mixed  $value Field value.
	 * @return string
	 */
	public function validate_webhook_url_field( $key, $value ) {
		return '';
	}

	/**
	 * Validate health check field (dummy field, no actual value saved)
	 *
	 * @param string $key Field key.
	 * @param mixed  $value Field value.
	 * @return string
	 */
	public function validate_health_check_field( $key, $value ) {
		return '';
	}

	/**
	 * Process admin options with security checks
	 *
	 * @return bool
	 */
	public function process_admin_options() {
		// Check user capabilities.
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			wp_die( esc_html__( 'You do not have permission to access this page.', 'jedpay-pg' ) );
		}

		// Verify nonce.
		if ( ! isset( $_POST['_wpnonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['_wpnonce'] ) ), 'woocommerce-settings' ) ) {
			wp_die( esc_html__( 'Security check failed.', 'jedpay-pg' ) );
		}

		// Store API key as non-autoload option.
		if ( isset( $_POST[ $this->get_field_key( 'api_key' ) ] ) ) {
			$api_key = sanitize_text_field( wp_unslash( $_POST[ $this->get_field_key( 'api_key' ) ] ) );
			update_option( $this->get_option_key() . '_api_key', $api_key, false );
			unset( $_POST[ $this->get_field_key( 'api_key' ) ] );
		}

		return parent::process_admin_options();
	}

	/**
	 * Get client secret (stored separately as non-autoload)
	 *
	 * @param string $key Option key.
	 * @param mixed  $empty_value Empty value.
	 * @return mixed
	 */
	public function get_option( $key, $empty_value = null ) {
		if ( 'api_key' === $key ) {
			return get_option( $this->get_option_key() . '_api_key', $empty_value );
		}
		return parent::get_option( $key, $empty_value );
	}

	/**
	 * Process the payment
	 *
	 * @param int $order_id Order ID.
	 * @return array
	 */
	public function process_payment( $order_id ) {
		$order = wc_get_order( $order_id );

		// Validate credentials are set.
		if ( ! $this->are_credentials_set() ) {
			wc_add_notice( __( 'Payment gateway is not properly configured. Please contact the store administrator.', 'jedpay-pg' ), 'error' );
			return array( 'result' => 'fail' );
		}

		// Create API client.
		$api_client = new JEDPay_API_Client( $this->merchant_id, $this->api_key, $this->logger, $this->environment );

		// Get payment method from POST (Classic Checkout or Blocks).
		$payment_method = 'QRIS';
		$va_bank        = '';

		// Check if data comes from Blocks (in order meta).
		if ( $order->meta_exists( '_jedpay_payment_method_temp' ) ) {
			$payment_method = strtoupper( $order->get_meta( '_jedpay_payment_method_temp', true ) );
			$va_bank        = $order->get_meta( '_jedpay_va_bank_temp', true );
			// Clean up temp meta.
			$order->delete_meta_data( '_jedpay_payment_method_temp' );
			$order->delete_meta_data( '_jedpay_va_bank_temp' );
		} elseif ( isset( $_POST['jedpay_payment_method'] ) ) {
			// Classic checkout.
			$payment_method = strtoupper( sanitize_text_field( wp_unslash( $_POST['jedpay_payment_method'] ) ) );
			if ( isset( $_POST['jedpay_va_bank'] ) ) {
				$va_bank = sanitize_text_field( wp_unslash( $_POST['jedpay_va_bank'] ) );
			}
		}

		// Validate VA bank if VA is selected.
		if ( 'VA' === $payment_method ) {
			if ( empty( $va_bank ) ) {
				wc_add_notice( __( 'Please select a bank for Virtual Account payment.', 'jedpay-pg' ), 'error' );
				return array( 'result' => 'fail' );
			}

			// Validate bank is supported.
			if ( ! in_array( $va_bank, $this->va_banks, true ) ) {
				wc_add_notice( __( 'Selected bank is not supported.', 'jedpay-pg' ), 'error' );
				return array( 'result' => 'fail' );
			}
		} elseif ( 'CARD' === $payment_method && ! $this->enable_card ) {
			wc_add_notice( __( 'Credit Card payments are not enabled. Please choose another method.', 'jedpay-pg' ), 'error' );
			return array( 'result' => 'fail' );
		}

		// Store payment method in order meta.
		$order->update_meta_data( '_jedpay_payment_method', $payment_method );
		if ( $va_bank ) {
			$order->update_meta_data( '_jedpay_va_bank', $va_bank );
		}
		$order->save();

		// Prepare payment payload for Wigata API.
		$order_total = (float) $order->get_total();
		$amount      = (int) round( $order_total );
		$payment_method_type = 'QRIS';
		if ( 'VA' === $payment_method ) {
			$payment_method_type = 'VIRTUAL_ACCOUNT';
		} elseif ( 'CARD' === $payment_method ) {
			$payment_method_type = 'CARD';
		}
		$callback_url        = WC()->api_request_url( 'jedpay_qris_callback' );
		$description_name    = trim( wp_strip_all_tags( get_bloginfo( 'name' ) ) );

		// Always use a unique client reference per attempt to avoid collisions when switching methods or retrying.
		$attempt    = (int) $order->get_meta( '_jedpay_payment_attempt', 0 );
		$attempt++;
		$timestamp  = time(); // epoch seconds for uniqueness and traceability.
		$client_reference_id = sprintf( 'JEDPay-%s-%s', $order_id, $timestamp );

		$order->update_meta_data( '_jedpay_payment_attempt', $attempt );
		$order->update_meta_data( '_jedpay_client_reference_id', $client_reference_id );
		$order->save();

		if ( '' === $description_name ) {
			$description_name = 'WooCommerce Store';
		}

		// Keep descriptor short for display on payment apps.
		$description_name = function_exists( 'mb_substr' ) ? mb_substr( $description_name, 0, 40 ) : substr( $description_name, 0, 40 );

		$payment_method_option = array();

		if ( 'VA' === $payment_method ) {
			$payment_method_option = array(
				'bank_code'        => $va_bank,
				'description_name' => $description_name,
			);
		} elseif ( 'CARD' === $payment_method ) {
			$payment_method_option = array(
				'bank_code'        => apply_filters( 'jedpay_pg_default_card_bank_code', '013', $order ),
				'description_name' => $description_name,
			);
		} else {
			$payment_method_option = array(
				'bank_code'        => apply_filters( 'jedpay_pg_default_qris_bank_code', '013', $order ),
				'description_name' => $description_name,
			);
		}

		$payment_method_option = array_filter( $payment_method_option );

		$payment_data = array(
			'client_reference_id' => $client_reference_id,
			'currency'            => $order->get_currency(),
			'amount'              => $amount,
			'payment_method'      => $payment_method_type,
			'callback_url'        => $callback_url,
		);

		if ( ! empty( $payment_method_option ) ) {
			$payment_data['payment_method_option'] = $payment_method_option;
		}

		$payment_data['metadata'] = array(
			'order_id'  => $order_id,
			'order_key' => $order->get_order_key(),
			'site_url'  => get_site_url(),
		);

		if ( $order->get_billing_email() ) {
			$payment_data['metadata']['customer_email'] = sanitize_email( $order->get_billing_email() );
		}

		$normalized_phone = $this->normalize_phone_number( $order->get_billing_phone() );
		if ( ! empty( $normalized_phone ) ) {
			$payment_data['metadata']['customer_phone'] = $normalized_phone;
		}

		// Log outgoing request (debug mode only, sensitive fields already redacted by logger).
		$this->logger->info(
			'Creating payment session',
			array(
				'method'       => $payment_method,
				'va_bank'      => $va_bank,
				'client_ref'   => $client_reference_id,
				'amount'       => $amount,
				'currency'     => $order->get_currency(),
				'order_id'     => $order_id,
				'has_payload'  => ! empty( $payment_data ),
				'attempt'      => $attempt,
			)
		);

		// Create payment session.
		$result = $api_client->create_payment_session( $payment_data );

	// Check for errors.
	if ( is_wp_error( $result ) ) {
		$error_message = $result->get_error_message();
		$error_code    = $result->get_error_code();
		$error_data    = $result->get_error_data();

		$this->logger->error(
			'Payment session creation failed',
			array(
				'error_code'    => $error_code,
				'error_message' => $error_message,
				'order_id'      => $order_id,
				'client_ref'    => $client_reference_id,
				'error_data'    => $error_data,
			)
		);

		$display_message = __( 'Payment initialization failed. Please try again.', 'jedpay-pg' );
		if ( ! empty( $error_message ) ) {
			$display_message = sprintf(
				/* translators: %s: gateway error message */
				__( 'Payment initialization failed: %s', 'jedpay-pg' ),
				$error_message
			);
		}

		wc_add_notice( $display_message, 'error' );
		return array( 'result' => 'fail' );
	}

	// Extract payment session data.
	$session_data = $result['data'];

	$this->logger->info(
		'Payment session created successfully (response)',
		array(
			'client_ref'     => $client_reference_id,
			'order_id'       => $order_id,
		)
	);

	// Log payment session metadata (only if WP_DEBUG is enabled).
	if ( defined( 'WP_DEBUG' ) && WP_DEBUG && isset( $session_data['metadata'] ) ) {
		$this->logger->info(
			'Payment session created successfully',
			array(
				'order_id'    => $order_id,
				'session_id'  => $session_data['id'],
				'metadata'    => $session_data['metadata'],
			)
		);
	}

		$this->update_order_payment_metadata( $order, $session_data );

		$order->save();

		$status_note = __( 'Awaiting QRIS payment', 'jedpay-pg' );
		if ( 'VIRTUAL_ACCOUNT' === $payment_method_type ) {
			$status_note = __( 'Awaiting Virtual Account payment', 'jedpay-pg' );
		} elseif ( 'CARD' === $payment_method_type ) {
			$status_note = __( 'Awaiting card authentication', 'jedpay-pg' );
		}

		$order->update_status( 'pending', $status_note );

		// Reduce stock levels.
		wc_reduce_stock_levels( $order_id );

		// Remove cart.
		WC()->cart->empty_cart();

		// Return success and redirect to payment page (or ACS for card).
		$payment_page_url = add_query_arg( 'key', $order->get_order_key(), wc_get_endpoint_url( 'jedpay-payment', $order_id, wc_get_page_permalink( 'checkout' ) ) );
		if ( 'CARD' === $payment_method_type ) {
			$acs_url = $order->get_meta( '_jedpay_card_acs_url', true );
			if ( ! empty( $acs_url ) ) {
				return array(
					'result'   => 'success',
					'redirect' => esc_url_raw( $acs_url ),
				);
			}
		}

		return array(
			'result'   => 'success',
			'redirect' => $payment_page_url,
		);
	}

	/**
	 * Handle webhook callback from JEDPay
	 */
	public function handle_callback() {
		// Get the raw POST data.
		$raw_post      = file_get_contents( 'php://input' );
		$callback_data = json_decode( $raw_post, true );

		// Log webhook data (only if WP_DEBUG is enabled).
		if ( defined( 'WP_DEBUG' ) && WP_DEBUG ) {
			$this->logger->info( 'Received webhook from JEDPay', $callback_data );
		}

		// Validate webhook data.
		if ( ! $callback_data ) {
			status_header( 400 );
			wp_send_json_error( array( 'message' => 'Invalid webhook data' ) );
			return;
		}

		$event = isset( $callback_data['event'] ) ? $callback_data['event'] : '';
		$data  = isset( $callback_data['data'] ) ? $callback_data['data'] : $callback_data;

		if ( empty( $event ) && isset( $data['status'] ) ) {
			$event = 'PAYMENT.' . strtoupper( $data['status'] );
		}

		// Handle test webhook.
		if ( 'PAYMENT.TEST' === $event ) {
			status_header( 200 );
			wp_send_json_success( array( 'message' => 'Webhook endpoint is working!' ) );
			return;
		}

		// Handle payment status updates.
		if ( in_array( $event, array( 'PAYMENT.PAID', 'PAYMENT.COMPLETED', 'PAYMENT.FAILED', 'PAYMENT.EXPIRED', 'PAYMENT.CANCELLED' ), true ) ) {
			$this->process_payment_webhook( $event, $data );
			return;
		}

		// Unknown event.
		status_header( 200 );
		wp_send_json_success( array( 'message' => 'Event acknowledged but not processed' ) );
	}

	/**
	 * Process payment webhook
	 *
	 * @param string $event Event type.
	 * @param array  $data Webhook data.
	 */
	protected function process_payment_webhook( $event, $data ) {
		// Get order ID from webhook data.
		$order_id = null;
		
		if ( isset( $data['clientReferenceId'] ) ) {
			$order_id = intval( $data['clientReferenceId'] );
		} elseif ( isset( $data['metadata']['order_id'] ) ) {
			$order_id = intval( $data['metadata']['order_id'] );
		}

	if ( ! $order_id ) {
		status_header( 400 );
		wp_send_json_error( array( 'message' => 'Order ID not found' ) );
		return;
	}

	// Get order.
	$order = wc_get_order( $order_id );

	if ( ! $order ) {
		status_header( 404 );
		wp_send_json_error( array( 'message' => 'Order not found' ) );
		return;
	}

	// Verify this order uses our payment gateway.
	if ( $this->id !== $order->get_payment_method() ) {
		status_header( 400 );
		wp_send_json_error( array( 'message' => 'Invalid payment method' ) );
		return;
	}

		$normalized_event  = strtoupper( (string) $event );
		$normalized_status = isset( $data['status'] ) ? strtoupper( $data['status'] ) : '';

		$is_success = in_array( $normalized_event, array( 'PAYMENT.PAID', 'PAYMENT.COMPLETED', 'PAYMENT.SUCCESS' ), true )
			|| in_array( $normalized_status, array( 'PAID', 'COMPLETED', 'SUCCESS' ), true );

		$is_failed = in_array( $normalized_event, array( 'PAYMENT.FAILED', 'PAYMENT.CANCELLED' ), true )
			|| in_array( $normalized_status, array( 'FAILED', 'CANCELLED' ), true );

		$is_expired = in_array( $normalized_event, array( 'PAYMENT.EXPIRED' ), true )
			|| in_array( $normalized_status, array( 'EXPIRED' ), true );

		$payment_method_type = 'Unknown';
		if ( isset( $data['payment_method'] ) ) {
			$payment_method_type = strtoupper( $data['payment_method'] );
		} elseif ( isset( $data['paymentMethod']['type'] ) ) {
			$payment_method_type = strtoupper( $data['paymentMethod']['type'] );
		}

		if ( $is_success ) {
			if ( $order->has_status( array( 'processing', 'completed' ) ) ) {
				status_header( 200 );
				wp_send_json_success( array( 'message' => 'Order already completed' ) );
				return;
			}

			$this->update_order_payment_metadata( $order, $data );

			if ( isset( $data['chargeDetails'][0]['paidAt'] ) ) {
				$order->update_meta_data( '_jedpay_paid_at', sanitize_text_field( $data['chargeDetails'][0]['paidAt'] ) );
			} elseif ( isset( $data['metadata']['paid_at'] ) ) {
				$order->update_meta_data( '_jedpay_paid_at', sanitize_text_field( $data['metadata']['paid_at'] ) );
			}

			$order_status = $this->get_order_completion_status( $order );
			$order->payment_complete();

			$note = sprintf(
				/* translators: 1: Payment method type */
				__( 'Payment completed via JEDPay (%s).', 'jedpay-pg' ),
				$payment_method_type
			);

			$va_meta = array();
			if ( isset( $data['metadata']['virtual_account'] ) ) {
				$va_meta = $data['metadata']['virtual_account'];
			} elseif ( isset( $data['chargeDetails'][0]['virtualAccount'] ) ) {
				$va_meta = $data['chargeDetails'][0]['virtualAccount'];
			}

			if ( ! empty( $va_meta ) ) {
				$note .= sprintf(
					/* translators: 1: Bank code, 2: VA number */
					__( ' Bank: %1$s, VA Number: %2$s', 'jedpay-pg' ),
					isset( $va_meta['bank_code'] ) ? $va_meta['bank_code'] : ( isset( $va_meta['channel'] ) ? $va_meta['channel'] : 'N/A' ),
					isset( $va_meta['account_number'] ) ? $va_meta['account_number'] : ( isset( $va_meta['virtualAccountNumber'] ) ? $va_meta['virtualAccountNumber'] : 'N/A' )
				);
			}

			$order->update_status( $order_status, $note );
			$order->update_meta_data( '_jedpay_payment_completed_at', current_time( 'mysql' ) );
			$order->update_meta_data( '_jedpay_webhook_event', $normalized_event ? $normalized_event : 'PAYMENT.' . $normalized_status );
			$order->save();

			status_header( 200 );
			wp_send_json_success( array( 'message' => 'Payment processed successfully' ) );
			return;
		}

		if ( $is_failed ) {
			if ( isset( $data['status'] ) ) {
				$order->update_meta_data( '_jedpay_payment_status', sanitize_text_field( $data['status'] ) );
			}

			$note = sprintf(
				/* translators: 1: Payment method type */
				__( 'Payment failed via JEDPay (%s).', 'jedpay-pg' ),
				$payment_method_type
			);

			$order->update_status( 'failed', $note );
			$order->update_meta_data( '_jedpay_webhook_event', $normalized_event ? $normalized_event : 'PAYMENT.FAILED' );
			$order->update_meta_data( '_jedpay_payment_failed_at', current_time( 'mysql' ) );
			$order->save();

			status_header( 200 );
			wp_send_json_success( array( 'message' => 'Payment failure recorded' ) );
			return;
		}

		if ( $is_expired ) {
			if ( ! $order->has_status( array( 'processing', 'completed' ) ) ) {
				$note = sprintf(
					/* translators: 1: Payment method type */
					__( 'Payment expired via JEDPay (%s). Customer did not complete payment in time.', 'jedpay-pg' ),
					$payment_method_type
				);

				if ( isset( $data['status'] ) ) {
					$order->update_meta_data( '_jedpay_payment_status', sanitize_text_field( $data['status'] ) );
				}

				$order->update_status( 'cancelled', $note );
				$order->update_meta_data( '_jedpay_webhook_event', $normalized_event ? $normalized_event : 'PAYMENT.EXPIRED' );
				$order->update_meta_data( '_jedpay_payment_expired_at', current_time( 'mysql' ) );
				$order->save();
			}

			status_header( 200 );
			wp_send_json_success( array( 'message' => 'Payment expiration recorded' ) );
			return;
		}

		status_header( 200 );
		wp_send_json_success( array( 'message' => 'Event acknowledged' ) );
	}

	/**
	 * Get order completion status based on product type
	 *
	 * @param WC_Order $order Order object.
	 * @return string Order status (processing or completed).
	 */
	protected function get_order_completion_status( $order ) {
		// Check if order contains only virtual/downloadable products.
		$is_virtual = true;

		foreach ( $order->get_items() as $item ) {
			$product = $item->get_product();
			if ( $product && ! $product->is_virtual() && ! $product->is_downloadable() ) {
				$is_virtual = false;
				break;
			}
		}

		return $is_virtual ? $this->order_status_virtual : $this->order_status_physical;
	}

	/**
	 * Update order payment metadata from API payload
	 *
	 * @param WC_Order $order Order object.
	 * @param array    $payload API response payload.
	 */
	protected function update_order_payment_metadata( $order, $payload ) {
		if ( ! $order instanceof WC_Order || empty( $payload ) || ! is_array( $payload ) ) {
			return;
		}

		if ( isset( $payload['id'] ) ) {
			$order->update_meta_data( '_jedpay_payment_session_id', sanitize_text_field( $payload['id'] ) );
		}

		if ( isset( $payload['status'] ) ) {
			$order->update_meta_data( '_jedpay_payment_status', sanitize_text_field( $payload['status'] ) );
		}

		$expiry_value = '';
		if ( isset( $payload['expired_at'] ) ) {
			$expiry_value = $payload['expired_at'];
		} elseif ( isset( $payload['expiryAt'] ) ) {
			$expiry_value = $payload['expiryAt'];
		}

		if ( ! empty( $expiry_value ) ) {
			$order->update_meta_data( '_jedpay_payment_expiry', sanitize_text_field( $expiry_value ) );
			$order->update_meta_data( '_jedpay_qr_expiry', sanitize_text_field( $expiry_value ) );
		}

		if ( isset( $payload['client_reference_id'] ) ) {
			$order->update_meta_data( '_jedpay_client_reference_id', sanitize_text_field( $payload['client_reference_id'] ) );
		} elseif ( isset( $payload['clientReferenceId'] ) ) {
			$order->update_meta_data( '_jedpay_client_reference_id', sanitize_text_field( $payload['clientReferenceId'] ) );
		}

		$qr_data = array();
		if ( isset( $payload['metadata']['qris'] ) && is_array( $payload['metadata']['qris'] ) ) {
			$qr_data = $payload['metadata']['qris'];
		} elseif ( isset( $payload['chargeDetails'][0]['qr'] ) ) {
			$qr_data = $payload['chargeDetails'][0]['qr'];
		}

		if ( ! empty( $qr_data ) ) {
			if ( isset( $qr_data['qr_content'] ) && ! empty( $qr_data['qr_content'] ) ) {
				$order->update_meta_data( '_jedpay_qr_content', $qr_data['qr_content'] );
			} elseif ( isset( $qr_data['qrContent'] ) && ! empty( $qr_data['qrContent'] ) ) {
				$order->update_meta_data( '_jedpay_qr_content', $qr_data['qrContent'] );
			}

			if ( isset( $qr_data['qr_url'] ) && ! empty( $qr_data['qr_url'] ) ) {
				$order->update_meta_data( '_jedpay_qr_url', esc_url_raw( $qr_data['qr_url'] ) );
			} elseif ( isset( $qr_data['qrUrl'] ) && ! empty( $qr_data['qrUrl'] ) ) {
				$order->update_meta_data( '_jedpay_qr_url', esc_url_raw( $qr_data['qrUrl'] ) );
			}

			if ( isset( $qr_data['qr_data_uri'] ) && ! empty( $qr_data['qr_data_uri'] ) ) {
				$order->update_meta_data( '_jedpay_qr_data_uri', $qr_data['qr_data_uri'] );
			}
		}

		// Fallback: some responses may include QR fields at the root level.
		if ( empty( $order->get_meta( '_jedpay_qr_url', true ) ) ) {
			if ( isset( $payload['qr_url'] ) && ! empty( $payload['qr_url'] ) ) {
				$order->update_meta_data( '_jedpay_qr_url', esc_url_raw( $payload['qr_url'] ) );
			} elseif ( isset( $payload['qrUrl'] ) && ! empty( $payload['qrUrl'] ) ) {
				$order->update_meta_data( '_jedpay_qr_url', esc_url_raw( $payload['qrUrl'] ) );
			} elseif ( isset( $payload['qr_image_url'] ) && ! empty( $payload['qr_image_url'] ) ) {
				$order->update_meta_data( '_jedpay_qr_url', esc_url_raw( $payload['qr_image_url'] ) );
			} elseif ( isset( $payload['qrImageUrl'] ) && ! empty( $payload['qrImageUrl'] ) ) {
				$order->update_meta_data( '_jedpay_qr_url', esc_url_raw( $payload['qrImageUrl'] ) );
			}
		}

		if ( empty( $order->get_meta( '_jedpay_qr_content', true ) ) ) {
			if ( isset( $payload['qr_content'] ) && ! empty( $payload['qr_content'] ) ) {
				$order->update_meta_data( '_jedpay_qr_content', $payload['qr_content'] );
			} elseif ( isset( $payload['qrContent'] ) && ! empty( $payload['qrContent'] ) ) {
				$order->update_meta_data( '_jedpay_qr_content', $payload['qrContent'] );
			}
		}

		$va_data = array();
		if ( isset( $payload['metadata']['virtual_account'] ) && is_array( $payload['metadata']['virtual_account'] ) ) {
			$va_data = $payload['metadata']['virtual_account'];
		} elseif ( isset( $payload['chargeDetails'][0]['virtualAccount'] ) ) {
			$va_data = $payload['chargeDetails'][0]['virtualAccount'];
		}

		if ( ! empty( $va_data ) ) {
			if ( isset( $va_data['account_number'] ) ) {
				$order->update_meta_data( '_jedpay_va_number', sanitize_text_field( $va_data['account_number'] ) );
			} elseif ( isset( $va_data['virtualAccountNumber'] ) ) {
				$order->update_meta_data( '_jedpay_va_number', sanitize_text_field( $va_data['virtualAccountNumber'] ) );
			}

			if ( isset( $va_data['bank_code'] ) ) {
				$order->update_meta_data( '_jedpay_va_channel', sanitize_text_field( $va_data['bank_code'] ) );
			} elseif ( isset( $va_data['channel'] ) ) {
				$order->update_meta_data( '_jedpay_va_channel', sanitize_text_field( $va_data['channel'] ) );
			}

			if ( isset( $va_data['account_name'] ) ) {
				$order->update_meta_data( '_jedpay_va_name', sanitize_text_field( $va_data['account_name'] ) );
			} elseif ( isset( $va_data['virtualAccountName'] ) ) {
				$order->update_meta_data( '_jedpay_va_name', sanitize_text_field( $va_data['virtualAccountName'] ) );
			}
		}

		if ( isset( $payload['transactions']['transactions'][0]['id'] ) ) {
			$order->update_meta_data( '_jedpay_charge_id', sanitize_text_field( $payload['transactions']['transactions'][0]['id'] ) );
		} elseif ( isset( $payload['chargeDetails'][0]['id'] ) ) {
			$order->update_meta_data( '_jedpay_charge_id', sanitize_text_field( $payload['chargeDetails'][0]['id'] ) );
		}

		$card_data = array();
		if ( isset( $payload['metadata']['card'] ) && is_array( $payload['metadata']['card'] ) ) {
			$card_data = $payload['metadata']['card'];
		}

		if ( ! empty( $card_data ) ) {
			if ( isset( $card_data['acs_url'] ) && ! empty( $card_data['acs_url'] ) ) {
				$order->update_meta_data( '_jedpay_card_acs_url', esc_url_raw( $card_data['acs_url'] ) );
			} elseif ( isset( $card_data['acsUrl'] ) && ! empty( $card_data['acsUrl'] ) ) {
				$order->update_meta_data( '_jedpay_card_acs_url', esc_url_raw( $card_data['acsUrl'] ) );
			}
		}
	}

	/**
	 * Normalize phone number for Indonesian format
	 *
	 * @param string $phone Raw phone number.
	 * @return string Normalized phone number (e.g., "81234567890").
	 */
	protected function normalize_phone_number( $phone ) {
		// Remove all non-numeric characters.
		$phone = preg_replace( '/[^0-9]/', '', $phone );

		// Remove leading zeros.
		$phone = ltrim( $phone, '0' );

		// If starts with 62 (Indonesia country code), remove it.
		if ( substr( $phone, 0, 2 ) === '62' ) {
			$phone = substr( $phone, 2 );
		}

		return $phone;
	}

	/**
	 * Check if all required credentials are set
	 *
	 * @return bool
	 */
	public function are_credentials_set() {
		return ! empty( $this->merchant_id ) && ! empty( $this->api_key );
	}

	/**
	 * Check if this gateway is available for use
	 *
	 * @return bool
	 */
	public function is_available() {
		return parent::is_available();
	}

	/**
	 * Admin options
	 */
	public function admin_options() {
		if ( ! $this->are_credentials_set() ) {
			echo '<div class="notice notice-warning"><p>';
			echo esc_html__( 'Please configure your Wigata API credentials to enable JEDPay QRIS payments.', 'jedpay-pg' );
			echo '</p></div>';
		}

		parent::admin_options();
	}
}
