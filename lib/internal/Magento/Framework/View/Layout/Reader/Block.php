<?php
/**
 * Copyright 2014 Adobe
 * All Rights Reserved.
 */
namespace Magento\Framework\View\Layout\Reader;

use Magento\Framework\Data\Argument\InterpreterInterface;
use Magento\Framework\View\Layout;
use Magento\Framework\View\Layout\Element;
use Magento\Framework\View\Layout\ScheduledStructure;
use Magento\Framework\View\Layout\Reader\Visibility\Condition;

/**
 * Block structure reader
 */
class Block implements Layout\ReaderInterface
{
    /**#@+
     * Supported types
     */
    public const TYPE_BLOCK = 'block';
    public const TYPE_REFERENCE_BLOCK = 'referenceBlock';
    /**#@-*/

    /**#@+
     * Supported subtypes for blocks
     */
    public const TYPE_ARGUMENTS = 'arguments';
    public const TYPE_ACTION = 'action';
    /**#@-*/

    /**#@+
     * Names of block attributes in layout
     */
    public const ATTRIBUTE_GROUP = 'group';
    public const ATTRIBUTE_CLASS = 'class';
    public const ATTRIBUTE_TEMPLATE = 'template';
    public const ATTRIBUTE_TTL = 'ttl';
    public const ATTRIBUTE_DISPLAY = 'display';
    public const ATTRIBUTE_ACL = 'aclResource';
    /**#@-*/

    /**
     * @var string[]
     */
    protected $attributes = [
        self::ATTRIBUTE_GROUP,
        self::ATTRIBUTE_CLASS,
        self::ATTRIBUTE_TEMPLATE,
        self::ATTRIBUTE_TTL,
        self::ATTRIBUTE_DISPLAY
    ];

    /**
         * @var \Magento\Framework\View\Layout\ScheduledStructure\Helper
         */
        protected $helper;

        /**
         * @var \Magento\Framework\View\Layout\Argument\Parser
         */
        protected $argumentParser;

        /**
         * @var \Magento\Framework\View\Layout\ReaderPool
         */
        protected $readerPool;

        /**
         * @var string
         */
        protected $scopeType;

        /**
         * @var InterpreterInterface
         */
        protected $argumentInterpreter;

        /**
         * @var Condition
         */
        private $conditionReader;

        /**
         * @var \Magento\Framework\View\Layout\ConfigCondition
         */
        protected \Magento\Framework\View\Layout\ConfigCondition $configCondition;

    /**
     * @deprecated 101.0.0 'acl' attribute name is deprecated. Use self::ATTRIBUTE_ACL instead.
     * @see self::ATTRIBUTE_ACL
     * @var string
     */
    private $deprecatedAttributeAcl = 'acl';

    /**
     * Constructor
     *
     * @param Layout\ScheduledStructure\Helper $helper
     * @param Layout\Argument\Parser $argumentParser
     * @param Layout\ReaderPool $readerPool
     * @param InterpreterInterface $argumentInterpreter
     * @param Condition $conditionReader
     * @param string|null $scopeType
     * @param \Magento\Framework\View\Layout\ConfigCondition|null $configCondition
     */
     public function __construct(
            Layout\ScheduledStructure\Helper $helper,
            Layout\Argument\Parser $argumentParser,
            Layout\ReaderPool $readerPool,
            InterpreterInterface $argumentInterpreter,
            Condition $conditionReader,
            $scopeType = null,
            ?\Magento\Framework\View\Layout\ConfigCondition $configCondition = null
        ) {
            $this->helper = $helper;
            $this->argumentParser = $argumentParser;
            $this->readerPool = $readerPool;
            $this->scopeType = $scopeType;
            $this->argumentInterpreter = $argumentInterpreter;
            $this->conditionReader = $conditionReader;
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
        return [self::TYPE_BLOCK, self::TYPE_REFERENCE_BLOCK];
    }

    /**
     * @inheritdoc
     */
    public function interpret(Context $readerContext, Element $currentElement)
    {
        $scheduledStructure = $readerContext->getScheduledStructure();
        switch ($currentElement->getName()) {
            case self::TYPE_BLOCK:
                $this->scheduleBlock($scheduledStructure, $currentElement);
                break;
            case self::TYPE_REFERENCE_BLOCK:
                if (!$this->isReferenceBlockActive($currentElement)) {
                    return $this;
                }
                $this->scheduleReference($scheduledStructure, $currentElement);
                break;
            default:
                break;
        }
        $this->readerPool->interpret($readerContext, $currentElement);
        return $this;
    }

    /**
     * Process block element their attributes and children
     *
     * @param ScheduledStructure $scheduledStructure
     * @param Element $currentElement
     * @return void
     */
    protected function scheduleBlock(
        ScheduledStructure $scheduledStructure,
        Element $currentElement
    ) {
        $elementName = $this->helper->scheduleStructure(
            $scheduledStructure,
            $currentElement,
            $currentElement->getParent()
        );
        $data = $scheduledStructure->getStructureElementData($elementName, []);
        $data['attributes'] = $this->mergeBlockAttributes($data, $currentElement);
        $this->updateScheduledData($currentElement, $data);
        $this->evaluateArguments($currentElement, $data);
        $data['attributes'] = array_merge(
            $data['attributes'],
            ['visibilityConditions' => $this->conditionReader->parseConditions($currentElement)]
        );
        $scheduledStructure->setStructureElementData($elementName, $data);
    }

    /**
     * Merge Block attributes
     *
     * @param array $elementData
     * @param Element $currentElement
     * @return array
     */
    protected function mergeBlockAttributes(array $elementData, Element $currentElement)
    {
        $currentElement = $this->replaceDeprecatedAclKey($currentElement);
        if (isset($elementData['attributes'])) {
            $elementData['attributes'] = $this->replaceDeprecatedAclKey($elementData['attributes']);
            $keys = array_keys($elementData['attributes']);
            foreach ($keys as $key) {
                if (isset($currentElement[$key])) {
                    $elementData['attributes'][$key] = (string)$currentElement[$key];
                }
            }
        } else {
            $elementData['attributes'] = [
                self::ATTRIBUTE_CLASS    => (string)$currentElement[self::ATTRIBUTE_CLASS],
                self::ATTRIBUTE_GROUP    => (string)$currentElement[self::ATTRIBUTE_GROUP],
                self::ATTRIBUTE_TEMPLATE => (string)$currentElement[self::ATTRIBUTE_TEMPLATE],
                self::ATTRIBUTE_TTL      => (string)$currentElement[self::ATTRIBUTE_TTL],
                self::ATTRIBUTE_DISPLAY  => (string)$currentElement[self::ATTRIBUTE_DISPLAY],
                self::ATTRIBUTE_ACL  => (string)$currentElement[self::ATTRIBUTE_ACL],
            ];
        }
        return $elementData['attributes'];
    }

    /**
     * Replaces old ACL attribute key to new.
     *
     * @param array|Element $data
     *
     * @return array|Element
     */
    private function replaceDeprecatedAclKey($data)
    {
        if (isset($data[$this->deprecatedAttributeAcl])) {
            $data[self::ATTRIBUTE_ACL] = (string)$data[$this->deprecatedAttributeAcl];
        }

        return $data;
    }

    /**
     * Schedule reference data
     *
     * @param ScheduledStructure $scheduledStructure
     * @param Element $currentElement
     * @return void
     */
    protected function scheduleReference(
        ScheduledStructure $scheduledStructure,
        Element $currentElement
    ) {
        $elementName = $currentElement->getAttribute('name');
        $elementRemove = filter_var($currentElement->getAttribute('remove'), FILTER_VALIDATE_BOOLEAN);
        if ($elementRemove) {
            $scheduledStructure->setElementToRemoveList($elementName);
            return;
        } elseif ($currentElement->getAttribute('remove')) {
            $scheduledStructure->unsetElementFromListToRemove($elementName);
        }
        $data = $scheduledStructure->getStructureElementData($elementName, []);
        $data['attributes'] = $this->mergeBlockAttributes($data, $currentElement);
        $this->updateScheduledData($currentElement, $data);
        $this->evaluateArguments($currentElement, $data);
        $scheduledStructure->setStructureElementData($elementName, $data);
    }

    /**
     * Determine whether the current reference block should be interpreted.
     *
     * @param Element $currentElement
     * @return bool
     */
    protected function isReferenceBlockActive(Element $currentElement): bool
    {
        $ifconfig = $currentElement->getAttribute('ifconfig');
        if ($ifconfig === '' || $ifconfig === null) {
            return true;
        }

        return (bool) $this->configCondition->isVisible(['configPath' => $ifconfig]);
    }

    /**
     * Update data for scheduled element
     *
     * @param Element $currentElement
     * @param array $data
     * @return array
     */
    protected function updateScheduledData($currentElement, array &$data)
    {
        $actions = $this->getActions($currentElement);
        $arguments = $this->getArguments($currentElement);
        $data['actions'] = isset($data['actions'])
            ? array_merge($data['actions'], $actions)
            : $actions;
        $data['arguments'] = isset($data['arguments'])
            ? $this->mergeArguments($data['arguments'], $arguments)
            : $arguments;
        return $data;
    }

    /**
     * Merge layout arguments from a reference block into existing arguments
     *
     * @param array $existingArguments
     * @param array $newArguments
     * @return array
     */
    protected function mergeArguments(array $existingArguments, array $newArguments)
    {
        foreach ($newArguments as $argumentName => $newArgument) {
            if (!isset($existingArguments[$argumentName])) {
                $existingArguments[$argumentName] = $newArgument;
                continue;
            }

            $existingArgument = $existingArguments[$argumentName];
            if (!is_array($existingArgument)) {
                if (is_array($newArgument)) {
                    if (!array_key_exists('value', $newArgument)) {
                        $newArgument = array_replace_recursive($newArgument, ['value' => $existingArgument]);
                    }
                    $existingArguments[$argumentName] = $newArgument;
                } else {
                    $existingArguments[$argumentName] = $newArgument;
                }
                continue;
            }

            $existingArguments[$argumentName] = array_replace_recursive($existingArgument, $newArgument);
        }

        return $existingArguments;
    }

    /**
     * Get block attributes
     *
     * @param Element $blockElement
     * @return array
     */
    protected function getAttributes(Element $blockElement)
    {
        $attributes = [];
        foreach ($this->attributes as $attributeName) {
            $attributes[$attributeName] = (string)$blockElement->getAttribute($attributeName);
        }
        return $attributes;
    }

    /**
     * Get actions for block element
     *
     * @param Element $blockElement
     * @return array[]
     */
    protected function getActions(Element $blockElement)
    {
        $actions = [];
        /** @var $actionElement Element */
        foreach ($this->getElementsByType($blockElement, self::TYPE_ACTION) as $actionElement) {
            $configPath = $actionElement->getAttribute('ifconfig');
            $methodName = $actionElement->getAttribute('method');
            $actionArguments = $this->parseArguments($actionElement);
            $actions[] = [$methodName, $actionArguments, $configPath, $this->scopeType];
        }
        return $actions;
    }

    /**
     * Get block arguments
     *
     * @param Element $blockElement
     * @return array
     */
    protected function getArguments(Element $blockElement)
    {
        $arguments = $this->getElementsByType($blockElement, self::TYPE_ARGUMENTS);
        // We have only one declaration of <arguments> node in block or its reference
        $argumentElement = reset($arguments);
        return $argumentElement ? $this->parseArguments($argumentElement) : [];
    }

    /**
     * Get elements by type
     *
     * @param Element $element
     * @param string $type
     * @return array
     */
    protected function getElementsByType(Element $element, $type)
    {
        $elements = [];
        /** @var $childElement Element */
        foreach ($element as $childElement) {
            if ($childElement->getName() === $type) {
                $elements[] = $childElement;
            }
        }
        return $elements;
    }

    /**
     * Parse argument nodes and return their array representation
     *
     * @param Element $node
     * @return array
     */
    protected function parseArguments(Element $node)
    {
        $nodeDom = dom_import_simplexml($node);
        $result = [];
        foreach ($nodeDom->childNodes as $argumentNode) {
            if ($argumentNode instanceof \DOMElement && $argumentNode->nodeName == 'argument') {
                $argumentName = $argumentNode->getAttribute('name');
                $result[$argumentName] = $this->argumentParser->parse($argumentNode);
            }
        }
        return $result;
    }

    /**
     * Compute argument values
     *
     * @param Element $blockElement
     * @param array $data
     * @return void
     */
    protected function evaluateArguments(Element $blockElement, array &$data)
    {
        $arguments = $this->getArguments($blockElement);
        foreach ($arguments as $argumentName => $argumentData) {
            if (isset($argumentData['updater'])) {
                continue;
            }
            $result = $this->argumentInterpreter->evaluate($argumentData);
            if (is_array($result)) {
                $data['arguments'][$argumentName] = isset($data['arguments'][$argumentName])
                    ? array_replace_recursive($data['arguments'][$argumentName], $result)
                    : $result;
            } else {
                $data['arguments'][$argumentName] = $result;
            }
        }
    }
}
