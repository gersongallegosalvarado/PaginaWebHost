<?php
// ============================================================
// lib/culqi.php — Cobros con tarjeta y Yape vía Culqi (https://culqi.com)
//
// Flujo: el navegador tokeniza la tarjeta / Yape con Culqi Checkout (los datos
// sensibles NUNCA pasan por nuestro servidor) y nos manda solo el token.
// Aquí creamos el cargo con la llave SECRETA.
//   token de tarjeta -> tkn_test_... / tkn_live_...
//   token de Yape    -> ype_test_... / ype_live_...
// ============================================================

function pagos_modo(): string {
    return strtolower((string)env('PAGOS_MODO', 'simulado')) === 'culqi' ? 'culqi' : 'simulado';
}

/**
 * Cobra $monto (soles) usando el token. Devuelve:
 *   ['ok' => true,  'referencia' => 'chr_...']
 *   ['ok' => false, 'error' => 'mensaje para el cliente']
 */
function cobrar_con_token(string $token, float $monto, string $email, string $descripcion): array {
    if (pagos_modo() === 'simulado') {
        // Solo para demo: acepta tokens "sim_..." y no mueve dinero.
        if (strpos($token, 'sim_') === 0) {
            return ['ok' => true, 'referencia' => 'SIM-' . strtoupper(substr(md5($token . microtime()), 0, 10))];
        }
        return ['ok' => false, 'error' => 'Pago simulado inválido.'];
    }

    $sk = (string)env('CULQI_SECRET_KEY', '');
    if ($sk === '') {
        error_log('MegaPizza: falta CULQI_SECRET_KEY');
        return ['ok' => false, 'error' => 'El pago en línea no está configurado. Elige otro método.'];
    }
    if (!preg_match('/^(tkn|ype)_(test|live)_[A-Za-z0-9]+$/', $token)) {
        return ['ok' => false, 'error' => 'Token de pago inválido.'];
    }

    $payload = [
        'amount'        => (int)round($monto * 100),   // Culqi usa céntimos
        'currency_code' => 'PEN',
        'email'         => $email,
        'source_id'     => $token,
        'description'   => mb_substr($descripcion, 0, 80),
    ];

    $ch = curl_init('https://api.culqi.com/v2/charges');
    curl_setopt_array($ch, [
        CURLOPT_POST           => true,
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_TIMEOUT        => 30,
        CURLOPT_HTTPHEADER     => ['Content-Type: application/json', 'Authorization: Bearer ' . $sk],
        CURLOPT_POSTFIELDS     => json_encode($payload),
    ]);
    $resp = curl_exec($ch);
    $http = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $err  = curl_error($ch);
    curl_close($ch);

    if ($resp === false) {
        error_log('MegaPizza Culqi curl: ' . $err);
        return ['ok' => false, 'error' => 'No pudimos contactar a la pasarela de pago. Intenta de nuevo.'];
    }
    $data = json_decode($resp, true) ?: [];
    if ($http >= 200 && $http < 300 && ($data['object'] ?? '') === 'charge' && !empty($data['id'])) {
        return ['ok' => true, 'referencia' => $data['id']];
    }
    error_log('MegaPizza Culqi rechazo: ' . $resp);
    $msg = $data['user_message'] ?? $data['merchant_message'] ?? 'El pago fue rechazado.';
    return ['ok' => false, 'error' => $msg];
}
