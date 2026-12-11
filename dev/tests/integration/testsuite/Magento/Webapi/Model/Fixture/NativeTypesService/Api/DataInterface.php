<?php
/**
 * Copyright 2026 Adobe
 * All Rights Reserved.
 */
declare(strict_types=1);

namespace Magento\Webapi\Model\Fixture\NativeTypesService\Api;

interface DataInterface
{
    // phpcs:ignore Magento2.Annotation.MethodAnnotationStructure.NoCommentBlock
    public function getId(): int;

    // phpcs:ignore Magento2.Annotation.MethodAnnotationStructure.NoCommentBlock
    public function setId(int $id): static;

    // phpcs:ignore Magento2.Annotation.MethodAnnotationStructure.NoCommentBlock
    public function getName(): ?string;

    // phpcs:ignore Magento2.Annotation.MethodAnnotationStructure.NoCommentBlock
    public function setName(?string $name): static;
}
