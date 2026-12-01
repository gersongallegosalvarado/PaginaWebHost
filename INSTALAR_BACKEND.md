# Cómo conectar MegaPizza a la base de datos (XAMPP)

Tu web ahora habla con una base de datos MySQL real a través de un backend en PHP
(carpeta `backend/`). Antes usaba `localStorage`; ahora los usuarios y pedidos
se guardan de verdad en MySQL.

## 1. Instala XAMPP
Descarga e instala XAMPP (incluye PHP + MySQL/MariaDB + Apache):
https://www.apachefriends.org/es/index.html

## 2. Copia el proyecto a htdocs
Copia **toda la carpeta** `webb-main` (con `index.html`, `script.js`, `backend/`, etc.)
dentro de:
```
C:\xampp\htdocs\webb-main
```

## 3. Crea la base de datos
1. Abre el **Panel de Control de XAMPP** y enciende **Apache** y **MySQL**.
2. Abre `http://localhost/phpmyadmin` en tu navegador.
3. Click en la pestaña **SQL** (o crea una base nueva llamada `megapizza` y luego usa
   "Importar").
4. Pega o importa el contenido de **`megapizza_bd.sql`** y ejecútalo.
   Esto crea la base `megapizza` con sus 9 tablas y carga todo el menú.

## 4. Revisa la configuración de conexión
Abre `backend/config.php`. Si tu MySQL de XAMPP no tiene contraseña (lo normal),
no necesitas cambiar nada:
```php
$DB_USER = 'root';
$DB_PASS = '';
```
Si le pusiste contraseña a `root`, escríbela ahí.

## 5. Abre la web DESDE el servidor (no con doble clic)
Muy importante: entra por
```
http://localhost/webb-main/index.html
```
y **no** abriendo el archivo directamente (`file:///...`), porque PHP solo
funciona a través de un servidor. Si abres el archivo directamente, la web
seguirá funcionando pero con el catálogo local de respaldo (sin guardar nada
en la base de datos).

## 6. Prueba el flujo completo
1. Regístrate con un usuario nuevo → revisa en phpMyAdmin la tabla `usuarios`,
   debería aparecer tu registro (con la contraseña ya encriptada).
2. Agrega una pizza, personalízala (casco + ingredientes) y ve al carrito.
3. Elige un método de pago y dale "Finalizar pedido".
4. Se abre "Mis Pedidos": ahí verás el pedido con su seguimiento (Recibido →
   En preparación → En camino → Entregado), calculado según el tiempo
   transcurrido. Revisa en phpMyAdmin las tablas `pedidos`, `detalle_pedido`
   y `detalle_extra`: todo debe coincidir.

## ¿Qué endpoints tiene el backend?
| Archivo | Qué hace |
|---|---|
| `backend/config.php` | Conexión PDO a MySQL (no se llama directo) |
| `backend/registro.php` | Crea un usuario nuevo |
| `backend/login.php` | Inicia sesión |
| `backend/logout.php` | Cierra sesión |
| `backend/sesion.php` | Revisa si ya hay una sesión activa (al cargar la página) |
| `backend/productos.php` | Devuelve el catálogo completo desde la BD |
| `backend/crear_pedido.php` | Guarda un pedido nuevo (carrito + pago) |
| `backend/mis_pedidos.php` | Devuelve los pedidos del usuario con su estado |

## Si algo falla
- Si ves en la consola del navegador "No se pudo conectar al backend PHP,
  usando catálogo local", significa que no estás abriendo la web con
  `http://localhost/...` o que Apache/MySQL están apagados.
- Si ves un error de conexión a la base de datos, revisa que hayas importado
  `megapizza_bd.sql` y que el usuario/contraseña en `config.php` sean correctos.


---
## Novedades de esta versión (v2)

- **Pagos**: tarjeta y Yape vía Culqi, Plin con verificación manual, efectivo. Por defecto
  está en `PAGOS_MODO=simulado` (no cobra dinero real).
- **WhatsApp**: avisos de pedido confirmado / cambio de estado. Por defecto simulado.
- **Panel del personal**: `http://localhost/webb-main/admin/`
- **Configuración**: ahora en `backend/.env` (copia `backend/.env.example`). Sin `.env`
  funciona igual que antes con XAMPP.

### Si ya tenías la base de datos creada
Importa `megapizza_migracion_v2.sql` (en vez de `megapizza_bd.sql`, que la borra y recrea).
Si es instalación nueva, importa solo `megapizza_bd.sql`.

### Crear tu usuario administrador (XAMPP)
Abre la terminal de XAMPP (Shell) y ejecuta:
```
php C:\xampp\htdocs\webb-main\backend\crear_admin.php admin@megapizza.pe "Dueño" TuClave123
```
Luego entra a `http://localhost/webb-main/admin/`.

### Probar el flujo completo
1. Regístrate (ahora pide celular) y haz un pedido con tarjeta o Yape → queda *Pagado* (simulado).
2. Haz otro con Plin (escribe cualquier nº de operación) → queda *Pago pendiente*.
3. En el panel admin confirma el pago, cambia el estado del pedido y revisa la pestaña
   *WhatsApp*: verás los mensajes que se enviarían.
4. Para salir a internet con dominio propio, lee **DEPLOY.md**.
