<?php
/**
 * Copyright 2027 Adobe
 * All Rights Reserved.
 */
declare(strict_types=1);

namespace Magento\Csp\Test\Unit\Model\Collector;

use Magento\Csp\Model\Collector\Config\FetchPolicyReader;
use Magento\Csp\Model\Collector\Config\PolicyReaderPool;
use Magento\Csp\Model\Collector\ConfigCollector;
use Magento\Csp\Model\Policy\FetchPolicy;
use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Framework\App\Request\Http;
use Magento\Framework\App\State;
use Magento\Store\Model\StoreManagerInterface;
use PHPUnit\Framework\TestCase;

class ConfigCollectorTest extends TestCase
{
    /** @var array */
    private array $config = [];

    /** @var string */
    private string $area = 'frontend';

    /** @var ConfigCollector */
    private ConfigCollector $model;

    protected function setUp(): void
    {
        $scopeConfig = $this->createStub(ScopeConfigInterface::class);
        $scopeConfig->method('getValue')->willReturnCallback(fn ($path) => $this->config[$path] ?? null);
        $state = $this->createStub(State::class);
        $state->method('getAreaCode')->willReturnCallback(fn () => $this->area);
        $request = $this->createStub(Http::class);
        $request->method('getFullActionName')->willReturn('cms_index_index');
        $this->config['csp/policies/storefront'] = ['images' => ['policy_id' => 'img-src', 'inline' => '1']];

        $this->model = new ConfigCollector(
            $scopeConfig,
            new PolicyReaderPool([new FetchPolicyReader()]),
            $state,
            $this->createStub(StoreManagerInterface::class),
            $request
        );
    }

    public function testPoliciesAreReusedForSameConfig(): void
    {
        $default = new FetchPolicy('font-src');
        $policies = $this->model->collect();

        $this->assertCount(1, $policies);
        $this->assertSame('img-src', $policies[0]->getId());
        $this->assertSame([$default, $policies[0]], $this->model->collect([$default]));
        $this->assertSame($policies, $this->model->collect());
    }

    public function testChangedConfigIsUsed(): void
    {
        $this->assertTrue($this->model->collect()[0]->isInlineAllowed());

        $this->config['csp/policies/storefront_cms_index_index'] = ['images' => ['inline' => '0']];
        $this->assertFalse($this->model->collect()[0]->isInlineAllowed());

        $this->area = 'adminhtml';
        $this->config['csp/policies/admin'] = ['fonts' => ['policy_id' => 'font-src']];
        $this->assertSame('font-src', $this->model->collect()[0]->getId());

        $this->area = 'graphql';
        $this->assertSame([], $this->model->collect());
    }

    public function testResetState(): void
    {
        $policies = $this->model->collect();
        $this->model->_resetState();

        $this->assertEquals($policies, $this->model->collect());
        $this->assertNotSame($policies[0], $this->model->collect()[0]);
    }
}
