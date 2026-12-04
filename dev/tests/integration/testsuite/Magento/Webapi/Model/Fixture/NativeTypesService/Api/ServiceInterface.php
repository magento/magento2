<?php
/**
 * Copyright 2026 Adobe
 * All Rights Reserved.
 */
declare(strict_types=1);

namespace Magento\Webapi\Model\Fixture\NativeTypesService\Api;

interface ServiceInterface
{
    // phpcs:ignore Magento2.Annotation.MethodAnnotationStructure.NoCommentBlock
    public function save(DataInterface $item): DataInterface;

    // phpcs:ignore Magento2.Annotation.MethodAnnotationStructure.NoCommentBlock
    public function get(int $id): DataInterface;
}
