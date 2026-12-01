-- Borra los datos de demostración de los reportes (pedidos DEMO-* y clientes demo).
USE megapizza;
DELETE FROM pedidos WHERE codigo_pedido LIKE 'DEMO-%';
DELETE FROM usuarios WHERE email LIKE 'demo_@megapizza.pe';
SELECT 'Datos demo eliminados.' AS info;
