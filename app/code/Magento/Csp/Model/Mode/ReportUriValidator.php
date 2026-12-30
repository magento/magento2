<?php
/**
 * Copyright 2026 Adobe
 * All Rights Reserved.
 */
declare(strict_types=1);

namespace Magento\Csp\Model\Mode;

use Magento\Framework\Validator\Url as UrlValidator;

/**
 * Checks that a configured value can be rendered as the report-uri directive of a CSP header.
 */
class ReportUriValidator
{
    /**
     * @var UrlValidator
     */
    private UrlValidator $urlValidator;

    /**
     * @param UrlValidator $urlValidator
     */
    public function __construct(UrlValidator $urlValidator)
    {
        $this->urlValidator = $urlValidator;
    }

    /**
     * Accept an absolute http(s) URL or a path starting with "/".
     *
     * @param string $reportUri
     * @return bool
     */
    public function isValid(string $reportUri): bool
    {
        // Only visible ASCII is allowed: ";" and "," would end the directive or the policy inside the header.
        if ($reportUri === '' || preg_match('/[^\x21-\x7E]|[;,]/', $reportUri)) {
            return false;
        }

        if (str_starts_with($reportUri, '/')) {
            return true;
        }

        $validationUri = preg_replace_callback(
            '/^[a-z][a-z0-9+.-]*:/i',
            static fn (array $matches): string => strtolower($matches[0]),
            $reportUri
        );

        return $this->urlValidator->isValid($validationUri, ['http', 'https']);
    }
}
