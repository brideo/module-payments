/**
 * UpturnStudio_Payments
 *
 * Stripe.js must always load from js.stripe.com (PCI). "?noext" stops RequireJS appending ".js".
 */
var config = {
    paths: {
        upturnStripeJs: 'https://js.stripe.com/v3/?noext'
    },
    shim: {
        upturnStripeJs: {
            exports: 'Stripe'
        }
    }
};
