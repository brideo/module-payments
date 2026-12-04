/**
 * UpturnStudio_Payments: Stripe Payment Element renderer for the Luma checkout.
 *
 * Flow:
 *   1. Mount the Payment Element in deferred-intent mode (no PaymentIntent until the order is placed).
 *      Amount, currency and capture method come from the upturn-payments config REST route and
 *      follow the cart totals.
 *   2. Place Order: elements.submit() -> stripe.createConfirmationToken() -> the token goes to Magento
 *      as additional_data.confirmation_token, and Magento creates and confirms the PaymentIntent.
 *   3. Read the order's payment state. REQUIRES_ACTION -> stripe.handleNextAction() (3-D Secure) ->
 *      confirm the payment in Magento.
 *   4. Settled -> success page. Failed -> Magento cancels the order and restores the cart, and the
 *      shopper can try again on the same page.
 *
 * Redirect-based methods leave the page in handleNextAction() and come back through
 * upturnpayments/checkout/return, which settles the order server-side.
 */
define([
    'jquery',
    'mage/translate',
    'mage/storage',
    'mage/url',
    'Magento_Checkout/js/view/payment/default',
    'Magento_Checkout/js/model/quote',
    'Magento_Checkout/js/model/url-builder',
    'Magento_Checkout/js/model/full-screen-loader',
    'Magento_Checkout/js/model/payment/additional-validators',
    'Magento_Checkout/js/action/redirect-on-success',
    'Magento_Customer/js/model/customer',
    'Magento_Customer/js/customer-data'
], function (
    $,
    $t,
    storage,
    urlBuilder,
    Component,
    quote,
    restUrlBuilder,
    fullScreenLoader,
    additionalValidators,
    redirectOnSuccessAction,
    customer,
    customerData
) {
    'use strict';

    var SETTLED = ['succeeded', 'authorized', 'processing'],
        FAILED = ['failed', 'canceled'],
        GENERIC_ERROR = $t('The payment was not completed. Please try again or use a different payment method.');

    /**
     * Turn the jqXHR of a failed REST call into an Error with Magento's message.
     *
     * @param {Object} xhr
     * @return {Error}
     */
    function restError(xhr) {
        var message = xhr && xhr.responseJSON && xhr.responseJSON.message;

        return new Error(message ? $t(message) : GENERIC_ERROR);
    }

    /**
     * Run a mage/storage call as a native Promise.
     *
     * @param {Object} deferred jQuery deferred from mage/storage
     * @return {Promise}
     */
    function asPromise(deferred) {
        return new Promise(function (resolve, reject) {
            deferred.done(resolve).fail(function (xhr) {
                reject(restError(xhr));
            });
        });
    }

    return Component.extend({
        defaults: {
            template: 'UpturnStudio_Payments/payment/upturn-stripe',
            redirectAfterPlaceOrder: false,
            elementReady: false,
            loadError: ''
        },

        stripe: null,
        elements: null,
        confirmationToken: null,
        refreshTimer: null,
        loaderShown: false,

        /**
         * Show the full-screen loader once. The loader counts start/stop calls, so never stack them.
         */
        showLoader: function () {
            if (!this.loaderShown) {
                this.loaderShown = true;
                fullScreenLoader.startLoader();
            }
        },

        /**
         * Hide the loader this renderer showed.
         */
        hideLoader: function () {
            if (this.loaderShown) {
                this.loaderShown = false;
                fullScreenLoader.stopLoader();
            }
        },

        /** @inheritdoc */
        initObservable: function () {
            this._super().observe(['elementReady', 'loadError']);

            return this;
        },

        /** @inheritdoc */
        initialize: function () {
            this._super();
            // Shipping, discounts and gift cards change the total: keep the element's amount in step.
            quote.totals.subscribe(this.scheduleAmountRefresh.bind(this));

            return this;
        },

        /**
         * @return {Object} window.checkoutConfig.payment.upturn_stripe
         */
        getMethodConfig: function () {
            return (window.checkoutConfig.payment || {})[this.getCode()] || {};
        },

        /** @inheritdoc */
        getData: function () {
            return {
                method: this.getCode(),
                'additional_data': {
                    'confirmation_token': this.confirmationToken,
                    'return_url': this.getMethodConfig().returnUrl
                }
            };
        },

        /**
         * Load Stripe.js from js.stripe.com through RequireJS.
         *
         * @return {Promise<Object>} the Stripe instance
         */
        loadStripe: function () {
            var self = this;

            if (this.stripe) {
                return Promise.resolve(this.stripe);
            }

            return new Promise(function (resolve, reject) {
                require(['upturnStripeJs'], function (Stripe) {
                    self.stripe = (Stripe || window.Stripe)(self.getMethodConfig().publishableKey);
                    resolve(self.stripe);
                }, reject);
            });
        },

        /**
         * The cart's amount, currency and Stripe parameters, from the upturn-payments config route.
         *
         * @return {Promise<Object>}
         */
        fetchCheckoutConfig: function () {
            var url = customer.isLoggedIn() ?
                restUrlBuilder.createUrl('/upturn-payments/carts/mine/config/:methodCode', {
                    methodCode: this.getCode()
                }) :
                restUrlBuilder.createUrl('/upturn-payments/guest-carts/:cartId/config/:methodCode', {
                    cartId: quote.getQuoteId(),
                    methodCode: this.getCode()
                });

            return asPromise(storage.get(url, false)).then(function (config) {
                var params = {};

                (config.params || []).forEach(function (param) {
                    params[param.key] = param.value;
                });
                config.params = params;

                return config;
            });
        },

        /**
         * Mount the Payment Element into the template's container (Knockout afterRender).
         *
         * @param {HTMLElement} container
         */
        mountPaymentElement: function (container) {
            var self = this;

            if (this.elements) {
                return;
            }

            Promise.all([this.loadStripe(), this.fetchCheckoutConfig()]).then(function (results) {
                var stripe = results[0],
                    config = results[1];

                self.elements = stripe.elements({
                    mode: 'payment',
                    amount: config['amount_minor'],
                    currency: config.currency,
                    captureMethod: config.params['capture_method'] || 'automatic',
                    paymentMethodCreation: 'manual'
                });
                self.elements.create('payment', {
                    layout: 'tabs',
                    // Magento's billing address form collects these, so the element does not ask again.
                    fields: {
                        billingDetails: {name: 'never', email: 'never', phone: 'never', address: 'never'}
                    }
                }).on('ready', function () {
                    self.elementReady(true);
                }).mount(container);
            }).catch(function (error) {
                self.loadError($t('The card form could not be loaded. Please refresh the page or choose another payment method.'));
                window.console && console.error('Upturn Payments: Stripe could not be loaded', error);
            });
        },

        /**
         * Debounce amount updates: totals change several times while the checkout recalculates.
         */
        scheduleAmountRefresh: function () {
            var self = this;

            if (!this.elements) {
                return;
            }
            clearTimeout(this.refreshTimer);
            this.refreshTimer = setTimeout(function () {
                self.fetchCheckoutConfig().then(function (config) {
                    if (config['amount_minor'] > 0) {
                        self.elements.update({amount: config['amount_minor'], currency: config.currency});
                    }
                }).catch(function () {
                    // Placing the order re-checks the amount server-side; a stale element amount is harmless.
                });
            }, 300);
        },

        /**
         * Billing details for the ConfirmationToken, from Magento's billing address.
         *
         * @return {Object}
         */
        getBillingDetails: function () {
            var address = quote.billingAddress() || {},
                street = address.street || [];

            return {
                name: [address.firstname, address.lastname].filter(Boolean).join(' '),
                email: customer.isLoggedIn() ? customer.customerData.email : quote.guestEmail,
                phone: address.telephone || '',
                address: {
                    line1: street[0] || '',
                    line2: street.slice(1).join(' '),
                    city: address.city || '',
                    state: address.regionCode || address.region || '',
                    'postal_code': address.postcode || '',
                    country: address.countryId || ''
                }
            };
        },

        /**
         * Validate the Payment Element and turn it into a single-use ConfirmationToken.
         *
         * @return {Promise<string>} the ConfirmationToken id
         */
        createConfirmationToken: function () {
            var self = this;

            return this.elements.submit().then(function (result) {
                if (result.error) {
                    throw new Error(result.error.message);
                }

                return self.stripe.createConfirmationToken({
                    elements: self.elements,
                    params: {
                        'return_url': self.getMethodConfig().returnUrl,
                        'payment_method_data': {'billing_details': self.getBillingDetails()}
                    }
                });
            }).then(function (result) {
                if (result.error) {
                    throw new Error(result.error.message);
                }

                return result.confirmationToken.id;
            });
        },

        /**
         * The payment state of a placed order; with confirm, sync it with Stripe first.
         *
         * @param {String|Number} orderId
         * @param {Boolean} confirm
         * @return {Promise<Object>}
         */
        fetchPaymentState: function (orderId, confirm) {
            var url = customer.isLoggedIn() ?
                restUrlBuilder.createUrl('/upturn-payments/orders/mine/:orderId/payment-state', {orderId: orderId}) :
                restUrlBuilder.createUrl('/upturn-payments/guest-carts/:cartId/payment-state', {
                    cartId: quote.getQuoteId()
                });

            return asPromise(confirm ? storage.post(url + '/confirm', '{}', false) : storage.get(url, false));
        },

        /**
         * After Magento placed the order: run 3-D Secure if Stripe asks for it, then settle.
         *
         * @param {String|Number} orderId
         * @return {Promise<Object>} the final payment state
         */
        completePayment: function (orderId) {
            var self = this;


            return this.fetchPaymentState(orderId, false).then(function (state) {
                if (state.status !== 'requires_action' || !state['client_secret']) {
                    return state;
                }
                // The loader would sit on top of Stripe's authentication modal.
                self.hideLoader();

                return self.stripe.handleNextAction({clientSecret: state['client_secret']}).then(function () {
                    // Whatever the outcome, let Magento settle the order: it re-reads the PaymentIntent.
                    self.showLoader();

                    return self.fetchPaymentState(orderId, true);
                });
            });
        },

        /**
         * Send the shopper on, or show why the payment failed.
         *
         * @param {Object} state
         * @return {Boolean} true when leaving the page
         */
        finish: function (state) {
            if (SETTLED.indexOf(state.status) !== -1) {
                redirectOnSuccessAction.execute();

                return true;
            }

            customerData.reload(['cart'], true);
            this.messageContainer.addErrorMessage({message: state.message || GENERIC_ERROR});

            if (FAILED.indexOf(state.status) !== -1 && !state['cart_restored']) {
                // The cart could not be reopened (the customer has another active cart): start from it.
                window.location.replace(urlBuilder.build('checkout/cart'));

                return true;
            }

            return false;
        },

        /**
         * @inheritdoc
         *
         * Same guards as the core renderer, with the ConfirmationToken created before the order is placed
         * and the payment completed after.
         */
        placeOrder: function (data, event) {
            var self = this,
                leaving = false;

            if (event) {
                event.preventDefault();
            }

            if (!this.validate() ||
                !additionalValidators.validate() ||
                this.isPlaceOrderActionAllowed() !== true
            ) {
                return false;
            }

            if (!this.elements || !this.elementReady()) {
                this.messageContainer.addErrorMessage({
                    message: $t('The card form is still loading. Please wait a moment and try again.')
                });

                return false;
            }

            this.isPlaceOrderActionAllowed(false);
            this.showLoader();

            this.createConfirmationToken().then(function (token) {
                self.confirmationToken = token;

                return new Promise(function (resolve, reject) {
                    // Core place-order action: it shows Magento's error message itself on failure.
                    self.getPlaceOrderDeferredObject().done(resolve).fail(function () {
                        reject(null);
                    });
                });
            }).then(function (orderId) {
                return self.completePayment(orderId);
            }).then(function (state) {
                leaving = self.finish(state);
            }).catch(function (error) {
                if (error && error.message) {
                    self.messageContainer.addErrorMessage({message: error.message});
                }
            }).then(function () {
                // A ConfirmationToken is single use: the next attempt creates a new one.
                self.confirmationToken = null;

                if (!leaving) {
                    self.hideLoader();
                    self.isPlaceOrderActionAllowed(true);
                }
            });

            return true;
        }
    });
});
