<?php
declare(strict_types=1);

// Front controller: una sola entrada para API y páginas bajo Apache/cPanel.
require dirname(__DIR__) . '/src/Core.php';
require dirname(__DIR__) . '/src/Domain.php';
require dirname(__DIR__) . '/src/Admin.php';
require dirname(__DIR__) . '/src/Agent.php';
require dirname(__DIR__) . '/src/Pages.php';

Auth::init();

$path = Http::path();
$method = Http::method();

// Archivos estáticos (CSS/JS/icono). En Apache los sirve el propio servidor
// porque .htaccess excluye archivos existentes; el servidor embebido de PHP
// re-ejecuta el router al devolver false con prefijo, así que se sirven aquí.
if (str_starts_with($path, '/assets/')) {
    $asset = __DIR__ . $path;
    if (is_file($asset)) {
        $mime = match (strtolower(pathinfo($asset, PATHINFO_EXTENSION))) {
            'css' => 'text/css; charset=utf-8',
            'js' => 'text/javascript; charset=utf-8',
            'svg' => 'image/svg+xml',
            'png' => 'image/png',
            'jpg', 'jpeg' => 'image/jpeg',
            'webp' => 'image/webp',
            default => 'application/octet-stream',
        };
        header('Content-Type: ' . $mime);
        header('Cache-Control: public, max-age=86400');
        readfile($asset);
        exit;
    }
}

function defaultSettings(): array
{
    return [
        'brand' => ['name' => 'Biohostels', 'suffix' => '.com', 'tagline' => 'Tecnología que regenera'],
        'design' => ['defaultTheme' => 'light'],
        'seo' => ['title' => 'Biohostels — Alojamientos ecológicos en Colombia'],
        'announcement' => 'BIOHOSTELS.COM · RESERVAS DIRECTAS · CALENDARIOS iCal DE BOOKING + AIRBNB',
        'seo' => [
            'title' => 'Biohostels.com · Reserva hostels y subarriendos',
            'description' => 'El booking verde de Colombia: reservas por noche y subarriendos mensuales con calendarios iCal de Booking y Airbnb, perfiles de anfitriones y planes para alojamientos.',
            'ogImage' => '',
        ],
        'hero' => [
            'eyebrow' => 'COMO BOOKING + AIRBNB, PERO VERDE',
            'title' => 'Reserva hostels y subarriendos con calendarios conectados.',
            'highlight' => 'y subarriendos',
            'subtitle' => 'Cruzamos tus fechas con las reservas de Biohostels.com y los calendarios iCal que cada anfitrión importa desde Booking o Airbnb. Si hay conflicto te proponemos alternativas; si está libre, confirmamos y generamos el bloqueo para exportarlo.',
            'image' => '',
        ],
        'footer' => ['text' => 'Hecho en Colombia · 1 reserva = 1 árbol', 'contactEmail' => 'hola@biohostels.com'],
    ];
}

function channels(): array
{
    return Store::read('listing-channels', static fn(): array => []);
}

function reservations(): array
{
    return Store::read('reservations', static fn(): array => []);
}

function findReservation(string $id): ?array
{
    foreach (reservations() as $r) {
        if (($r['id'] ?? '') === $id || ($r['code'] ?? '') === $id || ($r['payment']['reference'] ?? '') === $id) return $r;
    }
    return null;
}

function rateFor(array $listing): float
{
    $plan = (string)($listing['anfitrion']['plan'] ?? 'gratuito');
    return Catalog::rate($plan);
}

if ($path === '/api/diag' && $method === 'GET') {
    Http::json([
        'ok' => true,
        'runtime' => 'php',
        'php' => PHP_VERSION,
        'database' => Config::dbUrl() !== '' ? 'mysql' : 'json-files',
        'mail' => (Config::get('RESEND_API_KEY') !== '' ? 'resend' : 'sendmail'),
        'wompi' => Payments::config() !== null,
        'time' => gmdate('c'),
    ]);
}

if ($path === '/api/ai/agent' && $method === 'POST') {
    $b = Http::body();
    $messages = $b['messages'] ?? [];
    if (!is_array($messages) || !$messages) Http::error('Sin mensajes.', 400);
    Http::json(BioAgent::turn($messages));
}

if ($path === '/api/ai/chat' && $method === 'POST') {
    $b = Http::body();
    $question = trim((string)($b['question'] ?? $b['message'] ?? ''));
    if ($question === '') Http::error('Falta la pregunta.', 400);
    $listingId = !empty($b['listingId']) ? (string)$b['listingId'] : null;
    Http::json(AiClient::answerWithRag($question, $listingId));
}

if ($path === '/api/admin/ai-config' && $method === 'GET') {
    Auth::requireAdmin();
    Http::json(AiClient::publicConfig());
}

if ($path === '/api/admin/ai-config' && $method === 'PATCH') {
    Auth::requireAdmin();
    $b = Http::body();
    $current = AiClient::config();
    $next = [
        'provider' => in_array((string)($b['provider'] ?? $current['provider']), array_column(AiClient::PROVIDERS, 'id'), true) ? (string)$b['provider'] : $current['provider'],
        'model' => trim((string)($b['model'] ?? $current['model'])),
        'apiKey' => array_key_exists('apiKey', $b) ? trim((string)$b['apiKey']) : $current['apiKey'],
        'baseUrl' => trim((string)($b['baseUrl'] ?? $current['baseUrl'])),
        'updatedAt' => gmdate('c'),
    ];
    Store::write('ai-config', [$next]);
    Http::json(AiClient::publicConfig());
}

if ($path === '/api/admin/ai-config/test' && $method === 'POST') {
    Auth::requireAdmin();
    $b = Http::body();
    $cfg = array_merge(AiClient::config(), array_filter($b, static fn($v) => is_string($v) && $v !== ''));
    try {
        Http::json(['ok' => true, 'message' => AiClient::test($cfg)]);
    } catch (Throwable $e) {
        Http::error('Conexión IA falló: ' . $e->getMessage(), 502);
    }
}

if ($path === '/api/admin/rag/reindex' && $method === 'POST') {
    Auth::requireAdmin();
    $count = Rag::reindex();
    Http::json(['ok' => true, 'listings' => $count, 'docs' => count(Rag::docs())]);
}

if ($path === '/robots.txt' && $method === 'GET') {
    header('Content-Type: text/plain; charset=utf-8');
    echo "User-agent: *\nAllow: /\nDisallow: /panel\nDisallow: /admin\nDisallow: /api/\nSitemap: " . Config::siteUrl() . "/sitemap.xml\n";
    exit;
}

if ($path === '/sitemap.xml' && $method === 'GET') {
    header('Content-Type: application/xml; charset=utf-8');
    $base = Config::siteUrl();
    $urls = [['loc' => $base . '/', 'changefreq' => 'daily', 'priority' => '1.0'], ['loc' => $base . '/reserva', 'changefreq' => 'weekly', 'priority' => '0.7']];
    foreach (allListings() as $l) {
        if (($l['active'] ?? true) === false) continue;
        $urls[] = ['loc' => $base . '/p/' . ($l['slug'] ?? $l['id']), 'lastmod' => isset($l['createdAt']) ? substr((string)$l['createdAt'], 0, 10) : null, 'changefreq' => 'weekly', 'priority' => '0.8'];
    }
    echo '<?xml version="1.0" encoding="UTF-8"?>' . "\n<urlset xmlns=\"http://www.sitemaps.org/schemas/sitemap/0.9\">\n";
    foreach ($urls as $u) {
        echo '<url><loc>' . htmlspecialchars($u['loc'], ENT_XML1) . '</loc>';
        if (!empty($u['lastmod']) && Booking::isDate($u['lastmod'])) echo '<lastmod>' . $u['lastmod'] . '</lastmod>';
        echo '<changefreq>' . $u['changefreq'] . '</changefreq><priority>' . $u['priority'] . '</priority></url>' . "\n";
    }
    echo "</urlset>\n";
    exit;
}

if ($path === '/api/rates' && $method === 'GET') {
    $fallback = ['COP' => 1, 'USD' => 4300, 'EUR' => 4680, 'MXN' => 218, 'BRL' => 760, 'ARS' => 4.6, 'CLP' => 4.55, 'PEN' => 1160, 'GBP' => 5450, 'CAD' => 3120, 'JPY' => 28.5, 'CHF' => 4860];
    $cached = Store::read('rates-cache', static fn(): array => []);
    if ($cached && is_array($cached[0] ?? null) && (time() - (int)($cached[0]['fetchedAt'] ?? 0)) < 12 * 3600) {
        Http::json(['base' => 'COP', 'rates' => $cached[0]['rates'], 'date' => $cached[0]['date'] ?? '', 'live' => true, 'cached' => true]);
    }
    $ctx = stream_context_create(['http' => ['timeout' => 10, 'ignore_errors' => true, 'header' => "User-Agent: BiohostelsRates/1.0\r\n"]]);
    $raw = @file_get_contents('https://open.er-api.com/v6/latest/COP', false, $ctx);
    $data = $raw !== false ? json_decode($raw, true) : null;
    if (is_array($data) && ($data['result'] ?? '') === 'success' && is_array($data['rates'] ?? null)) {
        $rates = [];
        foreach (['USD', 'EUR', 'MXN', 'BRL', 'ARS', 'CLP', 'PEN', 'GBP', 'CAD', 'JPY', 'CHF'] as $cur) {
            $perCop = (float)($data['rates'][$cur] ?? 0);
            if ($perCop > 0) $rates[$cur] = 1 / $perCop;
        }
        $date = (string)($data['time_last_update_utc'] ?? gmdate('r'));
        Store::write('rates-cache', [['rates' => $rates, 'date' => $date, 'fetchedAt' => time()]]);
        Http::json(['base' => 'COP', 'rates' => $rates, 'date' => $date, 'live' => true, 'cached' => false]);
    }
    Http::json(['base' => 'COP', 'rates' => $fallback, 'date' => 'referencia', 'live' => false, 'cached' => false]);
}

if (in_array($path, ['/api/config', '/api/site'], true) && $method === 'GET') {
    Http::json(Store::read('site-settings', 'defaultSettings'));
}

if ($path === '/api/listings' && $method === 'GET') {
    Http::json(['listings' => Catalog::listings(), 'plans' => Catalog::plans()]);
}

if ($path === '/api/availability' && $method === 'GET') {
    $id = Http::query('listingId');
    $listing = Catalog::find($id);
    if ($listing === null) Http::error('Alojamiento no encontrado.', 404);
    $in = Http::query('checkIn');
    $out = Http::query('checkOut');
    $guests = max(1, (int)Http::query('guests', '1'));
    $res = reservations();
    $ch = refreshChannels(2, 2);
    if ($in === '' || $out === '') {
        Http::json([
            'listingId' => $id,
            'occupied' => Booking::check($listing, $ch, $res, '0001-01-01', '0001-01-02')['sources'],
            'sources' => Booking::occupancy($listing, $ch, $res),
            'constraints' => [
                'minStay' => (int)($listing['minStay'] ?? 1),
                'maxStay' => (int)($listing['maxStay'] ?? 0),
                'maxGuests' => (int)($listing['huespedes'] ?? 1),
            ],
        ]);
    }
    $issues = Booking::validateStay($listing, $in, $out, $guests);
    $check = Booking::check($listing, $ch, $res, $in, $out);
    $user = Auth::current();
    $quote = $issues ? null : Booking::quote($listing, $in, $out, $guests, $user !== null, rateFor($listing));
    Http::json([
        'listingId' => $id,
        'checkIn' => $in,
        'checkOut' => $out,
        'guests' => $guests,
        'issues' => $issues,
        'available' => !$issues && $check['available'],
        'conflicts' => $check['conflicts'],
        'quote' => $quote,
    ]);
}

if ($path === '/api/availability/search' && $method === 'GET') {
    $in = Http::query('checkIn');
    $out = Http::query('checkOut');
    $guests = max(1, (int)Http::query('guests', '1'));
    if (!Booking::isDate($in) || !Booking::isDate($out) || $out <= $in) Http::error('Fechas inválidas.');
    $res = reservations();
    $ch = refreshChannels(3, 2);
    $results = [];
    foreach (Catalog::listings() as $listing) {
        $issues = Booking::validateStay($listing, $in, $out, $guests);
        $check = Booking::check($listing, $ch, $res, $in, $out);
        $results[] = [
            'listingId' => $listing['id'],
            'slug' => $listing['slug'] ?? $listing['id'],
            'available' => !$issues && $check['available'],
            'issues' => $issues,
            'conflicts' => $check['conflicts'],
        ];
    }
    Http::json(['results' => $results]);
}

if ($path === '/api/auth/register' && $method === 'POST') {
    Http::json(['user' => Auth::register(Http::body())]);
}

if ($path === '/api/auth/login' && $method === 'POST') {
    Http::json(['user' => Auth::login(Http::body())]);
}

if ($path === '/api/auth/logout' && $method === 'POST') {
    $_SESSION = [];
    Http::json(['ok' => true]);
}

if ($path === '/api/auth/me' && $method === 'GET') {
    Http::json(['user' => Auth::current()]);
}

if ($path === '/api/reservations' && $method === 'POST') {
    $b = Http::body();
    $id = (string)($b['listingId'] ?? '');
    $listing = Catalog::find($id);
    if ($listing === null) Http::error('Alojamiento no encontrado.', 404);
    $in = (string)($b['checkIn'] ?? '');
    $out = (string)($b['checkOut'] ?? '');
    $guests = max(1, (int)($b['guests'] ?? 1));
    $issues = Booking::validateStay($listing, $in, $out, $guests);
    if ($issues) Http::error($issues[0]['message'], 422, ['issues' => $issues]);
    $user = Auth::current();
    $consent = !empty($b['consent']) || $user !== null;
    if (!$consent) Http::error('Debes aceptar el tratamiento de datos (Ley 1581 de 2012).', 422);
    $name = trim((string)($b['nombre'] ?? $b['name'] ?? ($user['name'] ?? '')));
    $email = strtolower(trim((string)($b['email'] ?? ($user['email'] ?? ''))));
    if ($name === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) Http::error('Nombre y correo válidos son obligatorios.', 422);
    $requestId = (string)($b['requestId'] ?? '');
    $cfg = Payments::config();
    $code = 'BH-' . strtoupper(bin2hex(random_bytes(4)));
    $created = null;
    $ch = refreshChannels(2, 2);

    Store::update('reservations', static fn(): array => [], static function (array $rows) use ($id, $in, $out, $guests, $name, $email, $b, $requestId, $listing, $user, $cfg, $code, $ch, &$created): ?array {
        if ($requestId !== '') {
            foreach ($rows as $r) {
                if (($r['requestId'] ?? '') === $requestId && ($r['email'] ?? '') === $email) {
                    $created = $r;
                    return null;
                }
            }
        }
        $check = Booking::check($listing, $ch, $rows, $in, $out);
        if (!$check['available']) {
            $created = ['error' => 'Las fechas ya no están disponibles.', 'conflicts' => $check['conflicts']];
            return null;
        }
        $registered = $user !== null;
        $quote = Booking::quote($listing, $in, $out, $guests, $registered, rateFor($listing));
        $r = [
            'id' => 'res_' . bin2hex(random_bytes(8)),
            'code' => $code,
            'listingId' => $id,
            'listingTitle' => $listing['titulo'] ?? '',
            'checkIn' => $in,
            'checkOut' => $out,
            'guests' => $guests,
            'name' => $name,
            'email' => $email,
            'phone' => (string)($b['telefono'] ?? $b['phone'] ?? ''),
            'base' => $quote['base'],
            'commission' => $quote['commission'],
            'total' => $quote['total'],
            'nights' => $quote['nights'],
            'status' => $cfg === null ? 'confirmada' : 'pendiente_pago',
            'requestId' => $requestId,
            'createdAt' => gmdate('c'),
            'consent' => ['version' => '2026-10-31', 'at' => gmdate('c'), 'ip' => $_SERVER['REMOTE_ADDR'] ?? ''],
            'payment' => ['provider' => $cfg === null ? 'manual' : 'wompi', 'status' => $cfg === null ? 'no_aplica' : 'pendiente'],
        ];
        if ($cfg !== null) {
            $r['holdUntil'] = gmdate('c', time() + 1800);
            $cents = (int)round($r['total']) * 100;
            $r['payment']['reference'] = $code;
            $r['payment']['amountInCents'] = $cents;
            $r['payment']['url'] = Payments::checkoutUrl($cfg, $code, $cents, Config::siteUrl() . '/reserva/' . $code, $email, $name);
        }
        $rows[] = $r;
        $created = $r;
        return ['rows' => $rows, 'result' => $r];
    });

    if (!is_array($created)) Http::error((string)$created, 409, $created['conflicts'] ?? []);
    if (isset($created['error'])) Http::error($created['error'], 409, ['conflicts' => $created['conflicts'] ?? []]);
    $subject = $created['status'] === 'confirmada' ? 'Reserva confirmada — Biohostels' : 'Completa el pago de tu reserva — Biohostels';
    Mail::send($created['email'], $subject, 'Código: ' . $created['code'] . ' · Total: $' . $created['total'] . ' COP', '<p>Código: <strong>' . htmlspecialchars($created['code']) . '</strong></p><p>Total: $' . $created['total'] . ' COP</p>');
    Http::json(['reservation' => $created, 'payment' => $created['payment']], 201);
}

if ($path === '/api/reservations' && $method === 'GET') {
    $user = Auth::current();
    if ($user === null) Http::error('Debes iniciar sesión.', 401);
    $rows = array_values(array_filter(reservations(), static fn($r) => ($r['email'] ?? '') === $user['email']));
    Http::json(['reservations' => $rows]);
}

if (preg_match('#^/api/reservations/([^/]+)$#', $path, $m) && $method === 'GET') {
    $r = findReservation(rawurldecode($m[1]));
    if ($r === null) Http::error('Reserva no encontrada.', 404);
    $r['holdExpired'] = ($r['status'] ?? '') === 'pendiente_pago' && strtotime((string)($r['holdUntil'] ?? '')) <= time();
    Http::json(['reservation' => $r]);
}

if (preg_match('#^/api/calendar/([^/]+)$#', $path, $m) && $method === 'GET') {
    header('Content-Type: text/calendar; charset=utf-8');
    header('Cache-Control: public, max-age=300, s-maxage=300');
    echo ICal::feed(rawurldecode($m[1]), reservations());
    exit;
}

if ($path === '/api/payments/wompi' && $method === 'POST') {
    $cfg = Payments::config();
    if ($cfg === null) Http::error('Wompi no configurado.', 503);
    $payload = Http::body();
    if (($payload['event'] ?? '') !== 'transaction.updated') Http::json(['ok' => true, 'ignored' => true]);
    if (!Payments::verifyEvent($cfg, $payload)) Http::error('Firma inválida.', 401);
    $tx = $payload['data']['transaction'] ?? [];
    $reference = (string)($tx['reference'] ?? '');
    $found = null;
    $listings = Catalog::listings();
    Store::update('reservations', static fn(): array => [], static function (array $rows) use ($reference, $tx, $listings, &$found): ?array {
        foreach ($rows as $i => $r) {
            if (($r['payment']['reference'] ?? '') !== $reference) continue;
            if (($r['payment']['transactionId'] ?? '') === ($tx['id'] ?? '') && ($r['status'] ?? '') === 'confirmada') {
                $found = $r;
                return null;
            }
            $outcome = Payments::outcome((string)($tx['status'] ?? ''));
            if ($outcome === 'pendiente') { $found = $r; return null; }
            $confirm = $outcome === 'aprobado';
            if ($confirm) {
                // Pago tardío: si las fechas ya se vendieron, no reconfirma.
                $others = [];
                foreach ($rows as $j => $other) {
                    if ($j !== $i) $others[] = $other;
                }
                $listing = ['id' => (string)($r['listingId'] ?? '')];
                foreach ($listings as $candidate) {
                    if (($candidate['id'] ?? '') === $listing['id']) { $listing = $candidate; break; }
                }
                $check = Booking::check($listing, channels(), $others, (string)($r['checkIn'] ?? ''), (string)($r['checkOut'] ?? ''));
                if (!$check['available']) $confirm = false;
            }
            $rows[$i]['status'] = $confirm ? 'confirmada' : 'cancelada';
            $rows[$i]['payment']['status'] = $outcome;
            $rows[$i]['payment']['transactionId'] = $tx['id'] ?? '';
            unset($rows[$i]['holdUntil']);
            $found = $rows[$i];
            return ['rows' => $rows, 'result' => $rows[$i]];
        }
        return null;
    });
    Http::json(['ok' => true, 'reservation' => $found]);
}

/* ---------------- Fase 2: panel, admin y gestión ---------------- */

if ($path === '/api/admin/bootstrap' && $method === 'GET') {
    $users = Auth::users();
    $me = Auth::current();
    Http::json(['hasAdmin' => (bool)array_filter($users, static fn($u) => ($u['role'] ?? '') === 'admin'), 'isAdmin' => ($me['role'] ?? '') === 'admin', 'me' => $me]);
}

if ($path === '/api/admin/bootstrap' && $method === 'POST') {
    $b = Http::body();
    $setupKey = Config::get('ADMIN_SETUP_KEY');
    if ($setupKey === '') Http::error('ADMIN_SETUP_KEY no está configurado en el servidor.', 503);
    if ((string)($b['setupKey'] ?? '') !== $setupKey) Http::error('Clave de instalación incorrecta.', 403);
    $email = strtolower(trim((string)($b['email'] ?? '')));
    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) Http::error('Correo obligatorio.', 400);
    $created = null;
    Store::update('users', static fn(): array => [], static function (array $rows) use ($b, $email, &$created): ?array {
        foreach ($rows as $i => $u) {
            if (($u['email'] ?? '') === $email) {
                $rows[$i]['role'] = 'admin';
                $created = Auth::public($rows[$i]);
                return ['rows' => $rows, 'result' => $created];
            }
        }
        $name = trim((string)($b['name'] ?? ''));
        $password = (string)($b['password'] ?? '');
        if ($name === '' || strlen($password) < 6) { $created = ['error' => 'Nombre y contraseña de 6+ caracteres son obligatorios.']; return null; }
        $u = [
            'id' => 'usr_' . bin2hex(random_bytes(8)), 'name' => $name, 'email' => $email,
            'password' => password_hash($password, PASSWORD_DEFAULT), 'plan' => 'premium', 'role' => 'admin',
            'favorites' => [], 'follows' => [], 'createdAt' => gmdate('c'),
        ];
        $rows[] = $u;
        $created = Auth::public($u);
        return ['rows' => $rows, 'result' => $created];
    });
    if (!is_array($created)) Http::error((string)$created, 400);
    if (isset($created['error'])) Http::error($created['error'], 400);
    $_SESSION['user_id'] = $created['id'];
    Http::json(['user' => $created]);
}

if ($path === '/api/admin/overview' && $method === 'GET') {
    Auth::requireAdmin();
    $users = Auth::users();
    $listings = allListings();
    $rs = reservations();
    $confirmed = array_values(array_filter($rs, static fn($r) => ($r['status'] ?? '') === 'confirmada'));
    $gmv = array_sum(array_map(static fn($r) => (float)($r['total'] ?? 0), $confirmed));
    $commissions = array_sum(array_map(static fn($r) => (float)($r['commission'] ?? 0), $confirmed));
    $byPlan = [];
    foreach ($users as $u) {
        $p = (string)($u['plan'] ?? 'gratuito');
        $byPlan[$p] = ($byPlan[$p] ?? 0) + 1;
    }
    $nights = 0;
    foreach ($confirmed as $r) $nights += max(0, strtotime((string)($r['checkOut'] ?? '')) - strtotime((string)($r['checkIn'] ?? ''))) / 86400;
    $active = count(array_filter($listings, static fn($l) => ($l['active'] ?? true) !== false));
    Http::json([
        'users' => count($users), 'admins' => count(array_filter($users, static fn($u) => ($u['role'] ?? '') === 'admin')),
        'byPlan' => $byPlan, 'listings' => count($listings), 'activeListings' => $active,
        'reservations' => count($rs), 'confirmed' => count($confirmed), 'gmv' => $gmv, 'commissions' => $commissions,
        'leads' => count(allLeads()), 'ads' => count(array_filter(allAds(), static fn($a) => ($a['active'] ?? false) === true)),
        'ocupacionProyectada' => $active > 0 ? (int)round(($nights / (30 * $active)) * 100) : 0,
    ]);
}

if ($path === '/api/admin/users' && $method === 'GET') {
    Auth::requireAdmin();
    Http::json(['users' => array_map([Auth::class, 'public'], Auth::users())]);
}

if ($path === '/api/admin/users' && $method === 'PATCH') {
    $me = Auth::requireAdmin();
    $b = Http::body();
    $updated = null;
    Store::update('users', static fn(): array => [], static function (array $rows) use ($b, $me, &$updated): ?array {
        foreach ($rows as $i => $u) {
            if (($u['id'] ?? '') !== (string)($b['id'] ?? '')) continue;
            if (isset($b['banned'])) {
                if ($u['id'] === $me['id']) { $updated = ['error' => 'No puedes banearte a ti mismo.']; return null; }
                $rows[$i]['banned'] = (bool)$b['banned'];
            }
            if (in_array($b['plan'] ?? '', ['gratuito', 'corporativo', 'premium'], true)) $rows[$i]['plan'] = $b['plan'];
            if (in_array($b['role'] ?? '', ['user', 'admin'], true)) {
                if ($u['id'] === $me['id'] && $b['role'] !== 'admin') { $updated = ['error' => 'No puedes quitarte tu propio acceso maestro.']; return null; }
                $rows[$i]['role'] = $b['role'];
            }
            $updated = Auth::public($rows[$i]);
            return ['rows' => $rows, 'result' => $updated];
        }
        return null;
    });
    if (is_array($updated) && isset($updated['error'])) Http::error($updated['error'], 400);
    if ($updated === null) Http::error('No existe.', 404);
    Http::json(['user' => $updated]);
}

if ($path === '/api/admin/users' && $method === 'POST') {
    Auth::requireAdmin();
    $b = Http::body();
    if (($b['action'] ?? '') !== 'reset-password') Http::error('Acción inválida.', 400);
    $temp = 'Bio-' . strtoupper(bin2hex(random_bytes(3)));
    $ok = false;
    Store::update('users', static fn(): array => [], static function (array $rows) use ($b, $temp, &$ok): ?array {
        foreach ($rows as $i => $u) {
            if (($u['id'] ?? '') === (string)($b['id'] ?? '')) {
                $rows[$i]['password'] = password_hash($temp, PASSWORD_DEFAULT);
                $ok = true;
                return ['rows' => $rows, 'result' => true];
            }
        }
        return null;
    });
    if (!$ok) Http::error('No existe.', 404);
    Http::json(['tempPassword' => $temp]);
}

if ($path === '/api/admin/users' && $method === 'DELETE') {
    $me = Auth::requireAdmin();
    $id = Http::query('id');
    if ($id === $me['id']) Http::error('No puedes eliminarte a ti mismo.', 400);
    Store::update('users', static fn(): array => [], static function (array $rows) use ($id): ?array {
        $next = array_values(array_filter($rows, static fn($u) => ($u['id'] ?? '') !== $id));
        return count($next) === count($rows) ? null : ['rows' => $next, 'result' => true];
    });
    Http::json(['ok' => true]);
}

if ($path === '/api/admin/listings' && $method === 'GET') {
    Auth::requireAdmin();
    Http::json(['listings' => allListings()]);
}

if ($path === '/api/admin/listings' && $method === 'PATCH') {
    Auth::requireAdmin();
    $b = Http::body();
    $updated = null;
    Store::update('listings', static fn(): array => Catalog::listings(), static function (array $rows) use ($b, &$updated): ?array {
        foreach ($rows as $i => $l) {
            if (($l['id'] ?? '') !== (string)($b['id'] ?? '')) continue;
            if (isset($b['active'])) $rows[$i]['active'] = (bool)$b['active'];
            if (isset($b['featured'])) $rows[$i]['featured'] = (bool)$b['featured'];
            $updated = $rows[$i];
            return ['rows' => $rows, 'result' => $updated];
        }
        return null;
    });
    if ($updated === null) Http::error('No existe.', 404);
    Http::json(['listing' => $updated]);
}

if ($path === '/api/admin/reservations' && $method === 'GET') {
    Auth::requireAdmin();
    Http::json(['reservations' => reservations()]);
}

if ($path === '/api/admin/reservations' && $method === 'PATCH') {
    Auth::requireAdmin();
    $b = Http::body();
    $updated = null;
    Store::update('reservations', static fn(): array => [], static function (array $rows) use ($b, &$updated): ?array {
        foreach ($rows as $i => $r) {
            if (($r['id'] ?? '') !== (string)($b['id'] ?? '')) continue;
            $status = (string)($b['status'] ?? '');
            if (in_array($status, ['confirmada', 'cancelada'], true)) {
                $rows[$i]['status'] = $status;
                if ($status === 'cancelada') unset($rows[$i]['holdUntil']);
            }
            $updated = $rows[$i];
            return ['rows' => $rows, 'result' => $updated];
        }
        return null;
    });
    if ($updated === null) Http::error('No existe.', 404);
    Http::json(['reservation' => $updated]);
}

if ($path === '/api/admin/settings' && $method === 'GET') {
    Auth::requireAdmin();
    Http::json(Store::read('site-settings', 'defaultSettings'));
}

if ($path === '/api/admin/settings' && $method === 'PATCH') {
    Auth::requireAdmin();
    $settings = array_replace_recursive(Store::read('site-settings', 'defaultSettings'), Http::body());
    Store::write('site-settings', $settings);
    Http::json($settings);
}

if ($path === '/api/leads' && $method === 'POST') {
    $b = Http::body();
    $email = strtolower(trim((string)($b['email'] ?? '')));
    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) Http::error('Correo válido obligatorio.', 422);
    $lead = ['id' => 'led_' . bin2hex(random_bytes(6)), 'name' => (string)($b['name'] ?? ''), 'email' => $email, 'message' => (string)($b['message'] ?? ''), 'createdAt' => gmdate('c')];
    $rows = allLeads();
    $rows[] = $lead;
    saveLeads($rows);
    Http::json(['lead' => $lead], 201);
}

if ($path === '/api/leads' && $method === 'GET') {
    Auth::requireAdmin();
    Http::json(['leads' => allLeads()]);
}

if (in_array($path, ['/api/favorites', '/api/follows'], true) && $method === 'POST') {
    $me = Auth::require();
    $b = Http::body();
    $id = (string)($b['id'] ?? '');
    if ($id === '') Http::error('Falta id.', 400);
    $field = $path === '/api/favorites' ? 'favorites' : 'follows';
    $out = null;
    Store::update('users', static fn(): array => [], static function (array $rows) use ($me, $id, $field, &$out): ?array {
        foreach ($rows as $i => $u) {
            if (($u['id'] ?? '') !== $me['id']) continue;
            $current = $u[$field] ?? [];
            $rows[$i][$field] = in_array($id, $current, true) ? array_values(array_filter($current, static fn($x) => $x !== $id)) : array_merge($current, [$id]);
            $out = Auth::public($rows[$i]);
            return ['rows' => $rows, 'result' => $out];
        }
        return null;
    });
    Http::json(['user' => $out]);
}

if ($path === '/api/reviews' && $method === 'GET') {
    $listingId = Http::query('listingId');
    $rows = array_values(array_filter(Store::read('reviews', static fn(): array => []), static fn($r) => $listingId === '' || ($r['listingId'] ?? '') === $listingId));
    Http::json(['reviews' => $rows]);
}

if ($path === '/api/reviews' && $method === 'POST') {
    $me = Auth::require();
    $b = Http::body();
    $review = [
        'id' => 'rev_' . bin2hex(random_bytes(6)), 'listingId' => (string)($b['listingId'] ?? ''),
        'rating' => max(1, min(5, (int)($b['rating'] ?? 5))), 'text' => substr((string)($b['text'] ?? ''), 0, 1000),
        'name' => $me['name'], 'createdAt' => gmdate('c'),
    ];
    if ($review['listingId'] === '' || $review['text'] === '') Http::error('Faltan datos.', 422);
    Store::update('reviews', static fn(): array => [], static function (array $rows) use ($review): array {
        $rows[] = $review;
        return ['rows' => $rows, 'result' => $review];
    });
    Http::json(['review' => $review], 201);
}

if ($path === '/api/listings' && $method === 'GET' && Http::query('scope') === 'mine') {
    $me = Auth::require();
    Http::json(['listings' => array_values(array_filter(allListings(), static fn($l) => ($l['ownerId'] ?? '') === $me['id']))]);
}

if ($path === '/api/listings' && $method === 'POST') {
    $me = Auth::require();
    $b = Http::body();
    $titulo = substr(trim((string)($b['titulo'] ?? '')), 0, 140);
    $imagenes = is_array($b['imagenes'] ?? null) ? array_values(array_filter($b['imagenes'], 'is_string')) : [];
    if (!$imagenes && !empty($b['imagen'])) $imagenes = [(string)$b['imagen']];
    if ($titulo === '') Http::error('Falta el título.', 400);
    if (!$imagenes) Http::error('Elige al menos 1 imagen.', 400);
    $tipo = ($b['tipo'] ?? '') === 'subarriendo' ? 'subarriendo' : 'reserva';
    $rnt = Legal::normalizeRnt($b['rnt'] ?? null);
    if (!Legal::validRnt($rnt)) Http::error('El RNT es obligatorio para publicar (Decreto 1836 de 2021).', 400);
    if ($tipo === 'subarriendo' && empty($b['subleaseDeclared'])) Http::error('Debes declarar autorización escrita del propietario (Ley 820 de 2003, art. 17).', 400);
    $maxListings = $me['plan'] === 'gratuito' ? 1 : ($me['plan'] === 'corporativo' ? 20 : 9999);
    $maxPhotos = $me['plan'] === 'gratuito' ? 5 : 30;
    $mine = array_filter(allListings(), static fn($l) => ($l['ownerId'] ?? '') === $me['id']);
    if (count($mine) >= $maxListings) Http::error("Tu plan {$me['plan']} permite $maxListings alojamiento(s). Sube de plan.", 403);
    if (count($imagenes) > $maxPhotos) Http::error("Tu plan {$me['plan']} permite $maxPhotos fotos.", 403);
    $slug = slugify((string)($b['slug'] ?? $titulo));
    foreach (allListings() as $l) if (($l['slug'] ?? '') === $slug) $slug .= '-' . substr(strtolower(bin2hex(random_bytes(2))), 0, 4);
    $nuevo = [
        'id' => 'lst_' . bin2hex(random_bytes(8)), 'titulo' => $titulo, 'tipo' => $tipo,
        'categoria' => $tipo === 'subarriendo' ? 'Subarriendo' : (string)($b['categoria'] ?? 'Hostel'),
        'ciudad' => substr((string)($b['ciudad'] ?? 'Por definir'), 0, 100),
        'direccion' => substr((string)($b['direccion'] ?? ''), 0, 200),
        'precioNoche' => (float)($b['precioNoche'] ?? 0), 'precioMes' => !empty($b['precioMes']) ? (float)$b['precioMes'] : null,
        'rating' => 5.0, 'resenas' => 0, 'huespedes' => max(1, (int)($b['huespedes'] ?? 2)),
        'imagen' => $imagenes[0], 'galeria' => array_slice($imagenes, 0, $maxPhotos),
        'descripcion' => $me['plan'] === 'gratuito' ? substr((string)($b['descripcion'] ?? ''), 0, 300) : (string)($b['descripcion'] ?? 'Sin descripción.'),
        'amenidades' => is_array($b['amenidades'] ?? null) ? $b['amenidades'] : [],
        'politicas' => (string)($b['politicas'] ?? 'Check-in 15:00 · Check-out 12:00.'),
        'checkIn' => substr((string)($b['checkIn'] ?? '15:00'), 0, 10), 'checkOut' => substr((string)($b['checkOut'] ?? '12:00'), 0, 10),
        'cancellationPolicy' => substr((string)($b['cancellationPolicy'] ?? 'Cancelación gratuita hasta 48h antes del check-in.'), 0, 500),
        'houseRules' => is_array($b['houseRules'] ?? null) ? array_slice($b['houseRules'], 0, 10) : [],
        'minStay' => max(1, (int)($b['minStay'] ?? 1)), 'maxStay' => (int)($b['maxStay'] ?? 30),
        'breakfastIncluded' => !empty($b['breakfastIncluded']),
        'anfitrion' => ['nombre' => $me['name'], 'plan' => $me['plan'], 'verificado' => $me['plan'] !== 'gratuito', 'avatar' => strtoupper(substr($me['name'], 0, 1)), 'seguidores' => 0],
        'fechasOcupadasBooking' => [], 'fechasOcupadasAirbnb' => [], 'ownerId' => $me['id'],
        'active' => $tipo !== 'subarriendo', 'featured' => false, 'slug' => $slug,
        'rnt' => $rnt, 'legalVersion' => Legal::VERSION,
        'subleaseAuth' => $tipo === 'subarriendo' ? ['confirmed' => true] : null,
        'createdAt' => gmdate('c'),
    ];
    Store::update('listings', static fn(): array => Catalog::listings(), static function (array $rows) use ($nuevo): array {
        array_unshift($rows, $nuevo);
        return ['rows' => $rows, 'result' => $nuevo];
    });
    Http::json(['listing' => $nuevo, 'requiresSubleaseDoc' => $tipo === 'subarriendo'], 201);
}

if ($path === '/api/listings' && $method === 'PATCH') {
    $me = Auth::require();
    $b = Http::body();
    $updated = null;
    Store::update('listings', static fn(): array => Catalog::listings(), static function (array $rows) use ($b, $me, &$updated): ?array {
        foreach ($rows as $i => $l) {
            if (($l['id'] ?? '') !== (string)($b['id'] ?? '')) continue;
            if (($l['ownerId'] ?? '') !== $me['id'] && ($me['role'] ?? '') !== 'admin') { $updated = ['error' => 'No es tu publicación.']; return null; }
            foreach (['titulo', 'descripcion', 'ciudad', 'precioNoche', 'precioMes', 'huespedes', 'minStay', 'maxStay', 'politicas', 'imagen', 'galeria', 'amenidades', 'rnt'] as $f) {
                if (array_key_exists($f, $b)) $rows[$i][$f] = $b[$f];
            }
            if (isset($b['active'])) {
                if ($b['active']) {
                    $issue = Legal::publishIssue($rows[$i]);
                    if ($issue) { $updated = ['error' => $issue]; return null; }
                }
                $rows[$i]['active'] = (bool)$b['active'];
            }
            $updated = $rows[$i];
            return ['rows' => $rows, 'result' => $updated];
        }
        return null;
    });
    if (is_array($updated) && isset($updated['error'])) Http::error($updated['error'], 403);
    if ($updated === null) Http::error('No existe.', 404);
    Http::json(['listing' => $updated]);
}

if ($path === '/api/listings' && $method === 'DELETE') {
    $me = Auth::require();
    $id = Http::query('id');
    $found = false;
    Store::update('listings', static fn(): array => Catalog::listings(), static function (array $rows) use ($id, $me, &$found): ?array {
        foreach ($rows as $l) {
            if (($l['id'] ?? '') === $id && (($l['ownerId'] ?? '') === $me['id'] || ($me['role'] ?? '') === 'admin')) $found = true;
        }
        return $found ? ['rows' => array_values(array_filter($rows, static fn($l) => ($l['id'] ?? '') !== $id)), 'result' => true] : null;
    });
    if (!$found) Http::error('No existe o no es tu publicación.', 404);
    $ch = array_values(array_filter(allChannels(), static fn($c) => ($c['listingId'] ?? '') !== $id));
    saveChannels($ch);
    Http::json(['ok' => true]);
}

if ($path === '/api/listing-channels' && $method === 'GET') {
    $me = Auth::require();
    $listingId = Http::query('listingId');
    if ($listingId === '') Http::error('Falta listingId.', 400);
    if (!canEditListing($me, $listingId)) Http::error('Sin permiso.', 403);
    Http::json(['channels' => array_values(array_filter(allChannels(), static fn($c) => ($c['listingId'] ?? '') === $listingId))]);
}

if ($path === '/api/listing-channels' && $method === 'POST') {
    $me = Auth::require();
    $b = Http::body();
    $listingId = (string)($b['listingId'] ?? '');
    $platform = substr(trim((string)($b['platform'] ?? '')), 0, 40);
    if ($listingId === '' || $platform === '') Http::error('Faltan datos.', 400);
    if (!canEditListing($me, $listingId)) Http::error('Sin permiso.', 403);
    $ch = [
        'id' => 'lch_' . bin2hex(random_bytes(6)), 'listingId' => $listingId, 'platform' => $platform,
        'url' => substr((string)($b['url'] ?? ''), 0, 500), 'icalUrl' => substr((string)($b['icalUrl'] ?? ''), 0, 500),
        'occupied' => [], 'lastSync' => 'nunca',
    ];
    $rows = allChannels();
    array_unshift($rows, $ch);
    saveChannels($rows);
    Http::json(['channel' => $ch], 201);
}

if ($path === '/api/listing-channels' && $method === 'PATCH') {
    $me = Auth::require();
    $b = Http::body();
    $rows = allChannels();
    $found = false;
    foreach ($rows as $i => $ch) {
        if (($ch['id'] ?? '') !== (string)($b['id'] ?? '')) continue;
        if (!canEditListing($me, (string)($ch['listingId'] ?? ''))) Http::error('Sin permiso.', 403);
        if (empty($ch['icalUrl'])) Http::error('Este canal no tiene calendario iCal.', 400);
        try {
            $rows[$i]['occupied'] = IcalSync::fetch((string)$ch['icalUrl']);
            $rows[$i]['lastSync'] = gmdate('c');
        } catch (Throwable $e) {
            Http::error('No pude leer el calendario: ' . $e->getMessage(), 502);
        }
        saveChannels($rows);
        $found = true;
        Http::json(['channel' => $rows[$i], 'nights' => count($rows[$i]['occupied'])]);
    }
    if (!$found) Http::error('No existe.', 404);
}

if ($path === '/api/listing-channels' && $method === 'DELETE') {
    $me = Auth::require();
    $id = Http::query('id');
    $rows = allChannels();
    foreach ($rows as $ch) {
        if (($ch['id'] ?? '') === $id && !canEditListing($me, (string)($ch['listingId'] ?? ''))) Http::error('Sin permiso.', 403);
    }
    $next = array_values(array_filter($rows, static fn($ch) => ($ch['id'] ?? '') !== $id));
    saveChannels($next);
    Http::json(['ok' => true]);
}

if ($path === '/panel' && $method === 'GET') {
    Pages::panel(Auth::current(), allListings(), reservations(), allChannels());
    exit;
}

if ($path === '/admin' && $method === 'GET') {
    Pages::admin(Auth::current(), Auth::users());
    exit;
}

if ($path === '/' && $method === 'GET') {
    Pages::home(Catalog::listings(), defaultSettings(), Auth::current());
    exit;
}

if (preg_match('#^/p/([^/]+)$#', $path, $m) && $method === 'GET') {
    $listing = Catalog::find(rawurldecode($m[1]));
    if ($listing === null) Http::error('Alojamiento no encontrado.', 404);
    Pages::listing($listing, Auth::current());
    exit;
}

if ($path === '/reserva' && $method === 'GET') {
    Pages::bookingPage(Catalog::listings(), Auth::current());
    exit;
}

Http::error('Ruta no encontrada.', 404);
