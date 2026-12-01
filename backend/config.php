<?php
// ============================================================
// config.php — Conexión a la base de datos + configuración general.
//
// Toda la configuración sensible vive en backend/.env (ver .env.example).
// Si no existe .env se usan valores de desarrollo local (XAMPP).
// ============================================================

// ---------- Lectura de .env ----------
function cargar_env(string $ruta): array {
    $vars = [];
    if (!is_file($ruta)) return $vars;
    foreach (file($ruta, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) as $linea) {
        $linea = trim($linea);
        if ($linea === '' || $linea[0] === '#' || strpos($linea, '=') === false) continue;
        [$k, $v] = explode('=', $linea, 2);
        $vars[trim($k)] = trim($v, " \t\"'");
    }
    return $vars;
}
$ENV = cargar_env(__DIR__ . '/.env');

function env(string $clave, $defecto = '') {
    global $ENV;
    if (isset($ENV[$clave])) return $ENV[$clave];
    $v = getenv($clave);
    return $v === false ? $defecto : $v;
}
function env_bool(string $clave, bool $defecto = false): bool {
    $v = strtolower((string)env($clave, $defecto ? 'true' : 'false'));
    return in_array($v, ['1', 'true', 'si', 'sí', 'yes'], true);
}

// ---------- CORS ----------
// Mismo dominio (lo normal): no hace falta nada. Si SITE_URL está definido,
// solo se acepta ese origen. Sin SITE_URL (desarrollo) se refleja el origen.
$origen = $_SERVER['HTTP_ORIGIN'] ?? '';
$site = rtrim((string)env('SITE_URL', ''), '/');
if ($origen !== '' && ($site === '' || $origen === $site)) {
    header('Access-Control-Allow-Origin: ' . $origen);
    header('Access-Control-Allow-Credentials: true');
    header('Access-Control-Allow-Headers: Content-Type');
    header('Vary: Origin');
}
header('Content-Type: application/json; charset=utf-8');
header('X-Content-Type-Options: nosniff');
if (($_SERVER['REQUEST_METHOD'] ?? '') === 'OPTIONS') { http_response_code(204); exit; }

// ---------- Sesión ----------
session_set_cookie_params([
    'httponly' => true,
    'secure'   => env_bool('HTTPS', false),
    'samesite' => 'Lax',
]);
if (PHP_SAPI !== 'cli') session_start();

// ---------- Base de datos ----------
$DB_HOST = env('DB_HOST', 'localhost');
$DB_NAME = env('DB_NAME', 'megapizza');
$DB_USER = env('DB_USER', 'megapizza_user');
$DB_PASS = env('DB_PASS', 'clave123');

$dsn = "mysql:host=$DB_HOST;dbname=$DB_NAME;charset=utf8mb4";
$options = [
    PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
    PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
    PDO::ATTR_EMULATE_PREPARES   => false,
];

try {
    $pdo = new PDO($dsn, $DB_USER, $DB_PASS, $options);
} catch (PDOException $e) {
    error_log('MegaPizza DB: ' . $e->getMessage());
    http_response_code(500);
    echo json_encode(['error' => 'No se pudo conectar a la base de datos. Verifica que MySQL esté encendido, que importaste megapizza_bd.sql y que backend/.env tenga los datos correctos.']);
    exit;
}

// ---------- Utilidades ----------
function leer_json_body(): array {
    $data = json_decode(file_get_contents('php://input'), true);
    return is_array($data) ? $data : [];
}

function requerir_sesion(): int {
    if (!isset($_SESSION['id_usuario'])) {
        http_response_code(401);
        echo json_encode(['error' => 'Debes iniciar sesión.']);
        exit;
    }
    return (int)$_SESSION['id_usuario'];
}

// Solo usuarios con rol 'admin'. Se consulta la BD (no se confía solo en la sesión).
function requerir_admin(PDO $pdo): int {
    $id = requerir_sesion();
    $st = $pdo->prepare('SELECT rol FROM usuarios WHERE id_usuario = ?');
    $st->execute([$id]);
    $u = $st->fetch();
    if (!$u || $u['rol'] !== 'admin') {
        http_response_code(403);
        echo json_encode(['error' => 'Acceso restringido al personal.']);
        exit;
    }
    return $id;
}

// Normaliza un celular peruano a formato internacional sin '+': 51XXXXXXXXX
function normalizar_telefono(?string $tel): ?string {
    $d = preg_replace('/\D+/', '', (string)$tel);
    if (strlen($d) === 9 && $d[0] === '9') return '51' . $d;
    if (strlen($d) === 11 && substr($d, 0, 2) === '51' && $d[2] === '9') return $d;
    return null;
}

require_once __DIR__ . '/lib/whatsapp.php';
require_once __DIR__ . '/lib/culqi.php';
