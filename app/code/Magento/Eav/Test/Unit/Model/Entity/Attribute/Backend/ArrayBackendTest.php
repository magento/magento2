<?php
/**
 * Copyright 2017 Adobe
 * All Rights Reserved.
 */
declare(strict_types=1);

namespace Magento\Eav\Test\Unit\Model\Entity\Attribute\Backend;

use Magento\Eav\Model\Entity\Attribute;
use Magento\Eav\Model\Entity\Attribute\Backend\ArrayBackend;
use Magento\Framework\DataObject;
use Magento\Framework\Exception\LocalizedException;
use PHPUnit\Framework\TestCase;
use PHPUnit\Framework\Attributes\DataProvider;

class ArrayBackendTest extends TestCase
{
    /**
     * @var ArrayBackend
     */
    private $_model;

    /**
     * @var Attribute
     */
    private $_attribute;

    protected function setUp(): void
    {
        $this->_attribute = $this->createPartialMock(
            Attribute::class,
            ['getAttributeCode', 'getDefaultValue', '__wakeup']
        );
        $this->_model = new ArrayBackend();
        $this->_model->setAttribute($this->_attribute);
    }

    /**
     * @param array $productData
     * @param bool $hasData
     * @param string|int|float|null $expectedValue
     */
    #[DataProvider('validateDataProvider')]
    public function testValidate(array $productData, bool $hasData, $expectedValue)
    {
        $this->_attribute->expects($this->atLeastOnce())
            ->method('getAttributeCode')
            ->willReturn('attr');

        $product = new DataObject($productData);
        $this->_model->validate($product);
        $this->assertEquals($hasData, $product->hasData('attr'));
        $this->assertSame($expectedValue, $product->getAttr());
    }

    /**
     * @return array
     */
    public static function validateDataProvider(): array
    {
        return [
            [
                ['sku' => 'test1', 'attr' => [1, 2, 3]],
                true,
                '1,2,3',
            ],
            [
                ['sku' => 'test1', 'attr' => '1,2,3'],
                true,
                '1,2,3',
            ],
            [
                ['sku' => 'test1', 'attr' => null],
                true,
                null,
            ],
            [
                ['sku' => 'test1'],
                false,
                null,
            ],
            [
                ['sku' => 'test1', 'attr' => '13,13'],
                true,
                '13'
            ],
            [
                ['sku' => 'test1', 'attr' => '0,1,2,3,4'],
                true,
                '0,1,2,3,4'
            ],
            'keeps non numeric values from string' => [
                ['sku' => 'test1', 'attr' => 'foo,bar'],
                true,
                'foo,bar'
            ],
            'keeps non numeric values from array' => [
                ['sku' => 'test1', 'attr' => ['foo','bar']],
                true,
                'foo,bar'
            ],
            'filters empty values from string' => [
                ['sku' => 'test1', 'attr' => 'foo,bar,,123'],
                true,
                'foo,bar,123'
            ],
            'filters empty values from array' => [
                ['sku' => 'test1', 'attr' => ['foo','bar','',null,123]],
                true,
                'foo,bar,123'
            ],
            'keeps integer zero' => [
                ['sku' => 'test1', 'attr' => 0],
                true,
                '0'
            ],
            'keeps integer zero in array' => [
                ['sku' => 'test1', 'attr' => [0, 1]],
                true,
                '0,1'
            ],
            'casts integer to string' => [
                ['sku' => 'test1', 'attr' => 5],
                true,
                '5'
            ],
            'uses default value for false' => [
                ['sku' => 'test1', 'attr' => false],
                true,
                null
            ]
        ];
    }

    /**
     * @param array $productData
     * @param string $defaultValue
     * @param string $expectedValue
     */
    #[DataProvider('beforeSaveDataProvider')]
    public function testBeforeSave(
        array $productData,
        string $defaultValue,
        string $expectedValue
    ) {
        $this->_attribute->expects($this->atLeastOnce())
            ->method('getAttributeCode')
            ->willReturn('attr');
        $this->_attribute->expects($this->any())
            ->method('getDefaultValue')
            ->willReturn($defaultValue);

        $product = new DataObject($productData);
        $this->_model->beforeSave($product);
        $this->assertSame($expectedValue, $product->getAttr());
    }

    /**
     * @return array
     */
    public static function beforeSaveDataProvider(): array
    {
        return [
            [
                ['sku' => 'test1', 'attr' => 'Value 2'],
                'Default value 1',
                'Value 2',
            ],
            [
                ['sku' => 'test1'],
                'Default value 1',
                'Default value 1',
            ],
            'keeps integer zero in array' => [
                ['sku' => 'test1', 'attr' => [0, 1, '', null]],
                'Default value 1',
                '0,1',
            ],
        ];
    }

    /**
     * @param string $method
     */
    #[DataProvider('nestedValueDataProvider')]
    public function testNestedValuesAreRejected(string $method)
    {
        $this->_attribute->expects($this->atLeastOnce())
            ->method('getAttributeCode')
            ->willReturn('attr');

        $this->expectException(LocalizedException::class);
        $this->expectExceptionMessage('The value of attribute "attr" is invalid.');

        $this->_model->$method(new DataObject(['attr' => [['4', '5']]]));
    }

    /**
     * @return array
     */
    public static function nestedValueDataProvider(): array
    {
        return [
            'validate' => ['validate'],
            'beforeSave' => ['beforeSave'],
        ];
    }
}
