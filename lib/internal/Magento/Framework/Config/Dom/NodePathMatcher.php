<?php
/**
 * Copyright 2014 Adobe
 * All Rights Reserved.
 */
namespace Magento\Framework\Config\Dom;

/**
 * Matching of XPath expressions to path patterns
 */
class NodePathMatcher
{
    /**
     * @var string|null
     */
    private $lastXpath;

    /**
     * @var string
     */
    private $lastSimplifiedXpath = '';

    /**
     * Whether a subject XPath matches to a given path pattern
     *
     * @param string $pathPattern Example: '/some/static/path' or '/some/regexp/path(/item)+'
     * @param string $xpathSubject Example: '/some[@attr="value"]/static/ns:path'
     * @return bool
     */
    public function match($pathPattern, $xpathSubject)
    {
        if ($this->lastXpath === null || $this->lastXpath !== $xpathSubject) {
            $this->lastSimplifiedXpath = $this->simplifyXpath($xpathSubject);
            $this->lastXpath = $xpathSubject;
        }
        $pathSubject = $this->lastSimplifiedXpath;
        $pathPattern = '#^' . $pathPattern . '$#';
        return (bool)preg_match($pathPattern, $pathSubject);
    }

    /**
     * Strip off predicates and namespaces from the XPath
     *
     * @param string $xpath
     * @return string
     */
    protected function simplifyXpath($xpath)
    {
        $result = $xpath ?: '';
        $result = preg_replace('/\[@[^\]]+?\]/', '', $result);

        return preg_replace('/\/[^:]+?\:/', '/', $result);
    }
}
