<?php

declare(strict_types=1);

namespace MiniPost\Security;

use MiniPost\Repository\UserRepository;

final class Auth
{
    private const KEY = 'user_id';

    /** @var array{id:int,name:string}|null|false false = 未取得 */
    private array|null|false $cache = false;

    public function __construct(
        private Session $session,
        private UserRepository $users,
    ) {
    }

    public function userId(): ?int
    {
        $id = $this->session->get(self::KEY);
        return is_int($id) ? $id : null;
    }

    /** @return array{id:int,name:string}|null */
    public function user(): ?array
    {
        if ($this->cache === false) {
            $id = $this->userId();
            $row = $id === null ? null : $this->users->findById($id);
            $this->cache = $row === null ? null : ['id' => (int) $row['id'], 'name' => (string) $row['name']];
        }
        return $this->cache;
    }

    public function login(int $userId): void
    {
        $this->session->regenerate();
        $this->session->set(self::KEY, $userId);
        $this->cache = false;
    }

    public function logout(): void
    {
        $this->session->destroy();
        $this->cache = null;
    }
}
