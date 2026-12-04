<?php

declare(strict_types=1);

namespace MiniPost\Repository;

use PDO;

final class UserRepository
{
    /** ユーザーが存在しない場合も同じだけ時間をかけるための、実在形式のダミーハッシュ。 */
    private static ?string $dummyHash = null;

    public function __construct(private PDO $pdo)
    {
    }

    private static function dummyHash(): string
    {
        return self::$dummyHash ??= password_hash('dummy-password-for-timing', PASSWORD_DEFAULT);
    }

    /** @throws DuplicateNameException */
    public function create(string $name, string $password): int
    {
        $stmt = $this->pdo->prepare('INSERT INTO users (name, password_hash) VALUES (:name, :hash)');
        try {
            $stmt->execute([
                ':name' => $name,
                ':hash' => password_hash($password, PASSWORD_DEFAULT),
            ]);
        } catch (\PDOException $e) {
            if ($e->getCode() === '23000') {
                throw new DuplicateNameException('その名前は既に使われています', 0, $e);
            }
            throw $e;
        }
        return (int) $this->pdo->lastInsertId();
    }

    /** @return array<string,mixed>|null */
    public function findById(int $id): ?array
    {
        $stmt = $this->pdo->prepare('SELECT id, name, created_at FROM users WHERE id = :id');
        $stmt->execute([':id' => $id]);
        $row = $stmt->fetch();
        return $row === false ? null : $row;
    }

    /** 認証成功ならユーザー行、失敗なら null。 */
    public function verify(string $name, string $password): ?array
    {
        $stmt = $this->pdo->prepare('SELECT * FROM users WHERE name = :name');
        $stmt->execute([':name' => $name]);
        $row = $stmt->fetch();

        $ok = password_verify($password, $row === false ? self::dummyHash() : (string) $row['password_hash']);
        if ($row === false || !$ok) {
            return null;
        }
        if (password_needs_rehash((string) $row['password_hash'], PASSWORD_DEFAULT)) {
            $upd = $this->pdo->prepare('UPDATE users SET password_hash = :h WHERE id = :id');
            $upd->execute([':h' => password_hash($password, PASSWORD_DEFAULT), ':id' => $row['id']]);
        }
        return $row;
    }
}
