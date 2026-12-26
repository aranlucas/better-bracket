<?php

declare(strict_types=1);

if (! function_exists('e')) {
    function e(mixed $value): string
    {
        return htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }
}

if (! function_exists('is_authenticated')) {
    function is_authenticated(): bool
    {
        return current_user_id() !== null;
    }
}

if (! function_exists('current_user_id')) {
    function current_user_id(): ?int
    {
        $sub = session()->get('auth_sub');
        if (! is_string($sub) || $sub === '') {
            return null;
        }
        $user = (new \App\Models\UserModel())->findBySubject($sub);

        return $user === null ? null : (int) $user['id'];
    }
}

if (! function_exists('old_input')) {
    function old_input(string $key, string $default = ''): string
    {
        $value = old($key, $default, false);

        return e(is_string($value) ? $value : $default);
    }
}
