<?php
/**
 * Copyright 2014 Adobe
 * All Rights Reserved.
 */

declare(strict_types=1);

namespace Magento\Catalog\Controller\Category;

use Magento\Catalog\Api\CategoryRepositoryInterface;
use Magento\Catalog\Helper\Category as CategoryHelper;
use Magento\Catalog\Model\Category;
use Magento\Catalog\Model\Category\Attribute\LayoutUpdateManager;
use Magento\Catalog\Model\Design;
use Magento\Catalog\Model\Layer\Resolver;
use Magento\Catalog\Model\Product\ProductList\Toolbar;
use Magento\Catalog\Model\Product\ProductList\ToolbarMemorizer;
use Magento\Catalog\Model\Session;
use Magento\CatalogUrlRewrite\Model\CategoryUrlPathGenerator;
use Magento\Framework\App\Action\Action;
use Magento\Framework\App\Action\Context;
use Magento\Framework\App\Action\HttpGetActionInterface;
use Magento\Framework\App\Action\HttpPostActionInterface;
use Magento\Framework\App\ActionInterface;
use Magento\Framework\App\ObjectManager;
use Magento\Framework\Controller\Result\Forward;
use Magento\Framework\Controller\Result\ForwardFactory;
use Magento\Framework\Controller\Result\Redirect;
use Magento\Framework\Controller\ResultInterface;
use Magento\Framework\DataObject;
use Magento\Framework\Exception\LocalizedException;
use Magento\Framework\Exception\NoSuchEntityException;
use Magento\Framework\Registry;
use Magento\Framework\View\Result\Page;
use Magento\Framework\View\Result\PageFactory;
use Magento\Store\Model\StoreManagerInterface;
use Psr\Log\LoggerInterface;

/**
 * View a category on storefront. Needs to be accessible by POST because of the store switching.
 *
 * @SuppressWarnings(PHPMD.CouplingBetweenObjects)
 */
class View extends Action implements HttpGetActionInterface, HttpPostActionInterface
{
    /**
     * @var Registry
     */
    protected $_coreRegistry = null;

    /**
     * @var Session
     */
    protected $_catalogSession;

    /**
     * @var Design
     */
    protected $_catalogDesign;

    /**
     * @var StoreManagerInterface
     */
    protected $_storeManager;

    /**
     * @var CategoryUrlPathGenerator
     */
    protected $categoryUrlPathGenerator;

    /**
     * @var PageFactory
     */
    protected $resultPageFactory;

    /**
     * @var ForwardFactory
     */
    protected $resultForwardFactory;

    /**
     * Catalog Layer Resolver
     *
     * @var Resolver
     */
    private $layerResolver;

    /**
     * @var CategoryRepositoryInterface
     */
    protected $categoryRepository;

    /**
     * @var ToolbarMemorizer
     */
    private $toolbarMemorizer;

    /**
     * @var LayoutUpdateManager
     */
    private $customLayoutManager;

    /**
     * @var CategoryHelper
     */
    private $categoryHelper;

    /**
     * @var LoggerInterface
     */
    private $logger;

    /**
     * Constructor
     *
     * @param Context $context
     * @param Design $catalogDesign
     * @param Session $catalogSession
     * @param Registry $coreRegistry
     * @param StoreManagerInterface $storeManager
     * @param CategoryUrlPathGenerator $categoryUrlPathGenerator
     * @param PageFactory $resultPageFactory
     * @param ForwardFactory $resultForwardFactory
     * @param Resolver $layerResolver
     * @param CategoryRepositoryInterface $categoryRepository
     * @param ToolbarMemorizer|null $toolbarMemorizer
     * @param LayoutUpdateManager|null $layoutUpdateManager
     * @param CategoryHelper|null $categoryHelper
     * @param LoggerInterface|null $logger
     * @SuppressWarnings(PHPMD.ExcessiveParameterList)
     */
    public function __construct(
        Context $context,
        Design $catalogDesign,
        Session $catalogSession,
        Registry $coreRegistry,
        StoreManagerInterface $storeManager,
        CategoryUrlPathGenerator $categoryUrlPathGenerator,
        PageFactory $resultPageFactory,
        ForwardFactory $resultForwardFactory,
        Resolver $layerResolver,
        CategoryRepositoryInterface $categoryRepository,
        ?ToolbarMemorizer $toolbarMemorizer = null,
        ?LayoutUpdateManager $layoutUpdateManager = null,
        ?CategoryHelper $categoryHelper = null,
        ?LoggerInterface $logger = null
    ) {
        parent::__construct($context);
        $this->_storeManager = $storeManager;
        $this->_catalogDesign = $catalogDesign;
        $this->_catalogSession = $catalogSession;
        $this->_coreRegistry = $coreRegistry;
        $this->categoryUrlPathGenerator = $categoryUrlPathGenerator;
        $this->resultPageFactory = $resultPageFactory;
        $this->resultForwardFactory = $resultForwardFactory;
        $this->layerResolver = $layerResolver;
        $this->categoryRepository = $categoryRepository;
        $this->toolbarMemorizer = $toolbarMemorizer ?: ObjectManager::getInstance()->get(ToolbarMemorizer::class);
        $this->customLayoutManager = $layoutUpdateManager
            ?? ObjectManager::getInstance()->get(LayoutUpdateManager::class);
        $this->categoryHelper = $categoryHelper ?: ObjectManager::getInstance()
            ->get(CategoryHelper::class);
        $this->logger = $logger ?: ObjectManager::getInstance()
            ->get(LoggerInterface::class);
    }

    /**
     * Initialize requested category object
     *
     * @return Category|bool
     */
    protected function _initCategory()
    {
        $categoryId = (int)$this->getRequest()->getParam('id', false);
        if (!$categoryId) {
            return false;
        }

        try {
            $category = $this->categoryRepository->get($categoryId, $this->_storeManager->getStore()->getId());
        } catch (NoSuchEntityException $e) {
            return false;
        }
        if (!$this->categoryHelper->canShow($category)) {
            return false;
        }
        $this->_catalogSession->setLastVisitedCategoryId($category->getId());
        $this->_coreRegistry->register('current_category', $category);
        $this->toolbarMemorizer->memorizeParams();
        try {
            $this->_eventManager->dispatch(
                'catalog_controller_category_init_after',
                ['category' => $category, 'controller_action' => $this]
            );
        } catch (LocalizedException $e) {
            $this->logger->critical((string)$e);
            return false;
        }

        return $category;
    }

    /**
     * Category view action
     *
     * @return ResultInterface
     * @throws NoSuchEntityException
     */
    public function execute()
    {
        $urlEncodedRedirect = $this->handleUrlEncodedRedirect();
        if ($urlEncodedRedirect) {
            return $urlEncodedRedirect;
        }

        $category = $this->_initCategory();
        if (!$category) {
            return $this->handleCategoryNotFound();
        }

        $pageRedirect = $this->handlePageRedirect($category);
        if ($pageRedirect) {
            return $pageRedirect;
        }

        $page = $this->preparePage($category);

        if ($this->shouldRedirectOnToolbarAction()) {
            $this->getResponse()->setRedirect($this->getToolbarRedirectUrl());
        }

        return $page;
    }

    /**
     * Handle URL encoded redirect
     *
     * @return \Magento\Framework\Controller\Result\Redirect|null
     */
    private function handleUrlEncodedRedirect()
    {
        if ($this->_request->getParam(ActionInterface::PARAM_NAME_URL_ENCODED)) {
            //phpcs:ignore Magento2.Legacy.ObsoleteResponse
            return $this->resultRedirectFactory->create()->setUrl($this->_redirect->getRedirectUrl());
        }
        return null;
    }

    /**
     * Handle category not found scenarios
     *
     * @return ResultInterface
     * @throws NoSuchEntityException
     */
    private function handleCategoryNotFound()
    {
        if ($this->getResponse()->isRedirect()) {
            return $this->getResponse();
        }
        $categoryId = (int)$this->getRequest()->getParam('id', false);
        if ($categoryId && $this->isB2BPermissionDenial($categoryId)) {
            $this->getResponse()->setBody('');
            return $this->getResponse();
        }
        $resultForward = $this->resultForwardFactory->create();
        $resultForward->forward('noroute');
        return $resultForward;
    }

    /**
     * Check if this is a B2B permission denial case
     *
     * @param int $categoryId
     * @return bool
     */
    private function isB2BPermissionDenial(int $categoryId): bool
    {
        try {
            $existingCategory = $this->categoryRepository->get(
                $categoryId,
                $this->_storeManager->getStore()->getId()
            );
            return $existingCategory->getIsActive()
                && $existingCategory->isInRootCategoryList()
                && !$this->categoryHelper->canShow($existingCategory);
        } catch (NoSuchEntityException $e) {
            return false;
        }
    }

    /**
     * Category handle page redirect
     *
     * @param Category|false $category
     * @return Redirect|null
     */
    private function handlePageRedirect($category): ?Redirect
    {
        if (!$category || !($category instanceof Category)) {
            return null;
        }

        if ($this->_request->getParam(Toolbar::PAGE_PARM_NAME) < 0) {
            return $this->resultRedirectFactory->create()
                ->setHttpResponseCode(301)
                ->setUrl($category->getUrl());
        }

        return null;
    }

    /**
     * Category prepare page
     *
     * @param Category $category
     * @return Page
     */
    private function preparePage(Category $category): Page
    {
        $this->layerResolver->create(Resolver::CATALOG_LAYER_CATEGORY);
        $settings = $this->_catalogDesign->getDesignSettings($category);

        if ($settings->getCustomDesign()) {
            $this->_catalogDesign->applyCustomDesign($settings->getCustomDesign());
        }

        $this->_catalogSession->setLastViewedCategoryId($category->getId());

        $page = $this->resultPageFactory->create();
        if ($settings->getPageLayout()) {
            $page->getConfig()->setPageLayout($settings->getPageLayout());
        }

        $this->addPageLayoutHandles($page, $category);
        $this->applyLayoutUpdates($page, $settings);

        $page->getConfig()->addBodyClass('page-products')
            ->addBodyClass('categorypath-' . $this->categoryUrlPathGenerator->getUrlPath($category))
            ->addBodyClass('category-' . $category->getUrlKey());

        return $page;
    }

    /**
     * Category add page layout handle
     *
     * @param Page $page
     * @param Category $category
     * @return void
     */
    private function addPageLayoutHandles(Page $page, Category $category): void
    {
        $pageType = $this->getPageType($category);

        if (!$category->hasChildren()) {
            $parentPageType = strtok($pageType, '_');
            $page->addPageLayoutHandles(['type' => $parentPageType], null, false);
        }
        $page->addPageLayoutHandles(['type' => $pageType], null, false);

        $categoryDisplayMode = is_string($category->getDisplayMode()) ?
            strtolower($category->getDisplayMode()) : '';
        $page->addPageLayoutHandles(['displaymode' => $categoryDisplayMode], null, false);
        $page->addPageLayoutHandles(['id' => $category->getId()]);
    }

    /**
     * Get page type based on category
     *
     * @param Category $category
     * @return string
     */
    private function getPageType(Category $category): string
    {
        $hasChildren = $category->hasChildren();
        if ($category->getIsAnchor()) {
            return $hasChildren ? 'layered' : 'layered_without_children';
        }

        return $hasChildren ? 'default' : 'default_without_children';
    }

    /**
     * Apply custom layout updates
     *
     * @param Page $page
     * @param DataObject $settings
     * @return void
     */
    private function applyLayoutUpdates(
        Page $page,
        DataObject $settings
    ): void {
        $layoutUpdates = $settings->getLayoutUpdates();
        if ($layoutUpdates && is_array($layoutUpdates)) {
            foreach ($layoutUpdates as $layoutUpdate) {
                $page->addUpdate($layoutUpdate);
                $page->addPageLayoutHandles(['layout_update' => sha1($layoutUpdate)], null, false);
            }
        }

        if ($settings->getPageLayoutHandles()) {
            $page->addPageLayoutHandles($settings->getPageLayoutHandles());
        }
    }

    /**
     * Get redirect URL after memorizing toolbar params; avoid falling back to the store home page
     *
     * @return string
     */
    private function getToolbarRedirectUrl(): string
    {
        $redirectUrl = (string)$this->_redirect->getRedirectUrl();
        $baseUrl = (string)$this->_storeManager->getStore()->getBaseUrl();
        if ($redirectUrl !== '' && rtrim($redirectUrl, '/') !== rtrim($baseUrl, '/')) {
            return $redirectUrl;
        }

        return (string)$this->_url->getUrl('*/*/*', [
            '_current' => true,
            '_escape' => false,
            '_use_rewrite' => true,
            '_query' => [
                Toolbar::ORDER_PARAM_NAME => null,
                Toolbar::DIRECTION_PARAM_NAME => null,
                Toolbar::MODE_PARAM_NAME => null,
                Toolbar::LIMIT_PARAM_NAME => null,
            ],
        ]);
    }

    /**
     * Checks for toolbar actions
     *
     * @return bool
     */
    private function shouldRedirectOnToolbarAction(): bool
    {
        $params = $this->getRequest()->getParams();

        return $this->toolbarMemorizer->isMemorizingAllowed() && !empty(array_intersect([
                Toolbar::ORDER_PARAM_NAME,
                Toolbar::DIRECTION_PARAM_NAME,
                Toolbar::MODE_PARAM_NAME,
                Toolbar::LIMIT_PARAM_NAME
            ], array_keys($params)));
    }
}
