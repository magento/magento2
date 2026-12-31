<?php
/**
 * Copyright 2026 Adobe
 * All Rights Reserved.
 */
declare(strict_types=1);

namespace Magento\DownloadableGraphQl\Test\Unit\Model;

use Magento\Downloadable\Api\Data\LinkInterface;
use Magento\DownloadableGraphQl\Model\ConvertLinksToArray;
use Magento\Framework\UrlInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class ConvertLinksToArrayTest extends TestCase
{
    private const SAMPLE_URL = 'http://example.com/downloadable/download/linkSample/link_id/7/';

    /**
     * @param string|null $sampleFile
     * @param string|null $sampleUrl
     * @param string|null $expected
     * @return void
     */
    #[DataProvider('samplesDataProvider')]
    public function testSampleUrlIsReturnedOnlyForALinkWithASample(
        ?string $sampleFile,
        ?string $sampleUrl,
        ?string $expected
    ): void {
        $urlBuilder = $this->createStub(UrlInterface::class);
        $urlBuilder->method('getUrl')->willReturnMap([
            ['downloadable/download/linkSample', ['link_id' => 7], self::SAMPLE_URL],
        ]);

        $link = $this->createStub(LinkInterface::class);
        $link->method('getId')->willReturn(7);
        $link->method('getSampleFile')->willReturn($sampleFile);
        $link->method('getSampleUrl')->willReturn($sampleUrl);

        $result = (new ConvertLinksToArray($urlBuilder))->execute([$link]);

        $this->assertSame($expected, $result[0]['sample_url']);
    }

    /**
     * @return array
     */
    public static function samplesDataProvider(): array
    {
        return [
            'no sample' => [null, null, null],
            'empty sample' => ['', '', null],
            'sample file' => ['/s/a/sample.jpg', null, self::SAMPLE_URL],
            'sample url' => [null, 'http://example.com/sample.pdf', self::SAMPLE_URL],
        ];
    }
}
