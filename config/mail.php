<?php
require_once __DIR__ . '/env_loader.php';

return [
    'app_url' => trim((string) envValue('APP_URL', '')),
    'brevo_api_key' => trim((string) envValue('BREVO_API_KEY', '')),
    'brevo_from_email' => trim((string) envValue('BREVO_FROM_EMAIL', '')),
    'brevo_from_name' => trim((string) envValue('BREVO_FROM_NAME', 'Sistem Absensi Richeese Factory')),
];
