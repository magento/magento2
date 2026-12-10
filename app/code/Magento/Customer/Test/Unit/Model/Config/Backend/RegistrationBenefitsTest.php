<?php
/**
 * Copyright 2026 Adobe
 * All Rights Reserved.
 */
declare(strict_types=1);

namespace Magento\Customer\Test\Unit\Model\Config\Backend;

use Magento\Customer\Model\Config\Backend\RegistrationBenefits;
use Magento\Customer\Model\RegistrationBenefits\Sanitizer;
use Magento\Framework\App\Cache\TypeListInterface;
use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Framework\Event\ManagerInterface;
use Magento\Framework\Model\Context;
use Magento\Framework\Registry;
use PHPUnit\Framework\TestCase;

class RegistrationBenefitsTest extends TestCase
{
    public function testBeforeSaveStoresSanitizedHtml(): void
    {
        $context = $this->createStub(Context::class);
        $context->method('getEventDispatcher')->willReturn($this->createStub(ManagerInterface::class));
        $model = new RegistrationBenefits(
            $context,
            $this->createStub(Registry::class),
            $this->createStub(ScopeConfigInterface::class),
            $this->createStub(TypeListInterface::class),
            new Sanitizer()
        );
        $model->setValue(' <p onclick="x()">A</p><script>alert(1)</script> ');

        $model->beforeSave();

        self::assertSame('<p>A</p>', $model->getValue());
    }
}
