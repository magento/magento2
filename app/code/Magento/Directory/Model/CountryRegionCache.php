<?php
/**
 * Copyright 2027 Adobe
 * All Rights Reserved.
 */
declare(strict_types=1);

namespace Magento\Directory\Model;

use Magento\Framework\App\Cache\Type\Config;
use Magento\Framework\Serialize\SerializerInterface;

/**
 * Country and region data cache
 */
class CountryRegionCache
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
        $cached = $this->cache->load($cacheKey);
        if ($cached) {
            return $this->serializer->unserialize($cached);
        }

        $data = $loader();
        $this->cache->save($this->serializer->serialize($data), $cacheKey);

        return $data;
    }
}
