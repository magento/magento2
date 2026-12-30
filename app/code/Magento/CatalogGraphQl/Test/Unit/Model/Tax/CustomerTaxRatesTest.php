<?php
/**
 * Copyright 2026 Adobe
 * All Rights Reserved.
 */
declare(strict_types=1);

namespace Magento\CatalogGraphQl\Test\Unit\Model\Tax;

use Magento\CatalogGraphQl\Model\Tax\CustomerTaxRates;
use Magento\Customer\Model\Session;
use Magento\Framework\Api\Filter;
use Magento\Framework\Api\FilterBuilder;
use Magento\Framework\Api\SearchCriteria;
use Magento\Framework\Api\SearchCriteriaBuilder;
use Magento\Framework\DataObject;
use Magento\Framework\TestFramework\Unit\Helper\MockCreationTrait;
use Magento\Store\Api\Data\StoreInterface;
use Magento\Store\Model\StoreManagerInterface;
use Magento\Tax\Api\Data\TaxClassInterface;
use Magento\Tax\Api\Data\TaxClassSearchResultsInterface;
use Magento\Tax\Api\TaxClassRepositoryInterface;
use Magento\Tax\Helper\Data as TaxHelper;
use Magento\Tax\Model\Calculation;
use Magento\Tax\Model\ResourceModel\Calculation as CalculationResource;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

/**
 * @SuppressWarnings(PHPMD.CouplingBetweenObjects)
 */
class CustomerTaxRatesTest extends TestCase
{
    use MockCreationTrait;

    /**
     * @var Calculation|MockObject
     */
    private $calculation;

    /**
     * @var TaxClassRepositoryInterface|MockObject
     */
    private $taxClassRepository;

    /**
     * @var FilterBuilder|MockObject
     */
    private $filterBuilder;

    /**
     * @var int|null
     */
    private ?int $customerId = 7;

    /**
     * @var int
     */
    private int $storeId = 1;

    protected function setUp(): void
    {
        $this->taxClassRepository = $this->createMock(TaxClassRepositoryInterface::class);
        $this->filterBuilder = $this->createMock(FilterBuilder::class);
        $resource = $this->createStub(CalculationResource::class);
        $resource->method('getRateIds')->willReturnCallback(
            static fn (DataObject $request) => $request->getProductClassId() === 2 ? [5, 6] : []
        );
        $this->calculation = $this->createPartialMock(Calculation::class, ['getRateRequest', 'getResource']);
        $this->calculation->method('getResource')->willReturn($resource);
    }

    /**
     * @return array
     */
    public static function addressesDataProvider(): array
    {
        $address = ['country_id' => 'US', 'region_id' => 12, 'postcode' => '90001'];

        return [
            'token, no addresses in the session' => [null, null],
            'only a shipping address' => [$address, null],
            'both addresses' => [$address, $address],
        ];
    }

    /**
     * @param array|null $shipping
     * @param array|null $billing
     */
    #[DataProvider('addressesDataProvider')]
    public function testRateRequestIsMadeOnceForCustomer(?array $shipping, ?array $billing): void
    {
        $this->calculation->expects($this->once())
            ->method('getRateRequest')
            ->with(
                $shipping ? new DataObject($shipping) : null,
                $billing ? new DataObject($billing) : null,
                null,
                1,
                7
            )
            ->willReturn(new DataObject());
        $rates = $this->createRates(true, $shipping, $billing);

        $this->assertSame([5, 6], $rates->getRateIds(2));
        $this->assertSame([], $rates->getRateIds(3));
    }

    public function testRateRequestIsKeptForCustomerAndStore(): void
    {
        $asked = [];
        $this->calculation->method('getRateRequest')->willReturnCallback(
            static function (...$arguments) use (&$asked) {
                $asked[] = $arguments[4] . ' in store ' . $arguments[3];
                return new DataObject();
            }
        );
        $rates = $this->createRates();
        foreach ([[7, 1], [8, 1], [7, 2], [7, 1]] as [$this->customerId, $this->storeId]) {
            $rates->getRateIds(2);
        }

        $this->assertSame(['7 in store 1', '8 in store 1', '7 in store 2'], $asked);
    }

    public function testRatesByProductTaxClassAndReset(): void
    {
        $this->calculation->expects($this->exactly(2))->method('getRateRequest')->willReturn(new DataObject());
        $this->filterBuilder->expects($this->exactly(2))->method('setField')->with('class_type')->willReturnSelf();
        $this->filterBuilder->expects($this->exactly(2))->method('setValue')->with('PRODUCT')->willReturnSelf();
        $this->filterBuilder->method('create')->willReturn($this->createStub(Filter::class));
        $taxClasses = [];
        foreach (['2', '4'] as $taxClassId) {
            $taxClass = $this->createStub(TaxClassInterface::class);
            $taxClass->method('getClassId')->willReturn($taxClassId);
            $taxClasses[] = $taxClass;
        }
        $searchResults = $this->createStub(TaxClassSearchResultsInterface::class);
        $searchResults->method('getItems')->willReturn($taxClasses);
        $this->taxClassRepository->expects($this->exactly(2))->method('getList')->willReturn($searchResults);
        $rates = $this->createRates();

        $this->assertSame([2 => [5, 6], 4 => []], $rates->getRateIdsByProductTaxClass());
        $this->assertSame([2 => [5, 6], 4 => []], $rates->getRateIdsByProductTaxClass());
        $rates->_resetState();
        $this->assertSame([2 => [5, 6], 4 => []], $rates->getRateIdsByProductTaxClass());
    }

    /**
     * @return array
     */
    public static function applicableDataProvider(): array
    {
        return [
            'customer, tax changes the shown prices' => [7, true, true],
            'customer, tax does not change them' => [7, false, false],
            'guest' => [null, true, false],
        ];
    }

    /**
     * @param int|null $customerId
     * @param bool $affected
     * @param bool $expected
     */
    #[DataProvider('applicableDataProvider')]
    public function testIsApplicable(?int $customerId, bool $affected, bool $expected): void
    {
        $this->calculation->expects($this->never())->method('getRateRequest');

        $this->customerId = $customerId;

        $this->assertSame($expected, $this->createRates($affected)->isApplicable());
    }

    /**
     * @param bool $affected
     * @param array|null $shipping
     * @param array|null $billing
     * @return CustomerTaxRates
     */
    private function createRates(
        bool $affected = true,
        ?array $shipping = null,
        ?array $billing = null
    ): CustomerTaxRates {
        $session = $this->createPartialMockWithReflection(
            Session::class,
            ['getCustomerId', 'getDefaultTaxShippingAddress', 'getDefaultTaxBillingAddress']
        );
        $session->method('getCustomerId')->willReturnCallback(fn () => $this->customerId);
        $session->method('getDefaultTaxShippingAddress')->willReturn($shipping);
        $session->method('getDefaultTaxBillingAddress')->willReturn($billing);
        $taxHelper = $this->createStub(TaxHelper::class);
        $taxHelper->method('isCatalogPriceDisplayAffectedByTax')->willReturn($affected);
        $store = $this->createStub(StoreInterface::class);
        $store->method('getId')->willReturnCallback(fn () => $this->storeId);
        $storeManager = $this->createStub(StoreManagerInterface::class);
        $storeManager->method('getStore')->willReturn($store);

        $searchCriteriaBuilder = $this->createStub(SearchCriteriaBuilder::class);
        $searchCriteriaBuilder->method('addFilters')->willReturnSelf();
        $searchCriteriaBuilder->method('create')->willReturn($this->createStub(SearchCriteria::class));

        return new CustomerTaxRates(
            $session,
            $taxHelper,
            $this->calculation,
            $storeManager,
            $this->taxClassRepository,
            $this->filterBuilder,
            $searchCriteriaBuilder
        );
    }
}
