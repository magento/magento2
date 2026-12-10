<?php
/**
 * Copyright 2015 Adobe
 * All Rights Reserved.
 */
declare(strict_types=1);

namespace Magento\Setup\Test\Unit\Model;

use Magento\Setup\Model\UninstallCollector;

class UninstallCollectorTest extends \PHPUnit\Framework\TestCase
{
    /**
     * @var UninstallCollector
     */
    private $collector;

    /**
     * @var \PHPUnit\Framework\MockObject\MockObject|\Magento\Framework\DB\Adapter\AdapterInterface
     */
    private $adapterInterface;

    /**
     * @var \PHPUnit\Framework\MockObject\MockObject|\Magento\Framework\DB\Select
     */
    private $result;

    /**
     * @var \PHPUnit\Framework\MockObject\MockObject|\Magento\Setup\Module\DataSetup
     */
    private $setup;

    /**
     * @var \PHPUnit\Framework\MockObject\MockObject|\Magento\Setup\Module\DataSetupFactory
     */
    private $setupFactory;

    protected function setUp(): void
    {
        require_once '_files/app/code/Magento/A/Setup/Uninstall.php';
        require_once '_files/app/code/Magento/B/Setup/Uninstall.php';

        $objectManagerProvider = $this->createMock(\Magento\Setup\Model\ObjectManagerProvider::class);
        $objectManager =
            $this->createMock(\Magento\Framework\ObjectManagerInterface::class);
        $objectManagerProvider->expects($this->once())->method('get')->willReturn($objectManager);

        $this->setup = $this->createMock(\Magento\Setup\Module\DataSetup::class);
        $this->adapterInterface = $this->createMock(\Magento\Framework\DB\Adapter\AdapterInterface::class);
        $this->result = $this->createMock(\Magento\Framework\DB\Select::class);

        $uninstallA = 'Magento\A\Setup\Uninstall';
        $uninstallB = 'Magento\B\Setup\Uninstall';
        $objectManager->expects($this->any())
            ->method('create')
            ->willReturnMap(
                [
                    ['Magento\A\Setup\Uninstall', [], $uninstallA],
                    ['Magento\B\Setup\Uninstall', [], $uninstallB],
                ]
            );
        $this->setupFactory = $this->createMock(\Magento\Setup\Module\DataSetupFactory::class);

        $this->collector = new UninstallCollector($objectManagerProvider, $this->setupFactory);
    }

    /**
     * @param array $rows
     */
    private function expectSetupModuleQuery(array $rows): void
    {
        $select = $this->createPartialMock(\Magento\Framework\DB\Select::class, ['from']);
        $this->adapterInterface->expects($this->once())->method('select')->willReturn($select);
        $this->setup->expects($this->exactly(2))->method('getConnection')->willReturn($this->adapterInterface);
        $select->expects($this->once())->method('from')->willReturn($this->result);
        $this->setupFactory->expects($this->once())->method('create')->willReturn($this->setup);
        $this->adapterInterface->expects($this->once())
            ->method('fetchAll')
            ->with($this->result)
            ->willReturn($rows);
    }

    public function testUninstallCollector()
    {
        $this->expectSetupModuleQuery(
            [['module' => 'Magento_A'], ['module' => 'Magento_B'], ['module' => 'Magento_C']]
        );

        $this->assertEquals(
            ['Magento_A' => 'Magento\A\Setup\Uninstall', 'Magento_B' => 'Magento\B\Setup\Uninstall'],
            $this->collector->collectUninstall()
        );
    }

    public function testUninstallCollectorWithInput()
    {
        $this->setupFactory->expects($this->never())->method('create');

        $this->assertEquals(
            ['Magento_A' => 'Magento\A\Setup\Uninstall'],
            $this->collector->collectUninstall(['Magento_A', 'Magento_C'])
        );
    }

    public function testUninstallCollectorWithSingleModule()
    {
        $this->setupFactory->expects($this->never())->method('create');

        $this->assertEquals(
            ['Magento_B' => 'Magento\B\Setup\Uninstall'],
            $this->collector->collectUninstall(['Magento_B'])
        );
    }
}
