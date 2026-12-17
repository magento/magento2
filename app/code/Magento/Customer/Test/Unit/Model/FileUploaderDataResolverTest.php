<?php
/**
 * Copyright 2026 Adobe
 * All Rights Reserved.
 */
declare(strict_types=1);

namespace Magento\Customer\Test\Unit\Model;

use Magento\Customer\Api\AddressMetadataInterface;
use Magento\Customer\Api\CustomerMetadataInterface;
use Magento\Customer\Model\FileProcessorFactory;
use Magento\Customer\Model\FileUploaderDataResolver;
use Magento\Eav\Model\Entity\Attribute\AbstractAttribute;
use Magento\Eav\Model\Entity\Type;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

class FileUploaderDataResolverTest extends TestCase
{
    /**
     * @var FileProcessorFactory|MockObject
     */
    private $fileProcessorFactory;

    /**
     * @var FileUploaderDataResolver
     */
    private $model;

    protected function setUp(): void
    {
        $this->fileProcessorFactory = $this->getMockBuilder(FileProcessorFactory::class)
            ->disableOriginalConstructor()
            ->onlyMethods(['create'])
            ->getMock();

        $this->model = new FileUploaderDataResolver($this->fileProcessorFactory);
    }

    public function testGetMaxFileSizeByValidationDefaultValue(): void
    {
        $this->assertSame(2097152, $this->model->getMaxFileSizeByValidation([]));
    }

    public function testGetMaxFileSizeByValidationFromRule(): void
    {
        $this->assertSame(
            6291456,
            $this->model->getMaxFileSizeByValidation(['max_file_size' => '6291456'])
        );
    }

    public function testGetAllowedExtensionsByValidationReturnsFalseWhenRuleMissing(): void
    {
        $this->assertFalse($this->model->getAllowedExtensionsByValidation([]));
    }

    public function testGetAllowedExtensionsByValidationReturnsFalseWhenRuleEmpty(): void
    {
        $this->assertFalse($this->model->getAllowedExtensionsByValidation(['file_extensions' => ' ,  , ']));
    }

    public function testGetAllowedExtensionsByValidationNormalizesList(): void
    {
        $this->assertSame(
            'jpg jpeg png gif',
            $this->model->getAllowedExtensionsByValidation(['file_extensions' => ' JPG, jpeg , PNG, gif  '])
        );
    }

    public function testOverrideFileUploaderMetadataUsesValidationRulesForCustomerEntity(): void
    {
        $entityType = $this->createMock(Type::class);
        $entityType->method('getEntityTypeCode')->willReturn(CustomerMetadataInterface::ENTITY_TYPE_CUSTOMER);

        $attribute = $this->createMock(AbstractAttribute::class);
        $attribute->method('getFrontendInput')->willReturn('image');

        $config = [
            'dataType' => 'text',
            'label' => 'Image Attachment',
            'sortOrder' => 90,
            'required' => false,
            'visible' => true,
            'attributeId' => 123,
            'validation' => [
                'max_file_size' => '6291456',
                'file_extensions' => ' JPG, PNG ',
            ],
        ];

        $this->model->overrideFileUploaderMetadata($entityType, $attribute, $config);

        $this->assertSame('fileUploader', $config['formElement']);
        $this->assertSame('fileUploader', $config['componentType']);
        $this->assertSame(6291456, $config['maxFileSize']);
        $this->assertSame('jpg png', $config['allowedExtensions']);
        $this->assertSame('customer/file/customer_upload', $config['uploaderConfig']['url']);
        $this->assertSame('Image Attachment', $config['label']);
    }

    public function testOverrideFileUploaderMetadataUsesAddressUploadUrl(): void
    {
        $entityType = $this->createMock(Type::class);
        $entityType->method('getEntityTypeCode')->willReturn(AddressMetadataInterface::ENTITY_TYPE_ADDRESS);

        $attribute = $this->createMock(AbstractAttribute::class);
        $attribute->method('getFrontendInput')->willReturn('file');

        $config = [
            'validation' => [],
        ];

        $this->model->overrideFileUploaderMetadata($entityType, $attribute, $config);

        $this->assertSame('customer/file/address_upload', $config['uploaderConfig']['url']);
        $this->assertSame(2097152, $config['maxFileSize']);
        $this->assertFalse($config['allowedExtensions']);
    }

    public function testOverrideFileUploaderMetadataSkipsNotSupportedFrontendInput(): void
    {
        $entityType = $this->createMock(Type::class);
        $attribute = $this->createMock(AbstractAttribute::class);
        $attribute->method('getFrontendInput')->willReturn('text');

        $config = ['label' => 'Original'];

        $this->model->overrideFileUploaderMetadata($entityType, $attribute, $config);

        $this->assertSame(['label' => 'Original'], $config);
    }
}
