/**
 * JEDPay Payment Blocks - Gutenberg Editor
 *
 * @package JEDPayPaymentGateway
 */

(function (blocks, element, blockEditor, components, i18n) {
	const { registerBlockType } = blocks;
	const { createElement: el } = element;
	const { InspectorControls, BlockControls, AlignmentToolbar } = blockEditor;
	const { PanelBody, ToggleControl, SelectControl, Icon } = components;
	const { __ } = i18n;

	// Block category
	const blockCategory = 'jedpay-payment';

	// Custom icon for JEDPay blocks
	const jedpayIcon = el('svg', { width: 24, height: 24, viewBox: '0 0 24 24' },
		el('path', { d: 'M12 2L2 7v10c0 5.55 3.84 10.74 9 12 5.16-1.26 9-6.45 9-12V7l-10-5zm0 18c-3.87-.94-7-4.76-7-9V8.3l7-3.11 7 3.11V11c0 4.24-3.13 8.06-7 9z', fill: 'currentColor' })
	);

	/**
	 * Register Payment Method Display Block (Unified for QR/VA/etc)
	 */
	registerBlockType('jedpay-pg/payment-method', {
		title: __('Payment Method Display', 'jedpay-pg'),
		description: __('Display payment method (QR Code for QRIS, VA Number for Virtual Account, etc.)', 'jedpay-pg'),
		icon: jedpayIcon,
		category: 'widgets',
		keywords: [__('payment', 'jedpay-pg'), __('qr', 'jedpay-pg'), __('qris', 'jedpay-pg'), __('va', 'jedpay-pg'), __('virtual account', 'jedpay-pg')],
		attributes: {
			alignment: {
				type: 'string',
				default: 'center'
			},
			size: {
				type: 'string',
				default: 'medium'
			}
		},
		edit: function (props) {
			const { attributes, setAttributes } = props;
			const { alignment, size } = attributes;

			return el('div', { className: props.className },
				el(InspectorControls, {},
					el(PanelBody, { title: __('Display Settings', 'jedpay-pg') },
						el(SelectControl, {
							label: __('Size', 'jedpay-pg'),
							value: size,
							options: [
								{ label: __('Small', 'jedpay-pg'), value: 'small' },
								{ label: __('Medium', 'jedpay-pg'), value: 'medium' },
								{ label: __('Large', 'jedpay-pg'), value: 'large' }
							],
							onChange: function (value) {
								setAttributes({ size: value });
							}
						}),
						el(SelectControl, {
							label: __('Alignment', 'jedpay-pg'),
							value: alignment,
							options: [
								{ label: __('Left', 'jedpay-pg'), value: 'left' },
								{ label: __('Center', 'jedpay-pg'), value: 'center' },
								{ label: __('Right', 'jedpay-pg'), value: 'right' }
							],
							onChange: function (value) {
								setAttributes({ alignment: value });
							}
						})
					)
				),
				el('div', {
					className: 'jedpay-block-preview',
					style: { textAlign: alignment }
				},
					el('div', {
						style: {
							background: '#fff',
							border: '1px solid #e0e0e0',
							borderRadius: '8px',
							padding: '32px',
							display: 'inline-block',
							minWidth: '300px'
						}
					},
						el('h3', { style: { margin: '0 0 24px 0', textAlign: 'center' } }, __('Payment Method', 'jedpay-pg')),
						// QR Code Preview
						el('div', {
							className: 'jedpay-qr-placeholder',
							style: {
								width: size === 'small' ? '200px' : size === 'large' ? '360px' : '280px',
								height: size === 'small' ? '200px' : size === 'large' ? '360px' : '280px',
								background: '#f0f0f0',
								border: '2px dashed #ccc',
								borderRadius: '8px',
								display: 'flex',
								alignItems: 'center',
								justifyContent: 'center',
								flexDirection: 'column',
								padding: '20px',
								margin: '0 auto'
							}
						},
							el(Icon, { icon: 'tickets-alt', size: 48, style: { color: '#999' } }),
							el('p', { style: { margin: '12px 0 0 0', color: '#666', fontSize: '14px', textAlign: 'center' } }, __('QR Code / VA Number', 'jedpay-pg')),
							el('p', { style: { margin: '8px 0 0 0', color: '#999', fontSize: '12px', textAlign: 'center' } }, __('(Auto-detects payment method)', 'jedpay-pg'))
						)
					)
				)
			);
		},
		save: function () {
			return null; // Server-side rendering
		}
	});

	/**
	 * Register Payment Info Block
	 */
	registerBlockType('jedpay-pg/payment-info', {
		title: __('Payment Information', 'jedpay-pg'),
		description: __('Display order number and amount', 'jedpay-pg'),
		icon: jedpayIcon,
		category: 'widgets',
		keywords: [__('payment', 'jedpay-pg'), __('order', 'jedpay-pg'), __('info', 'jedpay-pg')],
		attributes: {
			showOrderNumber: {
				type: 'boolean',
				default: true
			},
			showAmount: {
				type: 'boolean',
				default: true
			}
		},
		edit: function (props) {
			const { attributes, setAttributes } = props;
			const { showOrderNumber, showAmount } = attributes;

			return el('div', { className: props.className },
				el(InspectorControls, {},
					el(PanelBody, { title: __('Display Settings', 'jedpay-pg') },
						el(ToggleControl, {
							label: __('Show Order Number', 'jedpay-pg'),
							checked: showOrderNumber,
							onChange: function (value) {
								setAttributes({ showOrderNumber: value });
							}
						}),
						el(ToggleControl, {
							label: __('Show Amount', 'jedpay-pg'),
							checked: showAmount,
							onChange: function (value) {
								setAttributes({ showAmount: value });
							}
						})
					)
			),
			el('div', {
				className: 'jedpay-block-preview',
				style: {
					background: '#fff',
					border: '1px solid #e0e0e0',
					borderRadius: '8px',
					padding: '24px',
					margin: '24px 0',
					boxShadow: '0 2px 8px rgba(0, 0, 0, 0.1)'
				}
			},
				el('h3', { 
					style: { 
						margin: '0 0 16px 0', 
						fontSize: '20px', 
						fontWeight: '600', 
						color: '#333' 
					} 
				}, __('Order Information', 'jedpay-pg')),
				showOrderNumber && el('p', {
					style: {
						margin: '8px 0',
						fontSize: '14px',
						color: '#666',
						lineHeight: '1.6'
					}
				},
					el('strong', { style: { color: '#333', fontWeight: '600' } }, __('Order Number:', 'jedpay-pg')),
					' #123'
				),
				showAmount && el('p', {
					style: {
						margin: '8px 0',
						fontSize: '14px',
						color: '#666',
						lineHeight: '1.6'
					}
				},
					el('strong', { style: { color: '#333', fontWeight: '600' } }, __('Total Amount:', 'jedpay-pg')),
					' Rp 1.000.000'
				)
			)
			);
		},
		save: function () {
			return null;
		}
	});

	/**
	 * Register Payment Timer Block
	 */
	registerBlockType('jedpay-pg/payment-timer', {
		title: __('Payment Timer', 'jedpay-pg'),
		description: __('Countdown timer for payment expiry', 'jedpay-pg'),
		icon: jedpayIcon,
		category: 'widgets',
		keywords: [__('payment', 'jedpay-pg'), __('timer', 'jedpay-pg'), __('countdown', 'jedpay-pg')],
		attributes: {
			alignment: {
				type: 'string',
				default: 'center'
			},
			showLabel: {
				type: 'boolean',
				default: true
			}
		},
		edit: function (props) {
			const { attributes, setAttributes } = props;
			const { alignment, showLabel } = attributes;

			return el('div', {},
				el(InspectorControls, {},
					el(PanelBody, { title: __('Timer Settings', 'jedpay-pg') },
						el(ToggleControl, {
							label: __('Show Label', 'jedpay-pg'),
							checked: showLabel,
							onChange: function (value) {
								setAttributes({ showLabel: value });
							}
						}),
						el(SelectControl, {
							label: __('Alignment', 'jedpay-pg'),
							value: alignment,
							options: [
								{ label: __('Left', 'jedpay-pg'), value: 'left' },
								{ label: __('Center', 'jedpay-pg'), value: 'center' },
								{ label: __('Right', 'jedpay-pg'), value: 'right' }
							],
							onChange: function (value) {
								setAttributes({ alignment: value });
							}
						})
					)
				),
				el('div', {
					className: 'jedpay-payment-timer-preview',
					style: {
						textAlign: alignment,
						background: '#fff',
						border: '1px solid #e0e0e0',
						borderRadius: '8px',
						padding: '32px',
						margin: '24px 0',
						boxShadow: '0 2px 8px rgba(0, 0, 0, 0.1)',
					}
				},
					showLabel && el('p', { 
						className: 'jedpay-timer-label',
						style: { 
							margin: '0 0 16px 0', 
							fontSize: '14px', 
							color: '#666',
							textTransform: 'uppercase',
							letterSpacing: '1px',
							fontWeight: '500'
						} 
					}, __('Time Remaining', 'jedpay-pg')),
					el('div', {
						className: 'jedpay-countdown',
						style: {
							fontSize: '48px',
							fontWeight: '700',
							color: '#667eea',
							letterSpacing: '2px',
							fontVariantNumeric: 'tabular-nums'
						}
					}, '14:55')
				)
			);
		},
		save: function () {
			return null;
		}
	});

	/**
	 * Register Payment Status Block
	 */
	registerBlockType('jedpay-pg/payment-status', {
		title: __('Payment Status', 'jedpay-pg'),
		description: __('Display current payment status', 'jedpay-pg'),
		icon: jedpayIcon,
		category: 'widgets',
		keywords: [__('payment', 'jedpay-pg'), __('status', 'jedpay-pg')],
		attributes: {
			alignment: {
				type: 'string',
				default: 'center'
			},
			backgroundColor: {
				type: 'string',
				default: '#fff3cd'
			},
			textColor: {
				type: 'string',
				default: '#856404'
			},
			borderWidth: {
				type: 'number',
				default: 1
			},
			borderColor: {
				type: 'string',
				default: '#ffc107'
			}
		},
		edit: function (props) {
			const { attributes, setAttributes } = props;
			const { alignment, backgroundColor, textColor, borderWidth, borderColor } = attributes;

			return el('div', { className: props.className },
				el(InspectorControls, {},
					el(PanelBody, { title: __('Status Settings', 'jedpay-pg') },
						el(SelectControl, {
							label: __('Alignment', 'jedpay-pg'),
							value: alignment,
							options: [
								{ label: __('Left', 'jedpay-pg'), value: 'left' },
								{ label: __('Center', 'jedpay-pg'), value: 'center' },
								{ label: __('Right', 'jedpay-pg'), value: 'right' }
							],
							onChange: function (value) {
								setAttributes({ alignment: value });
							}
						})
					),
					el(PanelBody, { title: __('Color Settings', 'jedpay-pg'), initialOpen: false },
						el('div', { style: { marginBottom: '16px' } },
							el('label', { 
								style: { 
									display: 'block', 
									marginBottom: '8px',
									fontWeight: '500',
									fontSize: '12px'
								} 
							}, __('Background Color', 'jedpay-pg')),
							el('input', {
								type: 'color',
								value: backgroundColor,
								onChange: function (e) {
									setAttributes({ backgroundColor: e.target.value });
								},
								style: {
									width: '100%',
									height: '40px',
									border: '1px solid #ddd',
									borderRadius: '4px',
									cursor: 'pointer'
								}
							}),
							el('div', { 
								style: { 
									marginTop: '8px', 
									fontSize: '11px', 
									color: '#666',
									display: 'flex',
									justifyContent: 'space-between',
									alignItems: 'center'
								} 
							},
								el('span', {}, backgroundColor),
								el('button', {
									className: 'button button-small',
									onClick: function () {
										setAttributes({ backgroundColor: '#fff3cd' });
									},
									style: { fontSize: '11px', padding: '2px 8px' }
								}, __('Reset', 'jedpay-pg'))
							)
						),
						el('div', {},
							el('label', { 
								style: { 
									display: 'block', 
									marginBottom: '8px',
									fontWeight: '500',
									fontSize: '12px'
								} 
							}, __('Text Color', 'jedpay-pg')),
							el('input', {
								type: 'color',
								value: textColor,
								onChange: function (e) {
									setAttributes({ textColor: e.target.value });
								},
								style: {
									width: '100%',
									height: '40px',
									border: '1px solid #ddd',
									borderRadius: '4px',
									cursor: 'pointer'
								}
							}),
							el('div', { 
								style: { 
									marginTop: '8px', 
									fontSize: '11px', 
									color: '#666',
									display: 'flex',
									justifyContent: 'space-between',
									alignItems: 'center'
								} 
							},
								el('span', {}, textColor),
								el('button', {
									className: 'button button-small',
									onClick: function () {
										setAttributes({ textColor: '#856404' });
									},
									style: { fontSize: '11px', padding: '2px 8px' }
								}, __('Reset', 'jedpay-pg'))
							)
						)
					),
					el(PanelBody, { title: __('Border Settings', 'jedpay-pg'), initialOpen: false },
						el('div', { style: { marginBottom: '16px' } },
							el('label', { 
								style: { 
									display: 'block', 
									marginBottom: '8px',
									fontWeight: '500',
									fontSize: '12px'
								} 
							}, __('Border Width (px)', 'jedpay-pg')),
							el('input', {
								type: 'range',
								min: 0,
								max: 10,
								value: borderWidth,
								onChange: function (e) {
									setAttributes({ borderWidth: parseInt(e.target.value) });
								},
								style: {
									width: '100%'
								}
							}),
							el('div', { 
								style: { 
									marginTop: '8px', 
									fontSize: '13px', 
									color: '#666',
									display: 'flex',
									justifyContent: 'space-between',
									alignItems: 'center'
								} 
							},
								el('span', {}, borderWidth + ' px'),
								el('button', {
									className: 'button button-small',
									onClick: function () {
										setAttributes({ borderWidth: 1 });
									},
									style: { fontSize: '11px', padding: '2px 8px' }
								}, __('Reset', 'jedpay-pg'))
							)
						),
						el('div', {},
							el('label', { 
								style: { 
									display: 'block', 
									marginBottom: '8px',
									fontWeight: '500',
									fontSize: '12px'
								} 
							}, __('Border Color', 'jedpay-pg')),
							el('input', {
								type: 'color',
								value: borderColor,
								onChange: function (e) {
									setAttributes({ borderColor: e.target.value });
								},
								style: {
									width: '100%',
									height: '40px',
									border: '1px solid #ddd',
									borderRadius: '4px',
									cursor: 'pointer'
								}
							}),
							el('div', { 
								style: { 
									marginTop: '8px', 
									fontSize: '11px', 
									color: '#666',
									display: 'flex',
									justifyContent: 'space-between',
									alignItems: 'center'
								} 
							},
								el('span', {}, borderColor),
								el('button', {
									className: 'button button-small',
									onClick: function () {
										setAttributes({ borderColor: '#ffc107' });
									},
									style: { fontSize: '11px', padding: '2px 8px' }
								}, __('Reset', 'jedpay-pg'))
							)
						)
					)
				),
				el('div', { 
					className: 'jedpay-block-preview',
					style: { textAlign: alignment }
				},
					el('div', {
						className: 'jedpay-payment-status-preview',
						style: {
							display: 'inline-block',
							padding: '16px 24px',
							background: backgroundColor,
							border: borderWidth + 'px solid ' + borderColor,
							borderRadius: '8px',
							fontWeight: '500',
							fontSize: '14px',
							color: textColor,
							boxShadow: '0 2px 4px rgba(0, 0, 0, 0.1)'
						}
					}, __('Waiting for payment...', 'jedpay-pg'))
				)
			);
		},
		save: function () {
			return null;
		}
	});

	/**
	 * Register Payment Instructions Block
	 */
	registerBlockType('jedpay-pg/payment-instructions', {
		title: __('Payment Instructions', 'jedpay-pg'),
		description: __('Step-by-step payment guide (auto-detects QRIS vs VA)', 'jedpay-pg'),
		icon: jedpayIcon,
		category: 'widgets',
		keywords: [__('payment', 'jedpay-pg'), __('instructions', 'jedpay-pg'), __('guide', 'jedpay-pg'), __('how to', 'jedpay-pg')],
		attributes: {
			showTitle: {
				type: 'boolean',
				default: true
			}
		},
		edit: function (props) {
			const { attributes, setAttributes } = props;
			const { showTitle } = attributes;

			return el('div', { className: props.className },
				el(InspectorControls, {},
					el(PanelBody, { title: __('Display Settings', 'jedpay-pg') },
						el(ToggleControl, {
							label: __('Show Title', 'jedpay-pg'),
							checked: showTitle,
							onChange: function (value) {
								setAttributes({ showTitle: value });
							}
						})
					)
				),
				el('div', {
					className: 'jedpay-block-preview',
					style: {
						background: '#fff',
						border: '1px solid #e0e0e0',
						borderRadius: '8px',
						padding: '24px'
					}
				},
					showTitle && el('h3', { style: { marginTop: 0 } }, __('How to Pay', 'jedpay-pg')),
					el('p', { style: { fontStyle: 'italic', color: '#999', marginBottom: '16px' } }, __('(Instructions adapt to payment method)', 'jedpay-pg')),
					el('ol', {},
						el('li', {}, __('Open your payment app', 'jedpay-pg')),
						el('li', {}, __('Select payment option', 'jedpay-pg')),
						el('li', {}, __('Complete the payment', 'jedpay-pg'))
					)
				)
			);
		},
		save: function () {
			return null;
		}
	});

	/**
	 * Register Complete Payment Page Block
	 */
	registerBlockType('jedpay-pg/payment-page', {
		title: __('Complete Payment Page', 'jedpay-pg'),
		description: __('Full payment interface with all components', 'jedpay-pg'),
		icon: jedpayIcon,
		category: 'widgets',
		keywords: [__('payment', 'jedpay-pg'), __('complete', 'jedpay-pg'), __('all', 'jedpay-pg')],
		edit: function (props) {
			return el('div', { className: props.className },
				el('div', {
					className: 'jedpay-block-preview',
					style: {
						background: '#f8f9fa',
						border: '2px dashed #667eea',
						borderRadius: '8px',
						padding: '40px',
						textAlign: 'center'
					}
				},
					el(Icon, { icon: 'layout', size: 64, style: { color: '#667eea', marginBottom: '16px' } }),
					el('h3', { style: { margin: '0 0 8px 0' } }, __('Complete Payment Page', 'jedpay-pg')),
					el('p', { style: { margin: 0, color: '#666' } }, __('This block includes all payment components', 'jedpay-pg'))
				)
			);
		},
		save: function () {
			return null;
		}
	});

})(
	window.wp.blocks,
	window.wp.element,
	window.wp.blockEditor,
	window.wp.components,
	window.wp.i18n
);
