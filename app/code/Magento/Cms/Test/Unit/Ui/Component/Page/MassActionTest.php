<?php
/**
 * Copyright 2026 Adobe
 * All Rights Reserved.
 */
declare(strict_types=1);

namespace Magento\Cms\Test\Unit\Ui\Component\Page;

use Magento\Cms\Ui\Component\Page\MassAction;
use Magento\Framework\AuthorizationInterface;
use Magento\Framework\View\Element\UiComponent\ContextInterface;
use Magento\Framework\View\Element\UiComponent\Processor;
use Magento\Ui\Component\Action;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class MassActionTest extends TestCase
{
    #[DataProvider('permissionsDataProvider')]
    public function testActionsDependOnPermissions(
        bool $isSaveAllowed,
        bool $isDeleteAllowed,
        array $expectedTypes
    ): void {
        $config = $this->prepareConfig($isSaveAllowed, $isDeleteAllowed);

        $this->assertSame($expectedTypes, array_column($config['actions'], 'type'));
        $this->assertArrayNotHasKey('componentDisabled', $config);
    }

    public static function permissionsDataProvider(): array
    {
        return [
            'save and delete are allowed' => [true, true, ['delete', 'disable', 'enable', 'edit', 'custom']],
            'only save is allowed' => [true, false, ['disable', 'enable', 'edit', 'custom']],
            'only delete is allowed' => [false, true, ['delete', 'custom']],
            'nothing is allowed' => [false, false, ['custom']],
        ];
    }

    public function testComponentIsDisabledWhenNoActionsAreLeft(): void
    {
        $config = $this->prepareConfig(false, false, ['delete', 'disable', 'enable', 'edit']);

        $this->assertArrayNotHasKey('actions', $config);
        $this->assertTrue($config['componentDisabled']);
    }

    private function prepareConfig(
        bool $isSaveAllowed,
        bool $isDeleteAllowed,
        array $actionTypes = ['delete', 'disable', 'enable', 'edit', 'custom']
    ): array {
        $context = $this->createStub(ContextInterface::class);
        $context->method('getProcessor')->willReturn($this->createStub(Processor::class));

        $authorization = $this->createStub(AuthorizationInterface::class);
        $authorization->method('isAllowed')->willReturnMap(
            [
                ['Magento_Cms::save', null, $isSaveAllowed],
                ['Magento_Cms::page_delete', null, $isDeleteAllowed],
            ]
        );

        $massAction = new MassAction(
            $context,
            $authorization,
            array_combine($actionTypes, array_map($this->createAction(...), $actionTypes))
        );
        $massAction->prepare();

        return $massAction->getData('config');
    }

    private function createAction(string $type): Action
    {
        $action = $this->createStub(Action::class);
        $action->method('getConfiguration')->willReturn(['type' => $type]);

        return $action;
    }
}
