<?php
/**
 * Copyright 2017 Adobe
 * All Rights Reserved.
 */
namespace Magento\Config\App\Config\Type\System;

/**
 * System configuration reader. Created this class to encapsulate the complexity of configuration data retrieval.
 *
 * All clients of this class can use its proxy to avoid instantiation when configuration is cached.
 */
class Reader
{
    /**
     * @var \Magento\Framework\App\Config\ConfigSourceInterface
     */
    private $source;

    /**
     * @var \Magento\Store\Model\Config\Processor\Fallback
     */
    private $fallback;

    /**
     * @var \Magento\Framework\App\Config\Spi\PreProcessorInterface
     */
    private $preProcessor;

    /**
     * @var \Magento\Framework\App\Config\Initial
     */
    private $initialConfig;

    /**
     * Reader constructor.
     * @param \Magento\Framework\App\Config\ConfigSourceInterface $source
     * @param \Magento\Framework\App\Config\Spi\PostProcessorInterface $fallback
     * @param \Magento\Framework\App\Config\Spi\PreProcessorInterface $preProcessor
     * @param \Magento\Framework\App\Config\Spi\PostProcessorInterface $postProcessor
     * @param \Magento\Framework\App\Config\Initial|null $initialConfig
     * @SuppressWarnings(PHPMD.UnusedFormalParameter)
     */
    public function __construct(
        \Magento\Framework\App\Config\ConfigSourceInterface $source,
        \Magento\Framework\App\Config\Spi\PostProcessorInterface $fallback,
        \Magento\Framework\App\Config\Spi\PreProcessorInterface $preProcessor,
        \Magento\Framework\App\Config\Spi\PostProcessorInterface $postProcessor,
        ?\Magento\Framework\App\Config\Initial $initialConfig = null
    ) {
        $this->source = $source;
        $this->fallback = $fallback;
        $this->preProcessor = $preProcessor;
        $this->initialConfig = $initialConfig ?? \Magento\Framework\App\ObjectManager::getInstance()
            ->get(\Magento\Framework\App\Config\Initial::class);
    }

    /**
     * Read the config.xml files again, also if their data is already loaded or cached
     *
     * @return void
     */
    public function reloadInitialConfig(): void
    {
        // A generated Proxy from before this method existed does not forward the call and has no $initialConfig.
        // setup:upgrade cleans the cache before it deletes such a Proxy.
        $initialConfig = $this->initialConfig ?? \Magento\Framework\App\ObjectManager::getInstance()
            ->get(\Magento\Framework\App\Config\Initial::class);
        $initialConfig->reload();
    }

    /**
     * Retrieve and process system configuration data
     *
     * Processing includes configuration fallback (default, website, store) and placeholder replacement
     *
     * @return array
     */
    public function read()
    {
        return $this->fallback->process(
            $this->preProcessor->process(
                $this->source->get()
            )
        );
    }
}
