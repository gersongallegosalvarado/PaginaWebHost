<?php
// ============================================================
// faq.php — Datos para el asistente de preguntas frecuentes (SIN IA).
// GET -> JSON con el menú real (precios, tamaños, cascos, extras), horarios,
//        formas de pago, contacto y si el local está abierto AHORA (hora de Lima).
// El chat del navegador arma las respuestas con estos datos, así que el menú
// siempre está al día con la base de datos y no requiere internet ni pagos.
// ============================================================
require 'config.php';

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'GET') {
    http_response_code(405);
    echo json_encode(['error' => 'Método no permitido.']);
    exit;
}
header('Cache-Control: no-store');

// Horario de atención (igual que horarios.html). 0 = domingo ... 6 = sábado. Horas decimales [inicio, fin).
const FAQ_TURNOS = [
    0 => [],
    1 => [[10, 13], [15, 22]],
    2 => [[10, 13], [15, 22]],
    3 => [[10, 13], [15, 22]],
    4 => [[10, 13], [15, 22]],
    5 => [[10, 13], [15, 23]],
    6 => [[12, 14], [16, 23]],
];
const FAQ_DIAS = ['domingo', 'lunes', 'martes', 'miércoles', 'jueves', 'viernes', 'sábado'];

function faq_hora(float $h): string {
    $ent = (int)floor($h);
    $min = (int)round(($h - $ent) * 60);
    return sprintf('%d:%02d %s', $ent % 12 === 0 ? 12 : $ent % 12, $min, $ent < 12 ? 'AM' : 'PM');
}

/** Estado actual del local según la hora de Lima. */
function faq_estado(?DateTime $ahora = null): array {
    $ahora = $ahora ?? new DateTime('now', new DateTimeZone('America/Lima'));
    $dia = (int)$ahora->format('w');
    $t = (int)$ahora->format('G') + (int)$ahora->format('i') / 60;
    foreach (FAQ_TURNOS[$dia] as [$ini, $fin]) {
        if ($t >= $ini && $t < $fin) {
            return ['abierto' => true, 'mensaje' => 'Estamos abiertos ahora, atendemos hasta las ' . faq_hora($fin) . '.'];
        }
    }
    for ($i = 0; $i < 8; $i++) {                       // próxima apertura
        $d = ($dia + $i) % 7;
        foreach (FAQ_TURNOS[$d] as [$ini]) {
            if ($i > 0 || $ini > $t) {
                $cuando = $i === 0 ? 'hoy' : ($i === 1 ? 'mañana' : 'el ' . FAQ_DIAS[$d]);
                return ['abierto' => false, 'mensaje' => 'Ahora estamos cerrados. Volvemos ' . $cuando . ' a las ' . faq_hora($ini) . '.'];
            }
        }
    }
    return ['abierto' => false, 'mensaje' => 'Ahora estamos cerrados.'];
}

try {
    $titulos = ['clasicas' => 'Pizzas clásicas', 'especiales' => 'Pizzas especiales', 'pastas' => 'Pastas',
                'promociones' => 'Promociones', 'bebidas' => 'Bebidas'];

    $precios = [];
    foreach ($pdo->query('SELECT id_producto, opcion, precio FROM producto_precios ORDER BY id_precio')->fetchAll() as $r) {
        $precios[$r['id_producto']][] = ['opcion' => $r['opcion'], 'precio' => (float)$r['precio']];
    }
    $porCat = [];
    foreach ($pdo->query('SELECT id_producto, nombre, categoria, tipo, precio_unico FROM productos WHERE activo = 1 ORDER BY id_producto')->fetchAll() as $p) {
        $lista = $p['precio_unico'] !== null
            ? [['opcion' => null, 'precio' => (float)$p['precio_unico']]]
            : ($precios[$p['id_producto']] ?? []);
        $porCat[$p['categoria']][] = ['nombre' => $p['nombre'], 'tipo' => $p['tipo'], 'precios' => $lista];
    }
    $menu = [];
    foreach ($titulos as $cat => $titulo) {
        if (!empty($porCat[$cat])) $menu[] = ['categoria' => $cat, 'titulo' => $titulo, 'items' => $porCat[$cat]];
    }

    $cascos = $pdo->query('SELECT nombre, precio_adicional AS extra FROM cascos_relleno')->fetchAll();
    $extras = $pdo->query('SELECT nombre, precio_adicional AS extra FROM ingredientes_extra')->fetchAll();
    foreach ($cascos as &$c) $c['extra'] = (float)$c['extra'];
    foreach ($extras as &$e) $e['extra'] = (float)$e['extra'];
    unset($c, $e);
} catch (Throwable $e) {
    error_log('MegaPizza faq: ' . $e->getMessage());
    http_response_code(500);
    echo json_encode(['error' => 'No se pudo leer el menú.']);
    exit;
}

echo json_encode([
    'menu'    => $menu,
    'cascos'  => $cascos,
    'extras'  => $extras,
    'horarios' => [
        ['dias' => 'Lunes a jueves', 'texto' => '10:00 AM a 1:00 PM y 3:00 PM a 10:00 PM'],
        ['dias' => 'Viernes',        'texto' => '10:00 AM a 1:00 PM y 3:00 PM a 11:00 PM'],
        ['dias' => 'Sábado',         'texto' => '12:00 PM a 2:00 PM y 4:00 PM a 11:00 PM'],
        ['dias' => 'Domingo',        'texto' => 'Cerrado'],
    ],
    'estado'  => faq_estado(),
    'plin'    => env('PLIN_NUMERO', '927919921'),
    'contacto' => ['telefono' => '927 919 921', 'fijo' => '(01) 505-1111'],
], JSON_UNESCAPED_UNICODE);
