<?php
/**
 * Copyright 2026 Adobe
 * All Rights Reserved.
 */
declare(strict_types=1);

namespace Magento\Framework\MessageQueue;

use Magento\Framework\Communication\ConfigInterface as CommunicationConfig;

/**
 * Resolve snake_case aliases from method parameter metadata.
 */
class NamedParameterResolver
{
    /**
     * Map each declared name to its unambiguous alias, or null if no alias is available.
     *
     * @param array $parameters
     * @return array<string, string|null>
     * @see \Magento\Framework\Webapi\ServiceInputProcessor::process
     */
    public function resolve(array $parameters): array
    {
        $parameterNames = array_column($parameters, CommunicationConfig::SCHEMA_METHOD_PARAM_NAME);
        $aliases = array_fill_keys($parameterNames, null);
        $aliasOwners = [];
        foreach ($parameterNames as $name) {
            $alias = strtolower(preg_replace("/(?<=\\w)(?=[A-Z])/", "_$1", $name));
            if (!array_key_exists($alias, $aliases)) {
                $aliasOwners[$alias] = array_key_exists($alias, $aliasOwners) ? null : $name;
            }
        }
        foreach ($aliasOwners as $alias => $name) {
            if ($name !== null) {
                $aliases[$name] = $alias;
            }
        }
        return $aliases;
    }
}
