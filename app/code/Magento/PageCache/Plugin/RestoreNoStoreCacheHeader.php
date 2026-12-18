<?php
/**
 * Copyright 2026 Adobe
 * All Rights Reserved.
 */
declare(strict_types=1);

namespace Magento\PageCache\Plugin;

use Magento\Framework\App\Response\Http as HttpResponse;
use Magento\PageCache\Model\Config;

/**
 * Restores Cache-Control: no-store on no-cache responses when back/forward cache support is disabled
 */
class RestoreNoStoreCacheHeader
{
    private const BFCACHE_DIRECTIVES = ['max-age=0', 'must-revalidate', 'no-cache'];

    private const NO_STORE_CACHE_CONTROL = 'no-store, no-cache, must-revalidate, max-age=0';

    /**
     * @param Config $config
     */
    public function __construct(
        private readonly Config $config
    ) {
    }

    /**
     * Add no-store to the Cache-Control header right before it is sent
     *
     * Applied at send time so pages already stored in the built-in full page cache follow the current setting.
     *
     * @param HttpResponse $subject
     * @return void
     */
    public function beforeSendResponse(HttpResponse $subject): void
    {
        if ($subject->headersSent() || $this->config->isBfCacheEnabled()) {
            return;
        }

        $header = $subject->getHeader('Cache-Control');
        if (!$header) {
            return;
        }

        $directives = array_map('trim', explode(',', strtolower((string)$header->getFieldValue())));
        sort($directives);
        if ($directives === self::BFCACHE_DIRECTIVES) {
            $subject->setHeader('Cache-Control', self::NO_STORE_CACHE_CONTROL, true);
        }
    }
}
