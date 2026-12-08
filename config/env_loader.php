<?php

if (!function_exists('loadEnv')) {
    function loadEnv(string $path): void {
        if (!is_readable($path)) {
            throw new RuntimeException("File .env tidak ditemukan atau tidak bisa dibaca: {$path}");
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

            if (!array_key_exists($name, $_ENV)) {
                $_ENV[$name] = $parsedValue;
                if (is_string($value)) {
                    putenv("{$name}={$value}");
                }
            }
        }
    }
}