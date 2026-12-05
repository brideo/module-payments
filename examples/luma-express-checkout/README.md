# Example: Express Checkout buttons in a Luma theme

Layout overrides for the Express Checkout (wallet) buttons the module adds to Luma product and cart pages. Copy the
`UpturnStudio_Payments` folder into your child theme, for example
`app/design/frontend/<Vendor>/<theme>/UpturnStudio_Payments/layout/`, and keep the parts you need. See
[docs/express-checkout.md](../../docs/express-checkout.md) for setup and Apple Pay domain registration.

| File | Shows how to |
| --- | --- |
| `UpturnStudio_Payments/layout/catalog_product_view.xml` | Set the button type and theme, hide redirect-based buttons (PayPal, Klarna, Amazon Pay), and hide the buttons for products with options |
| `UpturnStudio_Payments/layout/checkout_cart_index.xml` | Move the cart buttons above Proceed to Checkout and show Apple Pay and Google Pay only |

`express_options` is passed unchanged to Stripe's `elements.create('expressCheckout', options)`. For every option,
see [Stripe's Express Checkout Element reference](https://docs.stripe.com/js/elements_object/create_express_checkout_element).
Layout XML passes numbers as strings, so set the button height in the admin
(**Express Checkout Button Height**).

After copying:

```bash
herd php bin/magento cache:clean layout block_html full_page
```

## Styling

The container is `.upturn-express-checkout`, with `.upturn-express-checkout-product` or
`.upturn-express-checkout-cart`. Add rules in your theme's `web/css/source/_extend.less`, for example:

```less
.upturn-express-checkout-product {
    max-width: 320px;
}
```
