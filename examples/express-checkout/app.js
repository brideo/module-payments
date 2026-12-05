/**
 * Express checkout example: Stripe Express Checkout Element (Apple Pay, Google Pay, Link) on a headless product
 * page, paid through Magento GraphQL and UpturnStudio_Payments.
 *
 *   1. createGuestCart + addProductsToCart, then upturnPaymentConfig for the key, amount and capture method
 *   2. shippingaddresschange -> estimateShippingMethods + estimateTotals (nothing is saved on the cart yet)
 *   3. shippingratechange    -> estimateTotals for the chosen rate
 *   4. confirm -> elements.submit() -> stripe.createConfirmationToken()
 *              -> setGuestEmailOnCart, setShippingAddressesOnCart, setBillingAddressOnCart,
 *                 setShippingMethodsOnCart, setPaymentMethodOnCart, placeOrder
 *              -> upturn_payment REQUIRES_ACTION: stripe.handleNextAction() -> upturnConfirmPayment
 */

const ENDPOINT = 'graphql.php';
const METHOD_CODE = 'upturn_stripe';
const SKU = new URLSearchParams(location.search).get('sku') || '24-MB01';
const PAYMENT_STATE_FIELDS = 'order_number status order_state client_secret redirect_url message cart_restored';
const ZERO_DECIMAL = ['BIF', 'CLP', 'DJF', 'GNF', 'JPY', 'KMF', 'KRW', 'MGA', 'PYG', 'RWF', 'UGX', 'VND', 'VUV',
    'XAF', 'XOF', 'XPF'];
const THREE_DECIMAL = ['BHD', 'JOD', 'KWD', 'OMR', 'TND'];

const $ = (selector) => document.querySelector(selector);

let cartId = null;
let stripe = null;
let elements = null;
let estimateAddress = null;
let rates = {};
const regionCache = {};

// ---------------------------------------------------------------- Helpers

async function graphql(label, query, variables = {}) {
    const response = await fetch(ENDPOINT, {
        method: 'POST',
        headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify({ query, variables }),
    });
    const json = await response.json().catch(() => ({ errors: [{ message: `HTTP ${response.status}` }] }));
    const message = json.errors?.map((error) => error.message).join(' ');
    log(label, message);
    if (message) {
        throw new Error(message);
    }
    return json.data;
}

function log(label, error) {
    const item = document.createElement('li');
    item.textContent = error ? `${label}: ${error}` : label;
    if (error) {
        item.className = 'err';
    }
    $('#log').append(item);
}

function notice(message) {
    $('#notice').textContent = message;
    $('#notice').hidden = !message;
}

/** Amount in Stripe's minor units (same rules as the module's AmountConverter). */
function toMinor(amount, currency) {
    const code = currency.toUpperCase();
    if (ZERO_DECIMAL.includes(code)) {
        return Math.round(amount);
    }
    if (THREE_DECIMAL.includes(code)) {
        return Math.round(amount * 100) * 10;
    }
    return Math.round(amount * 100);
}

function money(value, currency) {
    return new Intl.NumberFormat(undefined, { style: 'currency', currency }).format(value);
}

/** Magento region fields for a wallet's state, which may be a code ("TX") or a name ("Texas"). */
async function region(countryCode, state) {
    regionCache[countryCode] ??= graphql(
        `country(${countryCode})`,
        'query ($id: String!) { country(id: $id) { available_regions { id code name } } }',
        { id: countryCode }
    ).then((data) => data.country?.available_regions ?? []).catch(() => []);
    const wanted = String(state ?? '').toLowerCase();
    const match = (await regionCache[countryCode])
        .find((item) => item.code.toLowerCase() === wanted || item.name.toLowerCase() === wanted);
    return match ? { region_id: Number(match.id), region_code: match.code } : { region_code: state ?? '' };
}

/** Magento needs a first and a last name; wallets give one string. */
function splitName(name) {
    const parts = String(name ?? '').trim().split(/\s+/);
    return parts.length > 1
        ? { firstname: parts.slice(0, -1).join(' '), lastname: parts.at(-1) }
        : { firstname: parts[0] ?? '', lastname: parts[0] ?? '' };
}

async function toCartAddress(name, address, phone) {
    const { region_id: regionId, region_code: regionCode } = await region(address.country, address.state);
    return {
        ...splitName(name),
        street: [address.line1, address.line2].filter(Boolean),
        city: address.city ?? '',
        postcode: address.postal_code ?? '',
        country_code: address.country,
        ...(regionId ? { region_id: regionId } : { region: regionCode }),
        // Magento requires a telephone; PayPal never sends one and Google Pay may not.
        telephone: phone || '-',
        save_in_address_book: false,
    };
}

// ---------------------------------------------------------------- 1. Cart and Express Checkout Element

async function start() {
    const created = await graphql('createGuestCart', 'mutation { createGuestCart { cart { id } } }');
    cartId = created.createGuestCart.cart.id;

    const added = await graphql(
        `addProductsToCart (${SKU})`,
        `mutation ($cartId: String!, $sku: String!) {
            addProductsToCart(cartId: $cartId, cartItems: [{ sku: $sku, quantity: 1 }]) {
                cart { items { product { name } prices { row_total { value currency } } } }
                user_errors { message }
            }
        }`,
        { cartId, sku: SKU }
    );
    if (added.addProductsToCart.user_errors.length) {
        throw new Error(added.addProductsToCart.user_errors.map((error) => error.message).join(' '));
    }
    const item = added.addProductsToCart.cart.items[0];
    $('#product-name').textContent = item.product.name;
    $('#product-price').textContent = money(item.prices.row_total.value, item.prices.row_total.currency);

    const data = await graphql(
        'upturnPaymentConfig',
        `query ($cartId: String!, $code: String!) {
            upturnPaymentConfig(cart_id: $cartId, payment_method_code: $code) {
                public_key amount_minor currency params { key value }
            }
        }`,
        { cartId, code: METHOD_CODE }
    );
    const config = data.upturnPaymentConfig;
    const params = Object.fromEntries(config.params.map(({ key, value }) => [key, value]));

    stripe = Stripe(config.public_key);
    elements = stripe.elements({
        mode: 'payment',
        amount: config.amount_minor,
        currency: config.currency,
        captureMethod: params.capture_method || 'automatic',
        paymentMethodCreation: 'manual',
    });
    const express = elements.create('expressCheckout', {
        emailRequired: true,
        phoneNumberRequired: true,
        shippingAddressRequired: true,
        // Wallets only: redirect-based buttons (PayPal, Klarna, Amazon Pay) would return to the store's
        // configured Return URL, which belongs to the other example.
        paymentMethods: { paypal: 'never', klarna: 'never', amazonPay: 'never' },
    });
    express.on('ready', ({ availablePaymentMethods }) => {
        $('#no-wallet').hidden = Boolean(availablePaymentMethods);
        log(`expressCheckout ready: ${Object.keys(availablePaymentMethods ?? {}).filter(
            (key) => availablePaymentMethods[key]
        ).join(', ') || 'no wallet'}`);
    });
    express.on('click', (event) => {
        notice('');
        event.resolve(); // within 1 second; the cart already exists
    });
    express.on('shippingaddresschange', onShippingAddressChange);
    express.on('shippingratechange', onShippingRateChange);
    express.on('confirm', onConfirm);
    express.mount('#express-checkout');
}

// ---------------------------------------------------------------- 2-3. Shipping

async function onShippingAddressChange(event) {
    try {
        const { address } = event; // redacted: city, state, postal code, country
        const regionFields = await region(address.country, address.state);
        estimateAddress = {
            country_code: address.country,
            postcode: address.postal_code ?? '',
            region: regionFields.region_id
                ? { region_id: regionFields.region_id, region_code: regionFields.region_code }
                : { region: regionFields.region_code },
        };
        const data = await graphql(
            'estimateShippingMethods',
            `mutation ($input: EstimateTotalsInput!) {
                estimateShippingMethods(input: $input) {
                    carrier_code method_code carrier_title method_title available amount { value currency }
                }
            }`,
            { input: { cart_id: cartId, address: estimateAddress } }
        );
        rates = {};
        const shippingRates = (data.estimateShippingMethods ?? []).filter((method) => method.available)
            .map((method, index) => {
                const id = `rate-${index}`;
                rates[id] = { carrier_code: method.carrier_code, method_code: method.method_code };
                return {
                    id,
                    displayName: [method.carrier_title, method.method_title].filter(Boolean).join(' - '),
                    amount: toMinor(method.amount.value, method.amount.currency),
                };
            });
        if (!shippingRates.length) {
            event.reject();
            return;
        }
        await updateTotals(shippingRates[0].id);
        event.resolve({ shippingRates });
    } catch (error) {
        event.reject();
    }
}

async function onShippingRateChange(event) {
    try {
        await updateTotals(event.shippingRate.id);
        event.resolve();
    } catch (error) {
        event.reject();
    }
}

/** Magento's totals for the address and rate, without saving them; update the wallet amount. */
async function updateTotals(rateId) {
    const data = await graphql(
        'estimateTotals',
        `mutation ($input: EstimateTotalsInput!) {
            estimateTotals(input: $input) { cart { prices { grand_total { value currency } } } }
        }`,
        { input: { cart_id: cartId, address: estimateAddress, shipping_method: rates[rateId] } }
    );
    const total = data.estimateTotals.cart.prices.grand_total;
    elements.update({ amount: toMinor(total.value, total.currency) });
    $('#cart-total').textContent = `Total with shipping: ${money(total.value, total.currency)}`;
}

// ---------------------------------------------------------------- 4. Confirm and place the order

async function onConfirm(event) {
    try {
        const { error: submitError } = await elements.submit();
        if (submitError) {
            throw new Error(submitError.message);
        }
        const { error, confirmationToken } = await stripe.createConfirmationToken({ elements });
        if (error) {
            throw new Error(error.message);
        }

        const billing = event.billingDetails;
        const shipping = event.shippingAddress;
        const rate = rates[event.shippingRate?.id];
        const billingAddress = await toCartAddress(billing.name, billing.address, billing.phone);
        const shippingAddress = await toCartAddress(shipping.name, shipping.address, billing.phone);

        await graphql(
            'set email, addresses, shipping and payment',
            `mutation (
                $cartId: String!, $email: String!, $shipping: CartAddressInput!, $billing: CartAddressInput!,
                $carrier: String!, $method: String!, $token: String!
            ) {
                setGuestEmailOnCart(input: { cart_id: $cartId, email: $email }) { cart { email } }
                setShippingAddressesOnCart(input: { cart_id: $cartId, shipping_addresses: [{ address: $shipping }] }) {
                    cart { id }
                }
                setBillingAddressOnCart(input: { cart_id: $cartId, billing_address: { address: $billing } }) {
                    cart { id }
                }
                setShippingMethodsOnCart(input: {
                    cart_id: $cartId, shipping_methods: [{ carrier_code: $carrier, method_code: $method }]
                }) { cart { id } }
                setPaymentMethodOnCart(input: {
                    cart_id: $cartId
                    payment_method: { code: "${METHOD_CODE}", ${METHOD_CODE}: { confirmation_token: $token } }
                }) { cart { selected_payment_method { code } } }
            }`,
            {
                cartId,
                email: billing.email,
                shipping: shippingAddress,
                billing: billingAddress,
                carrier: rate.carrier_code,
                method: rate.method_code,
                token: confirmationToken.id,
            }
        );

        const data = await graphql(
            'placeOrder',
            `mutation ($cartId: String!) {
                placeOrder(input: { cart_id: $cartId }) {
                    orderV2 { number }
                    errors { message }
                    upturn_payment { ${PAYMENT_STATE_FIELDS} }
                }
            }`,
            { cartId }
        );
        if (data.placeOrder.errors?.length) {
            throw new Error(data.placeOrder.errors.map((item) => item.message).join(' '));
        }

        let state = data.placeOrder.upturn_payment;
        if (state?.status === 'REQUIRES_ACTION' && state.client_secret) {
            const { error: actionError } = await stripe.handleNextAction({ clientSecret: state.client_secret });
            log('stripe.handleNextAction', actionError?.message);
            const confirmed = await graphql(
                'upturnConfirmPayment',
                `mutation ($cartId: String!) {
                    upturnConfirmPayment(input: { cart_id: $cartId }) { payment_state { ${PAYMENT_STATE_FIELDS} } }
                }`,
                { cartId }
            );
            state = confirmed.upturnConfirmPayment.payment_state;
        }
        finish(state, data.placeOrder.orderV2?.number);
    } catch (error) {
        event.paymentFailed?.({ reason: 'fail' });
        notice(error.message);
    }
}

function finish(state, orderNumber) {
    const good = ['SUCCEEDED', 'AUTHORIZED', 'PROCESSING'].includes(state?.status);
    const result = $('#result');
    result.hidden = false;
    result.className = `card result ${good ? 'good' : 'bad'}`;
    result.innerHTML = '';
    const heading = document.createElement('h2');
    heading.textContent = good ? `Order ${orderNumber} placed` : 'Payment not completed';
    const detail = document.createElement('p');
    detail.textContent = good
        ? `Payment status: ${state.status}. Magento order state: ${state.order_state}.`
        : state?.message || 'Please try again.';
    result.append(heading, detail);
}

start().catch((error) => notice(error.message));
