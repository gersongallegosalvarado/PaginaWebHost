<?php
// ============================================================
// lib/whatsapp.php — Notificaciones por WhatsApp (Meta Cloud API)
//
// Los mensajes que inicia el negocio DEBEN usar plantillas aprobadas por Meta
// (ver DEPLOY.md, sección "WhatsApp"). Plantillas que usa el sistema:
//
//   pedido_confirmado   {{1}} nombre  {{2}} código  {{3}} total
//   pedido_estado       {{1}} nombre  {{2}} código  {{3}} estado
//   pedido_nuevo_admin  {{1}} código  {{2}} cliente {{3}} total {{4}} pago
//   recuperar_clave     {{1}} nombre  {{2}} código de 6 dígitos
//
// WHATSAPP_MODO=simulado -> no envía nada; deja el mensaje en `notificaciones`.
// ============================================================

function whatsapp_texto(string $plantilla, array $vars): string {
    switch ($plantilla) {
        case 'pedido_confirmado':
            return "Hola {$vars[0]}, recibimos tu pedido {$vars[1]} por S/. {$vars[2]}. ¡Gracias por elegir MegaPizza!";
        case 'pedido_estado':
            return "Hola {$vars[0]}, tu pedido {$vars[1]} ahora está: {$vars[2]}.";
        case 'pedido_nuevo_admin':
            return "Nuevo pedido {$vars[0]} de {$vars[1]} por S/. {$vars[2]} (pago: {$vars[3]}).";
        case 'recuperar_clave':
            return "Hola {$vars[0]}, tu código para recuperar tu contraseña de MegaPizza es {$vars[1]}. Vence en 10 minutos. Si no lo pediste, ignora este mensaje.";
    }
    return implode(' ', $vars);
}

function whatsapp_log(PDO $pdo, ?int $id_pedido, string $destino, string $plantilla, string $estado, string $detalle): void {
    try {
        $pdo->prepare('INSERT INTO notificaciones (id_pedido, destino, plantilla, estado, detalle) VALUES (?,?,?,?,?)')
            ->execute([$id_pedido, $destino, $plantilla, $estado, mb_substr($detalle, 0, 2000)]);
    } catch (Throwable $e) {
        error_log('MegaPizza notificaciones log: ' . $e->getMessage());
    }
}

/** Envía (o simula) una plantilla. Nunca lanza excepción: un fallo de WhatsApp no debe romper un pedido. */
function enviar_whatsapp(PDO $pdo, ?int $id_pedido, ?string $telefono, string $plantilla, array $vars): bool {
    $to = normalizar_telefono($telefono);
    if ($to === null) return false;

    $modo = strtolower((string)env('WHATSAPP_MODO', 'simulado'));
    if ($modo !== 'cloud') {
        whatsapp_log($pdo, $id_pedido, $to, $plantilla, 'simulado', whatsapp_texto($plantilla, $vars));
        return true;
    }

    $token = (string)env('WHATSAPP_TOKEN', '');
    $phone = (string)env('WHATSAPP_PHONE_ID', '');
    if ($token === '' || $phone === '') {
        whatsapp_log($pdo, $id_pedido, $to, $plantilla, 'error', 'Falta WHATSAPP_TOKEN o WHATSAPP_PHONE_ID');
        return false;
    }

    $params = array_map(fn($v) => ['type' => 'text', 'text' => (string)$v], $vars);
    $body = [
        'messaging_product' => 'whatsapp',
        'to'   => $to,
        'type' => 'template',
        'template' => [
            'name'     => $plantilla,
            'language' => ['code' => (string)env('WHATSAPP_IDIOMA', 'es')],
            'components' => [['type' => 'body', 'parameters' => $params]],
        ],
    ];

    $ch = curl_init("https://graph.facebook.com/v21.0/$phone/messages");
    curl_setopt_array($ch, [
        CURLOPT_POST           => true,
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_TIMEOUT        => 10,
        CURLOPT_HTTPHEADER     => ['Content-Type: application/json', 'Authorization: Bearer ' . $token],
        CURLOPT_POSTFIELDS     => json_encode($body),
    ]);
    $resp = curl_exec($ch);
    $http = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);

    $ok = $resp !== false && $http >= 200 && $http < 300;
    whatsapp_log($pdo, $id_pedido, $to, $plantilla, $ok ? 'enviado' : 'error', $ok ? 'HTTP ' . $http : (string)$resp);
    return $ok;
}

const ETIQUETAS_ESTADO = [
    'recibido' => 'Recibido', 'preparacion' => 'En preparación', 'camino' => 'En camino',
    'entregado' => 'Entregado', 'cancelado' => 'Cancelado',
];
