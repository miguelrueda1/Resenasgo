<?php
declare(strict_types=1);

define('APP_DIR', dirname(__DIR__));
define('APP_NOMBRE', 'ReseñasGO');
define('APP_VERSION', '1.0');

if (!is_file(APP_DIR . '/config.php')) {
    http_response_code(500);
    exit('Falta config.php. Copia config.sample.php como config.php y llena tus datos.');
}
$GLOBALS['CFG'] = require APP_DIR . '/config.php';
date_default_timezone_set($GLOBALS['CFG']['timezone'] ?? 'America/Bogota');
mb_internal_encoding('UTF-8');

if (PHP_SAPI !== 'cli' && session_status() === PHP_SESSION_NONE && empty($SIN_SESION)) {
    session_name('resenasgo');
    session_set_cookie_params(['httponly' => true, 'samesite' => 'Lax', 'secure' => !empty($_SERVER['HTTPS'])]);
    session_start();
}

require_once __DIR__ . '/google.php';
require_once __DIR__ . '/openai.php';
require_once __DIR__ . '/mailer.php';
require_once __DIR__ . '/layout.php';
require_once __DIR__ . '/procesos.php';

function cfg(string $k, $def = null)
{
    return $GLOBALS['CFG'][$k] ?? $def;
}

function db(): PDO
{
    static $pdo = null;
    if ($pdo === null) {
        $pdo = new PDO(
            'mysql:host=' . cfg('db_host') . ';dbname=' . cfg('db_name') . ';charset=utf8mb4',
            (string)cfg('db_user'),
            (string)cfg('db_pass'),
            [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC]
        );
        $pdo->exec("SET time_zone = '" . date('P') . "'");
    }
    return $pdo;
}

function q(string $sql, array $p = []): PDOStatement
{
    $s = db()->prepare($sql);
    $s->execute($p);
    return $s;
}

function e($s): string
{
    return htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8');
}

function url(string $path = ''): string
{
    return rtrim((string)cfg('app_url'), '/') . '/' . ltrim($path, '/');
}

function redirect(string $to): void
{
    header('Location: ' . $to);
    exit;
}

function csrf_token(): string
{
    if (empty($_SESSION['csrf'])) {
        $_SESSION['csrf'] = bin2hex(random_bytes(16));
    }
    return $_SESSION['csrf'];
}

function csrf_field(): string
{
    return '<input type="hidden" name="csrf" value="' . csrf_token() . '">';
}

function csrf_check(): void
{
    if (!hash_equals($_SESSION['csrf'] ?? 'x', (string)($_POST['csrf'] ?? ''))) {
        http_response_code(400);
        exit('La sesión expiró. Vuelve atrás y recarga la página.');
    }
}

function require_login(): void
{
    if (empty($_SESSION['uid'])) {
        redirect(url('login.php'));
    }
}

function flash(?string $msg = null, string $tipo = 'ok')
{
    if ($msg !== null) {
        $_SESSION['flash'][] = [$tipo, $msg];
        return null;
    }
    $f = $_SESSION['flash'] ?? [];
    unset($_SESSION['flash']);
    return $f;
}

function ajuste_get(string $k, $def = null)
{
    $r = q('SELECT valor FROM ajustes WHERE clave = ?', [$k])->fetchColumn();
    return $r === false ? $def : $r;
}

function ajuste_set(string $k, $v): void
{
    q('INSERT INTO ajustes (clave, valor) VALUES (?, ?) ON DUPLICATE KEY UPDATE valor = VALUES(valor)', [$k, $v]);
}

function log_evento(string $tipo, string $msg, ?int $cid = null): void
{
    try {
        q('INSERT INTO eventos (cliente_id, tipo, mensaje) VALUES (?, ?, ?)', [$cid, $tipo, mb_substr($msg, 0, 2000)]);
    } catch (Throwable $t) {
        error_log('ReseñasGO log: ' . $t->getMessage());
    }
}

function cliente_por_id(int $id): ?array
{
    $c = q('SELECT * FROM clientes WHERE id = ?', [$id])->fetch();
    return $c ?: null;
}

function cliente_por_slug(string $slug): ?array
{
    $c = q('SELECT * FROM clientes WHERE slug = ? AND activo = 1', [$slug])->fetch();
    return $c ?: null;
}

function slugify(string $s): string
{
    $s = mb_strtolower(trim($s));
    $s = strtr($s, ['á' => 'a', 'é' => 'e', 'í' => 'i', 'ó' => 'o', 'ú' => 'u', 'ü' => 'u', 'ñ' => 'n']);
    $s = preg_replace('~[^a-z0-9]+~', '-', $s);
    $s = trim((string)$s, '-');
    return $s !== '' ? substr($s, 0, 80) : 'cliente';
}

function estrellas_html(int $n): string
{
    $n = max(0, min(5, $n));
    return '<span class="stars" title="' . $n . ' de 5">' . str_repeat('★', $n) . '<span class="off">' . str_repeat('★', 5 - $n) . '</span></span>';
}

function url_resena_google(array $c): ?string
{
    if (empty($c['place_id'])) {
        return null;
    }
    return 'https://search.google.com/local/writereview?placeid=' . rawurlencode($c['place_id']);
}

function url_publica(array $c, string $origen = 'link'): string
{
    return url('r.php?c=' . rawurlencode($c['slug']) . '&o=' . rawurlencode($origen));
}

function plantilla(string $txt, array $vars): string
{
    $rep = [];
    foreach ($vars as $k => $v) {
        $rep['{' . $k . '}'] = (string)$v;
    }
    return strtr($txt, $rep);
}

function mensaje_invitacion_defecto(): string
{
    return "Hola {nombre},\n\nGracias por visitarnos en {negocio}. Nos encantaría saber cómo te fue.\n\nTu opinión en Google ayuda a otras personas a encontrarnos y a nosotros a mejorar. Toma menos de un minuto.";
}

function tono_defecto(): string
{
    return 'Cercano, amable y profesional. Tuteamos al cliente.';
}

/** Petición HTTP con cURL. Devuelve [codigo, json decodificado o null, cuerpo crudo]. */
function http_json(string $method, string $url, array $headers = [], ?string $body = null, int $timeout = 40): array
{
    $ch = curl_init($url);
    curl_setopt_array($ch, [
        CURLOPT_CUSTOMREQUEST  => $method,
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_HTTPHEADER     => $headers,
        CURLOPT_TIMEOUT        => $timeout,
        CURLOPT_CONNECTTIMEOUT => 15,
    ]);
    if ($body !== null) {
        curl_setopt($ch, CURLOPT_POSTFIELDS, $body);
    }
    $raw = curl_exec($ch);
    if ($raw === false) {
        $err = curl_error($ch);
        curl_close($ch);
        throw new RuntimeException('Error de conexión: ' . $err);
    }
    $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);
    $json = json_decode((string)$raw, true);
    return [$code, is_array($json) ? $json : null, (string)$raw];
}

function fecha_corta(?string $f): string
{
    if (!$f) {
        return '—';
    }
    $t = strtotime($f);
    return $t ? date('d/m/Y H:i', $t) : '—';
}
