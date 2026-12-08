/**
 * PayPal Donation Integration
 * Uses PayPal JS SDK v6 for seamless payment processing
 */

((w) => {
	'use strict';

	// PayPal Donation class
	const PayPalDonation = class {

		/**
		 * Constructor
		 * 
		 * @param {Object} form - Form element.
		 * @param {Object} formObject - Form object.
		 * @returns {void}
		 */
		constructor(form, formObject) {
			this.form = form;
			this.formObject = formObject;
			this.paypalButtons = null;
			this.isInitialized = false;
			
			this.init();
			this.initRecurringHandler();
		}

		/**
		 * Initialize PayPal buttons
		 * 
		 * @returns {void}
		 */
		async init() {
			const self = this;

			// Wait for PayPal SDK to load
			if (typeof paypal === 'undefined') {
				// Retry after a short delay
				setTimeout(() => {
					self.init();
				}, 100);
				return;
			}

			// Check if payment method is PayPal
			const paymentMethodInput = this.form.querySelector('input[name="payment_method"][value="paypal"]');
			if (!paymentMethodInput) {
				return;
			}

			// Get container
			const container = document.getElementById('giftflow-paypal-button-container');
			if (!container) {
				return;
			}

			// Only initialize once
			if (this.isInitialized) {
				return;
			}

			this.isInitialized = true;

			// Initialize PayPal buttons
			try {
				this.paypalButtons = paypal.Buttons({
					style: {
						layout: 'vertical',
						color: 'blue',
						shape: 'rect',
						label: 'paypal',
					},
					createOrder: async (data, actions) => {
						return await self.createOrder();
					},
					onApprove: async (data, actions) => {
						return await self.onApprove(data);
					},
					onCancel: (data) => {
						self.onCancel(data);
					},
					onError: (err) => {
						self.onError(err);
					},
				});

				// reset the container
				this.form.querySelector('#giftflow-paypal-button-container').innerHTML = '';
				
				// Render buttons
				this.paypalButtons.render(this.form.querySelector('#giftflow-paypal-button-container')).catch((err) => {
					console.error('PayPal buttons render error:', err);
				});

			} catch (error) {
				console.error('PayPal initialization error:', error);
			}

			// Listen for payment method changes
			const paymentMethodInputs = this.form.querySelectorAll('input[name="payment_method"]');
			paymentMethodInputs.forEach((input) => {
				input.addEventListener('change', () => {
					if (input.value === 'paypal') {
						// Show PayPal container
						const paypalContainer = this.form.querySelector('.donation-form__payment-method-description--paypal');
						if (paypalContainer) {
							paypalContainer.style.display = 'block';
						}
					} else {
						// Hide PayPal container
						const paypalContainer = this.form.querySelector('.donation-form__payment-method-description--paypal');
						if (paypalContainer) {
							paypalContainer.style.display = 'none';
						}
					}
				});
			});

			// add event listener to form using event hub.
			self.formObject.eventHub.on('donationFormBeforeSubmit', async ({ self, fields }) => {
				if(fields?.payment_method && fields?.payment_method !== 'paypal') {
					return;
				}

				// PayPal payment is handled by the button click, so we just resolve
				
				return null;
			});
		}

    /**
     * Create PayPal order
     * 
     * @returns {Promise<string>} Order ID
     */
    async createOrder() {
      try {
        // Get form data
        const formData = new FormData(this.form);
        const donationAmount = formData.get('donation_amount') || 
                              this.formObject.fields?.donation_amount || 
                              '0';

        // Prepare request data with all donation information
				const fields = this.formObject.getFields() || {};
				const requestData = {
					...fields,
					action: 'giftflow_paypal_create_order',
					nonce: giftflowPayPalDonation.nonce,
					// TODO(donation-form-2 cleanup): the server reads `amount` here and in
					// the subscription flow. Donation Form v2 sends both `amount` and
					// `donation_amount` (spec §8b). When donation form v1 is removed, make
					// the server read `donation_amount` only and delete this line.
					amount: fields?.donation_amount || '0',
				};
				
        // Make AJAX request
        const response = await fetch(giftflowPayPalDonation.ajaxurl, {
          method: 'POST',
          headers: {
            'Content-Type': 'application/x-www-form-urlencoded',
          },
          body: new URLSearchParams(requestData),
        });

        const result = await response.json();

        if (!result.success) {
          throw new Error(result.data?.message || 'Failed to create PayPal order');
        }

        return result.data.orderID;

      } catch (error) {
        console.error('PayPal create order error:', error);
        throw error;
      }
    }

    /**
     * Handle approved payment
     * 
     * @param {Object} data - PayPal approval data
     * @returns {Promise<void>}
     */
    async onApprove(data) {
      try {
        // Prepare request data (donation_id will be created after payment)
        const requestData = {
          action: 'giftflow_paypal_capture_order',
          nonce: giftflowPayPalDonation.nonce,
          orderID: data.orderID,
        };

        // Show processing message
        this.showProcessingMessage();

        // Make AJAX request to capture order
        const response = await fetch(giftflowPayPalDonation.ajaxurl, {
          method: 'POST',
          headers: {
            'Content-Type': 'application/x-www-form-urlencoded',
          },
          body: new URLSearchParams(requestData),
        });

        const result = await response.json();

        if (!result.success) {
          throw new Error(result.data?.message || 'Failed to capture PayPal order');
        }

        // Payment successful - store donation_id if returned
        if (result.data?.donation_id) {
          // Store donation_id in form for potential use
          const donationIdInput = this.form.querySelector('input[name="donation_id"]');
          if (donationIdInput) {
            donationIdInput.value = result.data.donation_id;
          } else {
            // Create hidden input if it doesn't exist
            const hiddenInput = document.createElement('input');
            hiddenInput.type = 'hidden';
            hiddenInput.name = 'donation_id';
            hiddenInput.value = result.data.donation_id;
            this.form.appendChild(hiddenInput);
          }
        }

        // Payment successful - trigger form submission
        this.showSuccessMessage();
        
        // Trigger form submission after a short delay
        // setTimeout(() => {
        //   if (this.formObject && typeof this.formObject.submit === 'function') {
        //     this.formObject.submit();
        //   } else {
        //     // Fallback: submit form directly
        //     this.form.submit();
        //   }
        // }, 1000);

      } catch (error) {
        console.error('PayPal capture error:', error);
        this.showErrorMessage(error.message || giftflowPayPalDonation.messages.error);
      }
    }

		/**
		 * Handle canceled payment
		 * 
		 * @param {Object} data - PayPal cancel data
		 * @returns {void}
		 */
		onCancel(data) {
			const message = data?.message || giftflowPayPalDonation.messages.canceled;
			this.showErrorMessage(
				message + " If you want to continue, please reload the page and try again."
			);
		}

		/**
		 * Handle payment error
		 * 
		 * @param {Error} err - Error object
		 * @returns {void}
		 */
		onError(err) {
			// console.error('PayPal error:', err);
			this.formObject.onShowErrorSection(err.message || giftflowPayPalDonation.messages.error);
			// this.showErrorMessage(err.message || giftflowPayPalDonation.messages.error);
		}

		/**
		 * Initialize recurring donation handler.
		 */
		initRecurringHandler() {
			const self = this;

			const donationTypeInputs = this.form.querySelectorAll('input[name="donation_type"]');
			donationTypeInputs.forEach((input) => {
				input.addEventListener('change', () => {
					self.toggleRecurringMode(input.value);
				});
			});

			this.createRecurringButton();

			// Set initial state based on currently selected donation type.
			const checked = this.form.querySelector('input[name="donation_type"]:checked');
			if (checked) {
				this.toggleRecurringMode(checked.value);
			}
		}

		/**
		 * Toggle between one-time (Smart Buttons) and recurring (redirect) mode.
		 *
		 * @param {string} donationType
		 */
		toggleRecurringMode(donationType) {
			const smartButtonContainer = this.form.querySelector('#giftflow-paypal-button-container');
			const recurringButton = this.form.querySelector('.giftflow-paypal-recurring-button');

			const isRecurring = donationType !== 'one-time' && donationType !== 'once';

			if (smartButtonContainer) {
				smartButtonContainer.style.display = isRecurring ? 'none' : 'block';
			}
			if (recurringButton) {
				recurringButton.style.display = isRecurring ? 'block' : 'none';
			}
		}

		/**
		 * Create a styled button for recurring PayPal donations.
		 */
		createRecurringButton() {
			const container = this.form.querySelector(
				'.donation-form__payment-method-description--paypal .donation-form__field'
			);
			if (!container) return;

			const btn = document.createElement('button');
			btn.type = 'button';
			btn.className = 'giftflow-paypal-recurring-button';
			btn.textContent = giftflowPayPalDonation.messages?.subscribe_paypal || 'Subscribe with PayPal';
			btn.style.cssText = 'display:none; width:100%; padding:12px 24px; background:#0070ba; color:#fff; border:none; border-radius:4px; font-size:16px; cursor:pointer; max-width:350px; margin:0 auto;';
			btn.addEventListener('click', () => this.handleRecurringDonation());

			container.appendChild(btn);
		}

		/**
		 * Handle recurring donation: create subscription and redirect to PayPal approval.
		 */
		async handleRecurringDonation() {
			const btn = this.form.querySelector('.giftflow-paypal-recurring-button');
			if (btn) {
				btn.disabled = true;
				btn.textContent = giftflowPayPalDonation.messages?.subscribing || 'Creating subscription...';
			}

			try {
				const fields = this.formObject.getFields() || {};

				const requestData = {
					...fields,
					action: 'giftflow_paypal_create_subscription',
					nonce: giftflowPayPalDonation.nonce,
					// TODO(donation-form-2 cleanup): see the create-order TODO above. Remove
					// this `amount` line together with the server-side `amount` fallback.
					amount: fields?.donation_amount || '0',
				};

				const response = await fetch(giftflowPayPalDonation.ajaxurl, {
					method: 'POST',
					headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
					body: new URLSearchParams(requestData),
				});

				const result = await response.json();

				if (!result.success || !result.data?.approval_url) {
					throw new Error(result.data?.message || 'Failed to create subscription');
				}

				window.location.href = result.data.approval_url;

			} catch (error) {
				console.error('PayPal subscription error:', error);
				this.showErrorMessage(error.message || giftflowPayPalDonation.messages.error);
				if (btn) {
					btn.disabled = false;
					btn.textContent = giftflowPayPalDonation.messages?.subscribe_paypal || 'Subscribe with PayPal';
				}
			}
		}

		/**
		 * Show processing message
		 * 
		 * @returns {void}
		 */
		showProcessingMessage() {
			const container = this.form.querySelector('#giftflow-paypal-button-container');
			if (container) {
				container.innerHTML = '<p style="text-align: center; padding: 20px; color: #000; border-radius: 4px; background: #f0f0f0; border: 1px solid #e0e0e0;">' + 
					giftflowPayPalDonation.messages.processing + 
					'</p>';
			}
		}

		/**
		 * Show success message
		 * 
		 * @returns {void}
		 */
		showSuccessMessage() {
			
			this.formObject.onShowThankYouSection();

			// const container = document.getElementById('giftflow-paypal-button-container');
			// if (container) {
			// 	container.innerHTML = '<p style="text-align: center; padding: 20px; color: green; border-radius: 4px; background: #e6f7e6; border: 1px solid #c6f0c6;">' + 
			// 		'Payment successful!' + 
			// 		'</p>';
			// }
		}

		/**
		 * Show error message
		 * 
		 * @param {string} message - Error message
		 * @returns {void}
		 */
		showErrorMessage(message) {
			// this.formObject.onShowErrorSection(message);

			const container = this.form.querySelector('#giftflow-paypal-button-container');
			if (container) {
				const errorDiv = document.createElement('div');
				errorDiv.className = 'paypal-error-message';
				errorDiv.style.cssText = 'text-align: center; padding: 15px; background: #fee; color: #c33; border: 1px solid #fcc; border-radius: 4px; margin: 10px 0;';
				errorDiv.textContent = message;
				
				container.innerHTML = '';
				container.appendChild(errorDiv);

				// Re-render buttons after error
				setTimeout(() => {
					if (this.paypalButtons) {
						this.paypalButtons.render('#giftflow-paypal-button-container').catch((err) => {
							console.error('PayPal buttons re-render error:', err);
						});
					}
				}, 2000);
			}
		}
	};

	// Initialize when form is loaded
	document.addEventListener('donationFormLoaded', (e) => {
		const { self, form } = e.detail;
		
		// Check if PayPal payment method exists
		const paypalInput = form.querySelector('input[name="payment_method"][value="paypal"]');
		if (paypalInput) {
			new PayPalDonation(form, self);
		}
	});

})(window);
