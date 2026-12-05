/**
 * UpturnStudio_Payments: Express Checkout (wallet) buttons in the minicart.
 *
 * The minicart only renders this region while the cart has items, and re-renders it when the cart empties and
 * fills again, so the buttons mount on render and are destroyed with their DOM node.
 */
define([
    'ko',
    'uiComponent',
    'UpturnStudio_Payments/js/express-checkout'
], function (ko, Component, expressCheckout) {
    'use strict';

    return Component.extend({
        defaults: {
            template: 'UpturnStudio_Payments/minicart/express-checkout'
        },

        /**
         * @return {Object|null} window.checkout.upturnExpressCheckout
         */
        getExpressConfig: function () {
            return (window.checkout || {}).upturnExpressCheckout || null;
        },

        /**
         * @return {Boolean}
         */
        isEnabled: function () {
            return !!this.getExpressConfig();
        },

        /**
         * Knockout afterRender: mount the buttons into the container.
         *
         * @param {HTMLElement} element
         */
        mountButtons: function (element) {
            var instance = expressCheckout(this.getExpressConfig(), element);

            ko.utils.domNodeDisposal.addDisposeCallback(element, function () {
                instance.destroy();
            });
        }
    });
});
