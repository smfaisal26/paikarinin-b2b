<?php

/**
 * One-time web installer for shared hosting (cPanel) without SSH.
 *
 * Writes .env, creates tables, creates the admin account, then deletes itself.
 * Refuses to run once .env exists. The database host is fixed to localhost, so
 * only someone holding this server's own database credentials can complete it.
 */
$base = realpath(__DIR__.'/..');
if (is_file(__DIR__.'/../paikarinin-path.php')) {
    // public_html layout: the app lives outside the web root (see README).
    $base = require __DIR__.'/../paikarinin-path.php';
}
$envFile = $base.'/.env';

function h(?string $v): string
{
    return htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8');
}

function envValue(string $v): string
{
    return '"'.str_replace(['\\', '"', '$'], ['\\\\', '\\"', '\\$'], $v).'"';
}

if (is_file($envFile)) {
    http_response_code(403);
    exit('Already installed. Delete this file (install.php).');
}

$errors = [];
$done = false;
$old = $_POST + [
    'app_url' => 'https://'.($_SERVER['HTTP_HOST'] ?? 'paikarinin.com'),
    'db_name' => '', 'db_user' => '', 'admin_email' => '',
];

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    $appUrl = rtrim(trim($_POST['app_url'] ?? ''), '/');
    $dbName = trim($_POST['db_name'] ?? '');
    $dbUser = trim($_POST['db_user'] ?? '');
    $dbPass = (string) ($_POST['db_pass'] ?? '');
    $adminEmail = strtolower(trim($_POST['admin_email'] ?? ''));
    $adminPass = (string) ($_POST['admin_pass'] ?? '');

    if (! filter_var($appUrl, FILTER_VALIDATE_URL)) {
        $errors[] = 'সাইটের লিংক সঠিক নয়।';
    }
    if ($dbName === '' || $dbUser === '') {
        $errors[] = 'ডাটাবেসের নাম ও ইউজার দিন।';
    }
    if (! filter_var($adminEmail, FILTER_VALIDATE_EMAIL)) {
        $errors[] = 'অ্যাডমিন ইমেইল সঠিক নয়।';
    }
    if (strlen($adminPass) < 10 || $adminPass !== ($_POST['admin_pass_confirmation'] ?? '')) {
        $errors[] = 'অ্যাডমিন পাসওয়ার্ড কমপক্ষে ১০ অক্ষর এবং দুইবার একই হতে হবে।';
    }

    if (! $errors) {
        try {
            new PDO("mysql:host=localhost;dbname={$dbName};charset=utf8mb4", $dbUser, $dbPass, [PDO::ATTR_TIMEOUT => 5]);
        } catch (Throwable $e) {
            $errors[] = 'ডাটাবেসে কানেক্ট হয়নি। নাম/ইউজার/পাসওয়ার্ড এবং ইউজারকে ডাটাবেসে "ALL PRIVILEGES" দেওয়া হয়েছে কিনা দেখুন।';
        }
    }

    if (! $errors) {
        $host = parse_url($appUrl, PHP_URL_HOST);
        $env = implode("\n", [
            'APP_NAME=Paikarinin',
            'APP_ENV=production',
            'APP_KEY=base64:'.base64_encode(random_bytes(32)),
            'APP_DEBUG=false',
            'APP_URL='.$appUrl,
            'APP_TIMEZONE=Asia/Dhaka',
            'APP_LOCALE=bn',
            'APP_FALLBACK_LOCALE=en',
            '',
            'LOG_CHANNEL=daily',
            'LOG_LEVEL=warning',
            '',
            'DB_CONNECTION=mysql',
            'DB_HOST=localhost',
            'DB_PORT=3306',
            'DB_DATABASE='.envValue($dbName),
            'DB_USERNAME='.envValue($dbUser),
            'DB_PASSWORD='.envValue($dbPass),
            '',
            'SESSION_DRIVER=database',
            'SESSION_LIFETIME=720',
            'SESSION_SECURE_COOKIE=true',
            'CACHE_STORE=database',
            'QUEUE_CONNECTION=sync',
            'FILESYSTEM_DISK=local',
            '',
            '# Emails (verification, password reset) go out through the server\'s mail. Change to smtp if needed.',
            'MAIL_MAILER=sendmail',
            'MAIL_FROM_ADDRESS="no-reply@'.$host.'"',
            'MAIL_FROM_NAME="Paikarinin"',
            '',
        ]);

        if (file_put_contents($envFile, $env) === false) {
            $errors[] = '.env ফাইল লেখা যায়নি (ফোল্ডারের permission দেখুন)।';
        } else {
            @chmod($envFile, 0600);
            try {
                putenv('SEED_ADMIN_EMAIL='.$adminEmail);
                putenv('SEED_ADMIN_PASSWORD='.$adminPass);
                $_ENV['SEED_ADMIN_EMAIL'] = $_SERVER['SEED_ADMIN_EMAIL'] = $adminEmail;
                $_ENV['SEED_ADMIN_PASSWORD'] = $_SERVER['SEED_ADMIN_PASSWORD'] = $adminPass;

                require $base.'/vendor/autoload.php';
                $app = require $base.'/bootstrap/app.php';
                $app->usePublicPath(__DIR__);
                $kernel = $app->make(Illuminate\Contracts\Console\Kernel::class);
                $kernel->call('migrate', ['--force' => true, '--seed' => true]);

                // Public storage for product images. Some hosts disable symlinks; images then need a manual link.
                $publicStorage = __DIR__.'/storage';
                if (! file_exists($publicStorage)) {
                    @symlink($base.'/storage/app/public', $publicStorage);
                }
                $kernel->call('optimize');
                $done = true;
                @unlink(__FILE__);
            } catch (Throwable $e) {
                @unlink($envFile);
                $errors[] = 'ইনস্টল ব্যর্থ: '.$e->getMessage();
            }
        }
    }
}
?>
<!DOCTYPE html>
<html lang="bn">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex">
    <title>Paikarinin ইনস্টল</title>
    <style>
        body { font-family: system-ui, sans-serif; background: #f3f4f6; margin: 0; padding: 24px; }
        .box { max-width: 460px; margin: 0 auto; background: #fff; border-radius: 12px; padding: 24px; box-shadow: 0 1px 3px rgba(0,0,0,.1); }
        h1 { color: #047857; margin-top: 0; font-size: 22px; }
        label { display: block; font-size: 14px; margin: 12px 0 4px; color: #374151; }
        input { width: 100%; box-sizing: border-box; padding: 10px; border: 1px solid #d1d5db; border-radius: 8px; font-size: 16px; }
        button { margin-top: 18px; width: 100%; padding: 12px; border: 0; border-radius: 8px; background: #059669; color: #fff; font-size: 16px; cursor: pointer; }
        .err { background: #fef2f2; color: #b91c1c; padding: 10px; border-radius: 8px; margin-bottom: 8px; font-size: 14px; }
        .ok { background: #ecfdf5; color: #065f46; padding: 14px; border-radius: 8px; }
        small { color: #6b7280; }
        h2 { font-size: 15px; margin: 22px 0 0; border-top: 1px solid #e5e7eb; padding-top: 14px; }
    </style>
</head>
<body>
<div class="box">
    <h1>Paikarinin.com ইনস্টল</h1>
    <?php if ($done): ?>
        <div class="ok">
            <strong>ইনস্টল সম্পন্ন ✔</strong><br><br>
            এই ইনস্টলার ফাইলটি নিজে থেকে মুছে গেছে।<br><br>
            <a href="/admin">অ্যাডমিন প্যানেলে লগইন করুন →</a><br>
            <a href="/">ওয়েবসাইট দেখুন →</a>
        </div>
    <?php else: ?>
        <?php foreach ($errors as $e): ?><div class="err"><?= h($e) ?></div><?php endforeach; ?>
        <form method="post" autocomplete="off">
            <label>সাইটের লিংক</label>
            <input name="app_url" value="<?= h($old['app_url']) ?>" required>

            <h2>ডাটাবেস (cPanel › MySQL Databases)</h2>
            <label>ডাটাবেসের নাম <small>(যেমন user_paikarinin)</small></label>
            <input name="db_name" value="<?= h($old['db_name']) ?>" required>
            <label>ডাটাবেস ইউজার</label>
            <input name="db_user" value="<?= h($old['db_user']) ?>" required>
            <label>ডাটাবেস পাসওয়ার্ড</label>
            <input name="db_pass" type="password">

            <h2>অ্যাডমিন অ্যাকাউন্ট</h2>
            <label>অ্যাডমিন ইমেইল</label>
            <input name="admin_email" type="email" value="<?= h($old['admin_email']) ?>" required>
            <label>অ্যাডমিন পাসওয়ার্ড <small>(কমপক্ষে ১০ অক্ষর)</small></label>
            <input name="admin_pass" type="password" required>
            <label>পাসওয়ার্ড আবার</label>
            <input name="admin_pass_confirmation" type="password" required>

            <button type="submit">ইনস্টল করুন</button>
        </form>
    <?php endif; ?>
</div>
</body>
</html>
