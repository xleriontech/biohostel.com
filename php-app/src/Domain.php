<?php
declare(strict_types=1);

final class Catalog
{
    private static ?array $data = null;

    public static function all(): array
    {
        if (self::$data === null) {
            $file = dirname(__DIR__) . '/data/catalog.json';
            self::$data = is_file($file) ? (json_decode((string)file_get_contents($file), true) ?: []) : [];
        }
        return self::$data;
    }

    public static function listings(): array
    {
        return self::all()['listings'] ?? [];
    }

    public static function plans(): array
    {
        return self::all()['plans'] ?? [];
    }

    public static function find(string $id): ?array
    {
        foreach (self::listings() as $l) {
            if (($l['id'] ?? '') === $id || ($l['slug'] ?? '') === $id) return $l;
        }
        return null;
    }

    public static function rate(string $plan): float
    {
        return match ($plan) {
            'premium' => 0.0,
            'corporativo' => 0.05,
            default => 0.10,
        };
    }
}

final class Booking
{
    public static function isDate(string $v): bool
    {
        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $v)) return false;
        $d = DateTimeImmutable::createFromFormat('!Y-m-d', $v, new DateTimeZone('UTC'));
        return $d !== false && $d->format('Y-m-d') === $v;
    }

    public static function nights(string $in, string $out): array
    {
        if (!self::isDate($in) || !self::isDate($out)) return [];
        $start = new DateTimeImmutable($in . 'T12:00:00Z');
        $end = new DateTimeImmutable($out . 'T12:00:00Z');
        $days = [];
        while ($start < $end) {
            $days[] = $start->format('Y-m-d');
            $start = $start->modify('+1 day');
        }
        return $days;
    }

    public static function stayLength(string $in, string $out): int
    {
        return count(self::nights($in, $out));
    }

    public static function addDays(string $date, int $days): string
    {
        return (new DateTimeImmutable($date . 'T12:00:00Z'))->modify(($days >= 0 ? '+' : '') . $days . ' days')->format('Y-m-d');
    }

    public static function validateStay(array $listing, string $in, string $out, int $guests): array
    {
        $issues = [];
        if (($listing['active'] ?? true) === false) {
            $issues[] = ['code' => 'inactive', 'message' => 'Este alojamiento no está disponible.'];
        }
        if (!self::isDate($in) || !self::isDate($out)) {
            $issues[] = ['code' => 'invalid_dates', 'message' => 'Fechas inválidas.'];
            return $issues;
        }
        if ($out <= $in) $issues[] = ['code' => 'date_order', 'message' => 'La salida debe ser posterior a la entrada.'];
        if ($in < gmdate('Y-m-d')) $issues[] = ['code' => 'past', 'message' => 'La fecha de entrada ya pasó.'];
        $nights = self::stayLength($in, $out);
        $min = max(1, (int)($listing['minStay'] ?? 1));
        if ($nights > 0 && $nights < $min) {
            $issues[] = ['code' => 'min_stay', 'message' => "La estancia mínima es de $min noche" . ($min === 1 ? '' : 's') . '.'];
        }
        $max = (int)($listing['maxStay'] ?? 0);
        if ($max > 0 && $nights > $max) {
            $issues[] = ['code' => 'max_stay', 'message' => "La estancia máxima es de $max noches."];
        }
        $capacity = max(1, (int)($listing['huespedes'] ?? 1));
        if ($guests < 1) {
            $issues[] = ['code' => 'guests', 'message' => 'Indica al menos un huésped.'];
        } elseif ($guests > $capacity) {
            $issues[] = ['code' => 'capacity', 'message' => "Este alojamiento admite hasta $capacity huéspedes."];
        }
        return $issues;
    }

    public static function blocks(array $r, ?int $now = null): bool
    {
        $now ??= time();
        if (($r['status'] ?? '') === 'confirmada') return true;
        if (($r['status'] ?? '') !== 'pendiente_pago') return false;
        $hold = $r['holdUntil'] ?? null;
        if (!$hold) return true;
        return strtotime((string)$hold) > $now;
    }

    public static function occupancy(array $listing, array $channels, array $reservations): array
    {
        $byPlatform = [];
        $add = static function (string $platform, array $dates) use (&$byPlatform): void {
            if (!$dates) return;
            $name = preg_match('/^booking/i', $platform) ? 'Booking' : (preg_match('/^airbnb/i', $platform) ? 'Airbnb' : $platform);
            foreach ($dates as $raw) {
                $day = substr((string)$raw, 0, 10);
                if (self::isDate($day)) $byPlatform[$name][$day] = true;
            }
        };
        $add('Booking', $listing['fechasOcupadasBooking'] ?? []);
        $add('Airbnb', $listing['fechasOcupadasAirbnb'] ?? []);
        foreach ($channels as $ch) {
            if (($ch['listingId'] ?? '') === ($listing['id'] ?? '')) $add((string)($ch['platform'] ?? ''), $ch['occupied'] ?? []);
        }
        $internal = [];
        foreach ($reservations as $r) {
            if (($r['listingId'] ?? '') === ($listing['id'] ?? '') && self::blocks($r)) {
                $internal = array_merge($internal, self::nights((string)($r['checkIn'] ?? ''), (string)($r['checkOut'] ?? '')));
            }
        }
        $add('Biohostels', $internal);
        $out = [];
        foreach ($byPlatform as $platform => $dates) {
            $days = array_keys($dates);
            sort($days);
            $out[] = ['platform' => $platform, 'dates' => $days];
        }
        return $out;
    }

    public static function check(array $listing, array $channels, array $reservations, string $in, string $out): array
    {
        $nights = self::nights($in, $out);
        $sources = self::occupancy($listing, $channels, $reservations);
        $wanted = array_flip($nights);
        $conflicts = [];
        foreach ($sources as $source) {
            $hit = array_values(array_filter($source['dates'], static fn($d) => isset($wanted[$d])));
            if ($hit) $conflicts[] = ['platform' => $source['platform'], 'dates' => $hit];
        }
        return [
            'nights' => $nights,
            'sources' => $sources,
            'conflicts' => $conflicts,
            'available' => count($nights) > 0 && count($conflicts) === 0,
        ];
    }

    private static function demand(string $tipo, string $in, string $out): float
    {
        if ($tipo !== 'reserva') return 0.0;
        $nights = self::stayLength($in, $out);
        $score = 0.0;
        $cursor = new DateTimeImmutable($in . 'T12:00:00Z');
        for ($i = 0; $i < $nights; $i++) {
            $weekday = (int)$cursor->format('w');
            $month = (int)$cursor->format('n');
            $day = (int)$cursor->format('j');
            if ($weekday === 5 || $weekday === 6) $score += 0.08;
            if (($month === 12 && $day >= 20) || ($month === 1 && $day <= 10)) $score += 0.12;
            elseif ($month === 6 || $month === 7) $score += 0.05;
            $cursor = $cursor->modify('+1 day');
        }
        return $nights > 0 ? min(0.2, $score / $nights) : 0.0;
    }

    public static function price(array $listing, string $in, string $out, int $guests, bool $registered): int
    {
        $nights = max(1, self::stayLength($in, $out));
        $tipo = (string)($listing['tipo'] ?? 'reserva');
        $base = ($tipo === 'subarriendo' && !empty($listing['precioMes']))
            ? (float)$listing['precioMes']
            : (float)($listing['precioNoche'] ?? 0) * $nights;
        $discount = 0.0;
        if ($registered) {
            if ($tipo === 'subarriendo') $discount = min(0.2, $nights / 90);
            elseif ($nights >= 14) $discount = 0.15;
            elseif ($nights >= 7) $discount = 0.10;
        }
        $baseGuests = max(2, (int)($listing['huespedes'] ?? 2));
        $extra = $registered ? max(0, $guests - $baseGuests) * 0.1 : 0.0;
        return (int)round($base * (1 + $extra + self::demand($tipo, $in, $out)) * (1 - $discount));
    }

    public static function quote(array $listing, string $in, string $out, int $guests, bool $registered, float $rate): array
    {
        $base = self::price($listing, $in, $out, $guests, $registered);
        $commission = (int)round($base * $rate);
        return ['base' => $base, 'commission' => $commission, 'rate' => $rate, 'total' => $base + $commission, 'nights' => max(1, self::stayLength($in, $out))];
    }
}

final class Auth
{
    public static function init(): void
    {
        if (session_status() === PHP_SESSION_NONE) session_start();
    }

    public static function users(): array
    {
        return Store::read('users', static fn(): array => []);
    }

    public static function public(array $u): array
    {
        return ['id' => $u['id'] ?? '', 'name' => $u['name'] ?? '', 'email' => $u['email'] ?? '', 'plan' => $u['plan'] ?? 'gratuito', 'role' => $u['role'] ?? 'user', 'banned' => (bool)($u['banned'] ?? false), 'favorites' => $u['favorites'] ?? [], 'follows' => $u['follows'] ?? []];
    }

    public static function current(): ?array
    {
        $id = $_SESSION['user_id'] ?? null;
        if (!$id) return null;
        foreach (self::users() as $u) {
            if (($u['id'] ?? '') === $id && empty($u['banned'])) return self::public($u);
        }
        return null;
    }

    public static function require(): array
    {
        $u = self::current();
        if ($u === null) Http::error('Debes iniciar sesión.', 401);
        return $u;
    }

    public static function requireAdmin(): array
    {
        $u = self::current();
        if ($u === null) Http::error('Debes iniciar sesión.', 401);
        if (($u['role'] ?? '') !== 'admin') Http::error('Acceso de administrador requerido.', 403);
        return $u;
    }

    public static function register(array $b): array
    {
        $name = trim((string)($b['name'] ?? ''));
        $email = strtolower(trim((string)($b['email'] ?? '')));
        $password = (string)($b['password'] ?? '');
        if ($name === '' || !filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($password) < 8) {
            Http::error('Nombre, correo válido y contraseña de al menos 8 caracteres son obligatorios.');
        }
        if (empty($b['consent'])) Http::error('Debes aceptar el tratamiento de datos (Ley 1581 de 2012).');
        $result = null;
        Store::update('users', static fn(): array => [], static function (array $rows) use ($name, $email, $password, &$result): ?array {
            foreach ($rows as $u) {
                if (($u['email'] ?? '') === $email) {
                    $result = ['error' => 'El correo ya está registrado.'];
                    return null;
                }
            }
            $u = [
                'id' => 'usr_' . bin2hex(random_bytes(8)),
                'name' => $name,
                'email' => $email,
                'password' => password_hash($password, PASSWORD_DEFAULT),
                'plan' => 'gratuito',
                'role' => 'user',
                'favorites' => [],
                'follows' => [],
                'consent' => ['version' => '2026-10-31', 'at' => gmdate('c'), 'ip' => $_SERVER['REMOTE_ADDR'] ?? ''],
            ];
            $rows[] = $u;
            $result = self::public($u);
            return ['rows' => $rows, 'result' => $result];
        });
        if (!is_array($result)) Http::error($result ?: 'No se pudo registrar.', 409);
        $_SESSION['user_id'] = $result['id'];
        return $result;
    }

    public static function login(array $b): array
    {
        $email = strtolower(trim((string)($b['email'] ?? '')));
        $password = (string)($b['password'] ?? '');
        foreach (self::users() as $u) {
            if (!empty($u['banned'])) continue;
            if (($u['email'] ?? '') === $email && password_verify($password, (string)($u['password'] ?? ''))) {
                $_SESSION['user_id'] = $u['id'];
                return self::public($u);
            }
        }
        Http::error('Credenciales inválidas.', 401);
    }
}

final class Payments
{
    public static function config(): ?array
    {
        $public = Config::get('WOMPI_PUBLIC_KEY');
        $integrity = Config::get('WOMPI_INTEGRITY_SECRET');
        $events = Config::get('WOMPI_EVENTS_SECRET');
        if (!$public || !$integrity || !$events) return null;
        $url = Config::get('WOMPI_CHECKOUT_URL', 'https://checkout.wompi.co/p/');
        return ['publicKey' => $public, 'integritySecret' => $integrity, 'eventsSecret' => $events, 'checkoutUrl' => rtrim($url, '/') . '/'];
    }

    public static function signature(array $cfg, string $reference, int $cents, string $currency = 'COP'): string
    {
        return hash('sha256', $reference . $cents . $currency . $cfg['integritySecret']);
    }

    public static function checkoutUrl(array $cfg, string $reference, int $cents, string $redirect, string $email = '', string $name = ''): string
    {
        $params = [
            'public-key' => $cfg['publicKey'],
            'currency' => 'COP',
            'amount-in-cents' => (string)$cents,
            'reference' => $reference,
            'signature:integrity' => self::signature($cfg, $reference, $cents),
            'redirect-url' => $redirect,
        ];
        if ($email !== '') $params['customer-data:email'] = $email;
        if ($name !== '') $params['customer-data:full-name'] = $name;
        return $cfg['checkoutUrl'] . '?' . http_build_query($params);
    }

    public static function verifyEvent(array $cfg, array $payload): bool
    {
        $checksum = strtolower((string)($payload['signature']['checksum'] ?? ''));
        $props = $payload['signature']['properties'] ?? [];
        if ($checksum === '' || !is_array($props) || !$props) return false;
        $timestamp = isset($payload['timestamp']) ? (string)$payload['timestamp'] : '';
        $values = '';
        foreach ($props as $prop) {
            $value = self::pick($payload['data'] ?? [], (string)$prop);
            $values .= $value === null ? '' : (string)$value;
        }
        return hash_equals(hash('sha256', $values . $timestamp . $cfg['eventsSecret']), $checksum);
    }

    private static function pick(array $source, string $path): mixed
    {
        $value = $source;
        foreach (explode('.', $path) as $key) {
            if (!is_array($value) || !array_key_exists($key, $value)) return null;
            $value = $value[$key];
        }
        return $value;
    }

    public static function outcome(string $status): string
    {
        return match (strtoupper($status)) {
            'APPROVED' => 'aprobado',
            'DECLINED', 'ERROR' => 'rechazado',
            'VOIDED' => 'expirado',
            default => 'pendiente',
        };
    }
}

final class ICal
{
    public static function feed(string $listingId, array $reservations): string
    {
        $lines = ['BEGIN:VCALENDAR', 'VERSION:2.0', 'PRODID:-//Biohostels//ES', 'METHOD:PUBLISH', 'CALSCALE:GREGORIAN', 'REFRESH-INTERVAL;VALUE=DURATION:PT1H', 'X-PUBLISHED-TTL:PT1H'];
        foreach ($reservations as $r) {
            if (($r['listingId'] ?? '') !== $listingId) continue;
            $status = (string)($r['status'] ?? '');
            $tentative = $status === 'pendiente_pago' && (strtotime((string)($r['holdUntil'] ?? '')) > time());
            if ($status !== 'confirmada' && !$tentative) continue;
            $in = preg_replace('/\D/', '', (string)($r['checkIn'] ?? ''));
            $out = preg_replace('/\D/', '', (string)($r['checkOut'] ?? ''));
            if (!$in || !$out) continue;
            $lines[] = 'BEGIN:VEVENT';
            $lines[] = 'UID:' . ($r['code'] ?? $r['id'] ?? bin2hex(random_bytes(6))) . '@biohostels.com';
            $lines[] = 'DTSTAMP:' . gmdate('Ymd\THis\Z');
            $lines[] = 'DTSTART;VALUE=DATE:' . substr($in, 0, 8);
            $lines[] = 'DTEND;VALUE=DATE:' . substr($out, 0, 8);
            $lines[] = 'STATUS:' . ($tentative ? 'TENTATIVE' : 'CONFIRMED');
            $lines[] = 'SUMMARY:' . ($tentative ? 'Pago pendiente' : 'Reserva Biohostels');
            $lines[] = 'END:VEVENT';
        }
        $lines[] = 'END:VCALENDAR';
        return implode("\r\n", $lines) . "\r\n";
    }
}

final class Mail
{
    public static function send(string $to, string $subject, string $text, string $html): string
    {
        $key = Config::get('RESEND_API_KEY');
        if ($key !== '') {
            $payload = json_encode(['from' => Config::get('MAIL_FROM', 'Biohostels <reservas@biohostels.com>'), 'to' => [$to], 'subject' => $subject, 'text' => $text, 'html' => $html], JSON_UNESCAPED_UNICODE);
            $ctx = stream_context_create(['http' => ['method' => 'POST', 'header' => "Authorization: Bearer $key\r\nContent-Type: application/json\r\n", 'content' => $payload, 'timeout' => 6, 'ignore_errors' => true]]);
            $res = @file_get_contents('https://api.resend.com/emails', false, $ctx);
            return $res !== false ? 'enviado' : 'fallido';
        }
        // Exim/sendmail local del servidor cPanel.
        $headers = "From: " . Config::get('MAIL_FROM', 'Biohostels <reservas@biohostels.com>') . "\r\n";
        $headers .= "MIME-Version: 1.0\r\nContent-Type: text/html; charset=UTF-8\r\n";
        $ok = @mail($to, $subject, $html, $headers);
        return $ok ? 'enviado' : 'fallido';
    }
}
