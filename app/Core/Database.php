<?php

declare(strict_types=1);

namespace App\Core;

use PDO;
use PDOException;
use RuntimeException;

/**
 * PDO connection manager. Single shared connection per request (plus an
 * optional dedicated connection for transactions to allow nesting-free
 * transaction control in services).
 */
final class Database
{
    private static ?PDO $pdo = null;
    private static int $transactionLevel = 0;
    private static array $queryLog = [];

    public static function pdo(): PDO
    {
        if (self::$pdo === null) {
            $dsn = sprintf(
                'mysql:host=%s;port=%s;dbname=%s;charset=utf8mb4',
                Env::get('DB_HOST', '127.0.0.1'),
                Env::get('DB_PORT', '3306'),
                Env::get('DB_DATABASE', 'timepulse_db')
            );
            try {
                self::$pdo = new PDO($dsn, Env::get('DB_USERNAME', 'root'), Env::get('DB_PASSWORD', ''), [
                    PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                    PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                    PDO::ATTR_EMULATE_PREPARES => false,
                    \Pdo\Mysql::ATTR_INIT_COMMAND => "SET time_zone = '+00:00', sql_mode = 'STRICT_TRANS_TABLES,NO_ZERO_DATE,NO_ENGINE_SUBSTITUTION'",
                ]);
            } catch (PDOException $e) {
                error_log('[TIMEPULSE DB] Connection failed: ' . $e->getMessage());
                throw new RuntimeException('Database connection failed. Check configuration in .env');
            }
        }
        return self::$pdo;
    }

    /**
     * Run a prepared statement and return the statement.
     */
    public static function run(string $sql, array $params = []): \PDOStatement
    {
        $stmt = self::pdo()->prepare($sql);
        $stmt->execute($params);
        if (defined('TIMEPULSE_QUERY_DEBUG')) {
            self::$queryLog[] = ['sql' => $sql, 'params' => $params];
        }
        return $stmt;
    }

    public static function select(string $sql, array $params = []): array
    {
        return self::run($sql, $params)->fetchAll();
    }

    public static function selectOne(string $sql, array $params = []): ?array
    {
        $row = self::run($sql, $params)->fetch();
        return $row === false ? null : $row;
    }

    public static function scalar(string $sql, array $params = []): mixed
    {
        $row = self::run($sql, $params)->fetch(PDO::FETCH_NUM);
        return $row === false ? null : $row[0];
    }

    public static function insert(string $table, array $data): int
    {
        $cols = array_keys($data);
        $sql = sprintf(
            'INSERT INTO `%s` (%s) VALUES (%s)',
            $table,
            implode(', ', array_map(fn($c) => "`$c`", $cols)),
            implode(', ', array_fill(0, count($cols), '?'))
        );
        self::run($sql, array_values($data));
        return (int)self::pdo()->lastInsertId();
    }

    public static function update(string $table, array $data, string $where, array $whereParams = []): int
    {
        $sets = [];
        $params = [];
        foreach ($data as $col => $val) {
            $sets[] = "`$col` = ?";
            $params[] = $val;
        }
        $sql = sprintf('UPDATE `%s` SET %s WHERE %s', $table, implode(', ', $sets), $where);
        $stmt = self::run($sql, array_merge($params, $whereParams));
        return $stmt->rowCount();
    }

    public static function transaction(callable $fn): mixed
    {
        $pdo = self::pdo();
        if (self::$transactionLevel === 0) {
            $pdo->beginTransaction();
        }
        self::$transactionLevel++;
        try {
            $result = $fn();
            self::$transactionLevel--;
            if (self::$transactionLevel === 0) {
                $pdo->commit();
            }
            return $result;
        } catch (\Throwable $e) {
            self::$transactionLevel--;
            if (self::$transactionLevel === 0 && $pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $e;
        }
    }

    public static function tableExists(string $table): bool
    {
        try {
            $row = self::selectOne('SHOW TABLES LIKE ?', [$table]);
            return $row !== null;
        } catch (\Throwable) {
            return false;
        }
    }
}
