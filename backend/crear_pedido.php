<?php
require 'config.php';
$id_usuario = requerir_sesion();

$data = leer_json_body();
$codigo_metodo = $data['metodo_pago'] ?? '';
$items = $data['items'] ?? [];
$token_pago = trim((string)($data['token_pago'] ?? ''));   // tarjeta / yape (Culqi)
$ref_manual = trim((string)($data['referencia_pago'] ?? '')); // Plin: nro. de operación

if ($codigo_metodo === '' || empty($items) || !is_array($items)) {
    http_response_code(400);
    echo json_encode(['error' => 'Faltan datos del pedido (carrito vacío o método de pago no elegido).']);
    exit;
}

$stmt = $pdo->prepare('SELECT id_metodo FROM metodos_pago WHERE codigo = ?');
$stmt->execute([$codigo_metodo]);
$metodo = $stmt->fetch();
if (!$metodo) {
    http_response_code(400);
    echo json_encode(['error' => 'Método de pago inválido.']);
    exit;
}

$stmt = $pdo->prepare('SELECT nombre, email, telefono FROM usuarios WHERE id_usuario = ?');
$stmt->execute([$id_usuario]);
$usuario = $stmt->fetch();

// ------------------------------------------------------------
// 1. Recalcular TODO el precio en el servidor (nunca confiar en el
//    precio que manda el navegador: con pagos reales es obligatorio).
// ------------------------------------------------------------
$stProd   = $pdo->prepare('SELECT id_producto, nombre, tipo, precio_unico FROM productos WHERE codigo = ? AND activo = 1');
$stPrecio = $pdo->prepare('SELECT precio FROM producto_precios WHERE id_producto = ? AND opcion = ?');
$stCasco  = $pdo->prepare('SELECT id_casco, precio_adicional FROM cascos_relleno WHERE codigo = ?');
$stIng    = $pdo->prepare('SELECT id_ingrediente, precio_adicional FROM ingredientes_extra WHERE codigo = ?');

$lineas = [];
$total = 0.0;
foreach ($items as $it) {
    $stProd->execute([$it['producto_codigo'] ?? '']);
    $prod = $stProd->fetch();
    if (!$prod) {
        http_response_code(400);
        echo json_encode(['error' => 'Producto no disponible: ' . ($it['producto_codigo'] ?? '?')]);
        exit;
    }

    if ($prod['precio_unico'] !== null) {
        $base = (float)$prod['precio_unico'];
        $opcion = 'Único';
    } else {
        $opcion = (string)($it['opcion'] ?? '');
        $stPrecio->execute([$prod['id_producto'], $opcion]);
        $p = $stPrecio->fetch();
        if (!$p) {
            http_response_code(400);
            echo json_encode(['error' => "Opción inválida para {$prod['nombre']}."]);
            exit;
        }
        $base = (float)$p['precio'];
    }

    $id_casco = null; $precio_casco = 0.0; $extras = [];
    if ($prod['tipo'] === 'pizza') {   // casco e ingredientes solo aplican a pizzas
        if (!empty($it['casco_codigo'])) {
            $stCasco->execute([$it['casco_codigo']]);
            if ($c = $stCasco->fetch()) { $id_casco = (int)$c['id_casco']; $precio_casco = (float)$c['precio_adicional']; }
        }
        foreach (array_unique($it['extras_codigos'] ?? []) as $cod) {
            $stIng->execute([$cod]);
            if ($ing = $stIng->fetch()) { $extras[] = (int)$ing['id_ingrediente']; $precio_casco += (float)$ing['precio_adicional']; }
        }
    }
    $precio = round($base + $precio_casco, 2);
    $total += $precio;
    $lineas[] = ['id_producto' => $prod['id_producto'], 'id_casco' => $id_casco, 'opcion' => $opcion, 'precio' => $precio, 'extras' => $extras];
}
$total = round($total, 2);

// ------------------------------------------------------------
// 2. Pago según método
// ------------------------------------------------------------
$estado_pago = 'pendiente';
$referencia = null;

if ($codigo_metodo === 'tarjeta' || $codigo_metodo === 'yape') {
    if ($token_pago === '') {
        http_response_code(400);
        echo json_encode(['error' => 'Falta completar el pago con ' . ($codigo_metodo === 'yape' ? 'Yape' : 'tarjeta') . '.']);
        exit;
    }
    // Yape solo con token de Yape, tarjeta solo con token de tarjeta
    $esYape = strpos($token_pago, 'ype_') === 0 || strpos($token_pago, 'sim_yape') === 0;
    if (($codigo_metodo === 'yape') !== $esYape) {
        http_response_code(400);
        echo json_encode(['error' => 'El método de pago no coincide con el token enviado.']);
        exit;
    }
    $cobro = cobrar_con_token($token_pago, $total, $usuario['email'], 'Pedido MegaPizza');
    if (!$cobro['ok']) {
        http_response_code(402);
        echo json_encode(['error' => $cobro['error']]);
        exit;
    }
    $estado_pago = 'pagado';
    $referencia = $cobro['referencia'];
} elseif ($codigo_metodo === 'plin') {
    if (strlen($ref_manual) < 4) {
        http_response_code(400);
        echo json_encode(['error' => 'Ingresa el número de operación de tu pago Plin.']);
        exit;
    }
    $referencia = mb_substr($ref_manual, 0, 40);   // el personal lo verifica en el panel
}
// efectivo: se cobra contra entrega -> pendiente

// ------------------------------------------------------------
// 3. Guardar el pedido
// ------------------------------------------------------------
$codigo_pedido = 'PED-' . strtoupper(substr(uniqid(), -6));

try {
    $pdo->beginTransaction();
    $pdo->prepare('INSERT INTO pedidos (codigo_pedido, id_usuario, id_metodo, total, estado, estado_pago, referencia_pago) VALUES (?, ?, ?, ?, "recibido", ?, ?)')
        ->execute([$codigo_pedido, $id_usuario, $metodo['id_metodo'], $total, $estado_pago, $referencia]);
    $id_pedido = (int)$pdo->lastInsertId();

    $stDet = $pdo->prepare('INSERT INTO detalle_pedido (id_pedido, id_producto, id_casco, opcion_tamano, precio_unitario) VALUES (?, ?, ?, ?, ?)');
    $stExt = $pdo->prepare('INSERT INTO detalle_extra (id_detalle, id_ingrediente) VALUES (?, ?)');
    foreach ($lineas as $l) {
        $stDet->execute([$id_pedido, $l['id_producto'], $l['id_casco'], $l['opcion'], $l['precio']]);
        $id_det = (int)$pdo->lastInsertId();
        foreach ($l['extras'] as $id_ing) $stExt->execute([$id_det, $id_ing]);
    }
    $pdo->commit();
} catch (Throwable $e) {
    if ($pdo->inTransaction()) $pdo->rollBack();
    // Si ya se cobró y falló el guardado, queda registro para reembolsar manualmente.
    error_log("MegaPizza CRITICO: pedido no guardado. pago=$estado_pago ref=$referencia total=$total: " . $e->getMessage());
    http_response_code(500);
    echo json_encode(['error' => 'No se pudo registrar el pedido. Si se te cobró, contáctanos con tu comprobante: ' . ($referencia ?? 'sin pago')]);
    exit;
}

// ------------------------------------------------------------
// 4. Notificaciones por WhatsApp (no bloquean el pedido si fallan)
// ------------------------------------------------------------
$totalTxt = number_format($total, 2, '.', '');
enviar_whatsapp($pdo, $id_pedido, $usuario['telefono'], 'pedido_confirmado', [$usuario['nombre'], $codigo_pedido, $totalTxt]);
enviar_whatsapp($pdo, $id_pedido, env('WHATSAPP_ADMIN', ''), 'pedido_nuevo_admin', [$codigo_pedido, $usuario['nombre'], $totalTxt, $codigo_metodo . ' / ' . $estado_pago]);

echo json_encode(['success' => true, 'codigo_pedido' => $codigo_pedido, 'total' => $total, 'estado_pago' => $estado_pago]);
