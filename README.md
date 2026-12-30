# Database
ByTIC Database component

[![Latest Version on Packagist](https://img.shields.io/packagist/v/bytic/database.svg?style=flat-square)](https://packagist.org/packages/bytic/database)
[![Latest Stable Version](https://poser.pugx.org/bytic/database/v/stable)](https://packagist.org/packages/bytic/database)
[![Latest Unstable Version](https://poser.pugx.org/bytic/database/v/unstable)](https://packagist.org/packages/bytic/database)

[![Software License](https://img.shields.io/badge/license-MIT-brightgreen.svg?style=flat-square)](LICENSE)
[![Build Status](https://img.shields.io/travis/bytic/database/master.svg?style=flat-square)](https://travis-ci.org/bytic/framework)
[![SensioLabsInsight](https://insight.sensiolabs.com/projects/fac4cb9c-22b4-47e9-aabc-4344588434a4/mini.png)](https://insight.sensiolabs.com/projects/fac4cb9c-22b4-47e9-aabc-4344588434a4)
[![Quality Score](https://img.shields.io/scrutinizer/g/bytic/database.svg?style=flat-square)](https://scrutinizer-ci.com/g/bytic/database)
[![StyleCI](https://styleci.io/repos/119889868/shield?branch=master)](https://styleci.io/repos/119889868)
[![Total Downloads](https://img.shields.io/packagist/dt/bytic/database.svg?style=flat-square)](https://packagist.org/packages/bytic/database)

## Queries with parameters

`executeQuery()` and `executeStatement()` send the values separately from the SQL, as in Doctrine DBAL. They work with both adapters:

```php
$result = $connection->executeQuery('SELECT * FROM users WHERE id = ?', [42]);
$count = $connection->executeStatement('UPDATE users SET active = ? WHERE id = ?', [1, 42]);
```

`toSql()` gives the SQL and the parameters of a query made with the query builder. Values in `WHERE` and `HAVING` become parameters, and all other values are quoted in the SQL:

```php
[$sql, $params] = $connection->newSelect()->from('users')->where('id IN ?', [1, 2])->toSql();
$result = $connection->executeQuery($sql, $params);
```

`execute()` works as before.

## Using PDO

Connections use mysqli by default. Set `driver` to `pdo_mysql`, or `use_pdo` to `true`, in the configuration of a connection to use PDO. Integer and float columns are then returned as PHP numbers instead of strings.

#### Inspiration
* https://github.com/illuminate/database