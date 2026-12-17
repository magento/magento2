<?php
/**
 * Copyright 2026 Adobe
 * All Rights Reserved.
 */
declare(strict_types=1);

namespace Magento\Sales\Test\Unit\Block\Adminhtml\Items\Column;

use Magento\Framework\Filter\FilterManager;
use Magento\Framework\Filter\TruncateFilter;
use Magento\Framework\Filter\TruncateFilter\Result;
use Magento\Framework\Filter\TruncateFilter\ResultFactory;
use Magento\Framework\Stdlib\StringUtils;
use Magento\Sales\Block\Adminhtml\Items\Column\Name;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use ReflectionClass;

class NameTest extends TestCase
{
    /**
     * @var Name
     */
    private $block;

    protected function setUp(): void
    {
        $resultFactory = $this->createStub(ResultFactory::class);
        $resultFactory->method('create')
            ->willReturnCallback(static fn (array $data): Result => new Result($data['value'], $data['remainder']));

        $filterManager = $this->createStub(FilterManager::class);
        $filterManager->method('__call')
            ->willReturnCallback(
                function (string $alias, array $arguments) use ($resultFactory): Result {
                    $this->assertSame('truncateFilter', $alias);
                    [$value, $options] = $arguments;
                    $filter = new TruncateFilter(
                        new StringUtils(),
                        $resultFactory,
                        $options['length'],
                        $options['etc'],
                        $options['breakWords']
                    );

                    return $filter->filter($value);
                }
            );

        $reflection = new ReflectionClass(Name::class);
        $this->block = $reflection->newInstanceWithoutConstructor();
        $reflection->getProperty('filterManager')->setValue($this->block, $filterManager);
    }

    /**
     * @param string|null $value
     * @param array $expected
     */
    #[DataProvider('formattedOptionDataProvider')]
    public function testGetFormattedOption(?string $value, array $expected): void
    {
        $this->assertSame($expected, $this->block->getFormattedOption($value));
    }

    /**
     * @return array
     */
    public static function formattedOptionDataProvider(): array
    {
        $longValue = str_repeat('a', 55) . "\nbbbb";

        return [
            'null value' => [null, ['value' => '', 'remainder' => '']],
            'empty value' => ['', ['value' => '', 'remainder' => '']],
            'short value' => ['Red', ['value' => 'Red', 'remainder' => '']],
            'long value' => [
                $longValue,
                ['value' => str_repeat('a', 55), 'remainder' => "<br />\nbbbb"],
            ],
        ];
    }
}
