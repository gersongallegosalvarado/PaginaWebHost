# Recuperar contraseña + Reportes con gráficos

## Instalación (5 pasos)

1. **Copia los archivos** del zip dentro de `C:\xampp\htdocs\webb-main\` respetando las carpetas.
   **No copies ni borres tu `backend/.env`.**
2. **Actualiza la base de datos** (sin perder datos): en phpMyAdmin → pestaña **Importar** →
   `megapizza_migracion_v3.sql`. Crea la tabla `recuperaciones_clave`. Es repetible.
   > No vuelvas a importar `megapizza_bd.sql`: borra y recrea toda la base. Solo sirve para instalaciones nuevas.
3. **Agrega esto a tu `backend/.env`** (solo para la exposición):
   ```
   RECUPERACION_DEMO=true
   ```
   Con `true` el código de 6 dígitos también se muestra en pantalla. Con `false` (o sin la línea) solo llega por WhatsApp.
   **Nunca lo pongas en `true` en un sitio real.**
4. *(Opcional)* **Datos de prueba para los gráficos:** importa `datos_prueba_reportes.sql`
   (92 pedidos de los últimos 14 días y 4 clientes demo, clave `demo1234`).
   Para quitarlos después: `limpiar_datos_prueba.sql`.
5. Refresca con **Ctrl + F5** la tienda y el panel admin.

## Recuperar contraseña — cómo probarla

1. En la tienda: **Ingresar → ¿Olvidaste tu contraseña?**
2. Escribe el correo de un cliente (con datos de prueba: `demo1@megapizza.pe`) → **Enviar código**.
3. Obtén el código:
   - con `RECUPERACION_DEMO=true` aparece en un recuadro amarillo; o
   - en el panel admin → pestaña **WhatsApp** (mensaje simulado `recuperar_clave`); o
   - en phpMyAdmin: `SELECT detalle FROM notificaciones WHERE plantilla='recuperar_clave' ORDER BY id_notificacion DESC LIMIT 1;`
4. Escribe el código y la nueva contraseña → **Cambiar contraseña** → inicia sesión con la nueva.

Seguridad incluida: el código vence en **10 minutos**, se guarda cifrado, tiene **5 intentos**, solo sirve **una vez**,
máximo **3 solicitudes cada 15 min** por usuario, y la respuesta es igual si el correo existe o no (no revela qué correos están registrados).

Limitaciones: solo funciona para usuarios con **celular registrado** (los clientes lo tienen; el admin creado con
`crear_admin.php` no). Si olvidas la clave del admin, vuelve a ejecutar `crear_admin.php`.
Para enviarlo por WhatsApp **real** (`WHATSAPP_MODO=cloud`) hay que crear y aprobar en Meta la plantilla `recuperar_clave`
(2 variables: nombre y código); la categoría "Autenticación" de Meta tiene un formato propio y podría requerir ajustar el envío.

## Reportes — cómo verlos

Panel admin (`/admin/`) → pestaña **📊 Reportes**.

- **Indicadores:** ventas del período (con % frente al período anterior), pedidos, ticket promedio, cobrado, por cobrar y cancelados.
- **Gráficos:** ventas por día (ventas vs. cobrado), productos más vendidos, métodos de pago y ventas por categoría.
- **Período:** 7, 14, 30 o 90 días. **Actualización automática cada 15 s** (se puede desactivar) o botón ↻.
- Los datos salen de la base de datos: al llegar un pedido nuevo, los gráficos cambian solos.
- No cuenta pedidos **cancelados**. "Cobrado" = pago confirmado; "Por cobrar" = pago pendiente.
- Chart.js va incluido en `admin/chart.umd.js`: **no necesita internet**.

Para la exposición: deja la pestaña Reportes abierta, haz un pedido desde la tienda en otra ventana y los gráficos suben en ~15 s.

## Archivos del zip

| Archivo | Qué es |
|---|---|
| `backend/recuperar.php` | Endpoint de recuperación (solicitar / confirmar) |
| `backend/admin.php` | Se agregó la acción `reportes` |
| `backend/lib/whatsapp.php` | Se agregó el mensaje `recuperar_clave` |
| `backend/.env.example` | Variable nueva `RECUPERACION_DEMO` |
| `recuperar.js` + `index.html` | Pantalla de recuperación (index.html: 1 línea nueva) |
| `admin/index.html` | Pestaña Reportes |
| `admin/chart.umd.js` | Chart.js 4.4.1 (licencia MIT en `chart.LICENSE.md`) |
| `megapizza_migracion_v3.sql` | Tabla nueva para bases ya creadas |
| `megapizza_bd.sql` | Igual que antes + la tabla nueva (instalaciones nuevas) |
| `datos_prueba_reportes.sql` / `limpiar_datos_prueba.sql` | Datos demo y su limpieza |
