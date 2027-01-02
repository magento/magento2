/**
 * Copyright 2026 Adobe
 * All Rights Reserved.
 */

/* global productConfigure */
define(['jquery', 'Magento_Ui/js/lib/view/utils/dom-observer'], function ($, domObserver) {
    'use strict';

    describe('Magento_Catalog/catalog/product/composite/configure', function () {
        var callback, confirmed, popups;

        /**
         * Passes an iframe load to the configurator, as configure.phtml does.
         */
        function onIFrameLoad() {
            if (window.productConfigure) {
                productConfigure.onLoadIFrame();
            }
        }

        /**
         * Adds the popup from configure.phtml at the top of the page.
         */
        function addPopup() {
            var popup = $(
                '<div><div id="product_composite_configure">' +
                '<iframe id="product_composite_configure_iframe" name="product_composite_configure_iframe"></iframe>' +
                '<form id="product_composite_configure_form" target="product_composite_configure_iframe">' +
                '<div id="product_composite_configure_messages"><div class="message error"><div></div></div></div>' +
                '<div id="product_composite_configure_form_fields"></div>' +
                '<div id="product_composite_configure_form_additional"></div>' +
                '<div id="product_composite_configure_form_confirmed"></div>' +
                '<input type="hidden" name="as_js_varname" value="iFrameResponse"/></form>' +
                '<div id="product_composite_configure_confirmed"></div></div></div>'
            ).prependTo(document.body);

            popup.find('iframe').on('load', onIFrameLoad);
            popups = popups.add(popup);
        }

        /**
         * Prepares a confirmed product once the configurator is loaded.
         *
         * @param {Function} done
         */
        function prepare(done) {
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
        }

        /**
         * Returns product fields after the page has settled, as a server would.
         *
         * @param {String} url
         * @param {Object} request
         */
        function respond(url, request) {
            setTimeout(request.onSuccess.bind(null, {
                responseText: '<input name="qty"/>'
            }));
        }

        /**
         * Checks that the open popup has the product fields.
         *
         * @param {Function} done
         */
        function expectFieldsInOpenPopup(done) {
            expect($('.modal-slide._show').length).toBe(1);
            expect($('.modal-slide._show input[name="qty"]').length).toBe(1);
            done();
        }

        beforeEach(function (done) {
            popups = $();
            addPopup();
            require(['Magento_Catalog/catalog/product/composite/configure'], prepare.bind(null, done));
        });

        afterEach(function () {
            domObserver.off('#product_composite_configure');
            $('.modals-wrapper').remove();
            $(document.body).removeClass('_has-modal');
            popups.remove();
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

        it('shows the product fields in the open popup when the page has two', function (done) {
            spyOn(Ajax, 'Request').and.callFake(respond);
            productConfigure.addListType('wishlist', {
                urlFetch: 'about:blank'
            });
            productConfigure.setShowWindowCallback('wishlist', expectFieldsInOpenPopup.bind(null, done));

            addPopup();
            productConfigure.showItemConfiguration('wishlist', 1);
        });
    });
});
