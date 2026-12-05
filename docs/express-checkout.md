# Express checkout (Apple Pay, Google Pay, Link)

Wallet buttons from Stripe's [Express Checkout Element](https://docs.stripe.com/elements/express-checkout-element)
on the product page, cart page and minicart of the Luma storefront, and in any headless storefront through GraphQL. The shopper
picks an address, a delivery method and a card in the wallet sheet and pays without filling in Magento's checkout.

The payment runs through the same path as the checkout renderer: a deferred-intent ConfirmationToken, Magento's
own place-order route, `payment_review` for 3-D Secure and the same payment-state routes. Express orders are
ordinary `upturn_stripe` orders.

## Turn it on

1. **Stores → Configuration → Sales → Payment Methods → Stripe (Upturn Payments)**:
   - **Express Checkout Buttons**: Yes
   - **Show Express Checkout On**: any of Product Page, Shopping Cart and Mini Cart (all three by default)
   - **Express Checkout Button Height**: 40–55 pixels, or empty for Stripe's default
2. In the Stripe Dashboard, under **Settings → Payment methods**, enable Apple Pay, Google Pay and Link.
3. Register every storefront domain for Apple Pay (below).
4. Clean caches: `herd php bin/magento cache:clean config layout block_html full_page`.

The buttons stay hidden until Stripe reports that the shopper's browser has a wallet, so nothing shows on a
device without one.

## Apple Pay: register each storefront domain

Apple Pay only appears on domains registered with Stripe as **payment method domains**. Google Pay and Link work
without registration, but registering also turns on their domain-level settings, so register every domain:

- **Dashboard:** Settings → Payment methods → Payment method domains → Add a new domain. Add `www.shop.com` and
  `shop.com` separately, plus each store view's domain and any staging domain.
- **API:** `POST /v1/payment_method_domains` with `domain_name=www.shop.com`. With Connect, register on the
  connected account.

Each environment (sandbox and live) keeps its own list. Local `.test` domains cannot be verified for Apple Pay,
so test Apple Pay on a public HTTPS domain, for example a tunnel or staging site. Google Pay works locally in
Chrome with a card saved in your Google account.

## How it works on Luma

| Wallet event | What happens |
| --- | --- |
| Page load | `UpturnStudio_Payments/js/express-checkout` loads Stripe.js and mounts the element. On product pages the amount is the product's price. On the cart page and in the minicart it reads the cart from `upturnpayments/express/cart`. The minicart buttons follow the cart: adding or removing items updates the wallet amount. |
| `click` | Product page: validates the add-to-cart form, then adds the product with Magento's own `checkout/cart/add` (all product types and options). The sheet opens at once: Stripe allows 1 second. |
| `shippingaddresschange` | Stripe sends a partial address (country, region, city, postcode). Magento's `estimate-shipping-methods` returns the rates, and `totals-information` returns the total for the first rate. Nothing is saved on the cart. |
| `shippingratechange` | `totals-information` for the chosen rate; the wallet total updates. |
| `confirm` | `elements.submit()`, then `stripe.createConfirmationToken()`. Then Magento's `shipping-information` (the full address now) and `payment-information`, which places the order. |
| `requires_action` | `stripe.handleNextAction()`, then the module's confirm route, so Magento settles the order whatever the outcome. |
| Success | Redirect to `checkout/onepage/success`. |
| Failure | The wallet sheet shows the failure, Magento restores the cart and an error appears under the buttons. |

Guests use `/V1/guest-carts/:maskedId/…`; logged-in customers use `/V1/carts/mine/…`. The masked ID comes from
`upturnpayments/express/cart`, which only ever describes the session's own cart.

### Things to know

- **A product page checks out the whole cart.** The product is added to the existing cart, as Magento's Buy Now
  extensions do. If the payment fails, the product stays in the cart.
- **Full-page cache:** the buttons' HTML holds no shopper data. Cart details are read with a `no-store` request.
- **Amounts are in the base currency,** as for every `upturn_stripe` payment. On stores that display another
  currency, the wallet shows the base-currency amount Stripe will charge.
- **Telephone:** Magento requires one. Google Pay may not send a phone number, and the module then stores `-`.
- **Shipping countries** follow the store's allowed countries, limited to those Stripe accepts.
- **Redirect methods** (PayPal, Klarna, Amazon Pay) can appear in the element when they are enabled in Stripe.
  They return through `upturnpayments/checkout/return`. Turn them off per page with `express_options` (below).

## Customise the buttons

Every block takes an `express_options` array that is passed to `elements.create('expressCheckout', …)`. Examples
are in [examples/luma-express-checkout](../examples/luma-express-checkout):

- button type and theme (`buttonType`, `buttonTheme`)
- which wallets show (`paymentMethods`)
- moving the cart buttons, or hiding them on one page

| Block | Page |
| --- | --- |
| `upturnstudio.payments.express.product` | Product page, products without options (below Add to Cart) |
| `upturnstudio.payments.express.product.options` | Product page, configurable and bundle products |
| `upturnstudio.payments.express.cart` | Cart page, below Proceed to Checkout |

The minicart buttons are a UI component, `minicart_content.extra_info.upturn_express_checkout` in the `minicart` block's `jsLayout` (`view/frontend/layout/default.xml`), between the subtotal and Proceed to Checkout. Its settings reach the page through `window.checkout.upturnExpressCheckout`, added by a plugin on `Magento\Checkout\Block\Cart\Sidebar::getConfig()`, as core's own minicart settings are. To leave the minicart out, untick Mini Cart in the admin.

Styles are in `view/frontend/web/css/source/_module.less` (`.upturn-express-checkout`).

## Headless storefronts

GraphQL has everything a headless express checkout needs, with no module-specific route:

| Wallet event | GraphQL |
| --- | --- |
| Setup | `upturnPaymentConfig` for the key, amount, currency and capture method |
| `shippingaddresschange` | `estimateShippingMethods(input: EstimateTotalsInput)` |
| `shippingratechange` | `estimateTotals(input: { …, shipping_method })` |
| `confirm` | `setGuestEmailOnCart`, `setShippingAddressesOnCart`, `setBillingAddressOnCart`, `setShippingMethodsOnCart`, `setPaymentMethodOnCart` (`upturn_stripe.confirmation_token`), `placeOrder` |
| `REQUIRES_ACTION` | `stripe.handleNextAction()`, then `upturnConfirmPayment` |

[examples/express-checkout](../examples/express-checkout) is a working page that runs this flow.

## Files

| File | Purpose |
| --- | --- |
| `Provider/Stripe/ViewModel/ExpressCheckout.php` | Button settings for the page (cache-safe) |
| `Controller/Express/Cart.php` | `upturnpayments/express/cart`: the session cart's masked ID, amount and currency |
| `view/frontend/templates/express/buttons.phtml` | The button container |
| `view/frontend/layout/catalog_product_view.xml`, `checkout_cart_index.xml` | Places the buttons |
| `view/frontend/layout/default.xml` | Adds the minicart component |
| `Provider/Stripe/Plugin/AddExpressCheckoutToMinicart.php` | Minicart settings in `window.checkout` |
| `view/frontend/web/js/view/minicart-express-checkout.js`, `web/template/minicart/express-checkout.html` | The minicart component: mounts the buttons when the minicart renders them and removes them with it |
| `view/frontend/web/js/express-checkout.js` | The wallet flow |
