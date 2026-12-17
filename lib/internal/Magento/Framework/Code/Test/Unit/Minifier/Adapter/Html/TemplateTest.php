<?php
/**
 * Copyright 2026 Adobe
 * All Rights Reserved.
 */
declare(strict_types=1);

namespace Magento\Framework\Code\Test\Unit\Minifier\Adapter\Html;

use Magento\Framework\Code\Minifier\Adapter\Html\Template;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class TemplateTest extends TestCase
{
    /**
     * @param string $content
     * @param string $expected
     * @return void
     */
    #[DataProvider('minifyDataProvider')]
    public function testMinify(string $content, string $expected): void
    {
        $this->assertSame($expected, (new Template())->minify($content));
    }

    /**
     * @return array
     */
    public static function minifyDataProvider(): array
    {
        return [
            'license comment and indentation' => [
                'content' => <<<HTML
<!--
/**
 * Copyright © Magento, Inc. All rights reserved.
 * See COPYING.txt for license details.
 */
-->
<div data-role="loader" class="loading-mask" style="position: absolute;">
    <div class="loader">
        <img src="<%= loaderImageHref %>" alt="Loading..." title="Loading..." style="position: absolute;">
    </div>
</div>

HTML,
                'expected' => '<div data-role="loader" class="loading-mask" style="position: absolute;"> '
                    . '<div class="loader"> <img src="<%= loaderImageHref %>" alt="Loading..." '
                    . 'title="Loading..." style="position: absolute;"> </div> </div>',
            ],
            'knockout virtual elements are kept' => [
                'content' => <<<HTML
<!-- ko if: isVisible -->
    <!-- render the label -->
    <span data-bind="i18n: 'Label'"></span>
    <!--ko text: value--><!--/ko-->
<!-- /ko -->
HTML,
                'expected' => '<!-- ko if: isVisible --> <span data-bind="i18n: \'Label\'"></span> '
                    . '<!--ko text: value--><!--/ko--> <!-- /ko -->',
            ],
            'comments starting with "ko" prefix are not knockout comments' => [
                'content' => "<div><!-- kopeck --></div>",
                'expected' => '<div> </div>',
            ],
            'conditional comments are kept' => [
                'content' => "<div>\n<!--[if IE]><p>IE</p><![endif]-->\n</div>",
                'expected' => '<div> <!--[if IE]><p>IE</p><![endif]--> </div>',
            ],
            'whitespace sensitive elements are kept' => [
                'content' => "<div>\n    <pre>  a\n  b</pre>\n    <textarea>x\n\n y</textarea>\n"
                    . "<script type=\"text/x-magento-template\">\n  <!-- inside -->\n</script>\n</div>",
                'expected' => "<div> <pre>  a\n  b</pre> <textarea>x\n\n y</textarea> "
                    . "<script type=\"text/x-magento-template\">\n  <!-- inside -->\n</script> </div>",
            ],
            'empty content' => [
                'content' => '',
                'expected' => '',
            ],
            'whitespace only content' => [
                'content' => "\n",
                'expected' => "\n",
            ],
        ];
    }
}
