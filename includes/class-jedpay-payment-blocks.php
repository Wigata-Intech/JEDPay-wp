<?php
/**
 * JEDPay Payment Gutenberg Blocks
 *
 * @package JEDPayPaymentGateway
 */

defined( 'ABSPATH' ) || exit;

/**
 * Register Gutenberg Blocks
 */
class JEDPay_Payment_Blocks {

	/**
	 * Initialize
	 */
	public static function init() {
		add_action( 'init', array( __CLASS__, 'register_blocks' ) );
		add_action( 'enqueue_block_editor_assets', array( __CLASS__, 'enqueue_editor_assets' ) );
	}

	/**
	 * Register all blocks
	 */
	public static function register_blocks() {
		// Check if block registration function exists.
		if ( ! function_exists( 'register_block_type' ) ) {
			return;
		}

		// Register Payment Method Display Block (unified for QR, VA, etc).
		register_block_type(
			'jedpay-pg/payment-method',
			array(
				'render_callback' => array( __CLASS__, 'render_payment_method_block' ),
				'attributes'      => array(
					'alignment' => array(
						'type'    => 'string',
						'default' => 'center',
					),
					'size'      => array(
						'type'    => 'string',
						'default' => 'medium',
					),
				),
			)
		);

		// Register Payment Info Block.
		register_block_type(
			'jedpay-pg/payment-info',
			array(
				'render_callback' => array( __CLASS__, 'render_info_block' ),
				'attributes'      => array(
					'showOrderNumber' => array(
						'type'    => 'boolean',
						'default' => true,
					),
					'showAmount'      => array(
						'type'    => 'boolean',
						'default' => true,
					),
				),
			)
		);

		// Register Timer Block.
		register_block_type(
			'jedpay-pg/payment-timer',
			array(
				'render_callback' => array( __CLASS__, 'render_timer_block' ),
				'attributes'      => array(
					'alignment' => array(
						'type'    => 'string',
						'default' => 'center',
					),
					'showLabel' => array(
						'type'    => 'boolean',
						'default' => true,
					),
				),
			)
		);

		// Register Status Block.
		register_block_type(
			'jedpay-pg/payment-status',
			array(
				'render_callback' => array( __CLASS__, 'render_status_block' ),
				'attributes'      => array(
					'alignment'       => array(
						'type'    => 'string',
						'default' => 'center',
					),
					'backgroundColor' => array(
						'type'    => 'string',
						'default' => '#fff3cd',
					),
					'textColor'       => array(
						'type'    => 'string',
						'default' => '#856404',
					),
					'borderWidth'     => array(
						'type'    => 'number',
						'default' => 1,
					),
					'borderColor'     => array(
						'type'    => 'string',
						'default' => '#ffc107',
					),
				),
			)
		);

		// Register Instructions Block.
		register_block_type(
			'jedpay-pg/payment-instructions',
			array(
				'render_callback' => array( __CLASS__, 'render_instructions_block' ),
				'attributes'      => array(
					'showTitle' => array(
						'type'    => 'boolean',
						'default' => true,
					),
				),
			)
		);

		// Register Complete Payment Page Block.
		register_block_type(
			'jedpay-pg/payment-page',
			array(
				'render_callback' => array( __CLASS__, 'render_payment_page_block' ),
			)
		);
	}

	/**
	 * Enqueue block editor assets
	 */
	public static function enqueue_editor_assets() {
		wp_enqueue_script(
			'jedpay-pg-blocks',
			JEDPAY_PG_PLUGIN_URL . 'assets/js/payment-blocks-editor.js',
			array( 'wp-blocks', 'wp-element', 'wp-editor', 'wp-components', 'wp-i18n', 'wp-block-editor' ),
			JEDPAY_PG_VERSION,
			true
		);

		wp_enqueue_style(
			'jedpay-pg-blocks-editor',
			JEDPAY_PG_PLUGIN_URL . 'assets/css/payment-blocks-editor.css',
			array( 'wp-edit-blocks' ),
			JEDPAY_PG_VERSION
		);
	}

	/**
	 * Get order from URL (helper method)
	 */
	protected static function get_order() {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$order_id = isset( $_GET['order_id'] ) ? absint( $_GET['order_id'] ) : 0;
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$order_key = isset( $_GET['key'] ) ? sanitize_text_field( wp_unslash( $_GET['key'] ) ) : '';

		if ( ! $order_id || ! $order_key ) {
			return false;
		}

		$order = wc_get_order( $order_id );

		if ( ! $order ) {
			return false;
		}

		if ( $order->get_order_key() !== $order_key ) {
			return false;
		}

		$payment_method = $order->get_payment_method();
		if ( 'jedpay_qris' !== $payment_method ) {
			return false;
		}

		return $order;
	}

	/**
	 * Render Payment Method Display Block (QR, VA, etc)
	 */
	public static function render_payment_method_block( $attributes ) {
		$order = self::get_order();

		if ( ! $order ) {
			return '';
		}

		$alignment = isset( $attributes['alignment'] ) ? $attributes['alignment'] : 'center';
		$size      = isset( $attributes['size'] ) ? $attributes['size'] : 'medium';

		// Determine payment method type.
		$payment_method = $order->get_meta( '_jedpay_payment_method' );

		// Default to QRIS for now.
		if ( empty( $payment_method ) ) {
			$payment_method = 'QRIS';
		}

		$align_class = 'align-' . esc_attr( $alignment );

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
					$gen     = new JEDPay_QR_Generator_Local();
					$size_px = ( 'small' === $size ? 200 : ( 'large' === $size ? 360 : 280 ) );
					$res     = $gen->generate_qr_code( $qr_content, $size_px );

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

			// Final fallback: if still empty, try to use qrContent anyway.
			if ( 'content_local' === $qr_source && empty( $img_src ) && ! empty( $qr_content ) ) {
				require_once JEDPAY_PG_PLUGIN_DIR . 'includes/class-jedpay-qr-generator-local.php';
				try {
					$gen     = new JEDPay_QR_Generator_Local();
					$size_px = ( 'small' === $size ? 200 : ( 'large' === $size ? 360 : 280 ) );
					$res     = $gen->generate_qr_code( $qr_content, $size_px );
					if ( isset( $res['success'] ) && true === $res['success'] && ! empty( $res['data_url'] ) ) {
						$img_src = $res['data_url'];
					} else {
						$generation_error = isset( $res['error'] ) ? $res['error'] : 'QR generation failed';
					}
				} catch ( Exception $e ) {
					$generation_error = 'Exception: ' . $e->getMessage();
				}
			}

			// Final logging
			?>
			<div class="jedpay-payment-method qr-method <?php echo esc_attr( $align_class ); ?>">
				<?php if ( $img_src ) : ?>
					<div class="jedpay-qr-wrapper qr-size-<?php echo esc_attr( $size ); ?>">
						<img src="<?php echo esc_attr( $img_src ); ?>" alt="<?php esc_attr_e( 'QRIS Payment Code', 'jedpay-pg' ); ?>" id="jedpay-qr-image" onerror="this.style.display='none'; this.nextElementSibling.style.display='block';" />
						<p style="display:none;"><?php esc_html_e( 'QR code not available', 'jedpay-pg' ); ?></p>
					</div>
				<?php else : ?>
					<p><?php esc_html_e( 'QR code not available', 'jedpay-pg' ); ?></p>
				<?php endif; ?>
			</div>
			<style>
				.jedpay-payment-method { margin: 24px 0; padding: 32px; background: #fff; border-radius: 8px; box-shadow: 0 2px 8px rgba(0,0,0,0.1); }
				.jedpay-payment-method h3 { margin: 0 0 24px 0; font-size: 20px; font-weight: 600; color: #333; }
				.jedpay-qr-wrapper { display: inline-block; background: #f8f9fa; padding: 16px; border-radius: 12px; }
				.jedpay-qr-wrapper img { display: block; border-radius: 8px; }
				.jedpay-qr-wrapper.qr-size-small img { max-width: 200px; height: auto; }
				.jedpay-qr-wrapper.qr-size-medium img { max-width: 280px; height: auto; }
				.jedpay-qr-wrapper.qr-size-large img { max-width: 360px; height: auto; }
				.jedpay-payment-method.align-left { text-align: left; }
				.jedpay-payment-method.align-center { text-align: center; }
				.jedpay-payment-method.align-right { text-align: right; }
			</style>
			<?php
		} elseif ( 'CARD' === $payment_method ) {
			$card_acs_url = $order->get_meta( '_jedpay_card_acs_url' );
			?>
			<div class="jedpay-payment-method card-method <?php echo esc_attr( $align_class ); ?>">
				<h3><?php esc_html_e( 'Credit Card', 'jedpay-pg' ); ?></h3>
				<p><?php esc_html_e( 'You will be redirected to a secure 3DS page to finish payment.', 'jedpay-pg' ); ?></p>
				<?php if ( $card_acs_url ) : ?>
					<a class="button" href="<?php echo esc_url( $card_acs_url ); ?>"><?php esc_html_e( 'Continue to Card Payment', 'jedpay-pg' ); ?></a>
				<?php else : ?>
					<p><?php esc_html_e( 'Payment link is not available. Please refresh or contact support.', 'jedpay-pg' ); ?></p>
				<?php endif; ?>
			</div>
				<style>
					.jedpay-payment-method.card-method { margin: 24px 0; padding: 24px; background: #fff; border-radius: 8px; box-shadow: 0 2px 8px rgba(0,0,0,0.1); text-align: <?php echo esc_attr( $alignment ); ?>; }
					.jedpay-payment-method.card-method h3 { margin: 0 0 12px 0; font-size: 20px; }
					.jedpay-payment-method.card-method .button { margin-top: 12px; }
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

			if ( $va_number ) {
				?>
				<div class="jedpay-payment-method va-method <?php echo esc_attr( $align_class ); ?>">
					<h3><?php esc_html_e( 'Virtual Account Number', 'jedpay-pg' ); ?></h3>
					<?php if ( $bank ) : ?>
						<div class="jedpay-va-bank">
							<?php if ( $bank_logo_url ) : ?>
								<img src="<?php echo esc_url( $bank_logo_url ); ?>" alt="<?php echo esc_attr( $bank ); ?>" class="jedpay-va-bank-logo" />
							<?php endif; ?>
						</div>
					<?php endif; ?>
					<div class="jedpay-va-code">
						<input type="text" readonly value="<?php echo esc_attr( $va_number ); ?>" onclick="this.select();" />
						<button class="jedpay-copy-btn" onclick="navigator.clipboard.writeText('<?php echo esc_js( $va_number ); ?>'); alert('<?php esc_attr_e( 'Copied!', 'jedpay-pg' ); ?>');">
							<?php esc_html_e( 'Copy', 'jedpay-pg' ); ?>
						</button>
					</div>
				</div>
				<style>
					.jedpay-payment-method { margin: 24px 0; padding: 24px; background: #fff; border-radius: 8px; box-shadow: 0 2px 8px rgba(0,0,0,0.1); }
					.jedpay-payment-method h3 { margin: 0 0 16px 0; font-size: 20px; }
					.jedpay-va-bank { display: flex; align-items: center; justify-content: center; gap: 12px; margin-bottom: 12px; font-size: 18px; color: #667eea; font-weight: 600; }
					.jedpay-va-bank-logo { height: 32px; width: auto; max-width: 80px; object-fit: contain; }
					.jedpay-va-code { display: flex; gap: 8px; }
					.jedpay-va-code input { flex: 1; padding: 12px; font-size: 20px; font-weight: 700; letter-spacing: 2px; text-align: center; border: 2px solid #e0e0e0; border-radius: 6px; }
					.jedpay-copy-btn { padding: 12px 24px; background: #667eea; color: #fff; border: none; border-radius: 6px; cursor: pointer; font-weight: 600; }
					.jedpay-copy-btn:hover { background: #5568d3; }
					.jedpay-payment-method.align-left { text-align: left; }
					.jedpay-payment-method.align-center { text-align: center; }
					.jedpay-payment-method.align-right { text-align: right; }
				</style>
				<?php
			}
		}

		return ob_get_clean();
	}

	/**
	 * Render Payment Info Block
	 */
	public static function render_info_block( $attributes ) {
		$show_order_number = isset( $attributes['showOrderNumber'] ) ? $attributes['showOrderNumber'] : true;
		$show_amount       = isset( $attributes['showAmount'] ) ? $attributes['showAmount'] : true;

		$order = self::get_order();

		if ( ! $order ) {
			return '';
		}

		ob_start();
		?>
		<div class="jedpay-payment-info">
			<h3><?php esc_html_e( 'Order Information', 'jedpay-pg' ); ?></h3>
			<?php if ( $show_order_number ) : ?>
				<p>
					<strong><?php esc_html_e( 'Order Number:', 'jedpay-pg' ); ?></strong>
					#<?php echo esc_html( $order->get_order_number() ); ?>
				</p>
			<?php endif; ?>
			<?php if ( $show_amount ) : ?>
				<p>
					<strong><?php esc_html_e( 'Total Amount:', 'jedpay-pg' ); ?></strong>
					<?php echo wp_kses_post( $order->get_formatted_order_total() ); ?>
				</p>
			<?php endif; ?>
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
	 * Render Timer Block
	 */
	public static function render_timer_block( $attributes ) {
		$alignment  = isset( $attributes['alignment'] ) ? $attributes['alignment'] : 'center';
		$show_label = isset( $attributes['showLabel'] ) ? $attributes['showLabel'] : true;
		
		$order = self::get_order();

		if ( ! $order ) {
			return '';
		}

		$qr_expiry        = $order->get_meta( '_jedpay_qr_expiry' );
		$expiry_timestamp = strtotime( $qr_expiry );
		$current_time     = current_time( 'timestamp' );
		$time_remaining   = max( 0, $expiry_timestamp - $current_time );

		$align_class = 'align-' . esc_attr( $alignment );

		ob_start();
		?>
		<div class="jedpay-payment-timer <?php echo esc_attr( $align_class ); ?>">
			<?php if ( $show_label ) : ?>
				<p class="jedpay-timer-label"><?php esc_html_e( 'Time Remaining', 'jedpay-pg' ); ?></p>
			<?php endif; ?>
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
			}
			.jedpay-payment-timer.align-left { text-align: left; }
			.jedpay-payment-timer.align-center { text-align: center; }
			.jedpay-payment-timer.align-right { text-align: right; }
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
	 * Render Status Block
	 */
	public static function render_status_block( $attributes ) {
		$alignment        = isset( $attributes['alignment'] ) ? $attributes['alignment'] : 'center';
		$background_color = isset( $attributes['backgroundColor'] ) ? $attributes['backgroundColor'] : '#fff3cd';
		$text_color       = isset( $attributes['textColor'] ) ? $attributes['textColor'] : '#856404';
		$border_width     = isset( $attributes['borderWidth'] ) ? absint( $attributes['borderWidth'] ) : 1;
		$border_color     = isset( $attributes['borderColor'] ) ? $attributes['borderColor'] : '#ffc107';

		$align_class = 'align-' . esc_attr( $alignment );

		ob_start();
		?>
		<div class="jedpay-payment-status-wrapper <?php echo esc_attr( $align_class ); ?>">
			<div class="jedpay-payment-status pending" id="jedpay-payment-status" 
				style="background-color: <?php echo esc_attr( $background_color ); ?>; color: <?php echo esc_attr( $text_color ); ?>; border: <?php echo esc_attr( $border_width ); ?>px solid <?php echo esc_attr( $border_color ); ?>;">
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
	 * Render Instructions Block
	 */
	public static function render_instructions_block( $attributes ) {
		$order = self::get_order();

		$show_title = isset( $attributes['showTitle'] ) ? $attributes['showTitle'] : true;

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
			<?php if ( $show_title ) : ?>
				<h3><?php esc_html_e( 'How to Pay', 'jedpay-pg' ); ?></h3>
			<?php endif; ?>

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

	/**
	 * Render Payment Page Block
	 */
	public static function render_payment_page_block( $attributes ) {
		return do_shortcode( '[jedpay_payment_page]' );
	}

}

JEDPay_Payment_Blocks::init();
