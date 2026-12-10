# Migración a PHP para hosting cPanel (sin Node.js)

Estado: **Fase 5 completada** — backend PHP con reservas, catálogo, pagos, iCal, panel/admin, interfaz visual, refresco perezoso y asistente IA "Bio" con RAG. El repositorio Next.js original se conserva intacto como referencia mientras se portan módulos.

## Arquitectura elegida

| Componente | Antes (Next/Cloudflare) | Ahora (cPanel) |
|---|---|---|
| Runtime | Node.js 16 + Workers | PHP 8.x en Apache (cPanel) |
| Persistencia | D1 `kv_store` (SQLite) | MariaDB `kv_store`, con respaldo JSON en `php-app/data/` |
| Uploads | R2 | Disco local (`php-app/data/`) |
| Correo | Resend | Resend si hay API key; si no, `mail()` → Exim/sendmail del servidor |
| Pagos | Wompi Web Checkout | Igual, con webhook firmado verificado en PHP |
| Frontend | React SSR | Plantillas PHP + CSS/JS (fases 3 y 5) |

## Qué ya funciona (Fase 1)

- `php-app/public/index.php` — front controller y rutas API.
- `php-app/src/Core.php` — configuración por `getenv`, respuestas JSON, `Store` con CAS sobre `kv_store` (mysql) o archivos JSON con `flock`.
- `php-app/src/Domain.php` — catálogo, motor de disponibilidad y pricing portado de `src/lib/booking-engine.ts` y `pricing.ts`, autenticación con sesiones PHP y `password_hash`, firma/verificación Wompi, feed iCal, envío de correo.
- `php-app/src/Pages.php` — inicio, micrositio `/p/{slug}` y formulario de reserva.
- `php-app/public/.htaccess` — todas las rutas al front controller; bloquea `.json`/`.sql`/`.md`.
- `php-app/data/catalog.json` — exportado desde `src/lib/data.ts` con `scripts/export-catalog.php.ts`.

### Endpoints implementados

`GET /api/diag`, `GET /api/config`, `GET /api/site`, `GET /api/listings`, `GET /api/availability`, `GET /api/availability/search`, `POST /api/auth/register`, `POST /api/auth/login`, `POST /api/auth/logout`, `GET /api/auth/me`, `GET/POST /api/reservations`, `GET /api/reservations/{code}`, `GET /api/calendar/{id}`, `POST /api/payments/wompi`, páginas `/`, `/p/{slug}`, `/reserva`.

### Verificación local realizada

```bash
php -l php-app/src/Core.php        # sintaxis OK
php -S 127.0.0.1:3200 -t php-app/public php-app/public/index.php
curl http://127.0.0.1:3200/api/diag
curl "http://127.0.0.1:3200/api/availability?listingId=bio-nocaima-01&checkIn=2026-12-15&checkOut=2026-12-17&guests=2"
curl -X POST http://127.0.0.1:3200/api/reservations -H 'Content-Type: application/json' -d '{...}'
```

Probado: registro de usuario, cotización, reserva confirmada en modo manual, consulta de estado y feed iCal. Sin MariaDB local se usó el modo JSON.

## Fase 2 — panel, admin y gestión (completada)

Archivos nuevos: `php-app/src/Admin.php` (legal RNT/subarriendo, parser iCal, helpers de listings/canales/leads/ads) y métodos `Pages::panel()` / `Pages::admin()`.

Endpoints añadidos:

- `GET/POST /api/admin/bootstrap` — crear/promover primer admin con `ADMIN_SETUP_KEY`.
- `GET /api/admin/overview`, `GET/PATCH/POST/DELETE /api/admin/users`.
- `GET/PATCH /api/admin/listings`, `GET/PATCH /api/admin/reservations`.
- `GET/PATCH /api/admin/settings`, `GET/POST /api/leads`.
- `POST /api/favorites`, `POST /api/follows`, `GET/POST /api/reviews`.
- `GET /api/listings?scope=mine`, `POST/PATCH/DELETE /api/listings` con validación de RNT, límites por plan y pausa de subarriendos.
- `GET/POST/PATCH/DELETE /api/listing-channels` con sincronización iCal (`PATCH {id}`).
- Páginas `/panel` y `/admin`.

Verificado: bootstrap de admin, login con sesión, alta/pausa/eliminación de alojamiento, alta y listado de canales, toggle de favoritos, overview/admin/users/listings/settings, pages 200 y parser iCal (2 noches desde un VCALENDAR de prueba).

## Fase 3 — interfaz visual (completada)

Archivos nuevos: `php-app/public/assets/site.css` y `php-app/public/assets/app.js`. `Pages::home()` y `Pages::listing()` fueron reescritos.

- **Landing**: hero con imagen destacada, buscador de fechas/huéspedes que consulta `/api/availability/search`, filtros por texto, ciudad, disponibilidad y favoritos, tarjetas con badge de disponibilidad y precio convertible.
- **Monedas**: 12 monedas con tasas de respaldo y `/api/rates` (cache 12 h, fallback sin red); persistencia en `localStorage`.
- **Tema**: claro/oscuro con `data-theme` aplicado antes del primer pintado y botón persistent.
- **Favoritos**: botón ♥ por tarjeta, persistido vía `/api/favorites` (redirige al panel si no hay sesión).
- **Micrositio**: hero, galería con lightbox, experiencias (Naturaleza/Yoga/Gastronomía), enlace a Google Maps, schema.org `LodgingBusiness` + `AggregateRating`, reseñas vía `/api/reviews` y CTA fijo.
- `index.php` sirve los assets estáticos también con el servidor embebido de PHP (en Apache lo hace `.htaccess`).

Verificado: `/`, `/p/bio-nocaima-01`, `/panel` y `/admin` → 200; CSS y JS → 200; 6 tarjetas con `data-listing`/`data-fav`; schema.org, galería, mapa, reseñas y sticky CTA presentes; `/api/rates` responde con tasas de respaldo cuando no hay red.

## Fase 4 — refresco perezoso iCal (completada)

`refreshChannels($max, $timeout)` en `php-app/src/Admin.php`:

- Considera vencido un canal con `lastSync === 'nunca'` o con más de 20 minutos.
- Descarga como máximo 2 canales en `/api/availability` y al crear reserva, y 3 en `/api/availability/search`, con timeout de 2 s.
- Si falla, conserva el `occupied` cacheado (best effort). Se ejecuta una sola vez por petición.

Además, `Store::decode()` tolera archivos JSON con BOM (típicos de editores/PowerShell de Windows), evitando que un archivo migrado se lea como vacío y se sobrescriba.

Verificado: canal con `lastSync='nunca'` e iCal local → tras `GET /api/availability` quedó con `occupied = [2026-12-20, 2026-12-21]` y `lastSync` actualizado; la consulta de esas fechas devolvió `available: false` con conflicto `Airbnb:2`.

## Fase 5 — asistente IA "Bio" + RAG (completada)

`php-app/src/Agent.php` porta `src/lib/agent.ts`, `rag.ts` y `ai.ts`:

- **Agente por reglas** (`POST /api/ai/agent`): entiende ciudad, presupuesto ("hasta 200 mil", "lo más barato"), huéspedes, tipo (cabaña/hostel/subarriendo) y fechas `AAAA-MM-DD a AAAA-MM-DD`; filtra el catálogo, verifica disponibilidad contra fechas manuales, canales iCal y reservas, y devuelve hasta 3 sugerencias con `available`/`note`.
- **RAG TF-IDF/coseno**: trocea cada alojamiento en fragmentos etiquetados (Perfil, Precio, Descripción, Amenidades, Políticas, Diseño), construye el índice al vuelo o desde `rag-docs` y responde extractivo con fuentes (`POST /api/ai/chat`).
- **LLM opcional**: proveedor elegible en `/admin` (local, OpenAI, Anthropic, Gemini/OpenRouter vía API compatible, Ollama) guardado en `ai-config`; sin key responde en modo local. Endpoints admin: `GET/PATCH /api/admin/ai-config`, `POST /api/admin/ai-config/test`, `POST /api/admin/rag/reindex`. También por entorno: `AI_PROVIDER`, `AI_API_KEY`, `AI_MODEL`, `AI_BASE_URL`.
- **Widget**: botón flotante 🤖 y panel de chat en todas las páginas, con respuestas rápidas y tarjetas de sugerencia enlazando al micrositio.

Verificado: saludo, búsqueda por ciudad, subarriendo, "lo más barato" (orden por precio), fechas libres/ocupadas con `followUp=confirmar`, chat RAG con `grounded=true`, config IA del admin, prueba de conexión local y reindexado (6 alojamientos, 22 fragmentos).

> Nota de entorno: se evitó la extensión `mbstring` (no está en todos los PHP compartidos/minimal); se usa `substr()` y se castean las claves numéricas de tokens en el cálculo IDF.

### Restauración del diseño original (sobre la estructura PHP)

El CSS de `php-app/public/assets/site.css` se generó desde los archivos originales `src/app/globals.css` (sin el `@import` de Tailwind, con Google Fonts Inter/Montserrat/Playfair/Fraunces) y `src/app/landing.css`; los estilos propios (widget, panel, micrositio) viven en `assets/extra.css`. La landing reproduce el marcado `ld-*` original: topbar, header con menú de usuario, hero con buscador, tira de canales, catálogo con tabs/contador/tarjetas, sección oscura «Cómo funciona», planes con simulador, comunidad, proveedores, FAQ, CTA y footer. El micrositio usa `.ms-theme` con los tokens del tema de cada alojamiento (como `micrositeThemeCss`), igual que `p/[slug]` original.

Corrección incluida: `.bio-panel[hidden]{display:none!important}` en `extra.css` (más `style.display` defensivo en JS). Sin esto, el panel del asistente no cerraba porque `display:flex` de la clase sobreescribía el atributo `hidden`.

### SEO en la versión PHP

El original (Next) solo definía `metadata` global (título/descripción/Open Graph/Twitter desde `settings.seo`) y metadatos por micrositio con JSON-LD `LodgingBusiness`. La versión PHP iguala eso y lo supera:

- `Pages::head()` emite metadescripción, `robots`, `theme-color`, canonical absoluto (desde `SITE_URL`), Open Graph + Twitter Card con imagen, y `preconnect` de fuentes. El título y la descripción por defecto son los originales de `site-settings.ts`.
- Home: un solo `<h1>`, landmark `<main>`, JSON-LD `WebSite` + `ItemList` del catálogo, y jerarquía h1→h2→h3 (footer en h3).
- Micrositio: descripción (160 caracteres) y OG desde la galería, canonical por slug y JSON-LD `LodgingBusiness` existente.
- `/robots.txt` (bloquea `/panel`, `/admin`, `/api/`) y `/sitemap.xml` dinámico con la home, `/reserva` y cada micrositio activo — el repo Next no incluía ninguno.
- `/panel` y `/admin` con `noindex,nofollow`.

Auditoría Lighthouse sobre la home: SEO 0.80 → **1.00**; accesibilidad 0.92 → 0.96 (queda `color-contrast`, propio de la paleta de marca original); buenas prácticas 1.00. En producción hay que definir `SITE_URL` con el dominio real para que canonical, OG y sitemap sean correctos.

## Build para el servidor (tropicalbiohostel.com/biohostels)

El dominio de producción es `https://tropicalbiohostel.com/biohostels` (la app vive en la subcarpeta `/biohostels`). Está configurado en `php-app/src/config.local.php` (`site_url` + `base_path`); las variables de entorno tienen precedencia si se definen.

Soporte de subcarpeta: `Config::basePath()` + `Http::path()` eliminan el prefijo `/biohostels` al enrutar, el `<head>` emite `<base href="/biohostels/">` y todas las URLs internas son relativas, así que el mismo código funciona en `localhost:3000` y bajo el prefijo.

Para generar el paquete de subida:

```powershell
powershell -ExecutionPolicy Bypass -File scripts/build-cpanel.ps1
```

Produce `build/biohostels/` (estructura aplanada lista para `public_html/biohostels/`: `index.php` con los `require` ajustados, `assets/`, `src/`, `data/catalog.json`, `.htaccess` con `RewriteBase /biohostels/`, `kv_store.sql` e `INSTALACION.md`) y `build/biohostels-cpanel.zip` (67 KB). Verificado levantando el servidor sobre la carpeta del build: home, API, assets y micrositio responden 200 bajo `/biohostels/`.

## Instalación en el cPanel

1. Subir el contenido de `php-app/public/` al `public_html` del dominio (o al subdominio deseado). Subir `php-app/src/` y `php-app/data/` **fuera** de `public_html` no funciona con esta estructura: se puede subir todo `php-app/` a una carpeta y hacer que `public_html` apunte a `php-app/public`, o subir `src/` y `data/` junto a `public/` en el mismo directorio raíz de la cuenta y ajustar el `require` de `index.php`.
2. Crear base MariaDB y usuario en cPanel e importar `deploy/cpanel/kv_store.sql`.
3. Configurar variables de entorno en el `.htaccess` o en el panel de PHP:
   - `DATABASE_URL=mysql://usuario:pass@127.0.0.1:3306/biohostel_db`
   - `SITE_URL=https://tu-dominio.com`
   - `ADMIN_SETUP_KEY=...`
   - `WOMPI_PUBLIC_KEY`, `WOMPI_INTEGRITY_SECRET`, `WOMPI_EVENTS_SECRET`
   - `RESEND_API_KEY` (opcional; si falta se usa Exim)
   - `AI_PROVIDER`, `AI_API_KEY`, `AI_MODEL`, `AI_BASE_URL` (opcionales; sin ellos Bio responde en modo local/RAG)
4. Permisos de escritura: `php-app/data/` y subcarpetas (`775`).
5. Si los datos viven en `.data/*.json` del proyecto Next, importarlos con `npm run db:import-local` (usa la misma tabla `kv_store`).
6. Verificar `GET /api/diag`: debe mostrar `runtime: php`, `database: mysql`, `wompi: true`.

## Fases pendientes

1. **Cumplimiento y legal**: portar textos y versiones de `src/lib/legal.ts`, consentimientos y documentos privados de subarriendo (el RNT y la declaración ya se validan).
2. **Migración de datos reales**: exportar D1/`.data` a MariaDB y validar integridad.
3. **QA y puesta en producción**: pruebas de pagos Wompi, webhooks, reservas concurrentes y SSL.

> Nota: la adaptación Node/MariaDB añadida antes (`server.js`, `mysql2` en `src/lib/storage.ts`) queda como alternativa para un futuro VPS con Node; no la necesita el despliegue PHP.
