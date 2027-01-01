<?php
/**
 * Copyright 2017 Adobe
 * All Rights Reserved.
 */
namespace Magento\Ui\Config\Argument\Parser;

use Magento\Ui\Config\Argument\ParserInterface;
use Magento\Ui\Config\ConverterInterface;

/**
 * This class convert node with custom converter according to type
 */
class ConverterType implements ParserInterface
{
    /**
     * XPath of the last document
     *
     * @var \DOMXPath|null
     */
    private $domXPath;

    /**
     * @var ConverterInterface
     */
    private $converter;

    /**
     * @param ConverterInterface $converter
     */
    public function __construct(ConverterInterface $converter)
    {
        $this->converter = $converter;
    }

    /**
     * @inheritdoc
     * @throws \InvalidArgumentException if some input argument isn't passed
     */
    public function parse(array $data, \DOMNode $node)
    {
        $result = [];
        if ($this->domXPath === null || $this->domXPath->document !== $node->ownerDocument) {
            $this->domXPath = new \DOMXPath($node->ownerDocument);
        }
        $nodeList = $this->domXPath->query(trim($data['value'] ?? ''), $node);
        foreach ($nodeList as $itemNode) {
            $result = $this->converter->convert($itemNode, $data);
        }

        if ($result && isset($data['name'])) {
            $result = array_merge($result, ['name' => $data['name']]);
        }

        return $result;
    }
}
