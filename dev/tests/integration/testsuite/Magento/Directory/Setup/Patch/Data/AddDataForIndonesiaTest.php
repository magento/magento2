<?php
/**
 * Copyright 2026 Adobe
 * All Rights Reserved.
 */
declare(strict_types=1);

namespace Magento\Directory\Setup\Patch\Data;

use Magento\Framework\App\ResourceConnection;
use Magento\Framework\DB\Adapter\AdapterInterface;
use Magento\TestFramework\Fixture\DbIsolation;
use Magento\TestFramework\Helper\Bootstrap;
use PHPUnit\Framework\TestCase;

/**
 * Test that the Indonesia data patch does not duplicate regions which already exist
 */
#[DbIsolation(true)]
class AddDataForIndonesiaTest extends TestCase
{
    private const PROVINCES_COUNT = 38;

    /**
     * @var AdapterInterface
     */
    private $connection;

    /**
     * @var string
     */
    private $regionTable;

    /**
     * @var string
     */
    private $regionNameTable;

    /**
     * @var AddDataForIndonesia
     */
    private $patch;

    /**
     * @inheritDoc
     */
    protected function setUp(): void
    {
        $objectManager = Bootstrap::getObjectManager();
        $resourceConnection = $objectManager->get(ResourceConnection::class);
        $this->connection = $resourceConnection->getConnection();
        $this->regionTable = $resourceConnection->getTableName('directory_country_region');
        $this->regionNameTable = $resourceConnection->getTableName('directory_country_region_name');
        $this->patch = $objectManager->create(AddDataForIndonesia::class);
    }

    /**
     * All provinces are added when the country has no regions yet
     *
     * @return void
     */
    public function testApplyAddsAllProvinces(): void
    {
        $this->deleteRegions();

        $this->patch->apply();

        $regions = $this->getRegions();
        $this->assertCount(self::PROVINCES_COUNT, $regions);
        $this->assertCount(self::PROVINCES_COUNT, array_unique(array_column($regions, 'code')));
        $this->assertSame(array_column($regions, 'default_name'), array_column($regions, 'name'));
    }

    /**
     * Nothing is added when all provinces already exist
     *
     * @return void
     */
    public function testApplySkipsExistingProvinces(): void
    {
        $regionsBefore = $this->getRegions();
        $this->assertCount(self::PROVINCES_COUNT, $regionsBefore);

        $this->patch->apply();

        $this->assertSame($regionsBefore, $this->getRegions());
    }

    /**
     * Regions created by a custom patch are kept as is, and only the missing provinces are added
     *
     * @return void
     */
    public function testApplyKeepsCustomRegions(): void
    {
        $this->deleteRegions();
        // same code with another name, another code with the same name, no code, and an unrelated region
        $this->insertRegion('ID-YO', 'Yogyakarta');
        $this->insertRegion('AC', 'ACEH');
        $this->insertRegion(null, 'Bali');
        $this->insertRegion('CUSTOM', 'Custom Region');
        $customRegions = $this->getRegions();

        $this->patch->apply();

        $regions = $this->getRegions();
        $this->assertSame($customRegions, array_slice($regions, 0, count($customRegions)));
        // 38 provinces and the unrelated region
        $this->assertCount(self::PROVINCES_COUNT + 1, $regions);
        $addedRegions = array_slice($regions, count($customRegions));
        $this->assertEmpty(array_intersect(['ID-YO', 'ID-AC', 'ID-BA'], array_column($addedRegions, 'code')));
    }

    /**
     * Regions of other countries do not affect the result
     *
     * @return void
     */
    public function testApplyIgnoresRegionsOfOtherCountries(): void
    {
        $this->deleteRegions();
        $this->insertRegion('ID-AC', 'Aceh', 'JP');

        $this->patch->apply();

        $this->assertCount(self::PROVINCES_COUNT, $this->getRegions());
    }

    /**
     * Get Indonesian regions with their en_US names
     *
     * @return array
     */
    private function getRegions(): array
    {
        $select = $this->connection->select()
            ->from(['region' => $this->regionTable], ['region_id', 'code', 'default_name'])
            ->joinLeft(
                ['region_name' => $this->regionNameTable],
                "region_name.region_id = region.region_id AND region_name.locale = 'en_US'",
                ['name']
            )
            ->where('region.country_id = ?', 'ID')
            ->order('region.region_id');

        return $this->connection->fetchAll($select);
    }

    /**
     * Delete all Indonesian regions
     *
     * @return void
     */
    private function deleteRegions(): void
    {
        $this->connection->delete($this->regionTable, ['country_id = ?' => 'ID']);
    }

    /**
     * Insert a region the way a custom patch would do it
     *
     * @param string|null $code
     * @param string $name
     * @param string $countryId
     * @return void
     */
    private function insertRegion(?string $code, string $name, string $countryId = 'ID'): void
    {
        $this->connection->insert(
            $this->regionTable,
            ['country_id' => $countryId, 'code' => $code, 'default_name' => $name]
        );
        $this->connection->insert(
            $this->regionNameTable,
            ['locale' => 'en_US', 'region_id' => $this->connection->lastInsertId($this->regionTable), 'name' => $name]
        );
    }
}
