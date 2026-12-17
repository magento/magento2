<?php
/**
 * Copyright 2014 Adobe
 * All Rights Reserved.
 */
namespace Magento\Framework\App;

use Magento\Framework\App\Config\ScopeConfigInterface;

/**
 * Used as a container for list of routers.
 *
 * A router item may set "ifconfig" to a config flag path; iteration skips that router while the flag is not set.
 */
class RouterList implements RouterListInterface
{
    /**
     * @var \Magento\Framework\ObjectManagerInterface
     */
    protected $objectManager;

    /**
     * List of routers
     *
     * @var RouterInterface[]
     */
    protected $routerList;

    /**
     * @var ScopeConfigInterface|null
     */
    private $scopeConfig;

    /**
     * @var string|null
     */
    private $scopeType;

    /**
     * @param \Magento\Framework\ObjectManagerInterface $objectManager
     * @param array $routerList
     * @param ScopeConfigInterface|null $scopeConfig
     * @param string|null $scopeType
     */
    public function __construct(
        \Magento\Framework\ObjectManagerInterface $objectManager,
        array $routerList,
        ?ScopeConfigInterface $scopeConfig = null,
        ?string $scopeType = null
    ) {
        $this->objectManager = $objectManager;
        $this->scopeConfig = $scopeConfig;
        $this->scopeType = $scopeType;
        $this->routerList = array_filter(
            $routerList,
            function ($item) {
                return (!isset($item['disable']) || !$item['disable']) && $item['class'];
            }
        );
        uasort($this->routerList, [$this, 'compareRoutersSortOrder']);
    }

    /**
     * Retrieve router instance by id
     *
     * @param string $routerId
     * @return RouterInterface
     */
    protected function getRouterInstance($routerId)
    {
        if (!isset($this->routerList[$routerId]['object'])) {
            $this->routerList[$routerId]['object'] = $this->objectManager->create(
                $this->routerList[$routerId]['class']
            );
        }
        return $this->routerList[$routerId]['object'];
    }

    /**
     * @inheritDoc
     *
     * @return RouterInterface
     */
    #[\ReturnTypeWillChange]
    public function current()
    {
        return $this->getRouterInstance($this->key());
    }

    /**
     * @inheritdoc
     */
    #[\ReturnTypeWillChange]
    public function next()
    {
        next($this->routerList);
        $this->skipRoutersDisabledByConfig();
    }

    /**
     * @inheritDoc
     *
     * @return string|int|null
     */
    #[\ReturnTypeWillChange]
    public function key()
    {
        return key($this->routerList);
    }

    /**
     * @inheritdoc
     */
    #[\ReturnTypeWillChange]
    public function valid()
    {
        return !!current($this->routerList);
    }

    /**
     * @inheritdoc
     */
    #[\ReturnTypeWillChange]
    public function rewind()
    {
        reset($this->routerList);
        $this->skipRoutersDisabledByConfig();
    }

    /**
     * Compare routers sortOrder
     *
     * @param array $routerDataFirst
     * @param array $routerDataSecond
     * @return int
     */
    protected function compareRoutersSortOrder($routerDataFirst, $routerDataSecond)
    {
        return (int)$routerDataFirst['sortOrder'] <=> (int)$routerDataSecond['sortOrder'];
    }

    /**
     * Move the internal pointer past routers whose "ifconfig" flag is not set in the current scope
     *
     * The flag is read while iterating, not in the constructor, so it follows the scope resolved for the request.
     *
     * @return void
     */
    private function skipRoutersDisabledByConfig(): void
    {
        while (($routerData = current($this->routerList)) !== false && !$this->isEnabledByConfig($routerData)) {
            next($this->routerList);
        }
    }

    /**
     * Check the router's "ifconfig" flag; a router without one is always enabled
     *
     * @param array $routerData
     * @return bool
     */
    private function isEnabledByConfig(array $routerData): bool
    {
        if (empty($routerData['ifconfig'])) {
            return true;
        }
        $this->scopeConfig ??= $this->objectManager->get(ScopeConfigInterface::class);

        return $this->scopeConfig->isSetFlag(
            (string)$routerData['ifconfig'],
            $this->scopeType ?? ScopeConfigInterface::SCOPE_TYPE_DEFAULT
        );
    }
}
