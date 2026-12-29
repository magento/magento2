/**
 * Copyright 2026 Adobe
 * All Rights Reserved.
 */

define([
    'Magento_Checkout/js/model/quote',
    'Magento_Checkout/js/action/select-shipping-method'
], function (quote, selectShippingMethodAction) {
    'use strict';

    /**
     * Select the shipping method that the quote already has, for example after a return from checkout.
     *
     * The shipping estimation does this together with the shipping rates. Without it the cart totals would include
     * the shipping amount, but would not show it.
     */
    return function () {
        var shippingMethod = window.checkoutConfig.selectedShippingMethod;

        if (shippingMethod && !quote.shippingMethod()) {
            selectShippingMethodAction(shippingMethod);
        }
    };
});
