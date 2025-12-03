/**
 * JEDPay Payment Gateway - WooCommerce Blocks Integration
 */
const { registerPaymentMethod } = window.wc.wcBlocksRegistry;
const { createElement } = window.wp.element;
const { useState, useEffect } = window.wp.element;
const { getSetting } = window.wc.wcSettings;

const settings = getSetting('jedpay_qris_data', {});

// QRIS Icon
const QrisIcon = () => {
	const qrisIconUrl = settings.pluginUrl + 'assets/img/qris.svg';
	return createElement(
		'img',
		{
			src: qrisIconUrl,
			alt: 'QRIS',
			style: {
				width: '40px',
				height: '40px',
				objectFit: 'contain'
			}
		}
	);
};

// VA Icon SVG
const VaIcon = () => createElement(
	'svg',
	{ width: '40', height: '40', viewBox: '0 0 32 32', fill: 'none', xmlns: 'http://www.w3.org/2000/svg' },
	createElement('rect', { width: '32', height: '32', rx: '4', fill: '#FEF3E8' }),
	createElement('path', { d: 'M6 10H26V12H6V10Z', fill: '#E37400' }),
	createElement('path', { d: 'M6 14H26V16H6V14Z', fill: '#E37400' }),
	createElement('path', { d: 'M6 18H16V20H6V18Z', fill: '#E37400' }),
	createElement('rect', { x: '6', y: '8', width: '20', height: '16', rx: '2', stroke: '#E37400', strokeWidth: '1.5', fill: 'none' })
);

const CardIcon = () => createElement(
	'svg',
	{ width: '40', height: '40', viewBox: '0 0 32 32', fill: 'none', xmlns: 'http://www.w3.org/2000/svg' },
	createElement('rect', { x: '4', y: '8', width: '24', height: '16', rx: '3', fill: '#F0F4FF', stroke: '#4B63D3', strokeWidth: '1.5' }),
	createElement('rect', { x: '7', y: '12', width: '18', height: '2', rx: '1', fill: '#4B63D3' }),
	createElement('rect', { x: '7', y: '18', width: '6', height: '2', rx: '1', fill: '#9DAAF2' }),
	createElement('rect', { x: '15', y: '18', width: '6', height: '2', rx: '1', fill: '#9DAAF2' })
);

const Content = (props) => {
	const { eventRegistration, emitResponse } = props;
	const { onPaymentSetup } = eventRegistration;

	const hasQRIS = settings.enableQRIS !== false;
	const hasVA = settings.enableVA && settings.vaBanks && settings.vaBanks.length > 0;
	const hasCard = !!settings.enableCard;
	const defaultMethod = hasQRIS ? 'QRIS' : (hasCard ? 'CARD' : (hasVA ? 'VA' : 'QRIS'));

	const [paymentMethod, setPaymentMethod] = useState(defaultMethod);
	const [selectedBank, setSelectedBank] = useState('');

	useEffect(() => {
		const unsubscribe = onPaymentSetup(() => {
			if (paymentMethod === 'VA' && !selectedBank && settings.enableVA && settings.vaBanks && settings.vaBanks.length > 0) {
				return {
					type: emitResponse.responseTypes.ERROR,
					message: 'Please select a bank for Virtual Account payment.',
				};
			}

			return {
				type: emitResponse.responseTypes.SUCCESS,
				meta: {
					paymentMethodData: {
						jedpay_payment_method: paymentMethod,
						jedpay_va_bank: selectedBank,
					},
				},
			};
		});

		return unsubscribe;
	}, [paymentMethod, selectedBank, onPaymentSetup, emitResponse]);

	// Bank logo mapping
	const bankLogos = {
		'BCA': 'bca.svg',
		'BRI': 'briva.svg',
		'MANDIRI': 'mandiri.svg',
		'PERMATA': 'permata.svg'
	};

	const getBankLogoUrl = (bank) => {
		const logo = bankLogos[bank];
		return logo ? settings.pluginUrl + 'assets/img/' + logo : '';
	};

	return createElement(
		'div',
		{ className: 'jedpay-blocks-payment-method' },
		
		// Payment options container
		createElement('div', { className: 'jedpay-payment-options', style: { display: 'flex', flexDirection: 'column', gap: '12px' } },
			
			hasQRIS ? createElement('div', {
				className: 'jedpay-payment-option',
				style: { position: 'relative' }
			},
				createElement('input', {
					type: 'radio',
					id: 'jedpay-blocks-qris',
					name: 'jedpay_blocks_payment_method',
					value: 'QRIS',
					checked: paymentMethod === 'QRIS',
					onChange: () => {
						setPaymentMethod('QRIS');
						setSelectedBank('');
					},
					style: { position: 'absolute', opacity: 0, pointerEvents: 'none' }
				}),
				createElement('label', {
					htmlFor: 'jedpay-blocks-qris',
					className: 'jedpay-payment-option-label' + (paymentMethod === 'QRIS' ? ' active' : ''),
					style: {
						display: 'flex',
						alignItems: 'center',
						gap: '12px',
						padding: '14px 16px',
						border: paymentMethod === 'QRIS' ? '2px solid #667eea' : '2px solid #e5e7eb',
						borderRadius: '8px',
						background: paymentMethod === 'QRIS' ? '#f8f9ff' : '#fff',
						cursor: 'pointer',
						transition: 'all 0.2s ease'
					}
				},
					// Radio circle
					createElement('span', {
						style: {
							width: '20px',
							height: '20px',
							border: paymentMethod === 'QRIS' ? '6px solid #667eea' : '2px solid #d1d5db',
							borderRadius: '50%',
							flexShrink: 0,
							transition: 'all 0.2s ease',
							background: '#fff'
						}
					}),
					// Icon
					createElement('span', { className: 'jedpay-payment-option-icon', style: { display: 'flex', alignItems: 'center', flexShrink: 0 } }, QrisIcon()),
					// Text
					createElement('span', { className: 'jedpay-payment-option-text', style: { display: 'flex', flexDirection: 'column', gap: '2px', flex: 1 } },
						createElement('strong', { style: { fontSize: '15px', fontWeight: '600', color: '#1f2937' } }, 'QRIS'),
						createElement('small', { style: { fontSize: '13px', color: '#6b7280' } }, 'Scan QR Code')
					)
				)
			) : null,

			// VA Option (if enabled)
			hasVA ? createElement('div', {
				className: 'jedpay-payment-option',
				style: { position: 'relative' }
			},
				createElement('input', {
					type: 'radio',
					id: 'jedpay-blocks-va',
					name: 'jedpay_blocks_payment_method',
					value: 'VA',
					checked: paymentMethod === 'VA',
					onChange: () => setPaymentMethod('VA'),
					style: { position: 'absolute', opacity: 0, pointerEvents: 'none' }
				}),
				createElement('label', {
					htmlFor: 'jedpay-blocks-va',
					className: 'jedpay-payment-option-label' + (paymentMethod === 'VA' ? ' active' : ''),
					style: {
						display: 'flex',
						alignItems: 'center',
						gap: '12px',
						padding: '14px 16px',
						border: paymentMethod === 'VA' ? '2px solid #667eea' : '2px solid #e5e7eb',
						borderRadius: '8px',
						background: paymentMethod === 'VA' ? '#f8f9ff' : '#fff',
						cursor: 'pointer',
						transition: 'all 0.2s ease'
					}
				},
					// Radio circle
					createElement('span', {
						style: {
							width: '20px',
							height: '20px',
							border: paymentMethod === 'VA' ? '6px solid #667eea' : '2px solid #d1d5db',
							borderRadius: '50%',
							flexShrink: 0,
							transition: 'all 0.2s ease',
							background: '#fff'
						}
					}),
					// Icon
					createElement('span', { className: 'jedpay-payment-option-icon', style: { display: 'flex', alignItems: 'center', flexShrink: 0 } }, VaIcon()),
					// Text
					createElement('span', { className: 'jedpay-payment-option-text', style: { display: 'flex', flexDirection: 'column', gap: '2px', flex: 1 } },
						createElement('strong', { style: { fontSize: '15px', fontWeight: '600', color: '#1f2937' } }, 'Virtual Account'),
						createElement('small', { style: { fontSize: '13px', color: '#6b7280' } }, 'Bank Transfer')
					)
				)
			) : null,

			// Bank selection (shown when VA is selected)
			paymentMethod === 'VA' && hasVA ? createElement('div', {
				className: 'jedpay-bank-selection',
				style: {
					marginTop: '0',
					padding: '16px',
					background: '#f9fafb',
					borderRadius: '8px'
				}
			},
				createElement('label', {
					className: 'jedpay-bank-label',
					style: {
						display: 'block',
						fontSize: '14px',
						fontWeight: '600',
						color: '#374151',
						marginBottom: '12px'
					}
				}, 'Select Bank ', createElement('span', { style: { color: '#ef4444' } }, '*')),
				createElement('div', {
					className: 'jedpay-bank-options',
					style: {
						display: 'grid',
						gridTemplateColumns: 'repeat(2, 1fr)',
						gap: '8px'
					}
				},
					...settings.vaBanks.map(bank => {
						const logoUrl = getBankLogoUrl(bank);
						return createElement('div', {
							key: bank,
							className: 'jedpay-bank-option',
							style: { position: 'relative' }
						},
							createElement('input', {
								type: 'radio',
								id: `jedpay-blocks-bank-${bank.toLowerCase()}`,
								name: 'jedpay_blocks_va_bank',
								value: bank,
								checked: selectedBank === bank,
								onChange: () => setSelectedBank(bank),
								style: { position: 'absolute', opacity: 0, pointerEvents: 'none' }
							}),
							createElement('label', {
								htmlFor: `jedpay-blocks-bank-${bank.toLowerCase()}`,
								className: 'jedpay-bank-option-label',
								style: {
									display: 'flex',
									alignItems: 'center',
									justifyContent: 'center',
									gap: '8px',
									padding: '12px',
									border: selectedBank === bank ? '2px solid #667eea' : '2px solid #e5e7eb',
									borderRadius: '6px',
									fontWeight: '600',
									fontSize: '14px',
									color: selectedBank === bank ? '#000000' : '#374151',
									cursor: 'pointer',
									transition: 'all 0.2s ease'
								}
							}, 
								logoUrl ? createElement('img', {
									src: logoUrl,
									alt: bank,
									style: {
										height: '24px',
										width: 'auto',
										maxWidth: '50px',
										objectFit: 'contain',
										flexShrink: 0
									}
								}) : null,
								createElement('span', {
									style: {
										flex: 1,
										textAlign: 'center'
									}
								}, bank)
							)
						);
					})
				)
			) : null

			,

			// Card Option (if enabled)
			hasCard ? createElement('div', {
				className: 'jedpay-payment-option',
				style: { position: 'relative' }
			},
				createElement('input', {
					type: 'radio',
					id: 'jedpay-blocks-card',
					name: 'jedpay_blocks_payment_method',
					value: 'CARD',
					checked: paymentMethod === 'CARD',
					onChange: () => {
						setPaymentMethod('CARD');
						setSelectedBank('');
					},
					style: { position: 'absolute', opacity: 0, pointerEvents: 'none' }
				}),
				createElement('label', {
					htmlFor: 'jedpay-blocks-card',
					className: 'jedpay-payment-option-label' + (paymentMethod === 'CARD' ? ' active' : ''),
					style: {
						display: 'flex',
						alignItems: 'center',
						gap: '12px',
						padding: '14px 16px',
						border: paymentMethod === 'CARD' ? '2px solid #667eea' : '2px solid #e5e7eb',
						borderRadius: '8px',
						background: paymentMethod === 'CARD' ? '#f8f9ff' : '#fff',
						cursor: 'pointer',
						transition: 'all 0.2s ease'
					}
				},
					createElement('span', {
						style: {
							width: '20px',
							height: '20px',
							border: paymentMethod === 'CARD' ? '6px solid #667eea' : '2px solid #d1d5db',
							borderRadius: '50%',
							flexShrink: 0,
							transition: 'all 0.2s ease',
							background: '#fff'
						}
					}),
					createElement('span', { className: 'jedpay-payment-option-icon', style: { display: 'flex', alignItems: 'center', flexShrink: 0 } }, CardIcon()),
					createElement('span', { className: 'jedpay-payment-option-text', style: { display: 'flex', flexDirection: 'column', gap: '2px', flex: 1 } },
						createElement('strong', { style: { fontSize: '15px', fontWeight: '600', color: '#1f2937' } }, 'Credit Card'),
						createElement('small', { style: { fontSize: '13px', color: '#6b7280' } }, 'Redirect to secure 3DS page')
					)
				)
			) : null
		)
	);
};

registerPaymentMethod({
	name: 'jedpay_qris',
	label: 'Payment Methods',
	ariaLabel: 'Pay with JEDPay Payments (QRIS, Virtual Account, or Credit Card)',
	content: createElement(Content),
	edit: createElement(Content),
	canMakePayment: () => true,
	supports: {
		features: settings.supports || [],
	},
});
