<?php
/**
 * Copyright 2026 Adobe
 * All Rights Reserved.
 */
declare(strict_types=1);

namespace Magento\Framework\Config\Dom;

use Magento\Framework\Config\Dom;

/**
 * Finds nodes by path without XPath
 */
class NodeIndex
{
    /**
     * Parent path, prefix, name, constraints
     */
    private const PATH_PATTERN = '~^(.*)/(' . Dom::ROOT_NAMESPACE_PREFIX . ':)?([\w.\-]+)'
        . '(?:\[(@[\w.\-]+=\'[^\']*\'(?: and @[\w.\-]+=\'[^\']*\')*)\])?$~sD';

    /**
     * Unique matches by path
     *
     * @var \DOMElement[]
     */
    private $matched = [];

    /**
     * Children by parent object id
     *
     * @var array
     */
    private $children = [];

    /**
     * @param \DOMDocument $dom
     * @param string|null $namespace
     */
    public function __construct(
        private readonly \DOMDocument $dom,
        private readonly ?string $namespace
    ) {
    }

    /**
     * Find elements by path
     *
     * @param string $path
     * @return \DOMElement[]|null Null if the path is not supported
     */
    public function find(string $path): ?array
    {
        if (!preg_match(self::PATH_PATTERN, $path, $parts) || ($parts[2] !== '') !== ($this->namespace !== null)) {
            return null;
        }

        $parent = $this->getParent($parts[1]);
        if ($parent === null) {
            return null;
        }

        $result = $this->findChildren($parent, $parts[3], $parts[4] ?? '');
        if (count($result) === 1) {
            $this->matched[$path] = $result[0];
        } else {
            unset($this->matched[$path]);
        }

        return $result;
    }

    /**
     * Register an appended element
     *
     * @param \DOMNode $parent
     * @param \DOMElement $node
     * @return void
     */
    public function add(\DOMNode $parent, \DOMElement $node): void
    {
        $parentId = spl_object_id($parent);
        if (!isset($this->children[$parentId]) || !$this->isSupported($node)) {
            return;
        }

        $name = $node->localName;
        $this->children[$parentId]['all'][$name][] = $node;
        foreach (array_keys($this->children[$parentId]['keys'][$name] ?? []) as $attributes) {
            $key = $this->getKey($node, explode(' ', $attributes));
            if ($key !== null) {
                $this->children[$parentId]['keys'][$name][$attributes][$key][] = $node;
            }
        }
    }

    /**
     * Reset index after a child was replaced
     *
     * @param \DOMNode $parent
     * @return void
     */
    public function replace(\DOMNode $parent): void
    {
        unset($this->children[spl_object_id($parent)]);
        $this->matched = [];
    }

    /**
     * Get parent node by its path
     *
     * @param string $path
     * @return \DOMNode|null
     */
    private function getParent(string $path): ?\DOMNode
    {
        if ($path === '') {
            return $this->dom;
        }
        if (!isset($this->matched[$path])) {
            $this->find($path);
        }

        return $this->matched[$path] ?? null;
    }

    /**
     * Find children by name and constraints
     *
     * @param \DOMNode $parent
     * @param string $name
     * @param string $constraints
     * @return \DOMElement[]
     */
    private function findChildren(\DOMNode $parent, string $name, string $constraints): array
    {
        $parentId = spl_object_id($parent);
        if (!isset($this->children[$parentId])) {
            // The parent is stored to keep its object id in use
            $this->children[$parentId] = ['parent' => $parent, 'all' => [], 'keys' => []];
            foreach ($parent->childNodes as $child) {
                if ($child instanceof \DOMElement && $this->isSupported($child)) {
                    $this->children[$parentId]['all'][$child->localName][] = $child;
                }
            }
        }

        if ($constraints === '') {
            // Merging can change attributes of these elements
            unset($this->children[$parentId]['keys'][$name]);

            return $this->children[$parentId]['all'][$name] ?? [];
        }

        preg_match_all('~@([\w.\-]+)=\'([^\']*)\'~', $constraints, $matches);
        $attributes = implode(' ', $matches[1]);
        if (!isset($this->children[$parentId]['keys'][$name][$attributes])) {
            $index = [];
            foreach ($this->children[$parentId]['all'][$name] ?? [] as $child) {
                $key = $this->getKey($child, $matches[1]);
                if ($key !== null) {
                    $index[$key][] = $child;
                }
            }
            $this->children[$parentId]['keys'][$name][$attributes] = $index;
        }

        return $this->children[$parentId]['keys'][$name][$attributes][implode("'", $matches[2])] ?? [];
    }

    /**
     * Get key by attribute values
     *
     * @param \DOMElement $node
     * @param string[] $attributes
     * @return string|null Null if an attribute is missing
     */
    private function getKey(\DOMElement $node, array $attributes): ?string
    {
        $values = [];
        foreach ($attributes as $attribute) {
            if (!$node->hasAttribute($attribute)) {
                return null;
            }
            $value = $node->getAttribute($attribute);
            if (str_contains($value, "'")) {
                return null;
            }
            $values[] = $value;
        }

        return implode("'", $values);
    }

    /**
     * Check if the element belongs to the document namespace
     *
     * @param \DOMElement $node
     * @return bool
     */
    private function isSupported(\DOMElement $node): bool
    {
        return ($node->namespaceURI ?: null) === $this->namespace;
    }
}
