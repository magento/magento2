<?php
/**
 * Copyright 2026 Adobe
 * All Rights Reserved.
 */
declare(strict_types=1);

namespace Magento\AsynchronousOperations\Model\ResourceModel\System\Message\Collection\Synchronized;

use Magento\AdminNotification\Model\ResourceModel\System\Message\Collection\Synchronized;
use Magento\Backend\Model\Auth;
use Magento\TestFramework\Bootstrap as TestBootstrap;
use Magento\TestFramework\Fixture\AppArea;
use Magento\TestFramework\Fixture\AppIsolation;
use Magento\TestFramework\Fixture\DataFixture;
use Magento\TestFramework\Helper\Bootstrap;
use PHPUnit\Framework\TestCase;

/**
 * Integration test for the bulk messages in the admin notification area
 */
class PluginTest extends TestCase
{
    #[
        AppArea('adminhtml'),
        AppIsolation(true),
        DataFixture('Magento/AsynchronousOperations/_files/bulk.php')
    ]
    public function testIntegrationBulksAreNotShownToAdminUserWithSameId(): void
    {
        $objectManager = Bootstrap::getObjectManager();
        $auth = $objectManager->get(Auth::class);
        $auth->login(TestBootstrap::ADMIN_NAME, TestBootstrap::ADMIN_PASSWORD);
        $this->assertEquals(1, $auth->getUser()->getId(), 'The fixture bulks belong to the user with ID 1.');

        $messages = $objectManager->create(Synchronized::class)->toArray();

        $this->assertEqualsCanonicalizing(
            ['bulk-uuid-1', 'bulk-uuid-2', 'bulk-uuid-3', 'bulk-uuid-4', 'bulk-uuid-5'],
            array_column($messages['items'], 'uuid')
        );
    }
}
