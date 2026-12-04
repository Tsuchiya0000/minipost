<?php

declare(strict_types=1);

namespace MiniPost\Security;

final class Csrf
{
    public const FIELD = '_token';
    private const KEY = 'csrf_token';

    public function __construct(private Session $session)
    {
    }

    public function token(): string
    {
        $token = $this->session->get(self::KEY);
        if (!is_string($token) || $token === '') {
            $token = bin2hex(random_bytes(32));
            $this->session->set(self::KEY, $token);
        }
        return $token;
    }

    public function verify(string $given): bool
    {
        $token = $this->session->get(self::KEY);
        return is_string($token) && $token !== '' && hash_equals($token, $given);
    }
}
