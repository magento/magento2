<?php
/**
 * Copyright 2014 Adobe
 * All Rights Reserved.
 */
namespace Magento\Framework\View\Layout\Reader;

use Magento\Framework\View\Layout;

class Container implements Layout\ReaderInterface
{
    /**#@+
     * Supported types
     */
    public const TYPE_CONTAINER = 'container';
    public const TYPE_REFERENCE_CONTAINER = 'referenceContainer';
    /**#@-*/

    /**#@+
     * Names of container options in layout
     */
    public const CONTAINER_OPT_HTML_TAG = 'htmlTag';
    public const CONTAINER_OPT_HTML_CLASS = 'htmlClass';
    public const CONTAINER_OPT_HTML_ID = 'htmlId';
    public const CONTAINER_OPT_LABEL = 'label';
    public const CONTAINER_OPT_DISPLAY = 'display';
    /**#@-*/

    /**
     * @var Layout\ScheduledStructure\Helper
     */
    protected $helper;

    /**
     * @var \Magento\Framework\View\Layout\ReaderPool
     */
    protected $readerPool;

    /**
     * @var \Magento\Framework\View\Layout\ConfigCondition
     */
    protected \Magento\Framework\View\Layout\ConfigCondition $configCondition;

    /**
     * Constructor
     *
     * @param Layout\ScheduledStructure\Helper $helper
     * @param Layout\ReaderPool $readerPool
     * @param \Magento\Framework\View\Layout\ConfigCondition|null $configCondition
     */
    public function __construct(
        Layout\ScheduledStructure\Helper $helper,
        Layout\ReaderPool $readerPool,
        ?\Magento\Framework\View\Layout\ConfigCondition $configCondition = null
    ) {
        $this->helper = $helper;
        $this->readerPool = $readerPool;
        if ($configCondition === null) {
            $this->configCondition
                = \Magento\Framework\App\ObjectManager::getInstance()
                ->get(\Magento\Framework\View\Layout\ConfigCondition::class);
        } else {
            $this->configCondition = $configCondition;
        }
    }

    /**
     * @inheritdoc
     */
    public function getSupportedNodes()
    {
        return [self::TYPE_CONTAINER, self::TYPE_REFERENCE_CONTAINER];
    }

    /**
     * @inheritdoc
     */
    public function interpret(Context $readerContext, Layout\Element $currentElement)
    {
        switch ($currentElement->getName()) {
            case self::TYPE_CONTAINER:
                $this->helper->scheduleStructure(
                    $readerContext->getScheduledStructure(),
                    $currentElement,
                    $currentElement->getParent()
                );
                $this->mergeContainerAttributes($readerContext->getScheduledStructure(), $currentElement);
                break;

            case self::TYPE_REFERENCE_CONTAINER:
                $path = (string) $currentElement->getAttribute('ifconfig');
                if ($path !== '' && !$this->configCondition->isVisible(['configPath' => $path])) {
                    return $this;
                }
                $this->containerReference($readerContext->getScheduledStructure(), $currentElement);
                break;

            default:
                break;
        }
        $this->readerPool->interpret($readerContext, $currentElement);
        return $this;
    }

    /**
     * Merge Container attributes
     *
     * @param \Magento\Framework\View\Layout\ScheduledStructure $scheduledStructure
     * @param \Magento\Framework\View\Layout\Element $currentElement
     * @return void
     */
    protected function mergeContainerAttributes(
        Layout\ScheduledStructure $scheduledStructure,
        Layout\Element $currentElement
    ) {
        $containerName = $currentElement->getAttribute('name');
        $elementData = $scheduledStructure->getStructureElementData($containerName);

        // Think this can be removed but commenting out for now if not.
        // if (!$this->isReferenceContainerActive($currentElement)) {
        //     return;
        // }

        if (isset($elementData['attributes'])) {
            $keys = array_keys($elementData['attributes']);
            foreach ($keys as $key) {
                if (isset($currentElement[$key])) {
                    $elementData['attributes'][$key] = (string)$currentElement[$key];
                }
            }
        } else {
            $elementData['attributes'] = [
                self::CONTAINER_OPT_HTML_TAG   => (string)$currentElement[self::CONTAINER_OPT_HTML_TAG],
                self::CONTAINER_OPT_HTML_ID    => (string)$currentElement[self::CONTAINER_OPT_HTML_ID],
                self::CONTAINER_OPT_HTML_CLASS => (string)$currentElement[self::CONTAINER_OPT_HTML_CLASS],
                self::CONTAINER_OPT_LABEL      => (string)$currentElement[self::CONTAINER_OPT_LABEL],
                self::CONTAINER_OPT_DISPLAY    => (string)$currentElement[self::CONTAINER_OPT_DISPLAY],
            ];
        }
        $scheduledStructure->setStructureElementData($containerName, $elementData);
    }

    /**
     * Handling reference of container
     *
     * If attribute remove="true" then add the element to list remove,
     * else merge container attributes
     *
     * @param Layout\ScheduledStructure $scheduledStructure
     * @param Layout\Element $currentElement
     * @return void
     */
    protected function containerReference(
        Layout\ScheduledStructure $scheduledStructure,
        Layout\Element $currentElement
    ) {
        $containerName = $currentElement->getAttribute('name');
        $containerRemove = filter_var($currentElement->getAttribute('remove'), FILTER_VALIDATE_BOOLEAN);
        if ($containerRemove) {
            $scheduledStructure->setElementToRemoveList($containerName);
            return;
        } elseif ($currentElement->getAttribute('remove')) {
            $scheduledStructure->unsetElementFromListToRemove($containerName);
        }
        $this->mergeContainerAttributes($scheduledStructure, $currentElement);
    }

    /**
     * Determine whether the current reference block should be interpreted.
     *
     * @param Element $currentElement
     * @return bool
     */
    protected function isReferenceContainerActive(Layout\Element $currentElement): bool
    {
        $ifconfig = $currentElement->getAttribute('ifconfig');
        if ($ifconfig === '' || $ifconfig === null) {
            return true;
        }

        return $this->configCondition->isVisible(['configPath' => $ifconfig]);
    }
}
