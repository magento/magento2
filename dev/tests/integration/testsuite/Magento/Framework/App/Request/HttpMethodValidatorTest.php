<?php
/**
 * Copyright 2018 Adobe
 * All Rights Reserved.
 */

declare(strict_types=1);

namespace Magento\Framework\App\Request;

use Magento\Framework\App\Action\HttpQueryActionInterface;
use Magento\Framework\App\ActionInterface;
use Magento\Framework\App\RequestInterface;
use PHPUnit\Framework\TestCase;
use Magento\TestFramework\Helper\Bootstrap;
use Magento\Framework\App\Request\Http as HttpRequest;

class HttpMethodValidatorTest extends TestCase
{
    /**
     * @var HttpMethodValidator
     */
    private $validator;

    /**
     * @var HttpRequest
     */
    private $request;

    /**
     * @var HttpMethodMap
     */
    private $map;

    /**
     * @inheritDoc
     */
    protected function setUp(): void
    {
        $objectManager = Bootstrap::getObjectManager();
        $this->validator = $objectManager->get(HttpMethodValidator::class);
        $this->request = $objectManager->get(RequestInterface::class);
        if (!$this->request instanceof HttpRequest) {
            throw new \RuntimeException('We need HTTP request');
        }
        $this->map = $objectManager->get(HttpMethodMap::class);
    }

    /**
     * @return array
     */
    private function getMap(): array
    {
        $map = $this->map->getMap();
        if (count($map) < 2) {
            throw new \RuntimeException(
                'We need at least 2 HTTP methods allowed'
            );
        }

        $sorted = [];
        foreach ($map as $method => $interface) {
            $sorted[] = ['method' => $method, 'interface' => $interface];
        }

        return $sorted;
    }

    /**
     * Test positive case.
     *
     * @throws InvalidRequestException
     */
    public function testAllowed()
    {
        $map = $this->getMap();

        $action1 = $this->createMock($map[0]['interface']);
        $this->request->setMethod($map[0]['method']);
        $this->validator->validate($this->request, $action1);

        $action2 = $this->createMock(ActionInterface::class);
        $this->validator->validate($this->request, $action2);
    }

    /**
     * Test negative case.
     *
     */
    public function testNotAllowedMethod()
    {
        $this->expectException(\Magento\Framework\App\Request\InvalidRequestException::class);

        $this->request->setMethod('method' .rand(0, 1000));
        $action = $this->createMock(ActionInterface::class);

        $this->validator->validate($this->request, $action);
    }

    /**
     */
    public function testRestrictedMethod()
    {
        $this->expectException(\Magento\Framework\App\Request\InvalidRequestException::class);

        $map = $this->getMap();

        $this->request->setMethod($map[1]['method']);
        $action = $this->createMock($map[0]['interface']);

        $this->validator->validate($this->request, $action);
    }

    /**
     * QUERY requests reach actions that declare support for them.
     */
    public function testQueryAllowedForQueryAction(): void
    {
        $interface = $this->map->getMap()['QUERY'] ?? null;
        $this->assertSame(HttpQueryActionInterface::class, $interface);

        $this->request->setMethod('QUERY');
        $this->validator->validate($this->request, $this->createStub($interface));
        $this->validator->validate($this->request, $this->createStub(ActionInterface::class));
    }

    /**
     * QUERY requests do not reach actions limited to other methods.
     */
    public function testQueryRejectedForGetOnlyAction(): void
    {
        $this->expectException(InvalidRequestException::class);

        $this->request->setMethod('QUERY');
        $this->validator->validate($this->request, $this->createStub($this->map->getMap()['GET']));
    }
}
