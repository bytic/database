<?php

namespace Nip\Database\Adapters;

use LogicException;
use PDO;
use PDOException;
use PDOStatement;

/**
 * Adapter that uses PDO instead of mysqli.
 *
 * Used for connections with driver pdo_mysql, or with use_pdo set to true.
 * Integer and float columns are returned as PHP numbers, where MySQLi returns strings.
 *
 * It cannot be named Pdo, because class names are case-insensitive.
 *
 * @package Nip\Database\Adapters
 */
class PdoAdapter extends AbstractAdapter implements AdapterInterface, PreparedStatementAdapterInterface
{
    /**
     * @var PDO|null
     */
    protected $connection = null;

    /**
     * @var int
     */
    protected $lastAffectedRows = 0;

    /**
     * @var string
     */
    protected $lastError = '';

    /**
     * @inheritdoc
     * @return PDO
     * @throws PDOException
     */
    public function connect($host = false, $user = false, $password = false, $database = false, $newLink = false)
    {
        $dsn = 'mysql:host=' . $host . ($database ? ';dbname=' . $database : '') . ';charset=utf8mb4';
        $this->setPdo(new PDO($dsn, (string) $user, (string) $password, [PDO::ATTR_EMULATE_PREPARES => false]));

        return $this->connection;
    }

    /**
     * Uses a connection that is already open.
     */
    public function setPdo(PDO $pdo)
    {
        $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        $this->connection = $pdo;
    }

    /**
     * @return PDO|null
     */
    public function getPdo()
    {
        return $this->connection;
    }

    public function disconnect()
    {
        $this->connection = null;
    }

    /**
     * @inheritdoc
     * @return PDOStatement
     */
    public function query($sql)
    {
        return $this->run($sql, function (PDO $pdo) use ($sql) {
            return $pdo->query($sql);
        });
    }

    /**
     * @inheritdoc
     * @return PDOStatement
     */
    public function executeWithParams($sql, array $params)
    {
        return $this->profile($sql, function () use ($sql, $params) {
            return $this->run($sql, function (PDO $pdo) use ($sql, $params) {
                $statement = $pdo->prepare($sql);
                foreach ($params as $key => $value) {
                    $statement->bindValue(
                        is_int($key) ? $key + 1 : $key,
                        is_bool($value) ? (int) $value : $value,
                        $this->paramType($value)
                    );
                }
                $statement->execute();

                return $statement;
            });
        });
    }

    /**
     * @param string $sql
     * @param callable $callback
     * @return PDOStatement
     */
    protected function run($sql, callable $callback)
    {
        $this->lastError = '';

        try {
            $statement = $callback($this->requireConnection());
        } catch (PDOException $e) {
            $this->lastError = $e->getMessage();

            throw new \Exception($e->getMessage() . ' for query ' . $sql, (int) ($e->errorInfo[1] ?? 0), $e);
        }
        $this->lastAffectedRows = $statement->rowCount();

        return $statement;
    }

    /**
     * @param mixed $value
     * @return int
     */
    protected function paramType($value)
    {
        if ($value === null) {
            return PDO::PARAM_NULL;
        }

        return is_int($value) || is_bool($value) ? PDO::PARAM_INT : PDO::PARAM_STR;
    }

    /**
     * @return PDO
     */
    protected function requireConnection()
    {
        if ($this->connection === null) {
            throw new LogicException('The PDO adapter is not connected.');
        }

        return $this->connection;
    }

    /**
     * @inheritdoc
     */
    public function lastInsertID()
    {
        $id = $this->requireConnection()->lastInsertId();

        return is_numeric($id) && (string) (int) $id === $id ? (int) $id : $id;
    }

    /**
     * @return int
     */
    public function affectedRows()
    {
        return $this->lastAffectedRows;
    }

    /**
     * PDO has no such information. The profiler asks for it.
     *
     * @return string
     */
    public function info()
    {
        return '';
    }

    /**
     * @param PDOStatement $result
     * @return int
     */
    public function numRows($result)
    {
        return $result->rowCount();
    }

    /**
     * @param PDOStatement $result
     * @return array|null
     */
    public function fetchArray($result)
    {
        return $result->fetch(PDO::FETCH_BOTH) ?: null;
    }

    /**
     * @param PDOStatement $result
     * @return array|null
     */
    public function fetchAssoc($result)
    {
        return $result->fetch(PDO::FETCH_ASSOC) ?: null;
    }

    /**
     * @param PDOStatement $result
     * @return object|null
     */
    public function fetchObject($result)
    {
        return $result->fetchObject() ?: null;
    }

    /**
     * Reads all the rows that are left, because PDO cannot go to a row directly.
     *
     * @param PDOStatement $result
     * @return mixed|null
     */
    public function result($result, $row, $field)
    {
        $rows = $result->fetchAll(PDO::FETCH_BOTH);

        return $rows[$row][$field] ?? null;
    }

    /**
     * @param PDOStatement $result
     */
    public function freeResults($result)
    {
        $result->closeCursor();
    }

    /**
     * @inheritdoc
     */
    public function describeTable($table)
    {
        if ($this->connection === null) {
            return false;
        }

        $return = ['fields' => [], 'indexes' => []];

        $result = $this->execute('SHOW INDEX IN ' . $table);
        while ($row = $this->fetchAssoc($result)) {
            $name = $row['Key_name'];
            $return['indexes'][$name]['fields'][] = $row['Column_name'];
            $return['indexes'][$name]['unique'] = $row['Non_unique'] == '0';
            $return['indexes'][$name]['fulltext'] = $row['Index_type'] == 'FULLTEXT';
            $return['indexes'][$name]['type'] = $row['Index_type'];
        }

        $primary = $return['indexes']['PRIMARY']['fields'][0] ?? null;
        $result = $this->execute('DESCRIBE ' . $table);
        while ($row = $this->fetchAssoc($result)) {
            $return['fields'][$row['Field']] = [
                'field' => $row['Field'],
                'type' => $row['Type'],
                'nullable' => strtoupper($row['Null']) == 'YES',
                'primary' => $row['Field'] === $primary,
                'default' => $row['Default'],
                'auto_increment' => $row['Extra'] === 'auto_increment',
            ];
        }

        return $return;
    }

    /**
     * @return array
     */
    public function getTables()
    {
        $return = [];
        $result = $this->execute('SHOW FULL TABLES');
        while ($row = $this->fetchArray($result)) {
            $return[$row[0]] = ['type' => $row[1] == 'BASE TABLE' ? 'table' : 'view'];
        }

        return $return;
    }

    /**
     * @inheritdoc
     */
    public function quote($value)
    {
        if (is_int($value) || is_float($value)) {
            return $value;
        }

        return $this->requireConnection()->quote((string) $value);
    }

    /**
     * @inheritdoc
     */
    public function cleanData($data)
    {
        if (empty($data)) {
            return $data;
        }

        // quote() adds quotes around the value, and mysqli does not
        return substr($this->requireConnection()->quote((string) $data), 1, -1);
    }

    /**
     * @return string
     */
    public function error()
    {
        return $this->lastError;
    }
}
