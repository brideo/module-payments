/**
 * Headless checkout example for UpturnStudio_Payments + Stripe, using only Magento GraphQL.
 *
 * Flow:
 *   1. createGuestCart + addProductsToCart (automatic, ?sku=… to choose the product)
 *   2. setGuestEmailOnCart, setShippingAddressesOnCart, setShippingMethodsOnCart, setBillingAddressOnCart
 *   3. upturnPaymentConfig -> Stripe Payment Element in deferred-intent mode
 *   4. elements.submit() -> stripe.createConfirmationToken() -> setPaymentMethodOnCart -> placeOrder
 *   5. upturn_payment.status REQUIRES_ACTION -> stripe.handleNextAction() -> upturnConfirmPayment
 *   6. Redirect-based methods return here with ?payment_intent=… -> upturnConfirmPayment
 */

const ENDPOINT = 'graphql.php';
const METHOD_CODE = 'upturn_stripe';
const SKU = new URLSearchParams(location.search).get('sku') || '24-MB01';
const RETURN_URL = location.origin + location.pathname;
const STORAGE = { cart: 'upturn-demo:cart', pending: 'upturn-demo:pending-cart' };
const TEST_CUSTOMER = {
    email: 'headless.demo@example.com',
    firstname: 'Ada',
    lastname: 'Lovelace',
    street: '100 Congress Ave',
    city: 'Austin',
    region: 'TX',
    postcode: '78701',
    telephone: '5125550100',
};

const $ = (selector) => document.querySelector(selector);
const forms = { details: $('#details'), shipping: $('#shipping'), payment: $('#payment') };

const PAYMENT_STATE_FIELDS = `
    order_number status order_state client_secret redirect_url message cart_restored
`;
const CART_FIELDS = `
    id email
    items { uid quantity product { name sku } prices { row_total { value currency } } }
    prices {
        subtotal_excluding_tax { value currency }
        applied_taxes { label amount { value currency } }
        grand_total { value currency }
    }
    shipping_addresses {
        selected_shipping_method { carrier_title method_title amount { value currency } }
    }
`;

let cartId = null;
let regions = [];
let stripe = null;
let elements = null;

// ---------------------------------------------------------------- GraphQL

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

// ---------------------------------------------------------------- Cart

async function loadOrCreateCart() {
    const stored = localStorage.getItem(STORAGE.cart);
    if (stored) {
        try {
            const data = await graphql('cart', `query ($id: String!) { cart(cart_id: $id) { ${CART_FIELDS} } }`, { id: stored });
            cartId = stored;
            if (data.cart.items.length) {
                return data.cart;
            }
        } catch {
            localStorage.removeItem(STORAGE.cart); // ordered or expired: start a new cart
        }
    }
    if (!cartId) {
        const data = await graphql('createGuestCart', 'mutation { createGuestCart { cart { id } } }');
        cartId = data.createGuestCart.cart.id;
        localStorage.setItem(STORAGE.cart, cartId);
    }
    const data = await graphql(
        `addProductsToCart (${SKU})`,
        `mutation ($cartId: String!, $sku: String!) {
            addProductsToCart(cartId: $cartId, cartItems: [{ sku: $sku, quantity: 1 }]) {
                cart { ${CART_FIELDS} }
                user_errors { code message }
            }
        }`,
        { cartId, sku: SKU }
    );
    const errors = data.addProductsToCart.user_errors;
    if (errors.length) {
        throw new Error(`Could not add ${SKU} to the cart: ${errors.map((error) => error.message).join(' ')}`);
    }
    return data.addProductsToCart.cart;
}

function renderSummary(cart) {
    const items = $('#items');
    items.replaceChildren(...cart.items.map((item) => {
        const li = document.createElement('li');
        const name = document.createElement('span');
        name.textContent = item.product.name;
        const meta = document.createElement('small');
        meta.textContent = `${item.product.sku} · qty ${item.quantity}`;
        name.append(meta);
        const price = document.createElement('span');
        price.textContent = money(item.prices.row_total);
        li.append(name, price);
        return li;
    }));

    const rows = [['Subtotal', money(cart.prices.subtotal_excluding_tax)]];
    const shipping = cart.shipping_addresses?.[0]?.selected_shipping_method;
    if (shipping) {
        rows.push([`Shipping (${shipping.carrier_title})`, money(shipping.amount)]);
    }
    for (const tax of cart.prices.applied_taxes) {
        rows.push([tax.label || 'Tax', money(tax.amount)]);
    }
    rows.push(['Total', money(cart.prices.grand_total), 'grand']);
    $('#totals').replaceChildren(...rows.flatMap(([label, value, className]) => {
        const dt = document.createElement('dt');
        const dd = document.createElement('dd');
        dt.textContent = label;
        dd.textContent = value;
        if (className) {
            dt.className = dd.className = className;
        }
        return [dt, dd];
    }));
}

function money(amount) {
    return new Intl.NumberFormat(undefined, { style: 'currency', currency: amount.currency }).format(amount.value);
}

// ---------------------------------------------------------------- Step 1: contact and address

async function loadRegions() {
    const data = await graphql('country (US regions)', '{ country(id: "US") { available_regions { id code name } } }');
    regions = data.country.available_regions;
    $('#region').replaceChildren(...regions.map((region) => new Option(region.name, region.id)));
}

function prefillDetails() {
    for (const [name, value] of Object.entries(TEST_CUSTOMER)) {
        const field = forms.details.elements[name];
        if (field) {
            field.value = value;
        }
    }
    const texas = regions.find((region) => region.code === TEST_CUSTOMER.region);
    if (texas) {
        forms.details.elements.region_id.value = texas.id;
    }
}

function readDetails() {
    const values = Object.fromEntries(new FormData(forms.details));
    const region = regions.find((item) => String(item.id) === values.region_id);
    return { ...values, region_id: Number(values.region_id), region_code: region?.code ?? '' };
}

forms.details.addEventListener('submit', (event) => {
    event.preventDefault();
    if (!forms.details.reportValidity()) {
        return;
    }
    busy(forms.details, async () => {
        const details = readDetails();
        await graphql(
            'setGuestEmailOnCart',
            `mutation ($cartId: String!, $email: String!) {
                setGuestEmailOnCart(input: { cart_id: $cartId, email: $email }) { cart { email } }
            }`,
            { cartId, email: details.email }
        );
        const data = await graphql(
            'setShippingAddressesOnCart',
            `mutation ($cartId: String!, $address: CartAddressInput!) {
                setShippingAddressesOnCart(input: { cart_id: $cartId, shipping_addresses: [{ address: $address }] }) {
                    cart {
                        shipping_addresses {
                            available_shipping_methods {
                                carrier_code method_code carrier_title method_title available error_message
                                amount { value currency }
                            }
                        }
                    }
                }
            }`,
            { cartId, address: toCartAddress(details) }
        );
        const methods = data.setShippingAddressesOnCart.cart.shipping_addresses[0].available_shipping_methods
            .filter((method) => method.available);
        if (!methods.length) {
            throw new Error('No shipping method is available for this address. Enable Flat Rate in admin.');
        }
        renderShippingMethods(methods);
        show(forms.shipping);
    });
});

function toCartAddress(details) {
    return {
        firstname: details.firstname,
        lastname: details.lastname,
        street: [details.street],
        city: details.city,
        region_id: details.region_id,
        postcode: details.postcode,
        country_code: 'US',
        telephone: details.telephone,
        save_in_address_book: false,
    };
}

// ---------------------------------------------------------------- Step 2: shipping method

function renderShippingMethods(methods) {
    $('#shipping-methods').replaceChildren(...methods.map((method, index) => {
        const label = document.createElement('label');
        label.className = 'option';
        const input = document.createElement('input');
        input.type = 'radio';
        input.name = 'shipping_method';
        input.value = `${method.carrier_code}|${method.method_code}`;
        input.checked = index === 0;
        const text = document.createElement('span');
        text.textContent = `${method.carrier_title} - ${method.method_title}`;
        const left = document.createElement('span');
        left.append(input, text);
        const price = document.createElement('strong');
        price.textContent = money(method.amount);
        label.append(left, price);
        return label;
    }));
}

forms.shipping.addEventListener('submit', (event) => {
    event.preventDefault();
    busy(forms.shipping, async () => {
        const [carrierCode, methodCode] = new FormData(forms.shipping).get('shipping_method').split('|');
        await graphql(
            'setShippingMethodsOnCart',
            `mutation ($cartId: String!, $carrier: String!, $method: String!) {
                setShippingMethodsOnCart(input: {
                    cart_id: $cartId, shipping_methods: [{ carrier_code: $carrier, method_code: $method }]
                }) { cart { id } }
            }`,
            { cartId, carrier: carrierCode, method: methodCode }
        );
        const data = await graphql(
            'setBillingAddressOnCart',
            `mutation ($cartId: String!) {
                setBillingAddressOnCart(input: { cart_id: $cartId, billing_address: { same_as_shipping: true } }) {
                    cart { ${CART_FIELDS} }
                }
            }`,
            { cartId }
        );
        renderSummary(data.setBillingAddressOnCart.cart);
        await mountPaymentElement();
        show(forms.payment);
    });
});

// ---------------------------------------------------------------- Step 3: payment

async function mountPaymentElement() {
    const data = await graphql(
        'upturnPaymentConfig',
        `query ($cartId: String!, $code: String!) {
            upturnPaymentConfig(cart_id: $cartId, payment_method_code: $code) {
                public_key amount amount_minor currency params { key value }
            }
        }`,
        { cartId, code: METHOD_CODE }
    ).catch((error) => {
        throw new Error(`${error.message} Check that Stripe is enabled in Magento with both a publishable `
            + 'and a secret key (Stores > Configuration > Sales > Payment Methods).');
    });
    const config = data.upturnPaymentConfig;
    const params = Object.fromEntries(config.params.map((param) => [param.key, param.value]));

    stripe ??= Stripe(config.public_key);
    const options = {
        mode: 'payment',
        amount: config.amount_minor,
        currency: config.currency,
        captureMethod: params.capture_method || 'automatic',
        paymentMethodCreation: 'manual',
        appearance: { theme: 'stripe', variables: { colorPrimary: '#1d1d1f', borderRadius: '8px' } },
    };
    if (elements) {
        // The total can change (shipping, retries): keep the element, update the amount.
        elements.update({ amount: options.amount, currency: options.currency });
        return;
    }
    elements = stripe.elements(options);
    elements.create('payment', {
        layout: 'tabs',
        // Billing details come from step 1, so the element does not ask again.
        fields: { billingDetails: { name: 'never', email: 'never', phone: 'never', address: 'never' } },
    }).mount('#payment-element');
}

forms.payment.addEventListener('submit', (event) => {
    event.preventDefault();
    busy(forms.payment, pay);
});

async function pay() {
    const { error: submitError } = await elements.submit();
    if (submitError) {
        throw new Error(submitError.message);
    }
    const details = readDetails();
    const { error, confirmationToken } = await stripe.createConfirmationToken({
        elements,
        params: {
            return_url: RETURN_URL,
            payment_method_data: {
                billing_details: {
                    name: `${details.firstname} ${details.lastname}`,
                    email: details.email,
                    phone: details.telephone,
                    address: {
                        line1: details.street,
                        city: details.city,
                        state: details.region_code,
                        postal_code: details.postcode,
                        country: 'US',
                    },
                },
            },
        },
    });
    if (error) {
        throw new Error(error.message);
    }

    await graphql(
        'setPaymentMethodOnCart',
        `mutation ($cartId: String!, $token: String!, $returnUrl: String!) {
            setPaymentMethodOnCart(input: {
                cart_id: $cartId
                payment_method: {
                    code: "${METHOD_CODE}"
                    ${METHOD_CODE}: { confirmation_token: $token, return_url: $returnUrl }
                }
            }) { cart { selected_payment_method { code } } }
        }`,
        { cartId, token: confirmationToken.id, returnUrl: RETURN_URL }
    );

    // Remember the cart in case a redirect-based method leaves the page before we can confirm.
    localStorage.setItem(STORAGE.pending, cartId);
    const data = await graphql(
        'placeOrder',
        `mutation ($cartId: String!) {
            placeOrder(input: { cart_id: $cartId }) {
                orderV2 { number }
                errors { code message }
                upturn_payment { ${PAYMENT_STATE_FIELDS} }
            }
        }`,
        { cartId }
    );
    const placed = data.placeOrder;
    if (placed.errors?.length) {
        localStorage.removeItem(STORAGE.pending);
        throw new Error(placed.errors.map((item) => item.message).join(' '));
    }

    let state = placed.upturn_payment;
    if (state?.status === 'REQUIRES_ACTION') {
        if (state.redirect_url && !state.client_secret) {
            location.assign(state.redirect_url);
            return;
        }
        const { error: actionError } = await stripe.handleNextAction({ clientSecret: state.client_secret });
        log('stripe.handleNextAction', actionError?.message);
        state = await confirmPayment(cartId); // settle in Magento whatever the outcome
    }
    finish(state, placed.orderV2?.number);
}

async function confirmPayment(id) {
    const data = await graphql(
        'upturnConfirmPayment',
        `mutation ($cartId: String!) {
            upturnConfirmPayment(input: { cart_id: $cartId }) { payment_state { ${PAYMENT_STATE_FIELDS} } }
        }`,
        { cartId: id }
    );
    return data.upturnConfirmPayment.payment_state;
}

// ---------------------------------------------------------------- Result

function finish(state, orderNumber) {
    const status = state?.status ?? 'SUCCEEDED';
    const good = ['SUCCEEDED', 'AUTHORIZED', 'PROCESSING'].includes(status);

    if (!good && state?.cart_restored) {
        // The order was cancelled and the cart is active again: let the customer try another card.
        localStorage.removeItem(STORAGE.pending);
        const message = state.message || 'The payment was not completed. Please try again.';
        if (!elements) {
            // Back from a redirect: rebuild the checkout around the restored cart.
            startCheckout().then(() => notice(message)).catch((error) => notice(error.message));
            return;
        }
        notice(message);
        show(forms.payment);
        return;
    }

    localStorage.removeItem(STORAGE.pending);
    if (good) {
        localStorage.removeItem(STORAGE.cart);
    }
    const headings = {
        SUCCEEDED: 'Payment received',
        AUTHORIZED: 'Payment authorised',
        PROCESSING: 'Payment processing',
        REQUIRES_ACTION: 'Waiting for authentication',
        FAILED: 'Payment failed',
        CANCELED: 'Payment cancelled',
    };
    const result = $('#result');
    result.className = `card result ${good ? 'good' : 'bad'}`;
    const heading = document.createElement('h2');
    heading.textContent = headings[status] ?? status;
    const list = document.createElement('dl');
    for (const [label, value] of [
        ['Order', state?.order_number ?? orderNumber],
        ['Payment status', status],
        ['Order state', state?.order_state],
        ['Message', state?.message],
    ]) {
        if (value) {
            const dt = document.createElement('dt');
            const dd = document.createElement('dd');
            dt.textContent = label;
            dd.textContent = value;
            list.append(dt, dd);
        }
    }
    const again = document.createElement('button');
    again.type = 'button';
    again.className = 'primary';
    again.textContent = 'Place another order';
    again.addEventListener('click', reset);
    result.replaceChildren(heading, list, again);
    show(result, true);
}

// ---------------------------------------------------------------- UI helpers

function show(section, only = false) {
    if (only) {
        Object.values(forms).forEach((form) => { form.hidden = true; });
    }
    section.hidden = false;
    section.scrollIntoView({ behavior: 'smooth', block: 'start' });
}

function notice(message, info = false) {
    const box = $('#notice');
    box.textContent = message;
    box.className = info ? 'notice info' : 'notice';
    box.hidden = !message;
}

async function busy(form, task) {
    const button = form.querySelector('button[type="submit"]');
    button.disabled = true;
    notice('');
    try {
        await task();
    } catch (error) {
        notice(error.message);
    } finally {
        button.disabled = false;
    }
}

function reset() {
    localStorage.removeItem(STORAGE.cart);
    localStorage.removeItem(STORAGE.pending);
    location.assign(RETURN_URL + (SKU !== '24-MB01' ? `?sku=${encodeURIComponent(SKU)}` : ''));
}
$('#reset').addEventListener('click', reset);

// ---------------------------------------------------------------- Start

async function start() {
    const query = new URLSearchParams(location.search);
    const pending = localStorage.getItem(STORAGE.pending);
    if (query.has('payment_intent') && pending) {
        // Back from a redirect-based payment method.
        history.replaceState(null, '', RETURN_URL);
        notice('Checking your payment…', true);
        cartId = pending;
        finish(await confirmPayment(pending));
        notice('');
        return;
    }

    await startCheckout();
}

async function startCheckout() {
    await loadRegions();
    const cart = await loadOrCreateCart();
    renderSummary(cart);
    prefillDetails();
}

start().catch((error) => notice(error.message));
