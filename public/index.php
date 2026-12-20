<?php
declare(strict_types=1);

/**
 * SHAGGY DOWNLOAD HUB - Front controller
 *
 * A completely independent movie download platform.
 * Never shares code, database or configuration with any other project.
 *
 * Routes:
 *   GET  /                         Homepage
 *   GET  /health                   Health check (HTTP 200)
 *   GET  /sitemap.xml              SEO sitemap
 *   GET  /robots.txt               SEO robots
 *   GET  /download/{slug}          Public download page
 *   GET  /admin                    Admin login (or dashboard if signed in)
 *   GET  /admin/dashboard          Admin dashboard (requires auth)
 *   GET  /admin/settings           Site settings (requires auth)
 *   API  /api/*                    JSON API (see route map below)
 *
 * Static assets under /assets/ and /images/ are served directly when the file exists
 * (useful for `php -S` local testing; on EthioDeploy nginx serves them).
 */

// ---------------------------------------------------------------------------
// Security headers
// ---------------------------------------------------------------------------
header('X-Content-Type-Options: nosniff');
header('Referrer-Policy: strict-origin-when-cross-origin');
header('X-Frame-Options: DENY');

// ---------------------------------------------------------------------------
// Secure session
// ---------------------------------------------------------------------------
$cookieDomain = getenv('SESSION_COOKIE_DOMAIN');
$secureCookie = !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off';
session_name('sdh_sid');
session_set_cookie_params([
    'lifetime' => 28800,
    'path' => '/',
    'domain' => $cookieDomain ? $cookieDomain : '',
    'secure' => $secureCookie,
    'httponly' => true,
    'samesite' => 'Lax',
]);
session_start();

// ---------------------------------------------------------------------------
// Configuration / database
// ---------------------------------------------------------------------------
function config(): array {
    static $c = null;
    if ($c !== null) {
        return $c;
    }
    $url = getenv('DATABASE_URL');
    if ($url) {
        $u = parse_url($url);
        if (!$u || empty($u['host']) || empty($u['user']) || !isset($u['pass']) || empty($u['path'])) {
            throw new RuntimeException('DATABASE_URL is missing required MySQL connection details.');
        }
        $c = [
            'db_host' => $u['host'],
            'db_port' => (string)($u['port'] ?? 3306),
            'db_name' => ltrim($u['path'], '/'),
            'db_user' => rawurldecode($u['user']),
            'db_pass' => rawurldecode($u['pass']),
        ];
        return $c;
    }
    $c = [
        'db_host' => getenv('DB_HOST') ?: '127.0.0.1',
        'db_port' => (string)(getenv('DB_PORT') ?: 3306),
        'db_name' => getenv('DB_NAME') ?: '',
        'db_user' => getenv('DB_USER') ?: '',
        'db_pass' => getenv('DB_PASS') ?: '',
    ];
    if (empty($c['db_name']) || empty($c['db_user'])) {
        $file = __DIR__ . '/config.php';
        if (is_file($file)) {
            $cfg = require $file;
            if (is_array($cfg)) {
                $c = array_merge($c, $cfg);
            }
        }
    }
    if (empty($c['db_name']) || empty($c['db_user'])) {
        http_response_code(500);
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode(['error' => 'Database is not configured. Set DATABASE_URL or DB_* variables.']);
        exit;
    }
    return $c;
}

function db(): PDO {
    static $pdo = null;
    if ($pdo) {
        return $pdo;
    }
    $c = config();
    $dsn = 'mysql:host=' . $c['db_host'] . ';dbname=' . $c['db_name'] . ';charset=utf8mb4'
        . (!empty($c['db_port']) ? ';port=' . $c['db_port'] : '');
    $pdo = new PDO(
        $dsn,
        $c['db_user'],
        $c['db_pass'],
        [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES => false,
        ]
    );
    return $pdo;
}

function out($data, int $status = 200): never {
    http_response_code($status);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

function body(): array {
    $raw = file_get_contents('php://input');
    $v = json_decode($raw ?: '{}', true);
    if (is_array($v)) {
        return $v;
    }
    return $_POST;
}

function runq(string $sql, array $args = []): PDOStatement {
    $s = db()->prepare($sql);
    $s->execute($args);
    return $s;
}

function rows(string $sql, array $args = []): array {
    return runq($sql, $args)->fetchAll();
}

function one(string $sql, array $args = []): ?array {
    $r = runq($sql, $args)->fetch();
    return $r ?: null;
}

function fail500(Throwable $e): never {
    error_log((string)$e);
    out(['error' => 'A server error occurred.'], 500);
}

// ---------------------------------------------------------------------------
// Slug & domain helpers
// ---------------------------------------------------------------------------
function slugify(string $s): string {
    $s = function_exists('iconv') ? (iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', $s) ?: $s) : $s;
    $s = strtolower(trim($s));
    $s = preg_replace('/[^a-z0-9]+/', '-', $s);
    return trim($s, '-') ?: 'movie';
}

function uniqueSlug(string $title, ?int $excludeId = null): string {
    $base = slugify($title);
    if (!$base) {
        $base = 'movie';
    }
    $slug = $base;
    $n = 2;
    while (true) {
        $sql = 'SELECT id FROM movies WHERE slug = ?';
        $args = [$slug];
        if ($excludeId !== null) {
            $sql .= ' AND id <> ?';
            $args[] = $excludeId;
        }
        if (!one($sql, $args)) {
            return $slug;
        }
        $slug = $base . '-' . $n++;
    }
}

function getDomain(): string {
    // 1. Admin-configured domain (settings table)
    $s = one("SELECT setting_value FROM settings WHERE setting_key = 'site_domain'");
    if ($s && trim($s['setting_value']) !== '') {
        return rtrim(trim($s['setting_value']), '/');
    }
    // 2. Env override
    $env = getenv('SITE_DOMAIN');
    if ($env && trim($env) !== '') {
        return rtrim(trim($env), '/');
    }
    // 3. Fall back to current host
    $host = $_SERVER['HTTP_HOST'] ?? 'localhost';
    $scheme = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
    return $scheme . '://' . $host;
}

function downloadUrl(string $slug): string {
    return rtrim(getDomain(), '/') . '/download/' . $slug;
}

// ---------------------------------------------------------------------------
// CSRF protection
// ---------------------------------------------------------------------------
function csrfToken(): string {
    if (empty($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf_token'];
}

function csrfField(): string {
    return '<input type="hidden" name="csrf_token" value="' . htmlspecialchars(csrfToken(), ENT_QUOTES, 'UTF-8') . '">';
}

function csrfCheck(): void {
    $token = body()['csrf_token'] ?? ($_SERVER['HTTP_X_CSRF_TOKEN'] ?? '');
    if (!isset($_SESSION['csrf_token']) || !hash_equals($_SESSION['csrf_token'], (string)$token)) {
        out(['error' => 'Invalid CSRF token.'], 403);
    }
}

// ---------------------------------------------------------------------------
// Admin auth helpers
// ---------------------------------------------------------------------------
function requireAdmin(): void {
    if (empty($_SESSION['admin_id'])) {
        out(['error' => 'Admin login required.'], 401);
    }
}

function requireAdminPage(): void {
    if (empty($_SESSION['admin_id'])) {
        header('Location: /admin');
        exit;
    }
}

// ---------------------------------------------------------------------------
// Escape helper
// ---------------------------------------------------------------------------
function esc(string $s = ''): string {
    return htmlspecialchars($s, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

// ---------------------------------------------------------------------------
// Layout rendering
// ---------------------------------------------------------------------------
function renderHead(array $meta): string {
    $title = esc($meta['title'] ?? 'SHAGGY DOWNLOAD HUB');
    $desc = esc($meta['description'] ?? '');
    $canonical = esc($meta['canonical'] ?? rtrim(getDomain(), '/'));
    $og = $meta['og'] ?? [];
    $ogTitle = esc($og['title'] ?? $title);
    $ogDesc = esc($og['description'] ?? $desc);
    $ogType = esc($og['type'] ?? 'website');
    $ogUrl = esc($og['url'] ?? $canonical);
    $ogImage = esc($og['image'] ?? rtrim(getDomain(), '/') . '/assets/images/logo.svg');
    return <<<HTML
<!doctype html>
<html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<meta name="description" content="{$desc}">
<title>{$title}</title>
<link rel="canonical" href="{$canonical}">
<meta property="og:title" content="{$ogTitle}">
<meta property="og:description" content="{$ogDesc}">
<meta property="og:type" content="{$ogType}">
<meta property="og:url" content="{$ogUrl}">
<meta property="og:image" content="{$ogImage}">
<meta name="theme-color" content="#08090d">
<link rel="preconnect" href="https://fonts.googleapis.com"><link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800;900&family=Noto+Sans+Sinhala:wght@400;500;600;700&display=swap" rel="stylesheet">
<link rel="stylesheet" href="/assets/css/style.css">
<link rel="icon" type="image/svg+xml" href="/assets/images/logo.svg">
<link rel="shortcut icon" href="/assets/images/logo.svg">
<link rel="apple-touch-icon" href="/assets/images/logo.svg">
</head><body>
HTML;
}

function renderTopbar(bool $admin = false): string {
    $brand = $admin ? 'ADMIN' : 'SHAGGY <i>DOWNLOAD</i> HUB';
    $brandSmall = $admin ? 'CONTROL PANEL' : 'MOVIE DOWNLOADS';
    $extra = $admin ? '' : '<div class="top-search"><span>&#128269;</span><input id="searchInput" type="search" placeholder="Search movies..."></div>';
    return <<<HTML
<header class="topbar"><a class="brand" href="/"><img class="brand-mark" src="/assets/images/logo.svg" alt="SDH logo"><span>{$brand}<small>{$brandSmall}</small></span></a>{$extra}<div class="top-actions">{$admin ? '<a class="back-link" href="/">&#8592; Back to site</a>' : '<a class="admin-link" href="/admin">Admin</a>'}</div></header>
HTML;
}

function renderFooter(bool $admin = false): string {
    $year = date('Y');
    $name = $admin ? 'SHAGGY DOWNLOAD HUB ADMIN' : 'SHAGGY DOWNLOAD HUB';
    $left = $admin ? '&copy; <span id="year"></span> SHAGGY DOWNLOAD HUB ADMIN' : '&copy; <span id="year"></span> SHAGGY DOWNLOAD HUB';
    $right = $admin ? 'PRIVATE CONTROL PANEL' : 'MOVIE DOWNLOADS';
    return <<<HTML
<footer><span>{$left}</span><span>{$right}</span></footer>
<script>document.getElementById('year')?.textContent = new Date().getFullYear();</script>
</body></html>
HTML;
}

function renderPage(string $title, string $content, array $meta = [], bool $admin = false): void {
    $m = array_merge(['title' => $title, 'description' => '', 'canonical' => rtrim(getDomain(), '/'), 'og' => []], $meta);
    echo renderHead($m);
    echo renderTopbar($admin);
    echo '<main>';
    echo $content;
    echo '</main>';
    echo renderFooter($admin);
}

function renderAdminPage(string $title, string $content, array $meta = []): void {
    renderPage($title, $content, $meta, true);
}

// ---------------------------------------------------------------------------
// Route setup
// ---------------------------------------------------------------------------
$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';
$uri = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/';
// Strip a possible subdirectory prefix (platform may mount app under a path)
$scriptName = parse_url($_SERVER['SCRIPT_NAME'] ?? '/', PHP_URL_PATH) ?: '/';
if ($scriptName !== '/' && $scriptName !== '/index.php' && str_starts_with($uri, $scriptName)) {
    $uri = substr($uri, strlen(rtrim($scriptName, '/index.php')));
    if ($uri === '') {
        $uri = '/';
    }

// ---------------------------------------------------------------------------
// Static assets (local php -S convenience)
// ---------------------------------------------------------------------------
$publicFile = __DIR__ . $uri;
if ($uri !== '/' && is_file($publicFile)) {
    $mime = 'text/plain';
    $ext = strtolower(pathinfo($publicFile, PATHINFO_EXTENSION));
    $mimes = [
        'css' => 'text/css',
        'js' => 'application/javascript',
        'svg' => 'image/svg+xml',
        'png' => 'image/png',
        'jpg' => 'image/jpeg',
        'jpeg' => 'image/jpeg',
        'webp' => 'image/webp',
        'ico' => 'image/x-icon',
        'json' => 'application/json',
        'xml' => 'application/xml',
        'txt' => 'text/plain',
    ];
    $mime = $mimes[$ext] ?? $mime;
    header('Content-Type: ' . $mime . '; charset=utf-8');
    header('Cache-Control: public, max-age=31536000, immutable');
    readfile($publicFile);
    exit;
}

// ---------------------------------------------------------------------------
// Health check
// ---------------------------------------------------------------------------
if ($uri === '/health') {
    try {
        db()->query('SELECT 1');
        out(['ok' => true, 'service' => 'SHAGGY DOWNLOAD HUB']);
    } catch (Throwable $e) {
        out(['ok' => false, 'error' => 'Database unavailable'], 503);
    }
}

// ---------------------------------------------------------------------------
// SEO static files
// ---------------------------------------------------------------------------
if ($uri === '/robots.txt') {
    header('Content-Type: text/plain; charset=utf-8');
    $host = rtrim(getDomain(), '/');
    echo "User-agent: *\n";
    echo "Allow: /\n";
    echo "Disallow: /admin/\n";
    echo "Disallow: /api/\n";
    echo "Sitemap: " . $host . "/sitemap.xml\n";
    exit;
}

if ($uri === '/sitemap.xml') {
    header('Content-Type: application/xml; charset=utf-8');
    $host = rtrim(getDomain(), '/');
    $now = date('c');
    $urls = [$host . '/'];
    foreach (rows('SELECT slug FROM movies WHERE published = 1 ORDER BY created_at DESC') as $m) {
        $urls[] = $host . '/download/' . esc($m['slug']);
    }
    echo '<?xml version="1.0" encoding="UTF-8"?>'. "\n";
    echo '<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">'. "\n";
    foreach ($urls as $u) {
        echo '  <url><loc>' . htmlspecialchars($u, ENT_QUOTES, 'UTF-8') . '</loc><lastmod>' . $now . '</lastmod></url>' . "\n";
    }
    echo '</urlset>' . "\n";
    exit;
}

// ---------------------------------------------------------------------------
// Public pages
// ---------------------------------------------------------------------------
if ($uri === '/') {
    $movies = rows('SELECT id, title, slug, description, poster_url, release_year, is_featured, is_popular, created_at FROM movies WHERE published = 1 ORDER BY is_featured DESC, is_popular DESC, created_at DESC LIMIT 48');
    $popular = rows('SELECT id, title, slug, description, poster_url, release_year, created_at FROM movies WHERE published = 1 AND is_popular = 1 ORDER BY created_at DESC LIMIT 24');
    $latest = rows('SELECT id, title, slug, description, poster_url, release_year, created_at FROM movies WHERE published = 1 ORDER BY created_at DESC LIMIT 24');
    $meta = [
        'title' => 'SHAGGY DOWNLOAD HUB - Premium Movie Downloads',
        'description' => 'Download your favourite movies from SHAGGY DOWNLOAD HUB. Premium dark-themed movie hub with fast, authorized download servers.',
        'canonical' => rtrim(getDomain(), '/'),
        'og' => [
            'title' => 'SHAGGY DOWNLOAD HUB - Premium Movie Downloads',
            'description' => 'Download your favourite movies from SHAGGY DOWNLOAD HUB.',
            'type' => 'website',
            'url' => rtrim(getDomain(), '/'),
            'image' => rtrim(getDomain(), '/') . '/assets/images/logo.svg',
        ],
    ];
    ob_start();
    require __DIR__ . '/views/home.php';
    $content = ob_get_clean();
    renderPage('SHAGGY DOWNLOAD HUB - Premium Movie Downloads', $content, $meta);
    exit;
}

if (preg_match('#^/download/([^/]+)$#', $uri, $m)) {
    $slug = $m[1];
    $movie = one(
        'SELECT id, title, slug, description, poster_url, release_year, is_featured, is_popular, created_at FROM movies WHERE slug = ? AND published = 1',
        [$slug]
    );
    if (!$movie) {
        $content = '<div class="state-box"><h2>Movie not found</h2><p>The requested download page does not exist or is not available.</p><a href="/" class="btn">Return to homepage</a></div>';
        renderPage('Movie not found - SHAGGY DOWNLOAD HUB', $content, ['title' => 'Movie not found - SHAGGY DOWNLOAD HUB']);
        exit;
    }
    $servers = rows(
        'SELECT id, name, url, is_active, sort_order FROM download_servers WHERE movie_id = ? AND is_active = 1 ORDER BY sort_order ASC, id ASC',
        [(int)$movie['id']]
    );
    $meta = [
        'title' => esc($movie['title']) . ' - Download - SHAGGY DOWNLOAD HUB',
        'description' => 'Download ' . esc($movie['title']) . ' from authorized servers on SHAGGY DOWNLOAD HUB.',
        'canonical' => rtrim(getDomain(), '/') . '/download/' . esc($movie['slug']),
        'og' => [
            'title' => esc($movie['title']) . ' - Download',
            'description' => 'Download ' . esc($movie['title']) . ' from authorized servers.',
            'type' => 'website',
            'url' => rtrim(getDomain(), '/') . '/download/' . esc($movie['slug']),
            'image' => $movie['poster_url'] ? esc($movie['poster_url']) : (rtrim(getDomain(), '/') . '/assets/images/logo.svg'),
        ],
    ];
    ob_start();
    require __DIR__ . '/views/download.php';
    $content = ob_get_clean();
    renderPage($meta['title'], $content, $meta);
    exit;
}

// ---------------------------------------------------------------------------
// Admin pages
// ---------------------------------------------------------------------------
if ($uri === '/admin' || $uri === '/admin/') {
    if (empty($_SESSION['admin_id'])) {
        ob_start();
        require __DIR__ . '/views/admin/login.php';
        $content = ob_get_clean();
        renderAdminPage('Admin sign in - SHAGGY DOWNLOAD HUB', $content);
        exit;
    }
    header('Location: /admin/dashboard');
    exit;
}

if ($uri === '/admin/dashboard') {
    requireAdminPage();
    $stats = [
        'movies' => (int)(one('SELECT COUNT(*) AS n FROM movies')['n'] ?? 0),
        'servers' => (int)(one('SELECT COUNT(*) AS n FROM download_servers')['n'] ?? 0),
    ];
    $meta = ['title' => 'Admin Dashboard - SHAGGY DOWNLOAD HUB'];
    ob_start();
    require __DIR__ . '/views/admin/dashboard.php';
    $content = ob_get_clean();
    renderAdminPage('Admin Dashboard - SHAGGY DOWNLOAD HUB', $content, $meta);
    exit;
}

if ($uri === '/admin/settings') {
    requireAdminPage();
    $meta = ['title' => 'Settings - SHAGGY DOWNLOAD HUB'];
    ob_start();
    require __DIR__ . '/views/admin/settings.php';
    $content = ob_get_clean();
    renderAdminPage('Settings - SHAGGY DOWNLOAD HUB', $content, $meta);
    exit;
}

// ---------------------------------------------------------------------------
// API routes
// ---------------------------------------------------------------------------

// Public: list movies (with optional search)
if ($uri === '/api/movies' && $method === 'GET') {
    $q = trim(substr((string)($_GET['q'] ?? ''), 0, 100));
    $featured = ($_GET['featured'] ?? '') === '1';
    $popular = ($_GET['popular'] ?? '') === '1';
    $latest = ($_GET['latest'] ?? '') === '1';
    $limit = (int)($_GET['limit'] ?? 48);
    if ($limit < 1) {
        $limit = 48;
    }
    if ($limit > 200) {
        $limit = 200;
    }
    $sql = 'SELECT id, title, slug, description, poster_url, release_year, is_featured, is_popular, created_at FROM movies WHERE published = 1';
    $args = [];
    if ($q !== '') {
        $sql .= ' AND (title LIKE ? OR description LIKE ? OR slug LIKE ?)';
        $like = '%' . $q . '%';
        $args[] = $like;
        $args[] = $like;
        $args[] = $like;
    }
    if ($featured) {
        $sql .= ' AND is_featured = 1';
    }
    if ($popular) {
        $sql .= ' AND is_popular = 1';
    }
    $order = $latest ? 'created_at DESC' : 'is_featured DESC, is_popular DESC, created_at DESC';
    $sql .= ' ORDER BY ' . $order . ' LIMIT ?';
    $args[] = $limit;
    $stmt = db()->prepare($sql);
    foreach ($args as $i => $a) {
        $stmt->bindValue($i + 1, $a, is_int($a) ? PDO::PARAM_INT : PDO::PARAM_STR);
    }
    $stmt->execute();
    out($stmt->fetchAll());
}

// Public: single movie by slug + servers
if (preg_match('#^/api/movie/([^/]+)$#', $uri, $m) && $method === 'GET') {
    $movie = one(
        'SELECT id, title, slug, description, poster_url, release_year, is_featured, is_popular, created_at FROM movies WHERE slug = ? AND published = 1',
        [$m[1]]
    );
    if (!$movie) {
        out(['error' => 'Movie not found.'], 404);
    }
    $servers = rows(
        'SELECT id, name, url, is_active, sort_order FROM download_servers WHERE movie_id = ? AND is_active = 1 ORDER BY sort_order ASC, id ASC',
        [(int)$movie['id']]
    );
    out(['movie' => $movie, 'servers' => $servers, 'download_url' => downloadUrl($movie['slug'])]);
}

// Public: site settings (domain only, non-sensitive)
if ($uri === '/api/settings' && $method === 'GET') {
    $s = one("SELECT setting_value FROM settings WHERE setting_key = 'site_domain'");
    out(['site_domain' => $s ? trim($s['setting_value']) : '', 'download_url_pattern' => (rtrim(getDomain(), '/') . '/download/{slug}')]);
}

// Admin login
if ($uri === '/api/admin/login' && $method === 'POST') {
    $now = time();
    $_SESSION['login_attempts'] = array_values(array_filter($_SESSION['login_attempts'] ?? [], fn($t) => $t > $now - 900));
    if (count($_SESSION['login_attempts']) >= 8) {
        out(['error' => 'Too many login attempts. Try again in 15 minutes.'], 429);
    }
    $b = body();
    $u = trim((string)($b['username'] ?? ''));
    $p = (string)($b['password'] ?? '');
    $a = one('SELECT id, username, password_hash FROM admins WHERE username = ?', [$u]);
    if (!$a || !password_verify($p, $a['password_hash'])) {
        $_SESSION['login_attempts'][] = $now;
        out(['error' => 'Username or password is incorrect.'], 401);
    }
    session_regenerate_id(true);
    $_SESSION['admin_id'] = (int)$a['id'];
    $_SESSION['admin_username'] = $a['username'];
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    out(['ok' => true, 'username' => $a['username']]);
}

if ($uri === '/api/admin/logout' && $method === 'POST') {
    csrfCheck();
    $_SESSION = [];
    session_destroy();
    out(['ok' => true]);
}

if ($uri === '/api/admin/me' && $method === 'GET') {
    requireAdmin();
    out(['username' => $_SESSION['admin_username'] ?? '', 'csrf_token' => csrfToken()]);
}

// Admin: list movies
if ($uri === '/api/admin/movies' && $method === 'GET') {
    requireAdmin();
    $q = trim(substr((string)($_GET['q'] ?? ''), 0, 100));
    $sql = 'SELECT m.id, m.title, m.slug, m.description, m.poster_url, m.release_year, m.is_featured, m.is_popular, m.published, m.created_at FROM movies m';
    $args = [];
    if ($q !== '') {
        $sql .= ' WHERE (m.title LIKE ? OR m.slug LIKE ? OR m.description LIKE ?)';
        $like = '%' . $q . '%';
        $args[] = $like;
        $args[] = $like;
        $args[] = $like;
    }
    $sql .= ' ORDER BY m.created_at DESC, m.id DESC';
    $movies = rows($sql, $args);
    foreach ($movies as &$mv) {
        $mv['servers'] = rows(
            'SELECT id, name, url, is_active, sort_order FROM download_servers WHERE movie_id = ? ORDER BY sort_order ASC, id ASC',
            [(int)$mv['id']]
        );
        $mv['download_url'] = downloadUrl($mv['slug']);
    }
    out($movies);
}

// Admin: add movie
if ($uri === '/api/admin/movies' && $method === 'POST') {
    requireAdmin();
    csrfCheck();
    $b = body();
    $title = trim((string)($b['title'] ?? ''));
    $description = trim((string)($b['description'] ?? ''));
    $poster = trim((string)($b['poster_url'] ?? ''));
    $year = isset($b['release_year']) && $b['release_year'] !== '' ? (int)$b['release_year'] : null;
    $featured = isset($b['is_featured']) ? (bool)$b['is_featured'] : false;
    $popular = isset($b['is_popular']) ? (bool)$b['is_popular'] : false;
    $published = isset($b['published']) ? (bool)$b['published'] : true;
    if ($title === '') {
        out(['error' => 'Movie name is required.'], 400);
    }
    if ($poster !== '' && !preg_match('#^https?://#i', $poster)) {
        out(['error' => 'Poster URL must start with http:// or https://.'], 400);
    }
    $slug = uniqueSlug($title);
    runq(
        'INSERT INTO movies (title, slug, description, poster_url, release_year, is_featured, is_popular, published) VALUES (?,?,?,?,?,?,?,?)',
        [$title, $slug, $description, $poster ?: null, $year, $featured ? 1 : 0, $popular ? 1 : 0, $published ? 1 : 0]
    );
    $id = (int)db()->lastInsertId();
    // If a provider URL was supplied, add it as the first download server
    $providerUrl = trim((string)($b['provider_url'] ?? ''));
    $providerName = trim((string)($b['provider_name'] ?? ''));
    if ($providerUrl !== '') {
        if (!preg_match('#^https?://#i', $providerUrl)) {
            out(['error' => 'Provider URL must start with http:// or https://.'], 400);
        }
        runq(
            'INSERT INTO download_servers (movie_id, name, url, is_active, sort_order) VALUES (?,?,?,1,0)',
            [$id, $providerName ?: 'Authorized Provider', $providerUrl]
        );
    }
    out(['ok' => true, 'movie' => [
        'id' => $id,
        'title' => $title,
        'slug' => $slug,
        'download_url' => downloadUrl($slug),
    ]], 201);
}

// Admin: edit movie
if (preg_match('#^/api/admin/movies/(\d+)$#', $uri, $mm) && $method === 'PATCH') {
    requireAdmin();
    csrfCheck();
    $id = (int)$mm[1];
    $b = body();
    $title = trim((string)($b['title'] ?? ''));
    $description = trim((string)($b['description'] ?? ''));
    $poster = trim((string)($b['poster_url'] ?? ''));
    $year = isset($b['release_year']) && $b['release_year'] !== '' ? (int)$b['release_year'] : null;
    $featured = isset($b['is_featured']) ? (bool)$b['is_featured'] : false;
    $popular = isset($b['is_popular']) ? (bool)$b['is_popular'] : false;
    $published = isset($b['published']) ? (bool)$b['published'] : true;
    if ($title === '') {
        out(['error' => 'Movie name is required.'], 400);
    }
    if ($poster !== '' && !preg_match('#^https?://#i', $poster)) {
        out(['error' => 'Poster URL must start with http:// or https://.'], 400);
    }
    if (!one('SELECT id FROM movies WHERE id = ?', [$id])) {
        out(['error' => 'Movie not found.'], 404);
    }
    $slug = uniqueSlug($title, $id);
    runq(
        'UPDATE movies SET title = ?, slug = ?, description = ?, poster_url = ?, release_year = ?, is_featured = ?, is_popular = ?, published = ?, updated_at = NOW() WHERE id = ?',
        [$title, $slug, $description, $poster ?: null, $year, $featured ? 1 : 0, $popular ? 1 : 0, $published ? 1 : 0, $id]
    );
    out(['ok' => true, 'movie' => ['id' => $id, 'title' => $title, 'slug' => $slug, 'download_url' => downloadUrl($slug)]]);
}

// Admin: delete movie
if (preg_match('#^/api/admin/movies/(\d+)$#', $uri, $md) && $method === 'DELETE') {
    requireAdmin();
    csrfCheck();
    $id = (int)$md[1];
    runq('DELETE FROM movies WHERE id = ?', [$id]);
    out(['ok' => true]);
}

// Admin: add download server to a movie
if ($uri === '/api/admin/servers' && $method === 'POST') {
    requireAdmin();
    csrfCheck();
    $b = body();
    $movieId = !empty($b['movie_id']) ? (int)$b['movie_id'] : 0;
    $name = trim((string)($b['name'] ?? ''));
    $url = trim((string)($b['url'] ?? ''));
    if ($movieId <= 0 || !one('SELECT id FROM movies WHERE id = ?', [$movieId])) {
        out(['error' => 'Valid movie is required.'], 400);
    }
    if ($name === '' || $url === '') {
        out(['error' => 'Server name and URL are required.'], 400);
    }
    if (!preg_match('#^https?://#i', $url)) {
        out(['error' => 'URL must start with http:// or https://.'], 400);
    }
    $max = (int)(one('SELECT COALESCE(MAX(sort_order),0) FROM download_servers WHERE movie_id = ?', [$movieId])['MAX(sort_order)'] ?? 0);
    runq(
        'INSERT INTO download_servers (movie_id, name, url, is_active, sort_order) VALUES (?,?,?,1,?)',
        [$movieId, $name, $url, $max + 1]
    );
    $sid = (int)db()->lastInsertId();
    out(['ok' => true, 'server' => ['id' => $sid, 'movie_id' => $movieId, 'name' => $name, 'url' => $url, 'is_active' => 1, 'sort_order' => $max + 1]], 201);
}

// Admin: delete download server
if (preg_match('#^/api/admin/servers/(\d+)$#', $uri, $ms) && $method === 'DELETE') {
    requireAdmin();
    csrfCheck();
    $id = (int)$ms[1];
    runq('DELETE FROM download_servers WHERE id = ?', [$id]);
    out(['ok' => true]);
}

// Admin: settings
if ($uri === '/api/admin/settings' && $method === 'GET') {
    requireAdmin();
    $list = rows('SELECT setting_key, setting_value FROM settings ORDER BY setting_key');
    out(array_combine(array_column($list, 'setting_key'), array_column($list, 'setting_value')));
}

if ($uri === '/api/admin/settings' && $method === 'PATCH') {
    requireAdmin();
    csrfCheck();
    $b = body();
    $domain = trim((string)($b['site_domain'] ?? ''));
    if ($domain !== '' && !preg_match('#^https?://#i', $domain)) {
        out(['error' => 'Domain must start with http:// or https://.'], 400);
    }
    runq('INSERT INTO settings (setting_key, setting_value) VALUES (?,?) ON DUPLICATE KEY UPDATE setting_value = VALUES(setting_value), updated_at = NOW()', ['site_domain', $domain]);
    out(['ok' => true, 'site_domain' => $domain]);
}

// ---------------------------------------------------------------------------
// 404
// ---------------------------------------------------------------------------
http_response_code(404);
if (str_starts_with($uri, '/api/')) {
    out(['error' => 'Not found.'], 404);
}
$content = '<div class="state-box"><h2>Page not found</h2><p>The page you are looking for does not exist.</p><a href="/" class="btn">Return to homepage</a></div>';
renderPage('Page not found - SHAGGY DOWNLOAD HUB', $content, ['title' => 'Page not found - SHAGGY DOWNLOAD HUB']);
exit;
