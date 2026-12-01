<?php
// ============================================================
// recuperar.php — Recuperación de contraseña con código por WhatsApp.
//
//   POST {accion:"solicitar", email}
//        -> genera un código de 6 dígitos (vence en 10 min), lo envía al celular
//           registrado por WhatsApp y SIEMPRE responde lo mismo, exista o no el
//           correo (así nadie puede averiguar qué correos están registrados).
//   POST {accion:"confirmar", email, codigo, password}
//        -> si el código es correcto y no venció, cambia la contraseña.
//
// Seguridad: el código se guarda cifrado (hash), máx. 5 intentos por código,
// máx. 3 solicitudes cada 15 min por usuario, y límites por sesión.
//
// WHATSAPP_MODO=simulado: el mensaje queda en la tabla `notificaciones`
// (pestaña WhatsApp del panel admin). RECUPERACION_DEMO=true además devuelve el
// código en la respuesta: SOLO para la exposición, nunca en producción.
// ============================================================
require 'config.php';

const REC_MINUTOS_VIDA    = 10;
const REC_MAX_INTENTOS    = 5;
const REC_MAX_SOLICITUDES = 3;    // por usuario cada 15 minutos

function rec_error(int $code, string $msg): void {
    http_response_code($code);
    echo json_encode(['error' => $msg]);
    exit;
}

/** Límite por sesión: $max acciones cada 15 minutos para la clave de sesión $k. */
function rec_limite_sesion(string $k, int $max): void {
    $ahora = time();
    $_SESSION[$k] = array_values(array_filter($_SESSION[$k] ?? [], fn($t) => $t > $ahora - 900));
    if (count($_SESSION[$k]) >= $max) {
        rec_error(429, 'Demasiados intentos. Espera unos minutos e inténtalo de nuevo.');
    }
    $_SESSION[$k][] = $ahora;
}

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') rec_error(405, 'Método no permitido.');

$data   = leer_json_body();
$accion = $data['accion'] ?? '';
$email  = trim((string)($data['email'] ?? ''));
if (!filter_var($email, FILTER_VALIDATE_EMAIL)) rec_error(400, 'Ingresa un correo válido.');

// ------------------------------------------------------------
if ($accion === 'solicitar') {
    rec_limite_sesion('rec_solicitudes', 5);

    $mensaje = 'Si el correo está registrado y tiene un celular asociado, te enviamos un código de 6 dígitos por WhatsApp. Vence en ' . REC_MINUTOS_VIDA . ' minutos.';
    $respuesta = ['success' => true, 'mensaje' => $mensaje];

    // Limpieza de códigos viejos (más de 1 día)
    $pdo->exec('DELETE FROM recuperaciones_clave WHERE fecha < (NOW() - INTERVAL 1 DAY)');

    $st = $pdo->prepare('SELECT id_usuario, nombre, telefono FROM usuarios WHERE email = ?');
    $st->execute([$email]);
    $u = $st->fetch();
    $tel = $u ? normalizar_telefono($u['telefono']) : null;

    if (!$u || $tel === null) {
        password_hash('relleno-de-tiempo', PASSWORD_DEFAULT);   // mismo tiempo de respuesta que un correo válido
        echo json_encode($respuesta);
        exit;
    }

    // Límite por usuario (aunque el atacante cambie de sesión)
    $st = $pdo->prepare('SELECT COUNT(*) FROM recuperaciones_clave WHERE id_usuario = ? AND fecha >= (NOW() - INTERVAL 15 MINUTE)');
    $st->execute([$u['id_usuario']]);
    if ((int)$st->fetchColumn() >= REC_MAX_SOLICITUDES) {
        echo json_encode($respuesta);   // misma respuesta: no revelamos nada
        exit;
    }

    $codigo = str_pad((string)random_int(0, 999999), 6, '0', STR_PAD_LEFT);

    $pdo->prepare('UPDATE recuperaciones_clave SET usado = 1 WHERE id_usuario = ?')->execute([$u['id_usuario']]);   // anula códigos anteriores
    $pdo->prepare('INSERT INTO recuperaciones_clave (id_usuario, codigo_hash, expira) VALUES (?, ?, NOW() + INTERVAL ' . REC_MINUTOS_VIDA . ' MINUTE)')
        ->execute([$u['id_usuario'], password_hash($codigo, PASSWORD_DEFAULT)]);

    enviar_whatsapp($pdo, null, $u['telefono'], 'recuperar_clave', [$u['nombre'], $codigo]);

    $modo = strtolower((string)env('WHATSAPP_MODO', 'simulado'));
    if (env_bool('RECUPERACION_DEMO', false) && $modo !== 'cloud') {
        $respuesta['codigo_demo'] = $codigo;   // SOLO demo
    }
    echo json_encode($respuesta);
    exit;
}

// ------------------------------------------------------------
if ($accion === 'confirmar') {
    rec_limite_sesion('rec_confirmaciones', 10);

    $codigo   = preg_replace('/\D+/', '', (string)($data['codigo'] ?? ''));
    $password = (string)($data['password'] ?? '');
    if (strlen($codigo) !== 6) rec_error(400, 'El código tiene 6 dígitos.');
    if (strlen($password) < 6) rec_error(400, 'La nueva contraseña debe tener al menos 6 caracteres.');

    $generico = 'Código incorrecto o vencido. Solicita uno nuevo.';

    $st = $pdo->prepare('SELECT id_usuario FROM usuarios WHERE email = ?');
    $st->execute([$email]);
    $u = $st->fetch();
    if (!$u) { password_verify($codigo, password_hash('relleno', PASSWORD_DEFAULT)); rec_error(400, $generico); }

    $st = $pdo->prepare('SELECT id_recuperacion, codigo_hash, intentos FROM recuperaciones_clave
                         WHERE id_usuario = ? AND usado = 0 AND expira > NOW()
                         ORDER BY id_recuperacion DESC LIMIT 1');
    $st->execute([$u['id_usuario']]);
    $rec = $st->fetch();
    if (!$rec) rec_error(400, $generico);

    if (!password_verify($codigo, $rec['codigo_hash'])) {
        $intentos = (int)$rec['intentos'] + 1;
        $pdo->prepare('UPDATE recuperaciones_clave SET intentos = ?, usado = ? WHERE id_recuperacion = ?')
            ->execute([$intentos, $intentos >= REC_MAX_INTENTOS ? 1 : 0, $rec['id_recuperacion']]);
        rec_error(400, $intentos >= REC_MAX_INTENTOS ? 'Demasiados intentos fallidos. Solicita un código nuevo.' : $generico);
    }

    $pdo->beginTransaction();
    $pdo->prepare('UPDATE usuarios SET password_hash = ? WHERE id_usuario = ?')
        ->execute([password_hash($password, PASSWORD_DEFAULT), $u['id_usuario']]);
    $pdo->prepare('UPDATE recuperaciones_clave SET usado = 1 WHERE id_usuario = ?')->execute([$u['id_usuario']]);
    $pdo->commit();

    echo json_encode(['success' => true, 'mensaje' => 'Contraseña actualizada. Ya puedes iniciar sesión.']);
    exit;
}

rec_error(400, 'Acción desconocida.');
