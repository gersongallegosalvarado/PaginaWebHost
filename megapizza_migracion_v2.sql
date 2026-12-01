-- ============================================================
-- MIGRACIÓN v2 — solo si YA tienes la base `megapizza` creada con la
-- versión anterior y NO quieres borrarla. (Si importas megapizza_bd.sql
-- completo, no necesitas este archivo.)
-- ============================================================
USE megapizza;

ALTER TABLE usuarios
    ADD COLUMN telefono VARCHAR(20) NULL AFTER direccion,
    ADD COLUMN rol ENUM('cliente','admin') NOT NULL DEFAULT 'cliente' AFTER password_hash;

ALTER TABLE pedidos
    MODIFY estado ENUM('recibido','preparacion','camino','entregado','cancelado') NOT NULL DEFAULT 'recibido',
    ADD COLUMN estado_pago ENUM('pendiente','pagado','fallido','reembolsado') NOT NULL DEFAULT 'pendiente' AFTER estado,
    ADD COLUMN referencia_pago VARCHAR(80) NULL AFTER estado_pago,
    ADD COLUMN notas VARCHAR(255) NULL AFTER referencia_pago;

CREATE TABLE IF NOT EXISTS notificaciones (
    id_notificacion INT AUTO_INCREMENT PRIMARY KEY,
    id_pedido       INT NULL,
    destino         VARCHAR(20) NOT NULL,
    plantilla       VARCHAR(60) NOT NULL,
    estado          ENUM('enviado','error','simulado') NOT NULL,
    detalle         TEXT NULL,
    fecha           DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT fk_notif_pedido FOREIGN KEY (id_pedido)
        REFERENCES pedidos(id_pedido) ON DELETE SET NULL
) ENGINE=InnoDB;
