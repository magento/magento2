<?php
/**
 * Copyright 2026 Adobe
 * All Rights Reserved.
 */
declare(strict_types=1);

namespace Magento\Framework\View\Asset\PreProcessor;

use Magento\Framework\App\State;
use Magento\Framework\Code\Minifier\AdapterInterface;
use Magento\Framework\View\Asset\ConfigInterface;
use Magento\Framework\View\Asset\PreProcessorInterface;

/**
 * Minifies static HTML templates when "Minify Html" (dev/template/minify_html) is enabled
 *
 * Unlike JS/CSS minification, the file name of the asset is not changed (no ".min" suffix),
 * so templates keep being requested by their original names.
 */
class MinifyHtml implements PreProcessorInterface
{
    /**
     * @var AdapterInterface
     */
    private $adapter;

    /**
     * @var ConfigInterface
     */
    private $assetConfig;

    /**
     * @var State
     */
    private $appState;

    /**
     * @param AdapterInterface $adapter
     * @param ConfigInterface $assetConfig
     * @param State $appState
     */
    public function __construct(
        AdapterInterface $adapter,
        ConfigInterface $assetConfig,
        State $appState
    ) {
        $this->adapter = $adapter;
        $this->assetConfig = $assetConfig;
        $this->appState = $appState;
    }

    /**
     * Minify the content of the static HTML template
     *
     * @param Chain $chain
     * @return void
     */
    public function process(Chain $chain)
    {
        if ($this->appState->getMode() === State::MODE_DEVELOPER || !$this->assetConfig->isMinifyHtml()) {
            return;
        }

        $chain->setContent($this->adapter->minify($chain->getContent()));
    }
}
