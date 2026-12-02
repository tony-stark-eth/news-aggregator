<?php

declare(strict_types=1);

namespace NewsAggregatorStandalone;

use Doctrine\DBAL\Driver\AbstractPostgreSQLDriver;
use Doctrine\DBAL\Driver\PDO\Connection;
use Doctrine\DBAL\Driver\PDO\Exception;
use PDO;
use PDOException;
use SensitiveParameter;

/**
 * DBAL driver for pdo_pglite (seanmorris php-wasm). The stock pdo_pgsql driver cannot be used: it builds a
 * `host=…;dbname=…` DSN and sets Pdo\Pgsql::ATTR_DISABLE_PREPARES, a class that only exists with the real
 * pdo_pgsql extension. pdo_pglite takes `pgsql:<PGlite data dir>`; the JS side maps every name to one instance.
 * Selected with `driverClass=NewsAggregatorStandalone\PgliteDriver` in DATABASE_URL.
 */
final class PgliteDriver extends AbstractPostgreSQLDriver
{
    public function connect(#[SensitiveParameter] array $params): Connection
    {
        $dataDir = $params['pglite_data_dir'] ?? 'idb://' . ($params['dbname'] ?? 'app');

        try {
            $pdo = new PDO('pgsql:' . $dataDir);
        } catch (PDOException $exception) {
            throw Exception::new($exception);
        }

        $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);

        $connection = new Connection($pdo);
        if (isset($params['charset'])) {
            $connection->exec("SET NAMES '" . $params['charset'] . "'");
        }

        return $connection;
    }
}
