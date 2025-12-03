/**
 * JEDPay Payment Gateway - Admin JavaScript
 */

(function($) {
	'use strict';

	/**
	 * Health Check Handler
	 */
	const JEDPayHealthCheck = {
		/**
		 * Initialize
		 */
		init: function() {
			this.bindEvents();
		},

		/**
		 * Bind event handlers
		 */
		bindEvents: function() {
			$('#jedpay-run-health-check').on('click', this.runHealthCheck.bind(this));
			$('#jedpay-flush-token-cache').on('click', this.flushTokenCache.bind(this));
		},

		/**
		 * Run health check
		 */
		runHealthCheck: function(e) {
			e.preventDefault();

			const $button = $('#jedpay-run-health-check');
			const $container = $('#jedpay-health-check-container');
			const $loading = $('#jedpay-health-loading');

			// Disable button and show loading
			$button.prop('disabled', true);
			$loading.show();
			$container.addClass('jedpay-pg-loading');

			// Make AJAX request
			$.ajax({
				url: jedpayPgAdmin.ajaxUrl,
				type: 'POST',
				data: {
					action: 'jedpay_pg_health_check',
					nonce: jedpayPgAdmin.nonce,
					force_refresh: 'true'
				},
				success: function(response) {
					if (response.success && response.data) {
						JEDPayHealthCheck.updateHealthDisplay(response.data);
						JEDPayHealthCheck.showNotice('Health check completed successfully.', 'success');
					} else {
						JEDPayHealthCheck.showNotice('Health check failed: ' + (response.data.message || 'Unknown error'), 'error');
					}
				},
				error: function(xhr, status, error) {
					JEDPayHealthCheck.showNotice('Health check request failed: ' + error, 'error');
				},
				complete: function() {
					// Re-enable button and hide loading
					$button.prop('disabled', false);
					$loading.hide();
					$container.removeClass('jedpay-pg-loading');
				}
			});
		},

		/**
		 * Flush token cache
		 */
		flushTokenCache: function(e) {
			e.preventDefault();

			if (!confirm('Are you sure you want to flush the token cache? This will clear all cached authentication tokens.')) {
				return;
			}

			const $button = $('#jedpay-flush-token-cache');

			// Disable button
			$button.prop('disabled', true).text('Flushing...');

			// Make AJAX request
			$.ajax({
				url: jedpayPgAdmin.ajaxUrl,
				type: 'POST',
				data: {
					action: 'jedpay_pg_flush_token_cache',
					nonce: jedpayPgAdmin.nonce
				},
				success: function(response) {
					if (response.success) {
						JEDPayHealthCheck.showNotice(response.data.message || 'Token cache flushed successfully.', 'success');
						
						// Clear health check display
						$('.jedpay-health-table').remove();
						$('.health-badge').removeClass('health-healthy health-degraded health-down')
							.addClass('health-unknown')
							.text('Not checked');
					} else {
						JEDPayHealthCheck.showNotice('Failed to flush token cache: ' + (response.data.message || 'Unknown error'), 'error');
					}
				},
				error: function(xhr, status, error) {
					JEDPayHealthCheck.showNotice('Token cache flush request failed: ' + error, 'error');
				},
				complete: function() {
					// Re-enable button
					$button.prop('disabled', false).text('Flush Token Cache');
				}
			});
		},

		/**
		 * Update health check display
		 */
		updateHealthDisplay: function(data) {
			const $badge = $('.health-badge');
			const $container = $('#jedpay-health-check-container');

			// Update status badge
			$badge.removeClass('health-healthy health-degraded health-down health-unknown')
				.addClass('health-' + data.status)
				.text(data.status_text);

			// Remove existing table if any
			$('.jedpay-health-table').remove();

			// Build services table if services data is available
			if (data.services) {
				const $table = this.buildServicesTable(data.services);
				$container.find('.jedpay-health-status').after($table);
			}
		},

		/**
		 * Build services table
		 */
		buildServicesTable: function(services) {
			const serviceLabels = {
				tokenEndpoint: 'Access Token Endpoint',
				paymentEndpoint: 'Payments API'
			};

			let tableHtml = '<div class="jedpay-health-table"><table class="widefat">';
			tableHtml += '<thead><tr><th>Service</th><th>Status</th></tr></thead>';
			tableHtml += '<tbody>';

			for (const [key, value] of Object.entries(services)) {
				const label = serviceLabels[key] || key.replace('Available', '');
				const statusClass = value ? 'available' : 'unavailable';
				const statusIcon = value ? '✔' : '✖';

				tableHtml += '<tr>';
				tableHtml += '<td>' + this.escapeHtml(label) + '</td>';
				tableHtml += '<td><span class="service-status ' + statusClass + '">' + statusIcon + '</span></td>';
				tableHtml += '</tr>';
			}

			tableHtml += '</tbody></table></div>';

			return $(tableHtml);
		},

		/**
		 * Show admin notice
		 */
		showNotice: function(message, type) {
			const $notice = $('<div class="notice notice-' + type + ' is-dismissible jedpay-pg-notice"><p>' + this.escapeHtml(message) + '</p></div>');
			
			// Insert after the first h2 in the page
			$('.wp-heading-inline').first().after($notice);

			// Auto-dismiss after 5 seconds
			setTimeout(function() {
				$notice.fadeOut(300, function() {
					$(this).remove();
				});
			}, 5000);

			// Make dismissible
			$(document).trigger('wp-updates-notice-added');
		},

		/**
		 * Escape HTML to prevent XSS
		 */
		escapeHtml: function(text) {
			const map = {
				'&': '&amp;',
				'<': '&lt;',
				'>': '&gt;',
				'"': '&quot;',
				"'": '&#039;'
			};
			return String(text).replace(/[&<>"']/g, function(m) { return map[m]; });
		}
	};

	/**
	 * Password field toggle visibility
	 */
	const PasswordToggle = {
		init: function() {
			this.addToggleButtons();
		},

		addToggleButtons: function() {
			// Add toggle button to password fields
			$('input[type="password"]').each(function() {
				const $input = $(this);
				
				// Skip if already has toggle
				if ($input.next('.password-toggle').length) {
					return;
				}

				// Create toggle button
				const $toggle = $('<button type="button" class="button password-toggle" style="margin-left: 8px;">Show</button>');
				
				$toggle.on('click', function(e) {
					e.preventDefault();
					
					if ($input.attr('type') === 'password') {
						$input.attr('type', 'text');
						$toggle.text('Hide');
					} else {
						$input.attr('type', 'password');
						$toggle.text('Show');
					}
				});

				$input.after($toggle);
			});
		}
	};

	/**
	 * Initialize on document ready
	 */
	$(document).ready(function() {
		// Only run on WooCommerce settings page for JEDPay gateway
		if ($('input[name="woocommerce_jedpay_qris_enabled"]').length) {
			JEDPayHealthCheck.init();
			PasswordToggle.init();
		}
	});

})(jQuery);
