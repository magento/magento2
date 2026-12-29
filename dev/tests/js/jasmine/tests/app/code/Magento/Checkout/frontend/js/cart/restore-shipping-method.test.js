/**
 * Copyright 2026 Adobe
 * All Rights Reserved.
 */

/* eslint max-nested-callbacks: 0 */

define(['squire', 'ko'], function (Squire, ko) {
    'use strict';

    describe('Magento_Checkout/js/cart/restore-shipping-method', function () {
        var injector,
            checkoutConfig,
            quote,
            restoreShippingMethod,
            flatRate = {
                'carrier_code': 'flatrate',
                'method_code': 'flatrate'
            };

        beforeEach(function (done) {
            checkoutConfig = window.checkoutConfig;
            window.checkoutConfig = {
                selectedShippingMethod: flatRate
            };
            quote = {
                shippingMethod: ko.observable(null)
            };
            injector = new Squire();
            // The action is the real one, but it has to get the same quote.
            injector.mock('Magento_Checkout/js/model/quote', quote);
            injector.require(['Magento_Checkout/js/cart/restore-shipping-method'], function (restore) {
                restoreShippingMethod = restore;
                done();
            });
        });

        afterEach(function () {
            window.checkoutConfig = checkoutConfig;
            injector.clean();
            injector.remove();
        });

        it('selects the shipping method that was selected at checkout', function () {
            restoreShippingMethod();

            expect(quote.shippingMethod()).toEqual(flatRate);
        });

        it('keeps a shipping method that is already selected', function () {
            var tableRate = {
                'carrier_code': 'tablerate',
                'method_code': 'bestway'
            };

            quote.shippingMethod(tableRate);
            restoreShippingMethod();

            expect(quote.shippingMethod()).toEqual(tableRate);
        });

        it('selects nothing when the quote has no shipping method', function () {
            window.checkoutConfig.selectedShippingMethod = null;
            restoreShippingMethod();

            expect(quote.shippingMethod()).toBeNull();
        });
    });
});
