# Salir a producción: hosting, dominio y pasarelas

Esta guía cubre el 4.º paso (hosting y dominio propios) y lo que debes
configurar para que los pagos reales y WhatsApp funcionen. El código ya está
preparado; lo que sigue son **trámites y cuentas a tu nombre** que no se pueden
automatizar.

## 1. Dominio

1. Elige el nombre (ej. `megapizza.pe` o `megapizza.com`).
2. Cómpralo en un registrador (los `.pe` se gestionan a través de registradores
   autorizados por RCP; los `.com` en cualquiera: Namecheap, GoDaddy, el
   propio hosting, etc.). Pide también **WHOIS privado**.
3. Guarda el acceso al panel del dominio: ahí configurarás los DNS.

## 2. Hosting

Necesitas un hosting con **PHP 8.1+, MySQL/MariaDB, extensiones `pdo_mysql` y `curl`,
Apache y SSL gratuito (Let's Encrypt)**. Casi cualquier hosting compartido con
cPanel sirve (revisa que diga "PHP + MySQL"). Si prefieres un VPS, instala
Apache/Nginx + PHP-FPM + MariaDB.

### Pasos en un hosting con cPanel

1. **Apunta el dominio** al hosting (cambia los *nameservers* a los que te da el
   hosting, o crea un registro A hacia su IP).
2. **Base de datos**: cPanel → *MySQL Databases* → crea la base, un usuario y
   asígnale todos los privilegios. Anota los nombres (suelen llevar prefijo, ej.
   `cuenta_megapizza`).
3. **Importa el esquema**: cPanel → *phpMyAdmin* → selecciona tu base → *Importar*
   → `megapizza_bd.sql`.
   > ⚠️ Ese archivo empieza con `DROP DATABASE` / `CREATE DATABASE megapizza`. En un
   > hosting compartido **borra esas 3 líneas** (`DROP DATABASE…`, `CREATE DATABASE…`,
   > `USE megapizza;`) antes de importar, porque ahí no puedes crear bases con
   > cualquier nombre.
4. **Sube los archivos**: *Administrador de archivos* → `public_html/` → sube todo
   el contenido de `webb-main/` (o el zip y descomprímelo).
5. **Crea `backend/.env`** copiando `backend/.env.example` y pon:
   ```
   DB_HOST=localhost
   DB_NAME=cuenta_megapizza
   DB_USER=cuenta_usuario
   DB_PASS=una_clave_larga_y_unica
   SITE_URL=https://www.tudominio.com
   HTTPS=true
   SEGUIMIENTO_AUTOMATICO=false
   ```
6. **Activa SSL**: cPanel → *SSL/TLS Status* → *Run AutoSSL* (Let's Encrypt). Cuando
   funcione, descomenta el bloque "Forzar HTTPS" de `.htaccess`.
7. **Crea tu usuario administrador**. Si tu hosting da terminal/SSH:
   `php backend/crear_admin.php tucorreo@dominio.com "Tu Nombre" TuClaveSegura123`
   Si no hay terminal: regístrate como cliente normal en la web y, en phpMyAdmin,
   ejecuta `UPDATE usuarios SET rol='admin' WHERE email='tucorreo@dominio.com';`
8. **Prueba**: entra a `https://tudominio.com/admin/` con ese usuario.

### Seguridad mínima antes de abrir al público
- Cambia la clave por defecto `clave123` por una larga y única.
- `backend/.env` **no debe** ser accesible por web (el `.htaccess` incluido lo bloquea;
  verifícalo abriendo `https://tudominio.com/backend/.env`: debe dar 403).
- Haz respaldo periódico de la base (cPanel → *Backup* o exportar desde phpMyAdmin).
- Si cambias el modo a `culqi`, nunca pongas la llave **secreta** en archivos de la
  carpeta pública que no sean `.env`.

## 3. Pagos reales

Modo actual por defecto: `PAGOS_MODO=simulado` (no cobra; ideal para la exposición).

| Método | Cómo funciona | Qué necesitas |
|---|---|---|
| **Tarjeta** | Culqi Checkout tokeniza en el navegador; el servidor cobra con la llave secreta | Cuenta comercio en [culqi.com](https://culqi.com) (requiere RUC y validación) |
| **Yape** | Mismo flujo: el cliente ingresa celular + código de aprobación de Yape en la ventana de Culqi | Yape habilitado en tu cuenta Culqi |
| **Plin** | El cliente transfiere al número del negocio y escribe el nº de operación; el personal confirma el pago en el panel | Un número Plin del negocio (`PLIN_NUMERO`) |
| **Efectivo** | Contra entrega | — |

Pasos para activar Culqi:
1. Crea tu cuenta, completa la validación del comercio y activa tarjetas y Yape.
2. En *CulqiPanel → Desarrollo → API Keys* copia las llaves. **Primero usa las `pk_test_` / `sk_test_`**
   y prueba con las tarjetas de prueba de su documentación.
3. En `backend/.env`: `PAGOS_MODO=culqi`, `CULQI_PUBLIC_KEY=pk_...`, `CULQI_SECRET_KEY=sk_...`
4. Cuando todo funcione en pruebas, cambia a las llaves `pk_live_` / `sk_live_`.

> **Plin automático:** Plin no tiene una API propia para comercios pequeños. Si más adelante
> quieres confirmación automática, Culqi (y otros agregadores como Niubiz, Izipay o
> Mercado Pago) ofrecen billeteras móviles/QR; habría que añadir ese método en
> `backend/lib/culqi.php`. Pregunta a tu ejecutivo Culqi si Plin está disponible en tu plan.

El servidor **recalcula siempre el precio** a partir de la base de datos; el monto
que ve el navegador nunca se usa para cobrar.

## 4. WhatsApp

Modo actual por defecto: `WHATSAPP_MODO=simulado` (los mensajes se guardan en la tabla
`notificaciones` y se ven en el panel, pestaña *WhatsApp*, pero no se envían).

Para enviarlos de verdad usa la **WhatsApp Cloud API de Meta** (gratis para empezar, con
límites de conversaciones):

1. Crea una cuenta en [developers.facebook.com](https://developers.facebook.com) → *Crear app* → tipo *Business* → producto *WhatsApp*.
2. Agrega y verifica el número del negocio (no puede estar activo en WhatsApp normal).
3. Copia el **Phone number ID** y genera un **token permanente** (usuario del sistema).
4. En *WhatsApp Manager → Plantillas de mensajes* crea y envía a aprobación, categoría *Utilidad*, idioma *Español*,
   con **estos nombres exactos** y variables:
   - `pedido_confirmado`: "Hola {{1}}, recibimos tu pedido {{2}} por S/. {{3}}. ¡Gracias por elegir MegaPizza!"
   - `pedido_estado`: "Hola {{1}}, tu pedido {{2}} ahora está: {{3}}."
   - `pedido_nuevo_admin`: "Nuevo pedido {{1}} de {{2}} por S/. {{3}} (pago: {{4}})."
5. En `backend/.env`: `WHATSAPP_MODO=cloud`, `WHATSAPP_TOKEN=...`, `WHATSAPP_PHONE_ID=...`,
   `WHATSAPP_ADMIN=51XXXXXXXXX` (celular del dueño que recibe cada pedido nuevo).

Los clientes dejan su celular al registrarse. Si WhatsApp falla, el pedido **no** se
pierde: el error queda registrado en la pestaña *WhatsApp* del panel.

## 5. Panel de administración (`/admin/`)

- Pedidos en vivo (se refresca cada 15 s) con filtros por estado, pago y fecha.
- Cambiar el estado del pedido (Recibido → En preparación → En camino → Entregado / Cancelado):
  cada cambio avisa al cliente por WhatsApp.
- Marcar un pago **Plin** o efectivo como *Pagado* tras verificarlo en tu app.
- Editar precios y activar/desactivar productos sin tocar la base de datos.
- Resumen del día y bitácora de WhatsApp.

## 6. Lista de comprobación final

- [ ] Dominio apuntando al hosting y HTTPS activo
- [ ] `backend/.env` creado, sin la clave por defecto
- [ ] `https://tudominio.com/backend/.env` responde 403
- [ ] Usuario admin creado y probado en `/admin/`
- [ ] Pedido de prueba con cada método de pago
- [ ] Mensajes de WhatsApp llegando (o modo simulado a propósito)
- [ ] Respaldo de la base configurado
