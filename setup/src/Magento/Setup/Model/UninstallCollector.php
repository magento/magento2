<?php
/**
 * Copyright 2015 Adobe
 * All Rights Reserved.
 */
namespace Magento\Setup\Model;

use Magento\Framework\Module\FullModuleList;
use Magento\Framework\ObjectManagerInterface;
use Magento\Framework\Setup\UninstallInterface;
use Magento\Setup\Module\DataSetupFactory;

/**
 * Class for collecting all Uninstall interfaces in all modules
 */
class UninstallCollector
{
    /**
     * @var ObjectManagerInterface
     */
    private $objectManager;

    /**
     * @var DataSetupFactory
     */
    private $dataSetupFactory;

    /**
     * Constructor
     *
     * @param ObjectManagerProvider $objectManagerProvider
     * @param DataSetupFactory $dataSetupFactory
     */
    public function __construct(
        ObjectManagerProvider $objectManagerProvider,
        DataSetupFactory $dataSetupFactory
    ) {
        $this->objectManager = $objectManagerProvider->get();
        $this->dataSetupFactory = $dataSetupFactory;
    }

    /**
     * Collect Uninstall classes from modules
     *
     * @param string[] $filterModules
     * @return UninstallInterface[]
     */
    public function collectUninstall($filterModules = [])
    {
        $uninstallList = [];
        if ($filterModules) {
            $modules = array_values($filterModules);
        } else {
            /** @var \Magento\Setup\Module\DataSetup $setup */
            $setup = $this->dataSetupFactory->create();
            $result = $setup->getConnection()->select()->from($setup->getTable('setup_module'), ['module']);
            $modules = array_column($setup->getConnection()->fetchAll($result), 'module');
        }

        foreach ($modules as $module) {
            $uninstallClassName = str_replace('_', '\\', $module) . '\Setup\Uninstall';
            if (class_exists($uninstallClassName)) {
                $uninstallClass = $this->objectManager->create($uninstallClassName);
                if (is_subclass_of($uninstallClass, UninstallInterface::class)) {
                    $uninstallList[$module] = $uninstallClass;
                }
            }
        }

        return $uninstallList;
    }
}
