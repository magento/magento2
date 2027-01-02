<?php
/**
 * Copyright 2027 Adobe
 * All Rights Reserved.
 */
declare(strict_types=1);

namespace Magento\Directory\Model;

use Magento\Framework\App\Cache\Type\Config;
use Magento\Framework\ObjectManager\ResetAfterRequestInterface;
use Magento\Framework\Serialize\SerializerInterface;

/**
 * Country and region data cache
 */
class CountryRegionCache implements ResetAfterRequestInterface
{
    /**
     * @var Config
     */
    private $cache;

    /**
     * @var SerializerInterface
     */
    private $serializer;

    /**
     * @var array
     */
    private $data = [];

    /**
     * @param Config $cache
     * @param SerializerInterface $serializer
     */
    public function __construct(Config $cache, SerializerInterface $serializer)
    {
        $this->cache = $cache;
        $this->serializer = $serializer;
    }

    /**
     * Get cached data
     *
     * @param string $type
     * @param array $params
     * @param callable $loader
     * @return array
     */
    public function get(string $type, array $params, callable $loader): array
    {
        $cacheKey = 'DIRECTORY_' . $type . '_' . hash('sha256', $this->serializer->serialize($params));
        if (isset($this->data[$cacheKey])) {
            return $this->data[$cacheKey];
        }

        $cached = $this->cache->load($cacheKey);
        if ($cached) {
            $data = $this->serializer->unserialize($cached);
        } else {
            $data = $loader();
            $this->cache->save($this->serializer->serialize($data), $cacheKey);
        }
        $this->data[$cacheKey] = $data;

        return $data;
    }

    /**
     * @inheritDoc
     */
    public function _resetState(): void
    {
        $this->data = [];
    }
}
