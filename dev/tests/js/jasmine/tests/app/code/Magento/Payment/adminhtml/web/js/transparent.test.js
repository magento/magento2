/**
 * Copyright 2020 Adobe
 * All Rights Reserved.
 */

/*eslint-disable max-nested-callbacks*/
/*jscs:disable jsDoc*/
define([
    'jquery',
    'jquery/validate',
    'Magento_Payment/js/transparent'
], function ($) {
    'use strict';

    var containerEl,
        formEl,
        jQueryAjax;

    function init(config) {
        var defaultConfig = {
            orderSaveUrl: '/',
            gateway: 'payflowpro',
            editFormSelector: '#' + formEl.id
        };

        $(formEl).find(':radio[value="payflowpro"]').prop('checked', 'checked');
        $(formEl).transparent($.extend({}, defaultConfig, config || {}));
    }

    beforeEach(function () {
        if (!window.FORM_KEY) {
            window.FORM_KEY = '61d0c9da0aa473d214f61913967cc0ea';
        }
        $('<div id="admin_edit_order_form_container">' +
            '<form id="admin_edit_order_form" action="/">' +
                '<input type="radio" name="payment[method]" value="payflowpro"/>' +
                '<input type="radio" name="payment[method]" value="money_order"/>' +
            '</form>' +
            '</div>'
        ).appendTo(document.body);
        containerEl = document.getElementById('admin_edit_order_form_container');
        formEl = document.getElementById('admin_edit_order_form');
        jQueryAjax = $.ajax;
    });

    afterEach(function () {
        $(containerEl).remove();
        formEl = undefined;
        containerEl = undefined;
        $.ajax = jQueryAjax;
        jQueryAjax = undefined;
    });

    describe('Magento_Payment/js/transparent', function () {
        describe('beforeSubmitOrder handler', function () {
            it('is registered when selected payment method requires transparent', function () {
                init();
                expect(($._data(formEl, 'events') || {}).beforeSubmitOrder[0].type).toBe('beforeSubmitOrder');
                expect(($._data(formEl, 'events') || {}).beforeSubmitOrder[0].namespace).toBe('payflowpro');
            });
            it('is not registered when selected payment method does not require transparent', function () {
                init();
                $(formEl).find(':radio[value="money_order"]').prop('checked', 'checked');
                $(formEl).trigger('changePaymentMethod', ['money_order']);
                expect(($._data(formEl, 'events') || {}).beforeSubmitOrder).toBeUndefined();
            });
            it('returns false to prevent normal order creation', function () {
                var beforeSubmitOrderEvent;

                $.ajax = jasmine.createSpy();
                init({
                    orderSaveUrl: '/admin/paypal/transparent/requestSecureToken'
                });
                beforeSubmitOrderEvent = $.Event('beforeSubmitOrder');
                $(formEl).trigger(beforeSubmitOrderEvent);
                expect($.ajax).toHaveBeenCalledWith(jasmine.objectContaining({
                    url: '/admin/paypal/transparent/requestSecureToken',
                    type: 'post'
                }));
                expect(beforeSubmitOrderEvent.result).toBe(false);
                expect(beforeSubmitOrderEvent.isImmediatePropagationStopped()).toBe(true);
            });
        });
        describe('secure token response', function () {
            function submitOrderWithResponse(response) {
                $.ajax = jasmine.createSpy().and.callFake(function (settings) {
                    settings.success.call(settings.context, response);
                });
                spyOn($.mage.transparent.prototype, '_redirectTo');
                spyOn($.mage.transparent.prototype, '_postPaymentToGateway');
                spyOn($.mage.transparent.prototype, '_processErrors');
                init();
                $(formEl).trigger($.Event('beforeSubmitOrder'));
            }

            it('redirects to the login page when the admin session has expired', function () {
                submitOrderWithResponse({
                    ajaxExpired: 1,
                    ajaxRedirect: '/admin/'
                });
                expect($.mage.transparent.prototype._redirectTo).toHaveBeenCalledWith('/admin/');
                expect($.mage.transparent.prototype._postPaymentToGateway).not.toHaveBeenCalled();
                expect($.mage.transparent.prototype._processErrors).not.toHaveBeenCalled();
            });
            it('posts the payment to the gateway when the secure token is returned', function () {
                var response = {
                    success: true,
                    error: false,
                    payflowpro: {
                        fields: {
                            securetoken: 'token',
                            securetokenid: 'token-id'
                        }
                    }
                };

                submitOrderWithResponse(response);
                expect($.mage.transparent.prototype._postPaymentToGateway).toHaveBeenCalledWith(response);
                expect($.mage.transparent.prototype._redirectTo).not.toHaveBeenCalled();
                expect($.mage.transparent.prototype._processErrors).not.toHaveBeenCalled();
            });
            it('shows errors when the secure token is not returned', function () {
                var response = {
                    success: false,
                    error: true,
                    'error_messages': 'Your payment has been declined. Please try again.'
                };

                submitOrderWithResponse(response);
                expect($.mage.transparent.prototype._processErrors).toHaveBeenCalledWith(response);
                expect($.mage.transparent.prototype._redirectTo).not.toHaveBeenCalled();
                expect($.mage.transparent.prototype._postPaymentToGateway).not.toHaveBeenCalled();
            });
        });
    });
});
