<?php

namespace Nip\Database\Adapters;

/**
 * Adapters that can run a statement with bound parameters.
 *
 * It is separate from AdapterInterface so that adapters outside this package keep working.
 *
 * @package Nip\Database\Adapters
 */
interface PreparedStatementAdapterInterface
{
    /**
     * Prepares the statement and executes it with the given parameters.
     *
     * @param string $sql SQL with a ? for each parameter
     * @param array $params the values, in the order of the placeholders
     * @return mixed the result of the driver, true for a statement without rows, or false on failure
     */
    public function executeWithParams($sql, array $params);
}
