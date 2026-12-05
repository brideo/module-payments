/**
 * UpturnStudio_Payments: Stripe Express Checkout Element (Apple Pay, Google Pay, Link, ...) on product and cart pages.
 *
 * Flow (deferred intent, the same server path as the checkout renderer):
 *   click                  -> product page: add the product to the cart (core checkout/cart/add); resolve at once
 *                             (Stripe allows 1 second), and read the cart from upturnpayments/express/cart
 *   shippingaddresschange  -> core REST estimate-shipping-methods and totals-information; update the amount
 *   shippingratechange     -> totals-information for the chosen rate; update the amount
 *   confirm                -> elements.submit() -> createConfirmationToken() -> core REST shipping-information and
 *                             payment-information (places the order) -> REQUIRES_ACTION: handleNextAction() and the
 *                             upturn-payments confirm route -> success page
 *
 * A product page checks out the whole cart, with the product added, as Magento's Buy Now flows do. The cart page
 * and the minicart (location "minicart") check out the cart as it is; the minicart follows the cart as it changes.
 */
define([
    'jquery',
    'mage/translate',
    'Magento_Customer/js/customer-data'
], function ($, $t, customerData) {
    'use strict';

    // Keep in step with Provider\Stripe\Model\AmountConverter.
    var ZERO_DECIMAL = ['BIF', 'CLP', 'DJF', 'GNF', 'JPY', 'KMF', 'KRW', 'MGA', 'PYG', 'RWF', 'UGX', 'VND', 'VUV',
            'XAF', 'XOF', 'XPF'],
        THREE_DECIMAL = ['BHD', 'JOD', 'KWD', 'OMR', 'TND'],
        SETTLED = ['succeeded', 'authorized', 'processing'],
        GENERIC_ERROR = $t('The payment was not completed. Please try again or use a different payment method.'),
        stripeInstances = {};

    /**
     * Amount in Stripe's minor units.
     *
     * @param {Number} amount
     * @param {String} currency
     * @return {Number}
     */
    function toMinor(amount, currency) {
        var code = String(currency).toUpperCase();

        if (ZERO_DECIMAL.indexOf(code) !== -1) {
            return Math.round(amount);
        }

        if (THREE_DECIMAL.indexOf(code) !== -1) {
            return Math.round(amount * 100) * 10;
        }

        return Math.round(amount * 100);
    }

    /**
     * JSON request as a Promise; rejects with Magento's message.
     *
     * @param {String} method
     * @param {String} url
     * @param {Object} [body]
     * @return {Promise}
     */
    function request(method, url, body) {
        return new Promise(function (resolve, reject) {
            $.ajax({
                url: url,
                type: method,
                data: body ? JSON.stringify(body) : undefined,
                contentType: 'application/json',
                dataType: 'json',
                global: false
            }).done(resolve).fail(function (xhr) {
                var message = xhr.responseJSON && xhr.responseJSON.message;

                reject(new Error(message ? $t(message) : GENERIC_ERROR));
            });
        });
    }

    /**
     * Magento needs a first and a last name; wallets give one string.
     *
     * @param {String} name
     * @return {{firstname: String, lastname: String}}
     */
    function splitName(name) {
        var parts = String(name || '').trim().split(/\s+/);

        return {
            firstname: parts.length > 1 ? parts.slice(0, -1).join(' ') : parts[0] || '',
            lastname: parts.length > 1 ? parts[parts.length - 1] : parts[0] || ''
        };
    }

    /**
     * @param {Object} config From ViewModel\ExpressCheckout::getJsConfig()
     * @param {HTMLElement} element
     * @constructor
     */
    function ExpressCheckout(config, element) {
        this.config = config;
        this.$element = $(element);
        this.stripe = null;
        this.elements = null;
        this.cart = null;
        this.cartReady = Promise.reject(new Error(GENERIC_ERROR));
        this.cartReady.catch(function () {});
        this.shippingRequired = true;
        this.estimateAddress = null;
        this.rates = {};
        this.regions = {};
        this.expressElement = null;
        this.cartSubscription = null;
        this.confirming = false;
        this.destroyed = false;
        this.init();
    }

    ExpressCheckout.prototype = {
        /**
         * Load Stripe.js, work out the starting amount and mount the buttons.
         */
        init: function () {
            var self = this,
                start = this.config.location !== 'product' ?
                    this.fetchCart().then(function (cart) {
                        self.shippingRequired = !cart['is_virtual'];

                        return cart['amount_minor'];
                    }) :
                    Promise.resolve(this.config.initialAmountMinor).then(function (amount) {
                        self.shippingRequired = self.config.shippingRequired !== false;

                        return amount;
                    });

            Promise.all([this.loadStripe(), start]).then(function (results) {
                if (results[1] > 0 && !self.destroyed) {
                    self.mount(results[1]);
                }
            }).catch(function (error) {
                window.console && console.warn('Upturn Payments: Express Checkout is unavailable', error);
            });

            if (this.config.location === 'minicart') {
                // Items added or removed while the minicart stays on the page change the amount.
                this.cartSubscription = customerData.get('cart').subscribe(this.refreshFromCart.bind(this));
            }
        },

        /**
         * Follow the session cart: update the wallet amount, or remount when shipping is no longer (or now) needed.
         */
        refreshFromCart: function () {
            var self = this;

            if (!this.elements || this.confirming || this.destroyed) {
                return;
            }
            this.fetchCart().then(function (cart) {
                if (self.confirming || self.destroyed) {
                    return;
                }
                if (!cart['is_virtual'] === self.shippingRequired) {
                    self.elements.update({amount: cart['amount_minor']});

                    return;
                }
                self.expressElement.destroy();
                self.shippingRequired = !cart['is_virtual'];
                self.mount(cart['amount_minor']);
            }).catch(function () {
                // An empty cart removes the minicart region, which destroys these buttons.
            });
        },

        /**
         * Unmount the buttons and stop following the cart.
         */
        destroy: function () {
            this.destroyed = true;

            if (this.cartSubscription) {
                this.cartSubscription.dispose();
                this.cartSubscription = null;
            }

            if (this.expressElement) {
                this.expressElement.destroy();
                this.expressElement = null;
            }
        },

        /**
         * @return {Promise<Object>} the Stripe instance
         */
        loadStripe: function () {
            var self = this;

            return new Promise(function (resolve, reject) {
                require(['upturnStripeJs'], function (Stripe) {
                    var key = self.config.publishableKey;

                    // One Stripe instance per key, shared by the product, cart and minicart buttons.
                    stripeInstances[key] = stripeInstances[key] || (Stripe || window.Stripe)(key);
                    self.stripe = stripeInstances[key];
                    resolve(self.stripe);
                }, reject);
            });
        },

        /**
         * @param {Number} amount Minor units
         */
        mount: function (amount) {
            var self = this,
                element;

            this.elements = this.stripe.elements({
                mode: 'payment',
                amount: amount,
                currency: this.config.currency,
                captureMethod: this.config.captureMethod || 'automatic',
                paymentMethodCreation: 'manual'
            });
            element = this.elements.create('expressCheckout', $.extend({
                emailRequired: true,
                phoneNumberRequired: true,
                shippingAddressRequired: this.shippingRequired,
                allowedShippingCountries: this.config.allowedCountries
            }, this.config.elementOptions || {}));

            this.expressElement = element;
            element.on('ready', function (event) {
                // Hidden until a wallet is available on this device.
                self.$element.prop('hidden', !event.availablePaymentMethods);
            });
            element.on('click', this.onClick.bind(this));
            element.on('shippingaddresschange', this.onShippingAddressChange.bind(this));
            element.on('shippingratechange', this.onShippingRateChange.bind(this));
            element.on('confirm', this.onConfirm.bind(this));
            element.mount(this.$element.find('[data-role="upturn-express-buttons"]')[0]);
        },

        /**
         * Must resolve within 1 second: start the cart work, then open the wallet.
         *
         * @param {Object} event
         */
        onClick: function (event) {
            var $form = $('#product_addtocart_form'),
                self = this;

            this.hideError();

            if (this.config.location === 'product') {
                // Missing options or quantity: show the form errors and keep the wallet closed.
                if ($form.length && typeof $form.valid === 'function' && !$form.valid()) {
                    return;
                }
                this.cartReady = this.addToCart($form).then(function () {
                    return self.fetchCart();
                });
            } else {
                this.cartReady = this.fetchCart();
            }
            this.cartReady.catch(function () {});

            event.resolve();
        },

        /**
         * Add the product to the session cart with Magento's own add-to-cart controller (all product types).
         *
         * @param {jQuery} $form
         * @return {Promise}
         */
        addToCart: function ($form) {
            return new Promise(function (resolve, reject) {
                $.ajax({
                    url: $form.attr('action'),
                    type: 'POST',
                    data: new FormData($form[0]),
                    processData: false,
                    contentType: false,
                    dataType: 'json',
                    global: false
                }).done(function (response) {
                    if (response && response.backUrl) {
                        reject(new Error($t('This product could not be added to your cart. Check its options and try again.')));

                        return;
                    }
                    customerData.reload(['cart'], true);
                    resolve();
                }).fail(function () {
                    reject(new Error($t('This product could not be added to your cart.')));
                });
            });
        },

        /**
         * @return {Promise<Object>} the session cart, from upturnpayments/express/cart
         */
        fetchCart: function () {
            var self = this;

            return request('GET', this.config.cartContextUrl).then(function (cart) {
                if (!cart['items_count']) {
                    throw new Error($t('Your cart is empty.'));
                }
                self.cart = cart;

                return cart;
            });
        },

        /**
         * Core cart REST route for this shopper: guest-carts/:maskedId or carts/mine.
         *
         * @param {String} path e.g. "/estimate-shipping-methods"
         * @return {String}
         */
        cartUrl: function (path) {
            return this.config.restUrl + (this.cart['logged_in'] ?
                '/carts/mine' :
                '/guest-carts/' + encodeURIComponent(this.cart['cart_id'])) + path;
        },

        /**
         * Magento region fields for a wallet's state, which may be a code ("TX") or a name ("Texas").
         *
         * @param {String} countryId
         * @param {String} state
         * @return {Promise<Object>}
         */
        region: function (countryId, state) {
            if (!this.regions[countryId]) {
                this.regions[countryId] = request('GET', this.config.restUrl + '/directory/countries/' +
                    encodeURIComponent(countryId)).then(function (country) {
                    return country['available_regions'] || [];
                }).catch(function () {
                    return [];
                });
            }

            return this.regions[countryId].then(function (regions) {
                var wanted = String(state || '').toLowerCase(),
                    match = regions.filter(function (region) {
                        return String(region.code).toLowerCase() === wanted ||
                            String(region.name).toLowerCase() === wanted;
                    })[0];

                return match ?
                    {'region_id': Number(match.id), 'region_code': match.code, region: match.name} :
                    {region: state || ''};
            });
        },

        /**
         * The wallet's (possibly redacted) address changed: offer Magento's shipping rates for it.
         *
         * @param {Object} event
         */
        onShippingAddressChange: function (event) {
            var self = this,
                address = event.address || {};

            this.cartReady.then(function () {
                return self.region(address.country, address.state);
            }).then(function (region) {
                self.estimateAddress = $.extend({
                    'country_id': address.country,
                    postcode: address['postal_code'] || '',
                    city: address.city || ''
                }, region);

                return request('POST', self.cartUrl('/estimate-shipping-methods'), {address: self.estimateAddress});
            }).then(function (methods) {
                var currency = self.config.currency,
                    shippingRates = [];

                self.rates = {};
                (methods || []).filter(function (method) {
                    return method.available;
                }).forEach(function (method, index) {
                    var id = 'rate-' + index;

                    self.rates[id] = {carrier: method['carrier_code'], method: method['method_code']};
                    shippingRates.push({
                        id: id,
                        displayName: [method['carrier_title'], method['method_title']].filter(Boolean).join(' - '),
                        amount: toMinor(method['base_amount'], currency)
                    });
                });

                if (!shippingRates.length) {
                    throw new Error($t('We do not ship to this address.'));
                }

                return self.updateTotals(shippingRates[0].id).then(function () {
                    event.resolve({shippingRates: shippingRates});
                });
            }).catch(function (error) {
                window.console && console.warn('Upturn Payments: shipping address rejected', error);
                event.reject();
            });
        },

        /**
         * @param {Object} event
         */
        onShippingRateChange: function (event) {
            this.updateTotals(event.shippingRate.id).then(function () {
                event.resolve();
            }).catch(function () {
                event.reject();
            });
        },

        /**
         * Magento's totals for the address and rate, without saving them; update the wallet amount.
         *
         * @param {String} rateId
         * @return {Promise}
         */
        updateTotals: function (rateId) {
            var self = this,
                rate = this.rates[rateId];

            return request('POST', this.cartUrl('/totals-information'), {
                addressInformation: {
                    address: this.estimateAddress,
                    'shipping_carrier_code': rate.carrier,
                    'shipping_method_code': rate.method
                }
            }).then(function (totals) {
                self.elements.update({amount: toMinor(totals['base_grand_total'], totals['base_currency_code'])});
            });
        },

        /**
         * A Magento address from a wallet address.
         *
         * @param {String} name
         * @param {Object} address
         * @param {String} phone
         * @param {String} email
         * @return {Promise<Object>}
         */
        toMagentoAddress: function (name, address, phone, email) {
            address = address || {};

            return this.region(address.country, address.state).then(function (region) {
                return $.extend(splitName(name), {
                    street: [address.line1, address.line2].filter(Boolean),
                    city: address.city || '',
                    postcode: address['postal_code'] || '',
                    'country_id': address.country,
                    // Magento requires a telephone; PayPal never sends one and Google Pay may not.
                    telephone: phone || '-',
                    email: email || ''
                }, region);
            });
        },

        /**
         * The shopper approved the payment in the wallet.
         *
         * @param {Object} event
         */
        onConfirm: function (event) {
            var self = this,
                billing = event.billingDetails || {},
                token;

            // Placing the order changes the cart: do not let the minicart remount the buttons meanwhile.
            this.confirming = true;
            this.elements.submit().then(function (result) {
                if (result.error) {
                    throw new Error(result.error.message);
                }

                return self.stripe.createConfirmationToken({
                    elements: self.elements,
                    params: {'return_url': self.config.returnUrl}
                });
            }).then(function (result) {
                if (result.error) {
                    throw new Error(result.error.message);
                }
                token = result.confirmationToken.id;

                return self.cartReady;
            }).then(function () {
                return self.toMagentoAddress(billing.name, billing.address, billing.phone, billing.email);
            }).then(function (billingAddress) {
                return self.saveShipping(event, billingAddress).then(function () {
                    return self.placeOrder(token, billingAddress, billing.email);
                });
            }).then(function (orderId) {
                return self.completePayment(orderId);
            }).then(function (state) {
                self.finish(state);
            }).catch(function (error) {
                self.confirming = false;

                if (typeof event.paymentFailed === 'function') {
                    event.paymentFailed({reason: 'fail'});
                }
                self.showError(error && error.message ? error.message : GENERIC_ERROR);
                customerData.reload(['cart'], true);
            });
        },

        /**
         * Save the wallet's full shipping address and chosen rate on the cart.
         *
         * @param {Object} event
         * @param {Object} billingAddress
         * @return {Promise}
         */
        saveShipping: function (event, billingAddress) {
            var self = this,
                shipping = event.shippingAddress,
                billing = event.billingDetails || {},
                rate = event.shippingRate && this.rates[event.shippingRate.id];

            if (this.cart['is_virtual']) {
                return Promise.resolve();
            }

            if (!shipping || !rate) {
                return Promise.reject(new Error($t('Please choose a delivery address and method, or use the checkout.')));
            }

            return this.toMagentoAddress(shipping.name, shipping.address, billing.phone, billing.email)
                .then(function (shippingAddress) {
                    return request('POST', self.cartUrl('/shipping-information'), {
                        addressInformation: {
                            'shipping_address': shippingAddress,
                            'billing_address': billingAddress,
                            'shipping_carrier_code': rate.carrier,
                            'shipping_method_code': rate.method
                        }
                    });
                });
        },

        /**
         * Place the order through Magento's own payment-information route.
         *
         * @param {String} token ConfirmationToken id
         * @param {Object} billingAddress
         * @param {String} email
         * @return {Promise<String>} the order id
         */
        placeOrder: function (token, billingAddress, email) {
            var body = {
                paymentMethod: {
                    method: 'upturn_stripe',
                    'additional_data': {'confirmation_token': token, 'return_url': this.config.returnUrl}
                },
                billingAddress: billingAddress
            };

            if (!this.cart['logged_in']) {
                body.email = email;
            }

            return request('POST', this.cartUrl('/payment-information'), body);
        },

        /**
         * After Magento placed the order: run 3-D Secure if Stripe asks for it, then settle.
         *
         * @param {String|Number} orderId
         * @return {Promise<Object>} the final payment state
         */
        completePayment: function (orderId) {
            var self = this,
                url = this.config.restUrl + (this.cart['logged_in'] ?
                    '/upturn-payments/orders/mine/' + encodeURIComponent(orderId) + '/payment-state' :
                    '/upturn-payments/guest-carts/' + encodeURIComponent(this.cart['cart_id']) + '/payment-state');

            return request('GET', url).then(function (state) {
                if (state.status !== 'requires_action' || !state['client_secret']) {
                    return state;
                }

                return self.stripe.handleNextAction({clientSecret: state['client_secret']}).then(function () {
                    // Whatever the outcome, let Magento settle the order: it re-reads the PaymentIntent.
                    return request('POST', url + '/confirm', {});
                });
            });
        },

        /**
         * @param {Object} state
         */
        finish: function (state) {
            customerData.invalidate(['cart']);

            if (SETTLED.indexOf(state.status) !== -1) {
                window.location.assign(this.config.successUrl);

                return;
            }

            this.confirming = false;
            customerData.reload(['cart'], true);
            this.showError(state.message || GENERIC_ERROR);
        },

        /**
         * @param {String} message
         */
        showError: function (message) {
            this.$element.find('[data-role="upturn-express-error"]').text(message).prop('hidden', false);
        },

        /**
         * Clear the last error.
         */
        hideError: function () {
            this.$element.find('[data-role="upturn-express-error"]').text('').prop('hidden', true);
        }
    };

    return function (config, element) {
        return new ExpressCheckout(config, element);
    };
});
