<?php
/**
 * Copyright 2026 Adobe
 * All Rights Reserved.
 * See COPYING.txt for license details.
 */
declare(strict_types=1);

namespace Magento\Customer\Test\Unit\Setup\Patch\Data;

use Magento\Customer\Setup\CustomerSetup;
use Magento\Customer\Setup\CustomerSetupFactory;
use Magento\Customer\Setup\Patch\Data\AddSecurityTrackingAttributes;
use Magento\Framework\DB\Adapter\AdapterInterface;
use Magento\Framework\DB\Select;
use Magento\Framework\Setup\ModuleDataSetupInterface;
use PHPUnit\Framework\TestCase;

class AddSecurityTrackingAttributesTest extends TestCase
{
    /**
     * The field accepts digits only, so the converted days must not get a decimal part
     */
    public function testDaysBecomeWholeHours(): void
    {
        $select = $this->createStub(Select::class);
        $select->method('from')->willReturnSelf();
        $select->method('where')->willReturnSelf();
        $connection = $this->createStub(AdapterInterface::class);
        $connection->method('select')->willReturn($select);
        $connection->method('fetchPairs')->willReturn([5 => '2', 6 => '1']);
        $saved = [];
        $connection->method('update')->willReturnCallback(static function ($table, $bind, $where) use (&$saved) {
            $saved[$where['config_id = ?']] = $bind['value'];
            return 1;
        });
        $setup = $this->createStub(ModuleDataSetupInterface::class);
        $setup->method('getConnection')->willReturn($connection);
        $setup->method('getTable')->willReturnArgument(0);
        $factory = $this->createStub(CustomerSetupFactory::class);
        $factory->method('create')->willReturn($this->createStub(CustomerSetup::class));

        (new AddSecurityTrackingAttributes($setup, $factory))->apply();

        $this->assertSame([5 => '48', 6 => '24'], $saved);
    }
}
