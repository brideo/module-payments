/**
 * UpturnStudio_Payments: registers the Luma checkout renderers for Upturn payment methods.
 */
define([
    'uiComponent',
    'Magento_Checkout/js/model/payment/renderer-list'
], function (Component, rendererList) {
    'use strict';

    rendererList.push({
        type: 'upturn_stripe',
        component: 'UpturnStudio_Payments/js/view/payment/method-renderer/upturn-stripe'
    });

    return Component.extend({});
});
