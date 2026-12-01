<?php
// Uso (solo desde la terminal):
//   php backend/crear_admin.php correo@ejemplo.com "Nombre" contraseña
// Crea un usuario administrador, o convierte en admin a un usuario existente.
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
require __DIR__ . '/config.php';

[$_, $email, $nombre, $pass] = array_pad($argv, 4, null);
if (!$email || !$nombre || !$pass || strlen($pass) < 8) {
    fwrite(STDERR, "Uso: php crear_admin.php correo \"Nombre\" contraseña(min 8)\n"); exit(1);
}
$st = $pdo->prepare('SELECT id_usuario FROM usuarios WHERE email = ?');
$st->execute([$email]);
if ($u = $st->fetch()) {
    $pdo->prepare('UPDATE usuarios SET rol="admin", password_hash=? WHERE id_usuario=?')
        ->execute([password_hash($pass, PASSWORD_DEFAULT), $u['id_usuario']]);
    echo "Usuario existente convertido en admin.\n";
} else {
    $pdo->prepare('INSERT INTO usuarios (nombre,email,direccion,telefono,password_hash,rol) VALUES (?,?,?,?,?,"admin")')
        ->execute([$nombre, $email, 'Local MegaPizza', null, password_hash($pass, PASSWORD_DEFAULT)]);
    echo "Administrador creado.\n";
}
