<?php
/**
 * Copyright 2026 Adobe
 * All Rights Reserved.
 */
declare(strict_types=1);

namespace Magento\GraphQlCache\Model\Plugin\App\PageCache;

use Magento\Framework\App\PageCache\Identifier;
use Magento\Framework\App\PageCache\IdentifierInterface;
use Magento\Framework\App\Request\Http;
use Magento\Framework\App\Response\Http as ResponseHttp;
use Magento\GraphQlCache\Model\CacheId\CacheIdCalculator;
use Magento\PageCache\Model\App\Request\Http\IdentifierStoreReader;
use Magento\Store\Model\StoreCookieManager;

/**
 * Keeps the responses of the built-in page cache separately for each X-Magento-Cache-Id, as Varnish does
 *
 * The cache is searched before the customer of a token is known, so the vary string of the context cannot be used.
 */
class SeparateCustomers
{
    /**
     * @param Http $request
     * @param Identifier $identifier
     * @param IdentifierStoreReader $identifierStoreReader
     */
    public function __construct(
        private readonly Http $request,
        private readonly Identifier $identifier,
        private readonly IdentifierStoreReader $identifierStoreReader
    ) {
    }

    /**
     * Use the cache ID of the request in the key, and never the key of a guest for a request with a token
     *
     * The original key cannot be part of the key of a cache ID, because the vary string changes between the search and
     * the save. A client can still send its former ID after it has signed out, or has changed the store or the
     * currency. All that the request says about these is therefore in the key too.
     *
     * No response is saved for a request that has a token and no cache ID.
     *
     * @see \Magento\GraphQlCache\Controller\Plugin\GraphQl::afterRenderResult
     *
     * @param IdentifierInterface $subject
     * @param string $result
     * @return string
     * @SuppressWarnings(PHPMD.UnusedFormalParameter)
     */
    public function afterGetValue(IdentifierInterface $subject, string $result): string
    {
        $cacheId = (string)$this->request->getHeader(CacheIdCalculator::CACHE_ID_HEADER);
        $customer = stripos((string)$this->request->getHeader('Authorization'), 'Bearer') === 0 ? 'token' : '';
        if ($cacheId === '') {
            return $customer === '' ? $result : sha1($result . '|' . $customer);
        }
        [$url, $query] = $this->identifier->reconstructUrl(
            preg_replace(
                $this->identifier->getMarketingParameterPatterns(),
                '',
                (string)$this->request->getUriString()
            )
        );
        $parts = $this->identifierStoreReader->getPageTagsWithStoreCacheTags([
            $this->request->isSecure() ? 'https' : 'http',
            $url,
            $query,
            $cacheId,
            $customer,
            $this->request->getHeader('Store'),
            $this->request->getHeader('Content-Currency'),
            $this->request->getCookie(StoreCookieManager::COOKIE_NAME),
            $this->request->getCookie(ResponseHttp::COOKIE_VARY_STRING),
        ]);

        // Not serialized as JSON, because a header can have bytes that are not UTF-8
        return sha1(http_build_query($parts));
    }
}
