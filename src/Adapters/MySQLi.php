<?php

namespace Nip\Database\Adapters;

/**
 * Class MySQLi
 * @package Nip\Database\Adapters
 */
class MySQLi extends AbstractAdapter implements AdapterInterface, PreparedStatementAdapterInterface
{
    protected $connection;

    /**
     * @var int|null set when the last query was a prepared statement, as mysqli forgets it when the statement is closed
     */
    private $statementAffectedRows = null;

    /**
     * Connects to MySQL server
     *
     * @param string|boolean $host
     * @param string|boolean $user
     * @param string|boolean $password
     * @param string|boolean $database
     * @param bool $newLink
     *
     * @return resource
     */
    public function connect($host = false, $user = false, $password = false, $database = false, $newLink = false)
    {
        $this->connection = mysqli_connect($host, $user, $password, $newLink);

        if ($this->connection) {
            if ($this->selectDatabase($database)) {
                return $this->connection;
            } else {
                $message = 'Cannot select database '.$database;
            }
        } else {
            $message = mysqli_error($this->connection);
        }

        if (!$this->connection) {
            trigger_error($message, E_USER_WARNING);
        }
    }

    /**
     * @param $database
     * @return bool
     */
    public function selectDatabase($database)
    {
        return mysqli_select_db($this->connection, $database);
    }

    /**
     * @param $sql
     * @return bool|\mysqli_result
     */
    public function query($sql)
    {
        $this->statementAffectedRows = null;

        try {
            return mysqli_query($this->connection, $sql);
        } catch (\Exception $e) {
            throw new \Exception($e->getMessage().' for query '.$sql, $e->getCode(), $e);
        }
    }

    /**
     * @inheritdoc
     * @return bool|\mysqli_result
     */
    public function executeWithParams($sql, array $params)
    {
        return $this->profile($sql, function () use ($sql, $params) {
            try {
                $statement = mysqli_prepare($this->connection, $sql);
                if ($statement && $this->executeStatement($statement, array_values($params))) {
                    // Statements such as UPDATE have no result
                    $result = mysqli_stmt_field_count($statement) > 0 ? mysqli_stmt_get_result($statement) : true;
                    $this->statementAffectedRows = mysqli_stmt_affected_rows($statement);

                    return $result;
                }
            } catch (\Exception $e) {
                throw new \Exception($e->getMessage() . ' for query ' . $sql, $e->getCode(), $e);
            }

            trigger_error(($statement ? mysqli_stmt_error($statement) : $this->error()) . " [$sql]", E_USER_WARNING);

            return false;
        });
    }

    /**
     * @param \mysqli_stmt $statement
     * @param array $params
     * @return bool
     */
    protected function executeStatement($statement, array $params)
    {
        $types = '';
        foreach ($params as $key => $value) {
            $params[$key] = is_bool($value) ? (int) $value : $value;
            $types .= is_int($params[$key]) ? 'i' : (is_float($value) ? 'd' : 's');
        }

        return ($types === '' || mysqli_stmt_bind_param($statement, $types, ...$params))
            && mysqli_stmt_execute($statement);
    }

    /**
     * @return int|string
     */
    public function lastInsertID()
    {
        return mysqli_insert_id($this->connection);
    }

    /**
     * @return int
     */
    public function affectedRows()
    {
        return $this->statementAffectedRows ?? mysqli_affected_rows($this->connection);
    }

    /**
     * @return string
     */
    public function info()
    {
        return mysqli_info($this->connection);
    }

    /**
     * @param $result
     * @return null|object
     */
    public function fetchObject($result)
    {
        return mysqli_fetch_object($result);
    }

    /**
     * @param $result
     * @param $row
     * @param $field
     * @return mixed
     */
    public function result($result, $row, $field)
    {
        return mysqli_result($result, $row, $field);
    }

    /**
     * @param $result
     */
    public function freeResults($result)
    {
        return mysqli_free_result($result);
    }

    /**
     * @param $table
     * @return array|false
     */
    public function describeTable($table)
    {
        if (!($this->connection instanceof \mysqli)) {
            return false;
        }

        $return = ['fields' => [], 'indexes' => []];

        $result = $this->execute('DESCRIBE '.$table);
        if (is_bool($result)) {
            return false;
        }
        if (mysqli_num_rows($result)) {
            while ($row = $this->fetchAssoc($result)) {
                $return['fields'][$row['Field']] = [
                    'field' => $row['Field'],
                    'type' => $row['Type'],
                    'nullable' => strtoupper($row['Null']) == 'YES',
                    'primary' => (
                        isset($return['indexes']['PRIMARY']['fields'][0])
                        && $return['indexes']['PRIMARY']['fields'][0] == $row['Field']
                    ),
                    'default' => $row['Default'],
                    'auto_increment' => ($row['Extra'] === 'auto_increment'),
                ];
            }
        }

        $result = $this->execute('SHOW INDEX IN '.$table);
        if (is_bool($result)) {
            return false;
        }
        if (mysqli_num_rows($result)) {
            while ($row = $this->fetchAssoc($result)) {
                if (!isset($return['indexes'][$row['Key_name']])) {
                    $return['indexes'][$row['Key_name']] = [];
                }
                $return['indexes'][$row['Key_name']]['fields'][] = $row['Column_name'];
                $return['indexes'][$row['Key_name']]['unique'] = $row['Non_unique'] == '0';
                $return['indexes'][$row['Key_name']]['fulltext'] = $row['Index_type'] == 'FULLTEXT';
                $return['indexes'][$row['Key_name']]['type'] = $row['Index_type'];
            }
        }

        return $return;
    }

    /**
     * @param $result
     * @return array|null
     */
    public function fetchAssoc($result)
    {
        return mysqli_fetch_assoc($result);
    }

    /**
     * @return array
     */
    public function getTables()
    {
        $return = [];

        $result = $this->execute("SHOW FULL TABLES");
        if ($this->numRows($result)) {
            while ($row = $this->fetchArray($result)) {
                $return[$row[0]] = [
                    "type" => $row[1] == "BASE TABLE" ? "table" : "view",
                ];
            }
        }

        return $return;
    }

    /**
     * @param $result
     * @return int
     */
    public function numRows($result)
    {
        return mysqli_num_rows($result);
    }

    /**
     * @param $result
     * @return array|null
     */
    public function fetchArray($result)
    {
        return mysqli_fetch_array($result);
    }

    /**
     * @param $value
     * @return int|string
     */
    public function quote($value)
    {
        $value = $this->cleanData($value);

        $intVal = filter_var($value, FILTER_VALIDATE_INT);
        if ($intVal !== false) {
            return $intVal;
        }

        $floatVal = filter_var($value, FILTER_VALIDATE_FLOAT);
        if ($floatVal !== false) {
            return $floatVal;
        }

        return "'$value'";
    }

    /**
     * @param $data
     * @return string
     */
    public function cleanData($data)
    {
        if (empty($data)) {
            return $data;
        }
        return mysqli_real_escape_string($this->connection, $data);
    }

    /**
     * @return string
     */
    public function error()
    {
        return mysqli_error($this->connection);
    }

    public function disconnect()
    {
        mysqli_close($this->connection);
    }
}
