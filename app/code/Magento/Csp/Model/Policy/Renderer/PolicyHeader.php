<?php
/**
 * Copyright 2027 Adobe
 * All Rights Reserved.
 */
declare(strict_types=1);

namespace Magento\Csp\Model\Policy\Renderer;

use Laminas\Http\Header\ContentSecurityPolicy;

/**
 * CSP header that can be extended without parsing it again.
 */
class PolicyHeader extends ContentSecurityPolicy
{
    /**
     * @param string $fieldName
     */
    public function __construct(private readonly string $fieldName = 'Content-Security-Policy')
    {
    }

    /**
     * @inheritDoc
     */
    public function getFieldName()
    {
        return $this->fieldName;
    }

    /**
     * Put policies before the existing ones.
     *
     * @param string $value
     * @return void
     * @throws \Laminas\Http\Header\Exception\InvalidArgumentException
     */
    public function prepend(string $value): void
    {
        $added = ContentSecurityPolicy::fromString('Content-Security-Policy: ' . $value);
        $this->directives = $added->getDirectives() + $this->directives;
    }
}
