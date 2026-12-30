<?php

namespace Nip\Database\Query\Condition;

/**
 * Class AndCondition
 * @package Nip\Database\Query\Condition
 */
class AndCondition extends Condition
{
    protected $_condition;
    protected $_andCondition;

    public function __construct($condition, $andCondition)
    {
        $this->_condition = $condition;
        $this->_andCondition = $andCondition;
    }

    public function getString()
    {
        return $this->protectCondition($this->_condition->getString()) . " AND " . $this->protectCondition($this->_andCondition->getString()) . "";
    }

    public function getParameterizedString()
    {
        return $this->protectCondition($this->_condition->getParameterizedString())
            . ' AND '
            . $this->protectCondition($this->_andCondition->getParameterizedString());
    }

    public function getBindings()
    {
        return array_merge($this->_condition->getBindings(), $this->_andCondition->getBindings());
    }
}
