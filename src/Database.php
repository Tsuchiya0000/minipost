<?php

declare(strict_types=1);

namespace MiniPost;

use PDO;

final class Database
{
    /**
     * @param class-string<PDO> $pdoClass テストでクエリ数を数えるため差し替え可能にしている
     */
    public static function connect(string $dsn, string $pdoClass = PDO::class): PDO
    {
        $pdo = new $pdoClass($dsn, null, null, [
            PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES   => false,
        ]);
        // SQLite は外部キー制約が既定で無効。ON DELETE CASCADE を効かせる。
        $pdo->exec('PRAGMA foreign_keys = ON');
        return $pdo;
    }

    public static function migrate(PDO $pdo): void
    {
        $sql = file_get_contents(dirname(__DIR__) . '/db/schema.sql');
        if ($sql === false) {
            throw new \RuntimeException('schema.sql を読み込めません');
        }
        $pdo->exec($sql);
    }
}
