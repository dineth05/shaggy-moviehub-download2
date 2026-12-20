<?php
declare(strict_types=1);

/**
 * SHAGGY DOWNLOAD HUB - One-time admin installer
 *
 * Creates the first administrator account. Delete this file immediately after
 * creating the account. Do not leave it online.
 */
try {
    $url = getenv('DATABASE_URL');
    if ($url) {
        $u = parse_url($url);
        if (!$u || empty($u['host']) || empty($u['user']) || !isset($u['pass']) || empty($u['path'])) {
            throw new RuntimeException('Invalid DATABASE_URL.');
        }
        $c = [
            'db_host' => $u['host'],
            'db_port' => (string)($u['port'] ?? 3306),
            'db_name' => ltrim($u['path'], '/'),
            'db_user' => rawurldecode($u['user']),
            'db_pass' => rawurldecode($u['pass']),
        ];
    } else {
        $configFile = __DIR__ . '/config.php';
        if (!is_file($configFile)) {
            throw new RuntimeException('Database is not configured. Set DATABASE_URL or create public/config.php.');
        }
        $c = require $configFile;
    }
    $dsn = 'mysql:host=' . $c['db_host'] . ';dbname=' . $c['db_name'] . ';charset=utf8mb4'
        . (!empty($c['db_port']) ? ';port=' . $c['db_port'] : '');
    $pdo = new PDO($dsn, $c['db_user'], $c['db_pass'], [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
} catch (Throwable $e) {
    http_response_code(500);
    echo '<!doctype html><html lang="en"><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Setup - Database error</title><style>body{font:16px system-ui;background:#08090d;color:#eee;display:grid;place-items:center;min-height:90vh} .box{width:min(440px,90vw);background:#11131a;padding:28px;border-radius:14px;border:1px solid #282a35} button{width:100%;padding:12px;margin-top:12px;border-radius:8px;border:0;background:#e51d3d;color:#fff;font-weight:700} input{width:100%;padding:12px;margin:8px 0;border-radius:8px;border:1px solid #282a35;background:#0b1019;color:#fff} p{color:#9293a1}</style><div class="box"><h2>SHAGGY DOWNLOAD HUB Setup</h2><p style="color:#ff7184;">Database connection failed: ' . htmlspecialchars($e->getMessage(), ENT_QUOTES, 'UTF-8') . '</p><p>Confirm the MySQL addon is attached and schema.sql has been imported.</p></div></html>';
    exit;
}

$count = (int)$pdo->query('SELECT COUNT(*) FROM admins')->fetchColumn();
$message = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if ($count > 0) {
        $message = 'An admin account already exists. Delete this installer file.';
    } else {
        $u = trim((string)($_POST['username'] ?? ''));
        $p = (string)($_POST['password'] ?? '');
        if (strlen($u) < 3 || strlen($u) > 100 || strlen($p) < 12) {
            $message = 'Use a username of 3–100 characters and a password of at least 12 characters.';
        } else {
            $st = $pdo->prepare('INSERT INTO admins (username, password_hash) VALUES (?, ?)');
            $st->execute([$u, password_hash($p, PASSWORD_DEFAULT)]);
            $message = 'Admin account created. <b>Delete public/install.php now</b>, then sign in at /admin.';
            $count = 1;
        }
    }
}
?>
<!doctype html>
<html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>SHAGGY DOWNLOAD HUB - Admin Setup</title><link rel="preconnect" href="https://fonts.googleapis.com"><link href="https://fonts.googleapis.com/css2?family=Inter:wght@600;800&display=swap" rel="stylesheet"><style>body{font:16px Inter,system-ui;background:#08090d;color:#f6f5f7;display:grid;place-items:center;min-height:90vh} .box{width:min(440px,90vw);background:#11131a;padding:30px;border-radius:16px;border:1px solid #282a35;box-shadow:0 25px 80px #000b} h2{margin:0 0 10px;font-size:22px;letter-spacing:-0.04em} p{color:#9293a1;line-height:1.6} input,button{box-sizing:border-box;width:100%;padding:12px;margin:8px 0;border-radius:8px;border:1px solid #282a35;background:#0b1019;color:#fff;font:inherit} button{background:linear-gradient(120deg,#ed2949,#b40f2e);border:0;font-weight:800;cursor:pointer} button:hover{filter:brightness(1.08)} .ok{color:#7fd0a6} .err{color:#ff7184} code{background:#0b1019;padding:2px 6px;border-radius:6px}</style></head><body><div class="box"><h2>SHAGGY DOWNLOAD HUB<br><span style="font-size:14px;font-weight:500;color:#e51d3d;">Admin Setup</span></h2><?php if ($message): ?><p class="<?php echo $count === 1 ? 'ok' : 'err'; ?>"><?php echo htmlspecialchars($message, ENT_QUOTES, 'UTF-8'); ?></p><?php endif; if ($count === 0): ?><form method="post"><label style="display:block;font-size:11px;margin-bottom:6px;letter-spacing:0.14em;text-transform:uppercase;color:#ff647a;">Create administrator account</label><label style="display:block;font-size:11px;margin-bottom:6px;color:#c6cede;">Admin username <span style="color:#ff7184;">(3&ndash;100 chars)</span></label><input name="username" required minlength="3" maxlength="100"><label style="display:block;font-size:11px;margin-bottom:6px;color:#c6cede;">Strong password <span style="color:#ff7184;">(minimum 12 chars)</span></label><input type="password" name="password" required minlength="12"><button type="submit">Create admin account</button></form><?php else: ?><p>Admin account already exists. Delete <code>public/install.php</code> from your repository and redeploy.</p><?php endif; ?></div></body></html>
