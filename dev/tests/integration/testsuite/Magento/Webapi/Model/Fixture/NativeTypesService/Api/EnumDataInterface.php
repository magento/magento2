<?php
/**
 * Copyright 2026 Adobe
 * All Rights Reserved.
 */
declare(strict_types=1);

namespace Magento\Webapi\Model\Fixture\NativeTypesService\Api;

use Magento\Webapi\Model\Fixture\NativeTypesService\Status;

interface EnumDataInterface
{
    // phpcs:ignore Magento2.Annotation.MethodAnnotationStructure.NoCommentBlock
    public function getStatus(): Status;
}
