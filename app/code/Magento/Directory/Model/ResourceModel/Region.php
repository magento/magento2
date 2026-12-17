<?php
/**
 * Copyright 2015 Adobe
 * All Rights Reserved.
 */

namespace Magento\Directory\Model\ResourceModel;

use Magento\Directory\Model\Region\IsoCode;
use Magento\Framework\App\ObjectManager;

/**
 * Region Resource Model
 *
 * @api
 * @since 100.0.2
 */
class Region extends \Magento\Framework\Model\ResourceModel\Db\AbstractDb
{
    /**
     * Table with localized region names
     *
     * @var string
     */
    protected $_regionNameTable;

    /**
     * @var \Magento\Framework\Locale\ResolverInterface
     */
    protected $_localeResolver;

    /**
     * @var IsoCode
     */
    private IsoCode $isoCode;

    /**
     * @param \Magento\Framework\Model\ResourceModel\Db\Context $context
     * @param \Magento\Framework\Locale\ResolverInterface $localeResolver
     * @param string $connectionName
     * @param IsoCode|null $isoCode
     */
    public function __construct(
        \Magento\Framework\Model\ResourceModel\Db\Context $context,
        \Magento\Framework\Locale\ResolverInterface $localeResolver,
        $connectionName = null,
        ?IsoCode $isoCode = null
    ) {
        parent::__construct($context, $connectionName);
        $this->_localeResolver = $localeResolver;
        $this->isoCode = $isoCode ?? ObjectManager::getInstance()->get(IsoCode::class);
    }

    /**
     * Define main and locale region name tables
     *
     * @return void
     */
    protected function _construct()
    {
        $this->_init('directory_country_region', 'region_id');
        $this->_regionNameTable = $this->getTable('directory_country_region_name');
    }

    /**
     * Retrieve select object for load object data
     *
     * @param string $field
     * @param mixed $value
     * @param \Magento\Framework\Model\AbstractModel $object
     * @return \Magento\Framework\DB\Select
     */
    protected function _getLoadSelect($field, $value, $object)
    {
        $select = parent::_getLoadSelect($field, $value, $object);
        $connection = $this->getConnection();

        $locale = $this->_localeResolver->getLocale();
        $systemLocale = \Magento\Framework\AppInterface::DISTRO_LOCALE_CODE;

        $regionField = $connection->quoteIdentifier($this->getMainTable() . '.' . $this->getIdFieldName());

        $condition = $connection->quoteInto('lrn.locale = ?', $locale);
        $select->joinLeft(
            ['lrn' => $this->_regionNameTable],
            "{$regionField} = lrn.region_id AND {$condition}",
            []
        );

        if ($locale != $systemLocale) {
            $nameExpr = $connection->getCheckSql('lrn.region_id is null', 'srn.name', 'lrn.name');
            $condition = $connection->quoteInto('srn.locale = ?', $systemLocale);
            $select->joinLeft(
                ['srn' => $this->_regionNameTable],
                "{$regionField} = srn.region_id AND {$condition}",
                ['name' => $nameExpr]
            );
        } else {
            $select->columns(['name'], 'lrn');
        }

        return $select;
    }

    /**
     * Load object by country id and code or default name
     *
     * @param \Magento\Framework\Model\AbstractModel $object
     * @param string $countryId
     * @param string $value
     * @param string $field
     * @return $this
     */
    protected function _loadByCountry($object, $countryId, $value, $field)
    {
        $connection = $this->getConnection();
        $locale = $this->_localeResolver->getLocale();
        $joinCondition = $connection->quoteInto('rname.region_id = region.region_id AND rname.locale = ?', $locale);
        $select = $connection->select()->from(
            ['region' => $this->getMainTable()]
        )->joinLeft(
            ['rname' => $this->_regionNameTable],
            $joinCondition,
            ['name']
        )->where(
            'region.country_id = ?',
            $countryId
        );

        $condition = $field === 'code' ? $this->getCodeCondition((string)$countryId, $value) : $value;
        $select->where($connection->prepareSqlCondition("region.{$field}", $condition));
        $data = $connection->fetchRow($select);
        if ($data) {
            $object->setData($data);
        }

        $this->_afterLoad($object);

        return $this;
    }

    /**
     * Match literal codes first. An alias is valid only if exactly one row in the country could match it.
     *
     * @param string $countryId
     * @param string $code
     * @param bool $matchName Whether the caller also looks up exact region names
     * @return array
     * @internal
     */
    public function getCodeCondition(string $countryId, string $code, bool $matchName = false): array
    {
        $codes = $this->isoCode->getCandidates($countryId, $code);
        if (count($codes) === 1) {
            return ['eq' => $code];
        }

        // Check the whole country even when the outer query filters by region ID or limits the result.
        $uniqueCode = $this->getConnection()->select()
            ->from($this->getMainTable(), ['MIN(code)'])
            ->where('country_id = ?', $countryId)
            ->where('code IN (?)', $codes)
            ->having('COUNT(*) = 1');

        if ($matchName) {
            // Madrid is both the name of ES-M and the former code of ES-MD.
            $exactName = $this->getConnection()->select()
                ->from($this->getMainTable(), ['region_id'])
                ->where('country_id = ?', $countryId)
                ->where('default_name = ?', $code);
            $uniqueCode->where('NOT EXISTS ?', $exactName);
        }

        return [['eq' => $code], ['eq' => $uniqueCode]];
    }

    /**
     * Loads region by region code and country id
     *
     * @param \Magento\Directory\Model\Region $region
     * @param string $regionCode
     * @param string $countryId
     *
     * @return $this
     */
    public function loadByCode(\Magento\Directory\Model\Region $region, $regionCode, $countryId)
    {
        return $this->_loadByCountry($region, $countryId, (string)$regionCode, 'code');
    }

    /**
     * Load data by country id and default region name
     *
     * @param \Magento\Directory\Model\Region $region
     * @param string $regionName
     * @param string $countryId
     * @return $this
     */
    public function loadByName(\Magento\Directory\Model\Region $region, $regionName, $countryId)
    {
        return $this->_loadByCountry($region, $countryId, (string)$regionName, 'default_name');
    }
}
