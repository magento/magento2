<?php
/**
 * Copyright 2026 Adobe
 * All Rights Reserved.
 */
declare(strict_types=1);

namespace Magento\Webapi\Model;

use InvalidArgumentException;
use Magento\Framework\Reflection\DataObjectProcessor;
use Magento\Framework\Webapi\ServiceInputProcessor;
use Magento\TestFramework\Fixture\AppIsolation;
use Magento\TestFramework\Helper\Bootstrap;
use Magento\Webapi\Model\Fixture\NativeTypesService\Api\DataInterface;
use Magento\Webapi\Model\Fixture\NativeTypesService\Api\EnumDataInterface;
use Magento\Webapi\Model\Fixture\NativeTypesService\Api\ServiceInterface;
use Magento\Webapi\Model\Fixture\NativeTypesService\Data;
use Magento\Webapi\Model\Fixture\NativeTypesService\EnumData;
use PHPUnit\Framework\TestCase;

#[AppIsolation(true)]
class NativeTypesServiceTest extends TestCase
{
    public function testOutputUsesNativeGetterTypes(): void
    {
        $item = (new Data())->setId(7)->setName('Native');
        $processor = Bootstrap::getObjectManager()->get(DataObjectProcessor::class);

        self::assertSame(
            ['id' => 7, 'name' => 'Native'],
            $processor->buildOutputDataArray($item, DataInterface::class)
        );
    }

    public function testOutputOmitsNullNullableGetter(): void
    {
        $item = (new Data())->setId(7)->setName(null);
        $processor = Bootstrap::getObjectManager()->get(DataObjectProcessor::class);

        self::assertSame(['id' => 7], $processor->buildOutputDataArray($item, DataInterface::class));
    }

    public function testInputCreatesDataImplementationFromNativeParameterType(): void
    {
        $objectManager = Bootstrap::getObjectManager();
        $objectManager->configure(['preferences' => [DataInterface::class => Data::class]]);
        $processor = $objectManager->get(ServiceInputProcessor::class);

        $arguments = $processor->process(ServiceInterface::class, 'save', ['item' => ['id' => 7, 'name' => 'Native']]);

        self::assertCount(1, $arguments);
        self::assertInstanceOf(Data::class, $arguments[0]);
        self::assertSame(7, $arguments[0]->getId());
        self::assertSame('Native', $arguments[0]->getName());
    }

    public function testOutputRejectsNativeEnumGetter(): void
    {
        $processor = Bootstrap::getObjectManager()->get(DataObjectProcessor::class);

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('declares enum return type');
        $processor->buildOutputDataArray(new EnumData(), EnumDataInterface::class);
    }
}
