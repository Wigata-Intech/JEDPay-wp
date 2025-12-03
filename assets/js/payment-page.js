/**
 * JEDPay Payment Page Script
 *
 * @package JEDPayPaymentGateway
 */

(function($) {
	'use strict';

	// Get data from localized script
	const paymentData = typeof jedpayPaymentData !== 'undefined' ? jedpayPaymentData : {};
	const ajaxUrl = paymentData.ajaxUrl || '';
	const orderId = paymentData.orderId || 0;
	const orderKey = paymentData.orderKey || '';
	const qrExpiry = paymentData.qrExpiry || '';
	const sessionId = paymentData.sessionId || '';
	const checkUrl = paymentData.checkUrl || '';
	const failedUrl = paymentData.failedUrl || '';

	let countdownInterval = null;
	let statusCheckInterval = null;

	/**
	 * Update countdown timer
	 */
	function updateCountdown() {
		const now = Math.floor(Date.now() / 1000);
		const expiryTimestamp = $('#jedpay-countdown').data('expiry');
		const remaining = Math.max(0, expiryTimestamp - now);

		if (remaining <= 0) {
			$('#jedpay-countdown').addClass('expired').removeClass('warning');
			$('#jedpay-countdown .jedpay-time-value').text('00:00:00');
			$('#jedpay-payment-status').removeClass('pending').addClass('expired').text('Payment expired');
			$('.jedpay-qr-wrapper').addClass('expired');
			$('#jedpay-refresh-status').prop('disabled', true);
			clearInterval(countdownInterval);
			clearInterval(statusCheckInterval);
			return;
		}

		const hours = Math.floor(remaining / 3600);
		const minutes = Math.floor((remaining % 3600) / 60);
		const seconds = remaining % 60;

		const timeString = [hours, minutes, seconds]
			.map(v => v.toString().padStart(2, '0'))
			.join(':');

		$('#jedpay-countdown .jedpay-time-value').text(timeString);

		// Warning when less than 5 minutes
		if (remaining < 300) {
			$('#jedpay-countdown').addClass('warning');
		}
	}

	/**
	 * Check payment status
	 */
	function checkPaymentStatus() {
		if (!orderId || !orderKey) {
			return;
		}

		$.ajax({
			url: ajaxUrl,
			type: 'POST',
			data: {
				action: 'jedpay_pg_check_payment_status',
				order_id: orderId,
				order_key: orderKey,
				session_id: sessionId
			},
		success: function(response) {
			if (response.success && response.data) {
				// Check if payment is completed
				if (response.data.is_paid === true) {
					// Payment successful
					$('#jedpay-payment-status')
						.removeClass('pending')
						.addClass('success')
						.text('Payment successful! Redirecting...');

					clearInterval(countdownInterval);
					clearInterval(statusCheckInterval);

					// Redirect to success page
					const redirectUrl = response.data.redirect_url || checkUrl;
					setTimeout(function() {
						window.location.href = redirectUrl;
					}, 1500);
				} else if (response.data.is_final && !response.data.is_paid) {
					// Payment failed, expired, or cancelled
					$('#jedpay-payment-status')
						.removeClass('pending')
						.addClass('expired')
						.text('Payment failed. Redirecting...');

					clearInterval(countdownInterval);
					clearInterval(statusCheckInterval);

					const redirectUrl = response.data.redirect_url || failedUrl;
					setTimeout(function() {
						window.location.href = redirectUrl;
					}, 2000);
				}
			}
		},
			error: function() {
				console.error('Payment status check failed');
			}
		});
	}

	/**
	 * Cancel order
	 */
	function cancelOrder() {
		if (!confirm('Are you sure you want to cancel this order?')) {
			return;
		}

		const $btn = $('#jedpay-cancel-order');
		$btn.prop('disabled', true);
		$btn.html('<span class="jedpay-loading-spinner"></span>Cancelling...');

		$.ajax({
			url: ajaxUrl,
			type: 'POST',
			data: {
				action: 'jedpay_pg_cancel_order',
				order_id: orderId,
				order_key: orderKey
			},
			success: function(response) {
				if (response.success) {
					clearInterval(countdownInterval);
					clearInterval(statusCheckInterval);

					$('#jedpay-payment-status')
						.removeClass('pending')
						.addClass('expired')
						.text('Order cancelled. Redirecting...');

					setTimeout(function() {
						window.location.href = response.data.redirect_url || failedUrl;
					}, 1500);
				} else {
					alert(response.data.message || 'Failed to cancel order.');
					$btn.prop('disabled', false);
					$btn.text('Cancel Payment');
				}
			},
			error: function() {
				alert('Failed to cancel order.');
				$btn.prop('disabled', false);
				$btn.text('Cancel Payment');
			}
		});
	}

	/**
	 * Initialize
	 */
	$(document).ready(function() {
		// Start countdown
		if ($('#jedpay-countdown').length) {
			updateCountdown();
			countdownInterval = setInterval(updateCountdown, 1000);
		}

		// Check payment status immediately on load
		if (sessionId || orderId) {
			checkPaymentStatus();
		}

		// Start automatic status checking every 5 seconds
		if (sessionId || orderId) {
			statusCheckInterval = setInterval(checkPaymentStatus, 5000);
		}

		// Manual status check button
		$('#jedpay-refresh-status').on('click', function() {
			const $btn = $(this);
			$btn.prop('disabled', true);
			$btn.html('<span class="jedpay-loading-spinner"></span>Checking...');

			checkPaymentStatus();

			setTimeout(function() {
				$btn.prop('disabled', false);
				$btn.text('Check Payment Status');
			}, 3000);
		});

		// Cancel button
		$('#jedpay-cancel-order').on('click', cancelOrder);
	});

})(jQuery);

