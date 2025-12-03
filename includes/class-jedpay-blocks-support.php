<?php
/**
 * JEDPay Payment Gateway Blocks Support
 *
 * @package JEDPayPaymentGateway
 */

use Automattic\WooCommerce\Blocks\Payments\Integrations\AbstractPaymentMethodType;

defined( 'ABSPATH' ) || exit;

/**
 * JEDPay Payment Gateway Blocks integration
 */
final class JEDPay_Blocks_Support extends AbstractPaymentMethodType {
	/**
	 * Payment method name/id/slug.
	 *
	 * @var string
	 */
	protected $name = 'jedpay_qris';

	/**
	 * Gateway instance.
	 *
	 * @var JEDPay_Payment_Gateway
	 */
	private $gateway;

	/**
	 * Constructor
	 */
	public function initialize() {
		$this->settings = get_option( 'woocommerce_jedpay_qris_settings', array() );
		$gateways       = WC()->payment_gateways->payment_gateways();
		$this->gateway  = isset( $gateways['jedpay_qris'] ) ? $gateways['jedpay_qris'] : null;
	}

	/**
	 * Returns if this payment method should be active.
	 *
	 * @return boolean
	 */
	public function is_active() {
		return ! is_null( $this->gateway ) && 'yes' === $this->gateway->enabled;
	}

	/**
	 * Returns an array of scripts/handles to be registered for this payment method.
	 *
	 * @return array
	 */
	public function get_payment_method_script_handles() {
		$script_url = JEDPAY_PG_PLUGIN_URL . 'assets/js/blocks.js';
		$script_asset_path = JEDPAY_PG_PLUGIN_DIR . 'assets/js/blocks.asset.php';
		$script_asset = file_exists( $script_asset_path )
			? require $script_asset_path
			: array(
				'dependencies' => array(),
				'version'      => JEDPAY_PG_VERSION,
			);

		wp_register_script(
			'jedpay-pg-blocks',
			$script_url,
			$script_asset['dependencies'],
			$script_asset['version'],
			true
		);

		return array( 'jedpay-pg-blocks' );
	}

	/**
	 * Returns an array of key=>value pairs of data made available to the payment methods script.
	 *
	 * @return array
	 */
	public function get_payment_method_data() {
		// Get enabled payment methods.
		$enabled_methods = isset( $this->settings['enabled_methods'] ) && is_array( $this->settings['enabled_methods'] ) ? $this->settings['enabled_methods'] : array();
		$enable_qris     = empty( $enabled_methods ) || in_array( 'qris', $enabled_methods, true );
		$enable_va       = in_array( 'va', $enabled_methods, true );
		$enable_card     = in_array( 'card', $enabled_methods, true );
		$va_banks        = isset( $this->settings['va_banks'] ) && is_array( $this->settings['va_banks'] ) ? $this->settings['va_banks'] : array();

		return array(
			'title'       => $this->gateway ? $this->gateway->get_title() : __( 'JEDPay Payments', 'jedpay-pg' ),
			'description' => $this->gateway ? $this->gateway->get_description() : __( 'Pay with QRIS, Virtual Account (Bank Transfer), or Credit Card.', 'jedpay-pg' ),
			'supports'    => $this->gateway ? array_filter( $this->gateway->supports, array( $this->gateway, 'supports' ) ) : array( 'products' ),
			'enableQRIS'  => $enable_qris,
			'enableVA'    => $enable_va,
			'enableCard'  => $enable_card,
			'vaBanks'     => $va_banks,
			'pluginUrl'   => JEDPAY_PG_PLUGIN_URL,
		);
	}
}
