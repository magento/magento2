<?php
/**
 * Copyright 2026 Adobe
 * All Rights Reserved.
 */
declare(strict_types=1);

namespace Magento\Cms\Ui\Component\Page;

use Magento\Cms\Controller\Adminhtml\Page\InlineEdit;
use Magento\Cms\Controller\Adminhtml\Page\MassDelete;
use Magento\Cms\Controller\Adminhtml\Page\MassDisable;
use Magento\Cms\Controller\Adminhtml\Page\MassEnable;
use Magento\Framework\AuthorizationInterface;
use Magento\Framework\View\Element\UiComponent\ContextInterface;

class MassAction extends \Magento\Ui\Component\MassAction
{
    private const ACTION_RESOURCES = [
        'delete' => MassDelete::ADMIN_RESOURCE,
        'disable' => MassDisable::ADMIN_RESOURCE,
        'enable' => MassEnable::ADMIN_RESOURCE,
        'edit' => InlineEdit::ADMIN_RESOURCE,
    ];

    /**
     * @param ContextInterface $context
     * @param AuthorizationInterface $authorization
     * @param array $components
     * @param array $data
     */
    public function __construct(
        ContextInterface $context,
        private readonly AuthorizationInterface $authorization,
        array $components = [],
        array $data = []
    ) {
        parent::__construct($context, $components, $data);
    }

    /**
     * @inheritDoc
     */
    public function prepare()
    {
        foreach (self::ACTION_RESOURCES as $actionName => $resource) {
            if (!$this->authorization->isAllowed($resource)) {
                unset($this->components[$actionName]);
            }
        }

        parent::prepare();

        $config = $this->getData('config');
        if (empty($config['actions'])) {
            $config['componentDisabled'] = true;
            $this->setData('config', $config);
        }
    }
}
