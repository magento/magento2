<?php
/**
 * Copyright 2026 Adobe
 * All Rights Reserved.
 */
declare(strict_types=1);

namespace Magento\Cms\Model\Wysiwyg;

use Magento\Framework\Validation\ValidationException;
use Magento\Framework\Validator\HTML\WYSIWYGValidatorInterface;
use Magento\TestFramework\Helper\Bootstrap;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * The rules for images in the CMS content, as the configuration of all modules makes them
 */
class ImageAttributesValidationTest extends TestCase
{
    /**
     * @var WYSIWYGValidatorInterface
     */
    private $validator;

    /**
     * @inheritDoc
     */
    protected function setUp(): void
    {
        $this->validator = Bootstrap::getObjectManager()->get('DefaultWYSIWYGValidator');
    }

    /**
     * @param string $content
     * @return void
     */
    #[DataProvider('allowedContentProvider')]
    public function testAllowedContent(string $content): void
    {
        $this->expectNotToPerformAssertions();
        $this->validator->validate($content);
    }

    /**
     * @return array
     */
    public static function allowedContentProvider(): array
    {
        return [
            'loading' => ['<img src="a.jpg" alt="" loading="lazy" />'],
            'fetchpriority' => ['<img src="a.jpg" alt="" fetchpriority="high" />'],
            'both, with a media directive' => [
                '<img src="{{media url=&quot;wysiwyg/a.jpg&quot;}}" alt="" loading="lazy" fetchpriority="low" />'
            ],
        ];
    }

    /**
     * @param string $content
     * @return void
     */
    #[DataProvider('restrictedContentProvider')]
    public function testRestrictedContent(string $content): void
    {
        $this->expectException(ValidationException::class);
        $this->validator->validate($content);
    }

    /**
     * @return array
     */
    public static function restrictedContentProvider(): array
    {
        return [
            'loading of another tag' => ['<div loading="lazy">Text</div>'],
            'fetchpriority of another tag' => ['<div fetchpriority="high">Text</div>'],
            'event of an image' => ['<img src="a.jpg" alt="" loading="lazy" onerror="run()" />'],
        ];
    }
}
