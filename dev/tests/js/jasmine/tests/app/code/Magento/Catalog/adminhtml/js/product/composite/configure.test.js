/**
 * Copyright 2026 Adobe
 * All Rights Reserved.
 */

/* global productConfigure */
define(['jquery'], function ($) {
    'use strict';

    describe('Magento_Catalog/catalog/product/composite/configure', function () {
        var callback, confirmed, container;

        beforeEach(function (done) {
            container = $(
                '<div><div id="product_composite_configure">' +
                '<iframe id="product_composite_configure_iframe" name="product_composite_configure_iframe"></iframe>' +
                '<form id="product_composite_configure_form" target="product_composite_configure_iframe">' +
                '<div id="product_composite_configure_messages"><div class="message error"><div></div></div></div>' +
                '<div id="product_composite_configure_form_fields"></div>' +
                '<div id="product_composite_configure_form_additional"></div>' +
                '<div id="product_composite_configure_form_confirmed"></div>' +
                '<input type="hidden" name="as_js_varname" value="iFrameResponse"/></form>' +
                '<div id="product_composite_configure_confirmed"></div></div></div>'
            ).appendTo(document.body);

            require(['Magento_Catalog/catalog/product/composite/configure'], function () {
                productConfigure.initialize();
                callback = jasmine.createSpy('onLoadIFrame');
                productConfigure.addListType('product_to_add', {
                    urlSubmit: 'about:blank'
                });
                productConfigure.setOnLoadIFrameCallback('product_to_add', callback);
                productConfigure.current.listType = 'product_to_add';
                confirmed = $('<div><input name="options[1]" value="2"/></div>')
                    .attr('id', 'product_composite_configure_confirmed[product_to_add][1]')
                    .appendTo(productConfigure.blockConfirmed);
                spyOn(productConfigure.blockForm, 'submit');
                done();
            });
        });

        afterEach(function () {
            $('.modals-wrapper').remove();
            container.remove();
        });

        it('keeps confirmed options when the iframe loads without a submission', function () {
            productConfigure.onLoadIFrame();

            expect(callback).not.toHaveBeenCalled();
            expect($.contains(productConfigure.blockConfirmed, confirmed[0])).toBe(true);
        });

        it('handles the response to a submission once', function () {
            productConfigure.submit('product_to_add');
            productConfigure.blockIFrame.contentWindow[productConfigure.iFrameJSVarname] = {
                items: ''
            };
            productConfigure.onLoadIFrame();
            productConfigure.onLoadIFrame();

            expect(callback).toHaveBeenCalledTimes(1);
            expect($.contains(productConfigure.blockConfirmed, confirmed[0])).toBe(false);
        });
    });
});
