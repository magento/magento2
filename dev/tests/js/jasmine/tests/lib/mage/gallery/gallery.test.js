/**
 * Copyright 2020 Adobe
 * All Rights Reserved.
 */

/* eslint-disable max-nested-callbacks */
define([
    'mage/gallery/gallery',
    'jquery',
    'text!mage/gallery/gallery.html'
], function (Gallery, $, galleryTpl) {
    'use strict';

    var gallery,
        options,
        element,
        jqueryDataMock,
        originSpy;

    beforeEach(function () {
        options = {
            options: {
                allowfullscreen: true,
                arrows: true,
                height: 700,
                keyboard: true,
                loop: true,
                nav: 'thumbs',
                navarrows: true,
                navdir: 'horizontal',
                navtype: 'slides',
                showCaption: false,
                thumbheight: 110,
                thumbwidth: 88,
                transition: 'slide',
                transitionduration: 500,
                width: 700,
                whiteBorders: 0
            },
            fullscreen: {
                arrows: true,
                loop: true,
                nav: 'thumbs',
                navarrows: false,
                navdir: 'horizontal',
                navtype: 'slides',
                showCaption: false,
                transition: 'slide',
                transitionduration: 500
            },
            breakpoints: {
                mobile: {}
            },
            data: [
                {
                    caption: 'Simple product',
                    isMain: true,
                    position: '1',
                    type: 'image',
                    videoUrl: null,
                    thumb: '',
                    full: '',
                    img: ''
                }
            ],
            magnifierOpts: {
                enabled: false,
                eventType: 'hover',
                fullscreenzoom: '20',
                height: 100,
                largeWrapper: '[data-gallery-role=\'magnifier\']',
                left: 10,
                mode: 'outside',
                thumb: '.fotorama__img',
                top: 10,
                width: 100,
                zoomable: false
            }
        };
        element = $('<div class="gallery-placeholder' +
            ' _block-content-loading" data-gallery-role="gallery-placeholder">' +
            '<img alt="main product photo" class="gallery-placeholder__image" src="">' +
            '</div>');
    });

    describe('"initGallery" method', function () {
        it('Verify gallery initialization', function () {
            originSpy = $.fn.data;
            jqueryDataMock = {
                setOptions: jasmine.createSpy().and.returnValue(true),
                updateOptions: jasmine.createSpy().and.returnValue(true)
            };
            spyOn($.fn, 'data').and.callFake(function () {
                return jqueryDataMock;
            });

            gallery = new Gallery(options, element);
            expect(gallery.settings.$elementF.class).toBe(element[1]);
            expect(gallery.settings.fullscreenConfig).toBeDefined();
            expect(gallery.settings.fotoramaApi).toBeDefined();
            expect(gallery.settings.data).toBeDefined();
            expect(gallery.settings.api).toBeDefined();
            expect(gallery.settings.activeBreakpoint).toEqual({});
            expect(gallery.config.options.height).toEqual(element.height());

            $.fn.data = originSpy;
        });

        it('Verify gallery navigation is set properly as dots if specified in options', function () {
            // added
            options.breakpoints = {
                mobile: {
                    conditions: {
                        'max-width': '767px'
                    },
                    options: {
                        options: {
                            nav: 'dots'
                        }
                    }
                },
                desktop: {
                    conditions: {
                        'min-width': '1024px'
                    },
                    options: {
                        options: {
                            nav: 'thumbs'
                        }
                    }
                }
            };

            originSpy = $.fn.data;
            jqueryDataMock = {
                setOptions: jasmine.createSpy().and.returnValue(true),
                updateOptions: jasmine.createSpy().and.returnValue(true)
            };
            spyOn($.fn, 'data').and.callFake(function () {
                return jqueryDataMock;
            });

            gallery = new Gallery(options, element);

            options.breakpoints.mobile.options.options.arrows = false;
            expect(JSON.stringify(gallery.settings.activeBreakpoint))
              .toEqual(JSON.stringify(options.breakpoints.mobile.options));

            $.fn.data = originSpy;
        });

    });
    describe('"_useStartFrame" method', function () {
        it('Builds the gallery around the image of the page and leaves the image where it is', function () {
            var image, frame, stage;

            element = $('<div class="gallery-placeholder _block-content-loading"' +
                ' data-gallery-role="gallery-placeholder">' +
                '<div data-gallery-start="gallery"><div data-gallery-start="wrap"><div data-gallery-start="stage">' +
                '<div data-gallery-start="shaft"><div data-gallery-start="frame">' +
                '<img alt="main product photo" class="gallery-placeholder__image" src="">' +
                '</div></div></div></div></div>' +
                '</div>');
            image = element.find('img')[0];
            frame = Gallery.prototype._useStartFrame(element, galleryTpl);
            stage = element.find('.fotorama__stage');

            expect(frame).toBe(element.find('[data-gallery-start="frame"]')[0]);
            expect(image.parentNode).toBe(frame);
            expect($(frame).parent().is('.fotorama__stage__shaft[data-gallery-start="shaft"]')).toBe(true);
            expect($(frame).closest('.fotorama__wrap').parent().is('[data-gallery-role="gallery"]')).toBe(true);
            expect(element.find('.fotorama__wrap').length).toBe(1);
            expect(element.find('[data-gallery-role="gallery"]').length).toBe(1);
            expect(stage.children('.fotorama__arr--prev').nextAll('.fotorama__stage__shaft').length).toBe(1);
            expect(stage.children('.fotorama__stage__shaft').nextAll('.fotorama__arr--next').length).toBe(1);
            expect(element.find('.fotorama__nav-wrap').length).toBe(1);
            expect(element.children('[data-gallery-role="magnifier"]').length).toBe(1);
        });

        it('Takes an image that stands in a picture element', function () {
            var frame;

            element = $('<div data-gallery-role="gallery-placeholder">' +
                '<div data-gallery-start="gallery"><div data-gallery-start="wrap"><div data-gallery-start="stage">' +
                '<div data-gallery-start="shaft"><div data-gallery-start="frame">' +
                '<picture><source media="(max-width: 600px)" srcset="">' +
                '<img class="gallery-placeholder__image" src=""></picture>' +
                '</div></div></div></div></div>' +
                '</div>');
            frame = Gallery.prototype._useStartFrame(element, galleryTpl);

            expect(frame).toBe(element.find('[data-gallery-start="frame"]')[0]);
            expect(element.find('img')[0].parentNode.nodeName).toBe('PICTURE');
            expect($(frame).parent().is('.fotorama__stage__shaft')).toBe(true);
        });

        it('Leaves a page without a place for the first frame as it is', function () {
            expect(Gallery.prototype._useStartFrame(element, galleryTpl)).toBe(null);
            expect(element.children().length).toBe(1);
            expect(element.children('img.gallery-placeholder__image').length).toBe(1);
        });

        it('Leaves the page as it is when the template has no stage shaft', function () {
            element = $('<div><div data-gallery-start="gallery"><div data-gallery-start="wrap">' +
                '<div data-gallery-start="stage"><div data-gallery-start="shaft"><div data-gallery-start="frame">' +
                '<img class="gallery-placeholder__image" src=""></div></div></div></div></div></div>');

            expect(Gallery.prototype._useStartFrame(element, '<div data-gallery-role="gallery"></div>')).toBe(null);
            expect(element.find('[data-gallery-role="gallery"]').length).toBe(0);
        });
    });
});
