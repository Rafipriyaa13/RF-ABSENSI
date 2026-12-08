<?php

if (!function_exists('loadEnv')) {
    function loadEnv(string $path): void {
        if (!is_readable($path)) {
            // Hosted services inject environment variables instead of deploying .env.
            return;
        }

        $lines = file($path, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
        foreach ($lines as $line) {
            $line = trim($line);

            if ($line === '' || str_starts_with($line, '#')) {
                continue;
            }

            if (!str_contains($line, '=')) {
                continue;
            }

            [$name, $value] = explode('=', $line, 2);
            $name = trim($name);
            $value = trim($value);

            if (!preg_match('/^["\'].*["\']$/', $value)) {
                $value = explode('#', $value, 2)[0];
                $value = trim($value);
            }

            $value = trim($value, "\"'");

            $lower = strtolower($value);
            $parsedValue = match ($lower) {
                'true', '(true)'   => true,
                'false', '(false)' => false,
                'null', '(null)'   => null,
                default            => $value,
            };

            // Keep values supplied by the host; use .env only as a local fallback.
            if (getenv($name) === false && !array_key_exists($name, $_ENV)) {
                $_ENV[$name] = $parsedValue;
                if (is_string($value)) {
                    putenv("{$name}={$value}");
                }
            }
        }
    }

    function envValue(string $name, mixed $default = null): mixed {
        if (array_key_exists($name, $_ENV)) {
            return $_ENV[$name];
        }

        $value = getenv($name);
        if ($value !== false) {
            return $value;
        }

        return $_SERVER[$name] ?? $default;
    }
}
