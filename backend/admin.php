<?php
// ============================================================
// admin.php — API del panel de administración (solo rol 'admin').
//   GET  ?accion=resumen                  -> métricas del día
//   GET  ?accion=pedidos[&estado=&desde=] -> lista de pedidos con detalle
//   POST accion=actualizar_pedido         -> {id_pedido, estado?, estado_pago?}
//   GET  ?accion=productos                -> catálogo completo (incl. inactivos)
//   POST accion=actualizar_producto       -> {id_producto, activo?, precio_unico?, precios?{opcion:precio}}
//   GET  ?accion=notificaciones           -> últimas notificaciones de WhatsApp
//   GET  ?accion=reportes[&dias=7|14|30|90] -> datos para los gráficos de ventas
// ============================================================
require 'config.php';
requerir_admin($pdo);

$accion = $_GET['accion'] ?? '';
$body = $_SERVER['REQUEST_METHOD'] === 'POST' ? leer_json_body() : [];
if ($accion === '' && isset($body['accion'])) $accion = $body['accion'];

function fallo(int $code, string $msg) { http_response_code($code); echo json_encode(['error' => $msg]); exit; }

switch ($accion) {

case 'resumen':
    $r = $pdo->query("
        SELECT COUNT(*) AS pedidos_hoy,
               COALESCE(SUM(CASE WHEN estado <> 'cancelado' THEN total END),0) AS ventas_hoy,
               COALESCE(SUM(CASE WHEN estado_pago='pagado' THEN total END),0) AS cobrado_hoy,
               SUM(estado='recibido') AS recibidos, SUM(estado='preparacion') AS en_preparacion,
               SUM(estado='camino') AS en_camino, SUM(estado='entregado') AS entregados,
               SUM(estado='cancelado') AS cancelados
        FROM pedidos WHERE DATE(fecha) = CURDATE()")->fetch();
    $pend = $pdo->query("SELECT COUNT(*) FROM pedidos WHERE estado_pago='pendiente' AND estado<>'cancelado'")->fetchColumn();
    foreach ($r as $k => $v) $r[$k] = $k === 'ventas_hoy' || $k === 'cobrado_hoy' ? (float)$v : (int)$v;
    $r['pagos_por_verificar'] = (int)$pend;
    echo json_encode($r);
    break;

case 'pedidos':
    $where = []; $args = [];
    if (!empty($_GET['estado']) && isset(ETIQUETAS_ESTADO[$_GET['estado']])) { $where[] = 'p.estado = ?'; $args[] = $_GET['estado']; }
    if (!empty($_GET['pago']) && in_array($_GET['pago'], ['pendiente','pagado','fallido','reembolsado'], true)) { $where[] = 'p.estado_pago = ?'; $args[] = $_GET['pago']; }
    if (!empty($_GET['desde']) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $_GET['desde'])) { $where[] = 'DATE(p.fecha) >= ?'; $args[] = $_GET['desde']; }
    $sql = 'SELECT p.id_pedido, p.codigo_pedido, p.fecha, p.total, p.estado, p.estado_pago, p.referencia_pago,
                   mp.codigo AS metodo_pago, u.nombre AS cliente, u.telefono, u.direccion
            FROM pedidos p JOIN metodos_pago mp ON mp.id_metodo = p.id_metodo JOIN usuarios u ON u.id_usuario = p.id_usuario'
         . ($where ? ' WHERE ' . implode(' AND ', $where) : '') . ' ORDER BY p.fecha DESC LIMIT 200';
    $st = $pdo->prepare($sql); $st->execute($args);
    $pedidos = $st->fetchAll();

    $stI = $pdo->prepare('SELECT dp.id_detalle, pr.nombre, dp.opcion_tamano, dp.precio_unitario, cr.nombre AS casco
        FROM detalle_pedido dp JOIN productos pr ON pr.id_producto = dp.id_producto
        LEFT JOIN cascos_relleno cr ON cr.id_casco = dp.id_casco WHERE dp.id_pedido = ?');
    $stE = $pdo->prepare('SELECT ie.nombre FROM detalle_extra de JOIN ingredientes_extra ie ON ie.id_ingrediente = de.id_ingrediente WHERE de.id_detalle = ?');
    foreach ($pedidos as &$p) {
        $stI->execute([$p['id_pedido']]);
        $p['items'] = $stI->fetchAll();
        foreach ($p['items'] as &$it) {
            $stE->execute([$it['id_detalle']]);
            $it['extras'] = array_column($stE->fetchAll(), 'nombre');
            $it['precio_unitario'] = (float)$it['precio_unitario'];
        }
        unset($it);
        $p['total'] = (float)$p['total'];
    }
    unset($p);
    echo json_encode(['pedidos' => $pedidos]);
    break;

case 'actualizar_pedido':
    $id = (int)($body['id_pedido'] ?? 0);
    $st = $pdo->prepare('SELECT p.*, u.nombre AS cliente, u.telefono FROM pedidos p JOIN usuarios u ON u.id_usuario = p.id_usuario WHERE p.id_pedido = ?');
    $st->execute([$id]);
    $ped = $st->fetch();
    if (!$ped) fallo(404, 'Pedido no encontrado.');

    $nuevoEstado = $body['estado'] ?? null;
    $nuevoPago   = $body['estado_pago'] ?? null;
    if ($nuevoEstado !== null && !isset(ETIQUETAS_ESTADO[$nuevoEstado])) fallo(400, 'Estado inválido.');
    if ($nuevoPago !== null && !in_array($nuevoPago, ['pendiente','pagado','fallido','reembolsado'], true)) fallo(400, 'Estado de pago inválido.');

    $pdo->prepare('UPDATE pedidos SET estado = COALESCE(?, estado), estado_pago = COALESCE(?, estado_pago) WHERE id_pedido = ?')
        ->execute([$nuevoEstado, $nuevoPago, $id]);

    $avisado = false;
    if ($nuevoEstado !== null && $nuevoEstado !== $ped['estado']) {
        $avisado = enviar_whatsapp($pdo, $id, $ped['telefono'], 'pedido_estado', [$ped['cliente'], $ped['codigo_pedido'], ETIQUETAS_ESTADO[$nuevoEstado]]);
    }
    echo json_encode(['success' => true, 'whatsapp' => $avisado]);
    break;

case 'productos':
    $prods = $pdo->query('SELECT id_producto, codigo, nombre, categoria, tipo, precio_unico, activo FROM productos ORDER BY id_producto')->fetchAll();
    $pre = $pdo->query('SELECT id_producto, opcion, precio FROM producto_precios ORDER BY id_precio')->fetchAll();
    $map = [];
    foreach ($pre as $x) $map[$x['id_producto']][$x['opcion']] = (float)$x['precio'];
    foreach ($prods as &$p) {
        $p['activo'] = (int)$p['activo'];
        $p['precio_unico'] = $p['precio_unico'] !== null ? (float)$p['precio_unico'] : null;
        $p['precios'] = $map[$p['id_producto']] ?? new stdClass();
    }
    unset($p);
    echo json_encode(['productos' => $prods]);
    break;

case 'actualizar_producto':
    $id = (int)($body['id_producto'] ?? 0);
    $st = $pdo->prepare('SELECT id_producto, precio_unico FROM productos WHERE id_producto = ?');
    $st->execute([$id]);
    $prod = $st->fetch();
    if (!$prod) fallo(404, 'Producto no encontrado.');

    $pdo->beginTransaction();
    if (isset($body['activo'])) {
        $pdo->prepare('UPDATE productos SET activo = ? WHERE id_producto = ?')->execute([$body['activo'] ? 1 : 0, $id]);
    }
    if (isset($body['precio_unico']) && $prod['precio_unico'] !== null) {
        $v = (float)$body['precio_unico'];
        if ($v <= 0 || $v > 9999) { $pdo->rollBack(); fallo(400, 'Precio inválido.'); }
        $pdo->prepare('UPDATE productos SET precio_unico = ? WHERE id_producto = ?')->execute([$v, $id]);
    }
    if (!empty($body['precios']) && is_array($body['precios'])) {
        $up = $pdo->prepare('UPDATE producto_precios SET precio = ? WHERE id_producto = ? AND opcion = ?');
        foreach ($body['precios'] as $opcion => $v) {
            $v = (float)$v;
            if ($v <= 0 || $v > 9999) { $pdo->rollBack(); fallo(400, 'Precio inválido.'); }
            $up->execute([$v, $id, $opcion]);
        }
    }
    $pdo->commit();
    echo json_encode(['success' => true]);
    break;

case 'notificaciones':
    echo json_encode(['notificaciones' => $pdo->query('SELECT n.fecha, n.destino, n.plantilla, n.estado, n.detalle, p.codigo_pedido FROM notificaciones n LEFT JOIN pedidos p ON p.id_pedido = n.id_pedido ORDER BY n.id_notificacion DESC LIMIT 50')->fetchAll()]);
    break;

case 'reportes':
    // Ventas del período (pedidos NO cancelados). Todas las fechas salen de MySQL
    // (CURDATE) para que los días coincidan aunque PHP y MySQL tengan zona horaria distinta.
    $dias = (int)($_GET['dias'] ?? 7);
    if (!in_array($dias, [7, 14, 30, 90], true)) $dias = 7;
    $hoy = $pdo->query('SELECT CURDATE()')->fetchColumn();
    $ini  = "DATE_SUB(CURDATE(), INTERVAL " . ($dias - 1) . " DAY)";          // primer día del período (incluye hoy)
    $iniAnt = "DATE_SUB(CURDATE(), INTERVAL " . (2 * $dias - 1) . " DAY)";    // primer día del período anterior
    $enPeriodo = "p.estado <> 'cancelado' AND DATE(p.fecha) >= $ini";

    // 1) Ventas por día (rellena con 0 los días sin pedidos)
    $porDia = [];
    foreach ($pdo->query("SELECT DATE(p.fecha) AS d, COUNT(*) AS pedidos, SUM(p.total) AS ventas,
                                 SUM(CASE WHEN p.estado_pago = 'pagado' THEN p.total ELSE 0 END) AS cobrado
                          FROM pedidos p WHERE $enPeriodo GROUP BY DATE(p.fecha)")->fetchAll() as $r) {
        $porDia[$r['d']] = $r;
    }
    $serie = [];
    $d = new DateTime($hoy);
    $d->modify('-' . ($dias - 1) . ' days');
    for ($i = 0; $i < $dias; $i++, $d->modify('+1 day')) {
        $k = $d->format('Y-m-d');
        $serie[] = [
            'fecha'   => $k,
            'pedidos' => (int)($porDia[$k]['pedidos'] ?? 0),
            'ventas'  => round((float)($porDia[$k]['ventas'] ?? 0), 2),
            'cobrado' => round((float)($porDia[$k]['cobrado'] ?? 0), 2),
        ];
    }

    // 2) Indicadores del período y del período anterior (para comparar)
    $k = $pdo->query("SELECT COUNT(*) AS pedidos, COALESCE(SUM(p.total),0) AS ventas,
                             COALESCE(SUM(CASE WHEN p.estado_pago = 'pagado' THEN p.total END),0) AS cobrado,
                             COALESCE(SUM(CASE WHEN p.estado_pago = 'pendiente' THEN p.total END),0) AS por_cobrar
                      FROM pedidos p WHERE $enPeriodo")->fetch();
    $cancel = (int)$pdo->query("SELECT COUNT(*) FROM pedidos p WHERE p.estado = 'cancelado' AND DATE(p.fecha) >= $ini")->fetchColumn();
    $ant = $pdo->query("SELECT COUNT(*) AS pedidos, COALESCE(SUM(p.total),0) AS ventas
                        FROM pedidos p WHERE p.estado <> 'cancelado' AND DATE(p.fecha) >= $iniAnt AND DATE(p.fecha) < $ini")->fetch();
    $kpis = [
        'ventas'          => round((float)$k['ventas'], 2),
        'pedidos'         => (int)$k['pedidos'],
        'ticket_promedio' => $k['pedidos'] > 0 ? round($k['ventas'] / $k['pedidos'], 2) : 0,
        'cobrado'         => round((float)$k['cobrado'], 2),
        'por_cobrar'      => round((float)$k['por_cobrar'], 2),
        'cancelados'      => $cancel,
        'ventas_anterior' => round((float)$ant['ventas'], 2),
        'pedidos_anterior'=> (int)$ant['pedidos'],
    ];

    // 3) Productos más vendidos (cada fila de detalle_pedido = 1 unidad)
    $top = $pdo->query("SELECT pr.nombre, COUNT(*) AS unidades, SUM(dp.precio_unitario) AS monto
                        FROM detalle_pedido dp
                        JOIN pedidos p ON p.id_pedido = dp.id_pedido
                        JOIN productos pr ON pr.id_producto = dp.id_producto
                        WHERE $enPeriodo
                        GROUP BY pr.id_producto, pr.nombre ORDER BY unidades DESC, monto DESC LIMIT 8")->fetchAll();
    foreach ($top as &$t) { $t['unidades'] = (int)$t['unidades']; $t['monto'] = round((float)$t['monto'], 2); }
    unset($t);

    // 4) Métodos de pago
    $metodos = $pdo->query("SELECT mp.nombre, COUNT(*) AS pedidos, SUM(p.total) AS monto
                            FROM pedidos p JOIN metodos_pago mp ON mp.id_metodo = p.id_metodo
                            WHERE $enPeriodo GROUP BY mp.id_metodo, mp.nombre ORDER BY pedidos DESC")->fetchAll();
    foreach ($metodos as &$m) { $m['pedidos'] = (int)$m['pedidos']; $m['monto'] = round((float)$m['monto'], 2); }
    unset($m);

    // 5) Ventas por categoría de producto
    $cats = $pdo->query("SELECT pr.categoria AS nombre, COUNT(*) AS unidades, SUM(dp.precio_unitario) AS monto
                         FROM detalle_pedido dp
                         JOIN pedidos p ON p.id_pedido = dp.id_pedido
                         JOIN productos pr ON pr.id_producto = dp.id_producto
                         WHERE $enPeriodo GROUP BY pr.categoria ORDER BY monto DESC")->fetchAll();
    foreach ($cats as &$c) { $c['unidades'] = (int)$c['unidades']; $c['monto'] = round((float)$c['monto'], 2); }
    unset($c);

    echo json_encode([
        'dias' => $dias, 'hoy' => $hoy, 'kpis' => $kpis, 'ventas_por_dia' => $serie,
        'top_productos' => $top, 'metodos_pago' => $metodos, 'categorias' => $cats,
    ]);
    break;

default:
    fallo(400, 'Acción desconocida.');
}
