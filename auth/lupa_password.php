<?php
// auth/lupa_password.php
require_once __DIR__ . '/../includes/Functions.php';
require_once __DIR__ . '/../includes/Auth.php';
require_once __DIR__ . '/../config/database.php';
$konfigurasiEmail = require __DIR__ . '/../config/mail.php';

function kirim_email_reset_brevo(string $email, string $nama, string $resetLink, array $config): bool
{
    $apiKey = trim((string) ($config['brevo_api_key'] ?? ''));
    $fromEmail = trim((string) ($config['brevo_from_email'] ?? ''));
    $fromName = trim((string) ($config['brevo_from_name'] ?? ''));

    if ($apiKey === '' || !filter_var($fromEmail, FILTER_VALIDATE_EMAIL)) {
        error_log('Email reset tidak dikirim: konfigurasi Brevo belum lengkap.');
        return false;
    }

    $namaAman = preg_replace('/[\r\n]+/', ' ', $nama) ?? '';
    $fromNameAman = preg_replace('/[\r\n]+/', ' ', $fromName) ?? '';
    $namaHtml = e($namaAman);
    $tautanHtml = e($resetLink);

    $payload = json_encode([
        'sender' => [
            'name' => $fromNameAman !== '' ? $fromNameAman : 'Sistem Absensi Richeese Factory',
            'email' => $fromEmail,
        ],
        'to' => [[
            'email' => $email,
            'name' => $namaAman,
        ]],
        'subject' => 'Reset Password Akun Absensi',
        'htmlContent' => '<p>Halo <b>' . $namaHtml . '</b>,</p>'
            . '<p>Kami menerima permintaan untuk mengatur ulang password akun Anda. '
            . 'Klik tautan berikut. Tautan berlaku selama 1 jam.</p>'
            . '<p><a href="' . $tautanHtml . '" style="padding:10px 16px;background:#e8182c;color:#fff;'
            . 'text-decoration:none;border-radius:6px;display:inline-block;">Reset Password Sekarang</a></p>'
            . '<p>Jika Anda tidak merasa meminta reset password, abaikan email ini.</p>',
        'textContent' => "Halo {$namaAman},\n\n"
            . "Kami menerima permintaan untuk mengatur ulang password akun Anda. "
            . "Buka tautan ini dalam 1 jam: {$resetLink}\n\n"
            . 'Jika Anda tidak merasa meminta reset password, abaikan email ini.',
    ], JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE);

    if ($payload === false) {
        error_log('Email reset tidak dikirim: gagal membentuk payload email.');
        return false;
    }

    $context = stream_context_create([
        'http' => [
            'method' => 'POST',
            'header' => "api-key: {$apiKey}\r\n"
                . "Content-Type: application/json\r\n"
                . "Accept: application/json\r\n",
            'content' => $payload,
            'timeout' => 15,
            'ignore_errors' => true,
            'follow_location' => 0,
        ],
    ]);

    $responseBody = @file_get_contents('https://api.brevo.com/v3/smtp/email', false, $context);
    $statusCode = 0;
    foreach ($http_response_header ?? [] as $header) {
        if (preg_match('/^HTTP\/\S+\s+(\d{3})/', $header, $cocok)) {
            $statusCode = (int) $cocok[1];
            break;
        }
    }

    $response = is_string($responseBody) ? json_decode($responseBody, true) : null;
    if ($statusCode < 200 || $statusCode >= 300 || empty($response['messageId'])) {
        error_log('Pengiriman email reset melalui Brevo gagal (HTTP ' . $statusCode . ').');
        return false;
    }

    return true;
}

if (sudah_login()) {
    header('Location: ' . dashboard_url($_SESSION['role']));
    exit;
}

$pageTitle = 'Lupa Password — ';
$error     = '';
$sukses    = '';
$email     = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $email = strtolower(trim($_POST['email'] ?? ''));

    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $error = 'Masukkan format email yang valid.';
    } else {
        $token = bin2hex(random_bytes(32));
        $pdo->beginTransaction();
        try {
            $lock = $pdo->prepare('SELECT pg_advisory_xact_lock(hashtext(?))');
            $lock->execute([$email]);
            $cekBatas = $pdo->prepare("SELECT COUNT(*) FROM password_resets WHERE email = ? AND created_at > NOW() - INTERVAL '15 minutes'");
            $cekBatas->execute([$email]);
            $dibatasi = (int)$cekBatas->fetchColumn() >= 3;
            if (!$dibatasi) {
                $pdo->prepare('UPDATE password_resets SET expires_at = NOW() WHERE email = ? AND expires_at > NOW()')->execute([$email]);
                $attempt = $pdo->prepare("INSERT INTO password_resets (email, token, expires_at) VALUES (?, ?, NOW() + INTERVAL '1 hour')");
                $attempt->execute([$email, $token]);
                $pdo->exec("DELETE FROM password_resets WHERE expires_at <= NOW() - INTERVAL '30 days'");
            }
            $pdo->commit();
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            throw $e;
        }

        if ($dibatasi) {
            $sukses = 'Jika email tersebut terdaftar dan aktif, tautan reset password akan dikirimkan.';
        } else {
        // Cek apakah email terdaftar dan akun aktif
        $stmt = $pdo->prepare("SELECT id, nama, status FROM users WHERE email = ?");
        $stmt->execute([$email]);
        $user = $stmt->fetch();

        if ($user && $user['status'] === 'aktif') {
            $appUrl = rtrim((string) ($konfigurasiEmail['app_url'] ?? ''), '/');
            $bagianUrl = parse_url($appUrl);
            $urlAman = is_array($bagianUrl)
                && !empty($bagianUrl['host'])
                && in_array(strtolower($bagianUrl['scheme'] ?? ''), ['http', 'https'], true)
                && empty($bagianUrl['user'])
                && empty($bagianUrl['pass'])
                && empty($bagianUrl['query'])
                && empty($bagianUrl['fragment'])
                && (strtolower($bagianUrl['scheme']) === 'https'
                    || in_array(strtolower($bagianUrl['host']), ['localhost', '127.0.0.1'], true));

            if (!$urlAman) {
                error_log('Email reset tidak dikirim: APP_URL belum dikonfigurasi dengan URL HTTPS yang valid.');
            } else {
                $resetLink = $appUrl . '/auth/reset_password.php?token=' . rawurlencode($token);
                if (!kirim_email_reset_brevo($email, (string) $user['nama'], $resetLink, $konfigurasiEmail)) {
                    // Simpan jejak rate limit, tetapi nonaktifkan token yang gagal dikirim.
                    $pdo->prepare('UPDATE password_resets SET expires_at = NOW() WHERE email = ? AND token = ?')
                        ->execute([$email, $token]);
                }
            }
        }

        if (!$dibatasi && (!$user || $user['status'] !== 'aktif' || !isset($urlAman) || !$urlAman)) {
            $pdo->prepare('UPDATE password_resets SET expires_at = NOW() WHERE email = ? AND token = ?')->execute([$email, $token]);
        }

        // Pesan sama untuk email terdaftar maupun tidak, termasuk saat pengiriman gagal.
        $sukses = 'Jika email tersebut terdaftar dan aktif, tautan reset password akan dikirimkan.';
        }
    }
}
?>
<!DOCTYPE html>
<html lang="id">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= e($pageTitle) ?>Richeese Factory</title>
    <link rel="stylesheet" href="/assets/css/style.css?v=<?= time(); ?>">
</head>

<body class="login-page">
    <main class="card login-card">
        <div class="login-logo"><img src="/assets/foto/image.png" alt="Richeese Factory"></div>

        <h1>Lupa Password</h1>
        <p class="login-sub">Masukkan email terdaftar untuk menerima tautan reset password.</p>

        <?php if ($error): ?>
            <div class="alert alert-error" role="alert"><?= e($error) ?></div>
        <?php elseif ($sukses): ?>
            <div class="alert alert-sukses" role="status"><?= $sukses ?></div>
        <?php endif; ?>

        <form method="post" action="" class="login-form" id="forgotForm">
            <div class="field">
                <label for="email">Email</label>
                <input type="email" id="email" name="email" placeholder="nama@richeese.co.id" value="<?= e($email) ?>" required autofocus>
            </div>

            <button type="submit" class="login-btn" id="submitBtn">Kirim Link Reset Password</button>
        </form>

        <p class="login-foot"><a href="/auth/login.php" style="font-weight:600;">← Kembali ke halaman Masuk</a></p>
    </main>

    <script>
        document.getElementById('forgotForm')?.addEventListener('submit', function() {
            var btn = document.getElementById('submitBtn');
            btn.disabled = true;
            btn.textContent = 'Mengirim...';
        });
    </script>
</body>

</html>
