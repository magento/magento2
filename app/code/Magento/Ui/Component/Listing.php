<?php
/**
 * Copyright 2014 Adobe
 * All Rights Reserved.
 */
namespace Magento\Ui\Component;

use Magento\Framework\App\ObjectManager;
use Magento\Framework\View\Element\UiComponent\ContentType\ContentTypeFactory;
use Magento\Framework\View\Element\UiComponent\ContextInterface;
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
     * @var array
     */
    protected $columns = [];

    /**
     * @var ContentTypeFactory
     */
    private ContentTypeFactory $contentTypeFactory;

    /**
     * @param ContextInterface $context
     * @param array $components
     * @param array $data
     * @param ContentTypeFactory|null $contentTypeFactory
     */
    public function __construct(
        ContextInterface $context,
        array $components = [],
        array $data = [],
        ?ContentTypeFactory $contentTypeFactory = null
    ) {
        $this->contentTypeFactory = $contentTypeFactory ?: ObjectManager::getInstance()->get(ContentTypeFactory::class);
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
     * Enabled by default for the core only, so we don't risk breaking custom implementations.
     * Set the "lazyLoad" item in the data provider config to override the default.
     *
     * @return bool
     */
    private function isLazyLoad(): bool
    {
        $context = $this->getContext();
        if ($context->getAcceptType() !== 'html') {
            return false;
        }

        $config = $context->getDataProvider()->getConfigData();
        $jsComponent = $config['component']
            ?? $context->getComponentsDefinitions()[DataSource::NAME]['component']
            ?? '';

        return (bool)($config[self::CONFIG_LAZY_LOAD] ?? str_starts_with($jsComponent, 'Magento_'));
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
