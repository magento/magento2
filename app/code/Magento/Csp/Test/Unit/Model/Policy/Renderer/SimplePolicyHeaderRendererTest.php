<?php
/**
 * Copyright 2027 Adobe
 * All Rights Reserved.
 */
declare(strict_types=1);

namespace Magento\Csp\Test\Unit\Model\Policy\Renderer;

use Magento\Csp\Api\ModeConfigManagerInterface;
use Magento\Csp\Model\Mode\Data\ModeConfigured;
use Magento\Csp\Model\Policy\FetchPolicy;
use Magento\Csp\Model\Policy\Renderer\PolicyHeader;
use Magento\Csp\Model\Policy\Renderer\SimplePolicyHeaderRenderer;
use Magento\Csp\Model\Policy\SimplePolicyInterface;
use Magento\Framework\HTTP\PhpEnvironment\Response;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class SimplePolicyHeaderRendererTest extends TestCase
{
    private const ENFORCED = 'Content-Security-Policy';
    private const REPORT_ONLY = 'Content-Security-Policy-Report-Only';

    #[DataProvider('modeDataProvider')]
    public function testHeaderIsAvailableAfterEveryPolicy(bool $reportOnly, string $name): void
    {
        $response = new Response();
        $renderer = $this->createRenderer($reportOnly);

        $renderer->render($this->createPolicy('img-src'), $response);
        $header = $response->getHeader($name);
        $this->assertSame("img-src 'self';", $header->getFieldValue());

        $renderer->render($this->createPolicy('font-src'), $response);
        $this->assertSame("font-src 'self'; img-src 'self';", $response->getHeader($name)->getFieldValue());
        $this->assertSame($header, $response->getHeader($name));
        $this->assertCount(1, $response->getHeaders());
    }

    public static function modeDataProvider(): array
    {
        return [[true, self::REPORT_ONLY], [false, self::ENFORCED]];
    }

    public function testReportUriIsAddedOnce(): void
    {
        $response = new Response();
        $renderer = $this->createRenderer(true, '/csp');

        $renderer->render($this->createPolicy('img-src'), $response);
        $renderer->render($this->createPolicy('font-src'), $response);

        $this->assertSame(
            "font-src 'self'; img-src 'self'; report-uri /csp; report-to report-endpoint;",
            $response->getHeader(self::REPORT_ONLY)->getFieldValue()
        );
        $this->assertStringContainsString('csp', $response->getHeader('Report-To')->getFieldValue());
    }

    public function testExistingHeaderIsKept(): void
    {
        $response = new Response();
        $response->setHeader(self::REPORT_ONLY, 'frame-src a.com;');

        $this->createRenderer(true)->render($this->createPolicy('img-src'), $response);

        $this->assertSame(
            "img-src 'self'; frame-src a.com;",
            $response->getHeader(self::REPORT_ONLY)->getFieldValue()
        );
    }

    public function testHeaderChangedBetweenPoliciesIsUsed(): void
    {
        $response = new Response();
        $renderer = $this->createRenderer(true);

        $renderer->render($this->createPolicy('img-src'), $response);
        $response->setHeader(self::REPORT_ONLY, 'img-src b.com;', true);
        $renderer->render($this->createPolicy('font-src'), $response);

        $this->assertSame(
            "font-src 'self'; img-src b.com;",
            $response->getHeader(self::REPORT_ONLY)->getFieldValue()
        );
    }

    public function testUnknownDirectiveIsAdded(): void
    {
        $response = new Response();
        $renderer = $this->createRenderer(false);
        $unknown = $this->createStub(SimplePolicyInterface::class);
        $unknown->method('getId')->willReturn('new-directive');
        $unknown->method('getValue')->willReturn('a.com');

        $renderer->render($this->createPolicy('img-src'), $response);
        $renderer->render($unknown, $response);
        $renderer->render($this->createPolicy('font-src'), $response);

        $this->assertSame(
            "font-src 'self'; new-directive a.com; img-src 'self';",
            $response->getHeader(self::ENFORCED)->getFieldValue()
        );
    }

    public function testHeaderIsAddedToWrappedResponse(): void
    {
        $inner = new Response();
        // Like \Magento\Framework\App\Response\File
        $response = new class($inner) extends Response {
            /**
             * @param Response $inner
             */
            public function __construct(private readonly Response $inner)
            {
            }

            /**
             * @inheritDoc
             */
            public function getHeader($name)
            {
                return $this->inner->getHeader($name);
            }

            /**
             * @inheritDoc
             */
            public function setHeader($name, $value, $replace = false)
            {
                $this->inner->setHeader($name, $value, $replace);
                return $this;
            }
        };
        $renderer = $this->createRenderer(true);

        $renderer->render($this->createPolicy('img-src'), $response);
        $renderer->render($this->createPolicy('font-src'), $response);

        $this->assertSame(
            "font-src 'self'; img-src 'self';",
            $inner->getHeader(self::REPORT_ONLY)->getFieldValue()
        );
        $this->assertNotInstanceOf(PolicyHeader::class, $inner->getHeader(self::REPORT_ONLY));
        $this->assertCount(0, $response->getHeaders());
    }

    private function createRenderer(bool $reportOnly, ?string $reportUri = null): SimplePolicyHeaderRenderer
    {
        $modeConfig = $this->createStub(ModeConfigManagerInterface::class);
        $modeConfig->method('getConfigured')->willReturn(new ModeConfigured($reportOnly, $reportUri));

        return new SimplePolicyHeaderRenderer($modeConfig);
    }

    private function createPolicy(string $id): FetchPolicy
    {
        return new FetchPolicy($id, false, [], [], true);
    }
}
