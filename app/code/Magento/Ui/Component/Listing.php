<?php
/**
 * Copyright 2014 Adobe
 * All Rights Reserved.
 */
namespace Magento\Ui\Component;

use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Framework\App\ObjectManager;
use Magento\Framework\View\Element\UiComponent\ContentType\ContentTypeFactory;
use Magento\Framework\View\Element\UiComponent\ContextInterface;
use Magento\Store\Model\ScopeInterface;
use Magento\Ui\Component\Listing\Columns;

/**
 * @api
 * @since 100.0.2
 */
class Listing extends AbstractComponent
{
    public const NAME = 'listing';

    /**
     * Data provider config flag, defines whether the data is left out of the page and requested via AJAX instead
     */
    private const CONFIG_LAZY_LOAD = 'lazyLoad';

    /**
     * Store configuration path, disables lazy load of the data for all listings
     */
    private const XML_PATH_LAZY_LOAD = 'dev/grid/lazy_load';

    /**
     * @var array
     */
    protected $columns = [];

    /**
     * @var ContentTypeFactory
     */
    private ContentTypeFactory $contentTypeFactory;

    /**
     * @var ScopeConfigInterface
     */
    private ScopeConfigInterface $scopeConfig;

    /**
     * @param ContextInterface $context
     * @param array $components
     * @param array $data
     * @param ContentTypeFactory|null $contentTypeFactory
     * @param ScopeConfigInterface|null $scopeConfig
     */
    public function __construct(
        ContextInterface $context,
        array $components = [],
        array $data = [],
        ?ContentTypeFactory $contentTypeFactory = null,
        ?ScopeConfigInterface $scopeConfig = null
    ) {
        $this->contentTypeFactory = $contentTypeFactory ?: ObjectManager::getInstance()->get(ContentTypeFactory::class);
        $this->scopeConfig = $scopeConfig ?: ObjectManager::getInstance()->get(ScopeConfigInterface::class);
        parent::__construct($context, $components, $data);
    }

    /**
     * Get component name
     *
     * @return string
     */
    public function getComponentName()
    {
        return static::NAME;
    }

    /**
     * @inheritdoc
     */
    public function getDataSourceData()
    {
        if ($this->isLazyLoad()) {
            // Keep the default keys, columns and plugins may rely on them
            return ['data' => ['items' => [], 'totalRecords' => 0]];
        }

        return ['data' => $this->getContext()->getDataProvider()->getData()];
    }

    /**
     * Check if the data should be left out of the rendered page, because the JS provider requests it via AJAX
     *
     * Enabled by default. Set the "lazyLoad" item in the data provider config to false, if the JS provider of a listing
     * uses the data embedded in the page.
     *
     * @return bool
     */
    private function isLazyLoad(): bool
    {
        $context = $this->getContext();
        if ($context->getAcceptType() !== 'html'
            || !$this->scopeConfig->isSetFlag(self::XML_PATH_LAZY_LOAD, ScopeInterface::SCOPE_STORE)
        ) {
            return false;
        }

        return (bool)($context->getDataProvider()->getConfigData()[self::CONFIG_LAZY_LOAD] ?? true);
    }

    /**
     * Render content depending on specified type
     *
     * @param string $contentType
     * @return string
     */
    public function render(string $contentType = '')
    {
        if ($contentType) {
            return $this->contentTypeFactory->get($contentType)->render($this, $this->getTemplate());
        }

        return parent::render();
    }
}
