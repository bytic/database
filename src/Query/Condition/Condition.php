<?php

namespace Nip\Database\Query\Condition;

use Nip\Database\Query\AbstractQuery as Query;

/**
 * Class Condition
 * @package Nip\Database\Query\Condition
 */
class Condition
{
    protected $_string;
    protected $_values;
    protected $_query;

    /**
     * @param string $string
     */
    public function __construct($string, $values = [])
    {
        $this->_string = $string;
        $this->_values = $values;
    }

    /**
     * @return string
     */
    public function __toString()
    {
        return $this->getString();
    }

    /**
     * @return string
     */
    public function getString()
    {
        return $this->parseString($this->_string, $this->_values);
    }

    /**
     * Parses $string and replaces all instances of "?" with corresponding $values.
     *
     * @param string $string
     * @param array  $values
     *
     * @return string
     */
    public function parseString($string, $values)
    {
        $positions = [];
        $pos = 0;
        $offset = 0;

        while (($pos = strpos($string, "?", $offset)) !== false) {
            $positions[] = $pos;
            $offset = $pos + 1;
        }

        $count = count($positions);

        if ($count == 1) {
            $values = [$values];
        }

        $offset = 0;
        for ($i = 0; $i < $count; $i++) {
            $value = $values[$i];
            if ($value instanceof Query) {
                $value = $this->parseValueQuery($value);
            } elseif (is_array($value)) {
                foreach ($value as $key => $subvalue) {
                    if (trim($subvalue) != '') {
                        $value[$key] = is_numeric($subvalue) ? $subvalue : $this->getQuery()->getManager()->getAdapter()->quote($subvalue);
                    } else {
                        unset($value[$key]);
                    }
                }
                $value = '(' . implode(', ', $value) . ')';
            } elseif (is_int($value) || is_float($value)) {
            } else {
                $value = $this->getQuery()->getManager()->getAdapter()->quote($values[$i]);
            }
            // A question mark inside a value is not a placeholder, so the search goes on after it
            $value = (string) $value;
            $position = strpos($string, '?', $offset);
            $string = substr_replace($string, $value, $position, 1);
            $offset = $position + strlen($value);
        }

        return $string;
    }

    /**
     * @param Query $value
     */
    protected function parseValueQuery($value)
    {
        return "(" . $value->assemble() . ")";
    }

    /**
     * The condition with a ? for each value. A list has a ? for each item: IN (?, ?)
     *
     * @return string
     */
    public function getParameterizedString()
    {
        $parts = explode('?', $this->_string);
        $string = array_shift($parts);

        foreach ($this->getPlaceholderValues() as $index => $value) {
            if ($value instanceof Query) {
                $placeholder = '(' . $value->getParameterizedSql() . ')';
            } elseif (is_array($value)) {
                $placeholder = '(' . implode(', ', array_fill(0, count($value), '?')) . ')';
            } else {
                $placeholder = '?';
            }
            $string .= $placeholder . $parts[$index];
        }

        return $string;
    }

    /**
     * The values for the placeholders of getParameterizedString()
     *
     * @return array
     */
    public function getBindings()
    {
        $bindings = [];
        foreach ($this->getPlaceholderValues() as $value) {
            if ($value instanceof Query) {
                $bindings = array_merge($bindings, $value->getBindings());
            } elseif (is_array($value)) {
                $bindings = array_merge($bindings, $value);
            } else {
                $bindings[] = $value;
            }
        }

        return $bindings;
    }

    /**
     * One value for each ? in the condition, with the same rules as parseString():
     * empty items of a list are left out, and null is an empty string.
     *
     * @return array
     */
    private function getPlaceholderValues()
    {
        $count = substr_count($this->_string, '?');
        $values = $count == 1 ? [$this->_values] : $this->_values;

        $return = [];
        for ($i = 0; $i < $count; $i++) {
            $value = $values[$i];
            if (is_array($value)) {
                $value = array_values(array_filter($value, function ($item) {
                    return trim((string) $item) != '';
                }));
            }
            $return[] = $value === null ? '' : $value;
        }

        return $return;
    }

    /**
     * @return Query
     */
    public function getQuery()
    {
        return $this->_query;
    }

    /**
     * @param Query $query
     * @return $this
     */
    public function setQuery($query)
    {
        $this->_query = $query;

        return $this;
    }

    /**
     * @param Condition $condition
     */
    public function and_($condition)
    {
        return new AndCondition($this, $condition);
    }

    /**
     * @param Condition $condition
     */
    public function or_($condition)
    {
        return new OrCondition($this, $condition);
    }

    public function protectCondition($condition)
    {
        return strpos($condition, ' AND ') || strpos($condition, ' OR ') ? '(' . $condition . ')' : $condition;
    }
}
