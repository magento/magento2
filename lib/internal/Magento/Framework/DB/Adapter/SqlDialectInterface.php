<?php
/**
 * Copyright 2026 Adobe
 * All Rights Reserved.
 */
declare(strict_types=1);

namespace Magento\Framework\DB\Adapter;

use Magento\Framework\DB\Select;

/**
 * SQL that differs between database engines and has no equivalent in AdapterInterface.
 *
 * Kept apart from AdapterInterface so that existing implementations of that interface stay valid.
 */
interface SqlDialectInterface
{
    /**
     * Concatenate grouped column values with a separator.
     *
     * @param string|\Zend_Db_Expr $expression
     * @param string $separator
     * @param string|\Zend_Db_Expr|null $orderBy
     * @param bool $distinct
     * @return \Zend_Db_Expr
     */
    public function getGroupConcatSql($expression, $separator = ',', $orderBy = null, $distinct = false);

    /**
     * Rank an expression by a fixed value list for ORDER BY.
     *
     * @param string|\Zend_Db_Expr $expression
     * @param array $values
     * @return \Zend_Db_Expr
     */
    public function getFieldSql($expression, array $values);

    /**
     * Cast an expression to text for UNION type alignment
     *
     * @param string|\Zend_Db_Expr $expression
     * @return \Zend_Db_Expr
     */
    public function castToText($expression);

    /**
     * CREATE TABLE new LIKE origin
     *
     * @param string $newTableName
     * @param string $originTableName
     * @return \Zend_Db_Statement_Interface
     */
    public function createTableLike($newTableName, $originTableName);

    /**
     * CREATE TEMPORARY TABLE from a SELECT (and optional index definitions)
     *
     * @param string $name
     * @param string[] $indexStatements
     * @param Select $select
     * @param string $dbEngine
     * @return \Zend_Db_Statement_Interface
     */
    public function createTemporaryTableFromSelect(
        $name,
        array $indexStatements,
        Select $select,
        $dbEngine = 'innodb'
    );
}
