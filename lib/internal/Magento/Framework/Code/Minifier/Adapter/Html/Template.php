<?php
/**
 * Copyright 2026 Adobe
 * All Rights Reserved.
 */
declare(strict_types=1);

namespace Magento\Framework\Code\Minifier\Adapter\Html;

use Magento\Framework\Code\Minifier\AdapterInterface;

/**
 * Minifier for static HTML templates (e.g. Knockout and UI component templates from "web/template")
 *
 * The minification is conservative: it removes HTML comments and collapses whitespace, while keeping
 * Knockout containerless control flow comments (<!-- ko ... --> / <!-- /ko -->), conditional comments
 * and the content of whitespace-sensitive elements (pre, textarea, script, style) untouched.
 */
class Template implements AdapterInterface
{
    private const PLACEHOLDER_PATTERN = '#__MAGENTO_HTML_MINIFIER_PRESERVED_(\d+)__#';

    private const PLACEHOLDER = '__MAGENTO_HTML_MINIFIER_PRESERVED_%d__';

    /**
     * Minify static HTML template content
     *
     * If the content cannot be processed (e.g. a PCRE limit is reached) it is returned unchanged.
     *
     * @param string $content
     * @return string
     */
    public function minify($content)
    {
        $original = (string)$content;
        if (trim($original) === '') {
            return $original;
        }

        $preserved = [];
        $preserve = static function (array $match) use (&$preserved): string {
            $preserved[] = $match[0];
            return sprintf(self::PLACEHOLDER, count($preserved) - 1);
        };

        // Keep whitespace-sensitive elements as they are.
        $content = preg_replace_callback(
            '#<(pre|textarea|script|style)\b[^>]*>.*?</\1\s*>#is',
            $preserve,
            $original
        );

        // Drop regular comments, keep Knockout virtual elements and conditional comments.
        $content = $content === null ? null : preg_replace_callback(
            '#<!--(.*?)-->#s',
            static function (array $match) use ($preserve): string {
                return preg_match('#^\s*/?ko(?:\s|$)|^\[if\b#', $match[1]) ? $preserve($match) : ' ';
            },
            $content
        );

        $content = $content === null ? null : preg_replace('#\s+#', ' ', $content);

        $content = $content === null ? null : preg_replace_callback(
            self::PLACEHOLDER_PATTERN,
            static function (array $match) use ($preserved): string {
                return $preserved[(int)$match[1]];
            },
            trim($content)
        );

        return $content ?? $original;
    }
}
