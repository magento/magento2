<?php

/**
 * Copyright 2019 Adobe
 * All Rights Reserved.
 */

declare(strict_types=1);

namespace Magento\CatalogUrlRewrite\Model\Storage;

use Magento\Catalog\Model\ResourceModel\ProductFactory;
use Magento\CatalogUrlRewrite\Model\CategoryUrlPathGenerator;
use Magento\Framework\Api\DataObjectHelper;
use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Framework\App\ResourceConnection;
use Magento\CatalogUrlRewrite\Model\ResourceModel\Category\Product;
use Magento\Store\Model\ScopeInterface;
use Magento\UrlRewrite\Model\OptionProvider;
use Magento\UrlRewrite\Model\Storage\DbStorage as BaseDbStorage;
use Magento\UrlRewrite\Service\V1\Data\UrlRewrite;
use Magento\UrlRewrite\Service\V1\Data\UrlRewriteFactory;
use Psr\Log\LoggerInterface;

/**
 * Class DbStorage
 */
class DynamicStorage extends BaseDbStorage
{
    /**
     * @var ScopeConfigInterface
     */
    private $config;

    /**
     * @var ProductFactory
     */
    private $productFactory;

    /**
     * @param UrlRewriteFactory $urlRewriteFactory
     * @param DataObjectHelper $dataObjectHelper
     * @param ResourceConnection $resource
     * @param ScopeConfigInterface $config
     * @param ProductFactory $productFactory
     * @param LoggerInterface|null $logger
     */
    public function __construct(
        UrlRewriteFactory $urlRewriteFactory,
        DataObjectHelper $dataObjectHelper,
        ResourceConnection $resource,
        ScopeConfigInterface $config,
        ProductFactory $productFactory,
        ?LoggerInterface $logger = null
    ) {
        parent::__construct($urlRewriteFactory, $dataObjectHelper, $resource, $logger);
        $this->config = $config;
        $this->productFactory = $productFactory;
    }

    /**
     * @inheritDoc
     */
    protected function prepareSelect(array $data)
    {
        $metadata = [];
        if (isset($data[UrlRewrite::METADATA])) {
            $metadata = $data[UrlRewrite::METADATA];
            unset($data[UrlRewrite::METADATA]);
        }
        $select = $this->connection->select();
        $select->from(
            [
                'url_rewrite' => $this->resource->getTableName(self::TABLE_NAME)
            ]
        );
        $select->joinLeft(
            ['relation' => $this->resource->getTableName(Product::TABLE_NAME)],
            'url_rewrite.url_rewrite_id = relation.url_rewrite_id'
        );
        foreach ($data as $column => $value) {
            $select->where('url_rewrite.' . $column . ' IN (?)', $value);
        }
        if (empty($metadata['category_id'])) {
            $select->where('relation.category_id IS NULL');
        } else {
            $select->where(
                'relation.category_id = ?',
                $metadata['category_id']
            );
        }
        return $select;
    }

    /**
     * @inheritdoc
     */
    protected function doFindOneByData(array $data)
    {
        if (isset($data[UrlRewrite::REQUEST_PATH])
            && isset($data[UrlRewrite::STORE_ID])
            && is_string($data[UrlRewrite::REQUEST_PATH])
        ) {
            return $this->findProductRewriteByRequestPath($data);
        }

        // Handle TARGET_PATH lookup for product URLs with category context
        if (isset($data[UrlRewrite::TARGET_PATH])
            && isset($data[UrlRewrite::STORE_ID])
            && !isset($data[UrlRewrite::ENTITY_TYPE])
        ) {
            $result = $this->findProductRewriteByTargetPath($data);
            if ($result !== null) {
                return $result;
            }
        }

        $filterResults = $this->findProductRewritesByFilter($data);
        if (!empty($filterResults)) {
            return reset($filterResults);
        } else {
            return null;
        }
    }

    /**
     * @inheritdoc
     */
    protected function doFindAllByData(array $data)
    {
        $rewrites = parent::doFindAllByData($data);

        $remainingProducts = [];
        if (isset($data[UrlRewrite::ENTITY_ID]) && is_array($data[UrlRewrite::ENTITY_ID])) {
            $remainingProducts = array_fill_keys($data[UrlRewrite::ENTITY_ID], 1);
            foreach ($rewrites as $rewrite) {
                $id = $rewrite[UrlRewrite::ENTITY_ID];
                if (isset($remainingProducts[$id])) {
                    unset($remainingProducts[$id]);
                }
            }
        }

        if (!empty($remainingProducts)) {
            $data[UrlRewrite::ENTITY_ID] = array_keys($remainingProducts);
            $rewrites = array_merge($rewrites, $this->findProductRewritesByFilter($data));
        }

        return $rewrites;
    }

    /**
     * Get category urlSuffix from config
     *
     * @param int $storeId
     * @return string
     */
    private function getCategoryUrlSuffix($storeId = null): string
    {
        return $this->config->getValue(
            CategoryUrlPathGenerator::XML_PATH_CATEGORY_URL_SUFFIX,
            ScopeInterface::SCOPE_STORE,
            $storeId
        ) ?? '';
    }

    /**
     * Find product rewrite by request data
     *
     * @param array $data
     * @return array|null
     */
    private function findProductRewriteByRequestPath(array $data): ?array
    {
        $requestPath = $data[UrlRewrite::REQUEST_PATH] ?? '';

        $productUrl = $this->getBaseName($requestPath);
        $data[UrlRewrite::REQUEST_PATH] = [$productUrl];
        $data[UrlRewrite::ENTITY_TYPE] = 'product';

        $productFromDb = $this->connection->fetchRow($this->prepareSelect($data));
        if ($productFromDb === false) {
            return null;
        }
        $categorySuffix = $this->getCategoryUrlSuffix($data[UrlRewrite::STORE_ID]);
        $productResource = $this->productFactory->create();
        $categoryPath = substr($requestPath, 0, -1 * strlen('/' . $productUrl));
        if ($productFromDb[UrlRewrite::REDIRECT_TYPE]) {
            $productUrl = $productFromDb[UrlRewrite::TARGET_PATH];
        }
        if ($categoryPath) {
            $data[UrlRewrite::REQUEST_PATH] = [$categoryPath . $categorySuffix];
            unset($data[UrlRewrite::IS_AUTOGENERATED]);
            $data[UrlRewrite::ENTITY_TYPE] = 'category';
            $categoryFromDb = $this->connection->fetchRow($this->prepareSelect($data));

            if ($categoryFromDb === false) {
                return null;
            }

            if ($categoryFromDb[UrlRewrite::REDIRECT_TYPE]) {
                $productFromDb[UrlRewrite::REDIRECT_TYPE] = OptionProvider::PERMANENT;
                $categoryPath = str_replace($categorySuffix, '', $categoryFromDb[UrlRewrite::TARGET_PATH] ?? '');
            }

            if (!$productResource->canBeShowInCategory(
                $productFromDb[UrlRewrite::ENTITY_ID],
                $categoryFromDb[UrlRewrite::ENTITY_ID]
            )
            ) {
                return null;
            }

            $productFromDb[UrlRewrite::TARGET_PATH] = $productFromDb[UrlRewrite::TARGET_PATH]
                . '/category/' . $categoryFromDb[UrlRewrite::ENTITY_ID];
        }

        if ($productFromDb[UrlRewrite::REDIRECT_TYPE]) {
            $productFromDb[UrlRewrite::TARGET_PATH] = $categoryPath . '/' . $productUrl;
        }

        $productFromDb[UrlRewrite::REQUEST_PATH] = $requestPath;

        return $productFromDb;
    }

    /**
     * Find product rewrite by target path containing category context
     *
     * Handles target paths like: catalog/product/view/id/{product_id}/category/{category_id}
     *
     * @param array $data
     * @return array|null
     */
    private function findProductRewriteByTargetPath(array $data): ?array
    {
        $targetPath = $data[UrlRewrite::TARGET_PATH];

        // Match pattern: catalog/product/view/id/{product_id}/category/{category_id}
        if (!preg_match('#^catalog/product/view/id/(\d+)/category/(\d+)$#', $targetPath, $matches)) {
            return null;
        }

        $productId = $matches[1];
        $categoryId = $matches[2];
        $storeId = $data[UrlRewrite::STORE_ID];

        // Build search criteria using entity identifiers instead of target_path
        $searchData = [
            UrlRewrite::ENTITY_TYPE => 'product',
            UrlRewrite::ENTITY_ID => $productId,
            UrlRewrite::STORE_ID => $storeId,
            UrlRewrite::METADATA => ['category_id' => $categoryId],
        ];

        $productFromDb = $this->connection->fetchRow($this->prepareSelect($searchData));
        if ($productFromDb === false) {
            return null;
        }

        // Construct the request_path with category if we have category context
        $categorySuffix = $this->getCategoryUrlSuffix($storeId);
        $categorySearchData = [
            UrlRewrite::ENTITY_TYPE => 'category',
            UrlRewrite::ENTITY_ID => $categoryId,
            UrlRewrite::STORE_ID => $storeId,
        ];
        $categoryFromDb = $this->connection->fetchRow($this->prepareSelect($categorySearchData));

        if ($categoryFromDb !== false) {
            $productUrl = $this->getBaseName($productFromDb[UrlRewrite::REQUEST_PATH]);
            $productFromDb[UrlRewrite::REQUEST_PATH] = str_replace(
                $categorySuffix,
                '',
                $categoryFromDb[UrlRewrite::REQUEST_PATH] ?? ''
            ) . '/' . $productUrl;
            $productFromDb[UrlRewrite::TARGET_PATH] = $productFromDb[UrlRewrite::TARGET_PATH]
                . '/category/' . $categoryId;
        }

        return $productFromDb;
    }

    /**
     * Find product rewrites by filter array
     *
     * @param array $data
     * @return array
     */
    private function findProductRewritesByFilter(array $data): array
    {
        if (empty($data[UrlRewrite::ENTITY_TYPE])) {
            return [];
        }
        $rewrites = [];
        $metadata = $data[UrlRewrite::METADATA] ?? [];
        if (isset($data[UrlRewrite::METADATA])) {
            unset($data[UrlRewrite::METADATA]);
        }
        $productsFromDb = $this->connection->fetchAll($this->prepareSelect($data));

        if (!empty($metadata['category_id'])) {
            $categoryId = $metadata['category_id'];
            $data[UrlRewrite::ENTITY_ID] = $categoryId;
            $data[UrlRewrite::ENTITY_TYPE] = 'category';
            $categoryFromDb = $this->connection->fetchRow($this->prepareSelect($data));
            foreach ($productsFromDb as $productFromDb) {
                $productUrl = $this->getBaseName($productFromDb[UrlRewrite::REQUEST_PATH]);
                $productFromDb[UrlRewrite::REQUEST_PATH] = str_replace(
                    $this->getCategoryUrlSuffix($data[UrlRewrite::STORE_ID]),
                    '',
                    $categoryFromDb[UrlRewrite::REQUEST_PATH] ?? ''
                )
                    . '/' . $productUrl;
                $rewrites[] = $productFromDb;
            }
        } else {
            $rewrites = $productsFromDb;
        }

        return $rewrites;
    }

    /**
     * Return base name for path
     *
     * The last path segment; a path without one (empty or ending with "/") is returned as is.
     * Not a regular expression: the lazy pattern backtracks quadratically on a long path ending
     * with "/", exceeds pcre.backtrack_limit and preg_replace() returns null (TypeError, HTTP 500).
     *
     * @param string|null $string
     * @return string
     */
    private function getBaseName($string): string
    {
        $string = (string)$string;
        $slash = strrpos($string, '/');
        if ($slash === false || $slash === strlen($string) - 1) {
            return $string;
        }

        return substr($string, $slash + 1);
    }
}
