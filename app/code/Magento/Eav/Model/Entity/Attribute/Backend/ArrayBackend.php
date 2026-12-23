<?php
/**
 * Copyright 2013 Adobe
 * All Rights Reserved.
 */
namespace Magento\Eav\Model\Entity\Attribute\Backend;

use Magento\Framework\Exception\LocalizedException;

/**
 * Backend model for attribute with multiple values
 *
 * @api
 * @since 100.0.2
 */
class ArrayBackend extends \Magento\Eav\Model\Entity\Attribute\Backend\AbstractBackend
{
    /**
     * Prepare data for save
     *
     * @param \Magento\Framework\DataObject $object
     * @return \Magento\Eav\Model\Entity\Attribute\Backend\AbstractBackend
     * @throws LocalizedException
     */
    public function beforeSave($object)
    {
        $attributeCode = $this->getAttribute()->getAttributeCode();
        $data = $object->getData($attributeCode);
        if (is_array($data)) {
            $object->setData($attributeCode, $this->prepare($data));
        }

        return parent::beforeSave($object);
    }

    /**
     * Implode data for validation
     *
     * @param \Magento\Catalog\Model\Product $object
     * @return bool
     * @throws LocalizedException
     */
    public function validate($object)
    {
        $attributeCode = $this->getAttribute()->getAttributeCode();
        if ($object->hasData($attributeCode)) {
            $data = $object->getData($attributeCode);
            if (is_array($data)) {
                $object->setData($attributeCode, $this->prepare($data));
            } elseif (is_scalar($data) && $data !== false) {
                $object->setData($attributeCode, $this->prepare(explode(',', (string)$data)));
            } elseif (empty($data)) {
                $object->setData($attributeCode, null);
            }
        }

        return parent::validate($object);
    }

    /**
     * Prepare attribute values
     *
     * @param array $data
     * @return string
     * @throws LocalizedException
     */
    private function prepare(array $data): string
    {
        foreach ($data as $value) {
            if ($value !== null && !is_scalar($value)) {
                throw new LocalizedException(
                    __('The value of attribute "%1" is invalid.', $this->getAttribute()->getAttributeCode())
                );
            }
        }

        return implode(
            ',',
            array_filter(
                array_unique($data),
                fn($value) => is_numeric($value) || !empty($value)
            )
        );
    }
}
