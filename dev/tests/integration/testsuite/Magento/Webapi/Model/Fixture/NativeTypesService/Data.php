<?php
/**
 * Copyright 2026 Adobe
 * All Rights Reserved.
 */
declare(strict_types=1);

namespace Magento\Webapi\Model\Fixture\NativeTypesService;

use Magento\Webapi\Model\Fixture\NativeTypesService\Api\DataInterface;

class Data implements DataInterface
{
    /**
     * @var int
     */
    private int $id = 0;

    /**
     * @var string|null
     */
    private ?string $name = null;

    // phpcs:ignore Magento2.Annotation.MethodAnnotationStructure.NoCommentBlock
    public function getId(): int
    {
        return $this->id;
    }

    // phpcs:ignore Magento2.Annotation.MethodAnnotationStructure.NoCommentBlock
    public function setId(int $id): static
    {
        $this->id = $id;
        return $this;
    }

    // phpcs:ignore Magento2.Annotation.MethodAnnotationStructure.NoCommentBlock
    public function getName(): ?string
    {
        return $this->name;
    }

    // phpcs:ignore Magento2.Annotation.MethodAnnotationStructure.NoCommentBlock
    public function setName(?string $name): static
    {
        $this->name = $name;
        return $this;
    }
}
