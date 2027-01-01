<?php
/**
 * Copyright 2019 Adobe
 * All Rights Reserved.
 */
declare(strict_types=1);

namespace Magento\Csp\Model\Policy\Renderer;

use Laminas\Http\Header\Exception\InvalidArgumentException;
use Laminas\Http\Header\HeaderInterface;
use Magento\Csp\Api\Data\PolicyInterface;
use Magento\Csp\Api\ModeConfigManagerInterface;
use Magento\Csp\Api\PolicyRendererInterface;
use Magento\Csp\Model\Policy\SimplePolicyInterface;
use Magento\Framework\App\Response\HttpInterface as HttpResponse;
use Magento\Framework\HTTP\PhpEnvironment\Response;

/**
 * Renders a simple policy as a "Content-Security-Policy" header.
 */
class SimplePolicyHeaderRenderer implements PolicyRendererInterface
{
    /**
     * @var ModeConfigManagerInterface
     */
    private $modeConfig;

    /**
     * @param ModeConfigManagerInterface $modeConfig
     */
    public function __construct(ModeConfigManagerInterface $modeConfig)
    {
        $this->modeConfig = $modeConfig;
    }

    /**
     * @inheritDoc
     */
    public function render(PolicyInterface $policy, HttpResponse $response): void
    {
        /** @var SimplePolicyInterface $policy */
        $config = $this->modeConfig->getConfigured();
        if ($config->isReportOnly()) {
            $header = 'Content-Security-Policy-Report-Only';
        } else {
            $header = 'Content-Security-Policy';
        }
        $value = $policy->getId() . ' ' . $policy->getValue() . ';';
        if ($config->getReportUri() && !$response->getHeader('Report-To')) {
            $reportToData = [
                'group' => 'report-endpoint',
                'max_age' => 10886400,
                'endpoints' => [
                    ['url' => $config->getReportUri()]
                ]
            ];
            $value .= ' report-uri ' . $config->getReportUri() . ';';
            $value .= ' report-to ' . $reportToData['group'] . ';';
            $response->setHeader('Report-To', json_encode($reportToData), true);
        }
        $this->addValue($response, $header, $value);
    }

    /**
     * @inheritDoc
     */
    public function canRender(PolicyInterface $policy): bool
    {
        return true;
    }

    /**
     * Put a value before the existing value of a header.
     *
     * @param HttpResponse $response
     * @param string $header
     * @param string $value
     * @return void
     */
    private function addValue(HttpResponse $response, string $header, string $value): void
    {
        $existing = $response->getHeader($header);
        if ($this->addToPolicyHeader($response, $existing ?: null, $header, $value)) {
            return;
        }
        if ($existing) {
            $value = $value . ' ' . $existing->getFieldValue();
        }
        $response->setHeader($header, $value, true);
    }

    /**
     * Add a value without parsing the whole header again.
     *
     * @param HttpResponse $response
     * @param HeaderInterface|null $existing
     * @param string $header
     * @param string $value
     * @return bool
     */
    private function addToPolicyHeader(
        HttpResponse $response,
        ?HeaderInterface $existing,
        string $header,
        string $value
    ): bool {
        if (!$response instanceof Response || ($existing && !$existing instanceof PolicyHeader)) {
            return false;
        }

        $policyHeader = $existing ?? new PolicyHeader($header);
        try {
            $policyHeader->prepend($value);
        } catch (InvalidArgumentException $exception) {
            // Not a standard directive
            return false;
        }
        if (!$existing) {
            $response->getHeaders()->addHeader($policyHeader);
            // Headers are kept elsewhere, e.g. file response
            if ($response->getHeader($header) !== $policyHeader) {
                $response->getHeaders()->removeHeader($policyHeader);
                return false;
            }
        }

        return true;
    }
}
