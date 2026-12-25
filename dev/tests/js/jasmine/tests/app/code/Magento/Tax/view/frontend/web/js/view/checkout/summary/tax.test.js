/**
 * Copyright 2026 Adobe
 * All Rights Reserved.
 */

/* eslint max-nested-callbacks: 0 */
// jscs:disable jsDoc
define(['squire'], function (Squire) {
    'use strict';

    var injector = new Squire(),
        mocks = {
            'Magento_Checkout/js/model/totals': {
                totals: jasmine.createSpy()
            }
        },
        originalLocale = window.LOCALE,
        obj;

    beforeEach(function (done) {
        window.checkoutConfig = {
            quoteData: {}
        };
        injector.mock(mocks);
        injector.require(['Magento_Tax/js/view/checkout/summary/tax'], function (Constr) {
            obj = new Constr({
                provider: 'provName',
                name: '',
                index: ''
            });
            done();
        });
    });

    afterEach(function () {
        window.LOCALE = originalLocale;

        try {
            injector.clean();
            injector.remove();
        } catch (e) { // eslint-disable-line no-unused-vars
        }
    });

    describe('Magento_Tax/js/view/checkout/summary/tax', function () {
        describe('"formatPercent" method', function () {
            it('Uses the decimal separator of the current locale.', function () {
                window.LOCALE = 'de-DE';
                expect(obj.formatPercent('50.1000')).toBe('50,1');
                expect(obj.formatPercent(7.1234)).toBe('7,1234');
            });
            it('Keeps the decimal point for a locale that uses it.', function () {
                window.LOCALE = 'en-US';
                expect(obj.formatPercent('8.2500')).toBe('8.25');
            });
            it('Shows a whole number without decimals.', function () {
                window.LOCALE = 'de-DE';
                expect(obj.formatPercent('19.0000')).toBe('19');
            });
            it('Falls back to en-US when no locale is set.', function () {
                window.LOCALE = undefined;
                expect(obj.formatPercent('8.2500')).toBe('8.25');
            });
        });
    });
});
