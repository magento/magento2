/**
 * Copyright 2018 Adobe
 * All Rights Reserved.
 */
/* eslint-disable max-nested-callbacks */
/*jscs:disable jsDoc*/

define([
    'squire',
    'jquery',
    'ko'
], function (Squire, $, ko) {
    'use strict';

    describe('Magento_Checkout/js/sidebar', function () {
        var injector = new Squire(),
            mocks = {
                'Magento_Customer/js/customer-data': {
                    get: function () {
                        return ko.observable();
                    }
                }
            },
            sidebar,
            cartData = {
                'items': [
                    {
                        'item_id': 1,
                        'product_sku': 'bundle',
                        'product_id': '1'
                    },
                    {
                        'item_id': 5,
                        'product_sku': 'simple',
                        'product_id': '5'
                    },
                    {
                        'item_id': 7,
                        'product_sku': 'configurable',
                        'product_id': '7'
                    }
                ]
            },
            cart = ko.observable(cartData);

        beforeEach(function (done) {
            injector.mock(mocks);
            injector.require(['Magento_Checkout/js/sidebar'], function (Constr) {
                sidebar = new Constr;
                done();
            });
        });

        describe('Check remove mini-cart item callback.', function () {
            beforeEach(function () {
                spyOn(jQuery.fn, 'trigger');
                spyOn(mocks['Magento_Customer/js/customer-data'], 'get').and.returnValue(cart);
            });

            it('Method "_removeItemAfter" is defined', function () {
                expect(sidebar._removeItemAfter).toBeDefined();
            });

            it('Cart item is exists', function () {
                var elem = $('<input>').data('cart-item', 5);

                sidebar._removeItemAfter(elem);
                expect(mocks['Magento_Customer/js/customer-data'].get).toHaveBeenCalledWith('cart');
                expect(jQuery('body').trigger).toHaveBeenCalledWith('ajax:removeFromCart', {
                    'productIds': ['5'], 'productInfo': [{
                        'id': '5'
                    }]
                });
            });

            it('Cart item doesn\'t exists', function () {
                var elem = $('<input>').data('cart-item', 100);

                sidebar._removeItemAfter(elem);
                expect(jQuery('body').trigger).not.toHaveBeenCalled();
            });

            it('Redirects to shopping cart when removing the item currently being configured', function () {
                var elem = $('<input>').data('cart-item', 5);

                sidebar.shoppingCartUrl = 'https://example.com/checkout/cart/';
                spyOn(sidebar, '_getCurrentUrl')
                    .and.returnValue('https://example.com/checkout/cart/configure/id/5/product_id/5/');
                spyOn(sidebar, '_redirect');
                spyOn(sidebar, '_reload');

                sidebar._removeItemAfter(elem);

                expect(sidebar._redirect).toHaveBeenCalledWith('https://example.com/checkout/cart/');
                expect(sidebar._reload).not.toHaveBeenCalled();
            });

            it('Redirects to cart when removing configured item even if cart data already cleared', function () {
                var elem = $('<input>').data('cart-item', 100);

                sidebar.shoppingCartUrl = 'https://example.com/checkout/cart/';
                spyOn(sidebar, '_getCurrentUrl')
                    .and.returnValue('https://example.com/checkout/cart/configure/product_id/9/id/100/?foo=1');
                spyOn(sidebar, '_redirect');
                spyOn(sidebar, '_reload');

                sidebar._removeItemAfter(elem);

                expect(jQuery('body').trigger).not.toHaveBeenCalled();
                expect(sidebar._redirect).toHaveBeenCalledWith('https://example.com/checkout/cart/');
                expect(sidebar._reload).not.toHaveBeenCalled();
            });

            it('Redirects to shopping cart when configure URL uses query parameter id', function () {
                var elem = $('<input>').data('cart-item', 5);

                sidebar.shoppingCartUrl = 'https://example.com/checkout/cart/';
                spyOn(sidebar, '_getCurrentUrl')
                    .and.returnValue('https://example.com/checkout/cart/configure/?product_id=9&id=5#top');
                spyOn(sidebar, '_redirect');
                spyOn(sidebar, '_reload');

                sidebar._removeItemAfter(elem);

                expect(sidebar._redirect).toHaveBeenCalledWith('https://example.com/checkout/cart/');
                expect(sidebar._reload).not.toHaveBeenCalled();
            });

            it('Does not reload or redirect when removing a different item on configure page', function () {
                var elem = $('<input>').data('cart-item', 7);

                sidebar.shoppingCartUrl = 'https://example.com/checkout/cart/';
                spyOn(sidebar, '_getCurrentUrl')
                    .and.returnValue('https://example.com/checkout/cart/configure/id/5/product_id/5/');
                spyOn(sidebar, '_redirect');
                spyOn(sidebar, '_reload');

                sidebar._removeItemAfter(elem);

                expect(sidebar._redirect).not.toHaveBeenCalled();
                expect(sidebar._reload).not.toHaveBeenCalled();
            });

            it('Does not treat partial id prefix as matching configured item', function () {
                var elem = $('<input>').data('cart-item', 5);

                sidebar.shoppingCartUrl = 'https://example.com/checkout/cart/';
                spyOn(sidebar, '_getCurrentUrl')
                    .and.returnValue('https://example.com/checkout/cart/configure/id/50/product_id/5/');
                spyOn(sidebar, '_redirect');
                spyOn(sidebar, '_reload');

                sidebar._removeItemAfter(elem);

                expect(sidebar._redirect).not.toHaveBeenCalled();
                expect(sidebar._reload).not.toHaveBeenCalled();
            });

            it('Reloads when removing an item on the shopping cart page', function () {
                var elem = $('<input>').data('cart-item', 5);

                sidebar.shoppingCartUrl = 'https://example.com/checkout/cart/';
                spyOn(sidebar, '_getCurrentUrl').and.returnValue('https://example.com/checkout/cart/');
                spyOn(sidebar, '_redirect');
                spyOn(sidebar, '_reload');

                sidebar._removeItemAfter(elem);

                expect(sidebar._reload).toHaveBeenCalled();
                expect(sidebar._redirect).not.toHaveBeenCalled();
            });

            it('Reloads shopping cart page even when productData is undefined', function () {
                var elem = $('<input>').data('cart-item', 100);

                sidebar.shoppingCartUrl = 'https://example.com/checkout/cart/';
                spyOn(sidebar, '_getCurrentUrl').and.returnValue('https://example.com/checkout/cart/');
                spyOn(sidebar, '_redirect');
                spyOn(sidebar, '_reload');

                sidebar._removeItemAfter(elem);

                expect(jQuery('body').trigger).not.toHaveBeenCalled();
                expect(sidebar._reload).toHaveBeenCalled();
                expect(sidebar._redirect).not.toHaveBeenCalled();
            });

            it('Reloads when removing an item on the shopping cart index URL with query string', function () {
                var elem = $('<input>').data('cart-item', 5);

                sidebar.shoppingCartUrl = 'https://example.com/checkout/cart/';
                spyOn(sidebar, '_getCurrentUrl').and.returnValue('https://example.com/checkout/cart/index/?p=1');
                spyOn(sidebar, '_redirect');
                spyOn(sidebar, '_reload');

                sidebar._removeItemAfter(elem);

                expect(sidebar._reload).toHaveBeenCalled();
                expect(sidebar._redirect).not.toHaveBeenCalled();
            });

            it('Does not reload or redirect when removing an item on a non-cart page', function () {
                var elem = $('<input>').data('cart-item', 5);

                sidebar.shoppingCartUrl = 'https://example.com/checkout/cart/';
                spyOn(sidebar, '_getCurrentUrl').and.returnValue('https://example.com/some-product.html');
                spyOn(sidebar, '_redirect');
                spyOn(sidebar, '_reload');

                sidebar._removeItemAfter(elem);

                expect(sidebar._redirect).not.toHaveBeenCalled();
                expect(sidebar._reload).not.toHaveBeenCalled();
            });
        });

        describe('Check update item quantity callback.', function () {
            beforeEach(function () {
                spyOn(jQuery.fn, 'trigger');
                spyOn(mocks['Magento_Customer/js/customer-data'], 'get').and.returnValue(cart);
            });

            it('Method "_updateItemQtyAfter" is defined', function () {
                expect(sidebar._updateItemQtyAfter).toBeDefined();
            });

            it('Cart item is exists', function () {
                var elem = $('<input>').data('cart-item', 5);

                spyOn(sidebar, '_hideItemButton');

                sidebar._updateItemQtyAfter(elem);
                expect(mocks['Magento_Customer/js/customer-data'].get).toHaveBeenCalledWith('cart');
                expect(jQuery('body').trigger).toHaveBeenCalledWith('ajax:updateCartItemQty');
                expect(sidebar._hideItemButton).toHaveBeenCalledWith(elem);
            });

            it('Cart item doesn\'t exists', function () {
                var elem = $('<input>').data('cart-item', 100);

                spyOn(sidebar, '_hideItemButton');

                sidebar._updateItemQtyAfter(elem);
                expect(jQuery('body').trigger).not.toHaveBeenCalled();
                expect(sidebar._hideItemButton).toHaveBeenCalledWith(elem);
            });
        });

        describe('Check _showItemButton uses relative sibling lookup.', function () {
            it('Shows sibling update button when qty is valid', function () {
                var container = $('<div></div>'),
                    qtyInput = $('<input class="cart-item-qty">')
                        .data('cart-item', 5)
                        .data('item-qty', 1)
                        .val('2'),
                    updateButton = $('<button class="update-cart-item">').hide();

                container.append(qtyInput).append(updateButton);

                sidebar.options = sidebar.options || {};
                sidebar.options.item = {
                    qty: ':input.cart-item-qty',
                    button: ':button.update-cart-item'
                };

                spyOn($.fn, 'show');
                sidebar._showItemButton(qtyInput);

                expect($.fn.show).toHaveBeenCalled();
            });
        });

        describe('Check _hideItemButton uses relative sibling lookup.', function () {
            it('Hides sibling update button', function () {
                var container = $('<div></div>'),
                    qtyInput = $('<input class="cart-item-qty">')
                        .data('cart-item', 5),
                    updateButton = $('<button class="update-cart-item">');

                container.append(qtyInput).append(updateButton);

                sidebar.options = sidebar.options || {};
                sidebar.options.item = {
                    qty: ':input.cart-item-qty',
                    button: ':button.update-cart-item'
                };

                spyOn($.fn, 'hide');
                sidebar._hideItemButton(qtyInput);

                expect($.fn.hide).toHaveBeenCalled();
            });
        });

        describe('Check _updateItemQty uses relative sibling lookup.', function () {
            it('Reads qty from sibling input', function () {
                var container = $('<div></div>'),
                    updateButton = $('<button class="update-cart-item">')
                        .data('cart-item', 5),
                    qtyInput = $('<input class="cart-item-qty">').val('3');

                container.append(updateButton).append(qtyInput);

                sidebar.options = sidebar.options || {};
                sidebar.options.item = {
                    qty: ':input.cart-item-qty',
                    button: ':button.update-cart-item'
                };
                sidebar.options.url = {
                    update: 'http://example.com/updateItemQty'
                };

                spyOn(sidebar, '_ajax');
                sidebar._updateItemQty(updateButton);

                expect(sidebar._ajax).toHaveBeenCalledWith(
                    'http://example.com/updateItemQty',
                    jasmine.objectContaining({
                        'item_id': 5,
                        'item_qty': '3'
                    }),
                    updateButton,
                    sidebar._updateItemQtyAfter
                );
            });
        });
    });
});
