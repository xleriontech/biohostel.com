# Despliegue en cPanel (hosting compartido H1)

Guía para ejecutar Biohostels en un hosting cPanel con Apache + MariaDB, sin Cloudflare Workers. La app sigue funcionando en Cloudflare si no se define `DATABASE_URL`.

## 0. Requisito previo imprescindible

El proyecto es **Next.js 16** y necesita un proceso Node.js permanente:

- Node.js **>= 20.9** (documentación de Next.js 16: `node_modules/next/dist/docs/01-app/01-getting-started/01-installation.md`).
- Acceso SSH para instalar dependencias y compilar, o bien subir `node_modules` y `.next` compilados en Linux.

En cPanel entra en **Software → Setup Node.js App** (algunos proveedores lo llaman *Node.js Selector*).

- Si **aparece**: sigue con esta guía.
- Si **no aparece**: el plan H1 no permite ejecutar Node. Opciones: pedir al proveedor que active Node.js, contratar un VPS, o desplegar en Cloudflare (`npm run deploy`) y dejar cPanel solo para DNS/correo.

Comprueba por SSH:

```bash
node -v      # debe ser >= v20.9
npm -v
```

## 1. Base de datos MariaDB

1. cPanel → **Bases de datos MySQL®/MariaDB**: crea la base (p. ej. `biohostel_db`) y un usuario con **todos los privilegios** sobre ella.
2. phpMyAdmin → selecciona la base → pestaña **Importar** → sube `deploy/cpanel/kv_store.sql`.
3. Crea `.env.local` en la raíz del proyecto (nunca lo subas a Git):

```env
DATABASE_URL=mysql://usuario:contraseña@127.0.0.1:3306/biohostel_db
SITE_URL=https://tu-dominio.com
ADMIN_SETUP_KEY=cambia-esta-clave
```

> Si la contraseña tiene caracteres especiales, codifícalos en la URL (`@` → `%40`, `#` → `%23`, etc.).

### Importar datos existentes

Si vienes de `next dev`, los datos están en `.data/*.json`:

```bash
npm run db:import-local
```

El script lee cada JSON y hace `INSERT ... ON DUPLICATE KEY UPDATE` en `kv_store`. La app siembra datos de demostración cuando una tabla está vacía.

## 2. Variables de entorno

Configúralas en **Setup Node.js App → Environment Variables** o en `.env.local`:

| Variable | Obligatoria | Uso |
|---|---|---|
| `DATABASE_URL` | sí | Conexión MariaDB (`mysql://user:pass@host:3306/db`). Sin ella se usa D1/local. |
| `SITE_URL` | recomendable | Base para redirects y enlaces de reserva. |
| `ADMIN_SETUP_KEY` | recomendable | Clave de bootstrap del admin (por defecto `BIOHOSTEL-MASTER-2026`, **cámbiala**). |
| `WOMPI_PUBLIC_KEY` | pagos online | Llave pública de Wompi. |
| `WOMPI_INTEGRITY_SECRET` | pagos online | Firma del checkout. |
| `WOMPI_EVENTS_SECRET` | pagos online | Checksum del webhook. |
| `WOMPI_CHECKOUT_URL` | no | Override sandbox/producción. |
| `RESEND_API_KEY` | correos | Envío transaccional. Sin llave, la reserva sigue funcionando. |
| `MAIL_FROM` | no | Remitente; por defecto `Biohostels <reservas@biohostels.com>`. |
| `WEBHOOK_SECRET` | webhooks | HMAC para `/api/webhooks`. |

Si faltan las tres llaves de Wompi, la app confirma la reserva en modo **pago manual**.

> **Importante:** la sola presencia de `DATABASE_URL` (o `MYSQL_URL`) activa el modo self-hosted: la app usa MariaDB y guarda los uploads en disco local en vez de R2. **No definas esa variable en Cloudflare Workers**, donde se usan los bindings D1/R2 nativos. `/api/diag` muestra el modo activo (`mysql`, `d1` o `local-json`).

## 3. Compilar y subir

Opción recomendada (compilar en el servidor):

```bash
cd /home/usuario/ruta-de-la-app
npm install --omit=dev
npm run build
```

`npm run build` necesita las dependencias de desarrollo; si usas `--omit=dev`, instala primero con `npm install`, compila y después limpia. O sube `.next/` + `node_modules/` compilados en Linux (la build hecha en Windows puede arrastrar binarios nativos incompatibles).

Archivos que **no** deben subirse: `.env.local`, `.git/`, `.data/private/`.

## 4. Crear la aplicación Node en cPanel

En **Setup Node.js App → Create Application**:

- **Application Root**: la carpeta que contiene `package.json`.
- **Application URL**: el dominio o subdominio (cPanel genera el `.htaccess` de proxy hacia el puerto Node).
- **Application Startup File**: `server.js`.
- **Node.js Version**: 20.9 o superior.
- **Environment**: `production`.
- Añade las variables del paso 2.

`server.js` lanza `next start -H 0.0.0.0 -p $PORT` y reenvía SIGTERM/SIGINT. Alternativamente, el *Startup File* puede ser directamente `node_modules/next/dist/bin/next` con parámetros, pero el script envuelto es más portable.

Finalmente pulsa **Restart**. El panel debe mostrar la app como *running*.

## 5. Permisos y archivos

El proceso Node debe poder escribir:

- `.data/` (configuración, consentimientos, documentos privados de subarriendo).
- `public/uploads/` (imágenes servidas por `/api/files/...`).

```bash
chmod -R 775 .data public/uploads
```

Los documentos de subarriendo se guardan en `.data/private/` y **no** se sirven por `/api/files/`.

## 6. Verificación

```bash
curl -I https://tu-dominio.com                  # 200
curl https://tu-dominio.com/api/config          # JSON del sitio
curl https://tu-dominio.com/api/availability/search?checkIn=2026-12-01&checkOut=2026-12-03
curl https://tu-dominio.com/api/diag            # modo DB y bindings
```

También revisa los logs de la app en cPanel (*Node.js App → Logs*) y prueba `/panel`, `/admin` y `/p/<slug>`.

## 7. Limitaciones del hosting compartido

- El rate limit está en memoria por proceso; con varias réplicas no es global.
- La sincronización iCal es perezosa (20 min) y no hay cron: no hace falta configurar `crond`.
- Sin R2, los uploads van a disco local: asegúrate de incluir `public/uploads/` en los backups de cPanel.
- Cancela una reserva pagada **no** reembolsa automáticamente: gestionarlo en Wompi.
- Si el proveedor reinicia periodicamente los procesos Node o limita memoria, considera Cloudflare Workers (ruta original del proyecto).
