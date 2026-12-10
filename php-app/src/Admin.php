<?php
declare(strict_types=1);

// Utilidades de administración, cumplimiento legal y sincronización iCal.
final class Legal
{
    public const VERSION = 1;

    public static function normalizeRnt(mixed $value): string
    {
        return is_string($value) ? trim(preg_replace('/[\s.]/', '', $value) ?? '') : '';
    }

    public static function validRnt(mixed $value): bool
    {
        return (bool)preg_match('/^\d{4,20}$/', self::normalizeRnt($value));
    }

    public static function publishIssue(array $listing): ?string
    {
        if (($listing['legalVersion'] ?? null) !== self::VERSION) return null;
        if (!self::validRnt($listing['rnt'] ?? null)) {
            return 'El RNT es obligatorio para publicar (Decreto 1836 de 2021). Escribe el número del Registro Nacional de Turismo.';
        }
        if (($listing['tipo'] ?? '') === 'subarriendo') {
            $auth = $listing['subleaseAuth'] ?? [];
            if (empty($auth['confirmed'])) {
                return 'Debes declarar que cuentas con autorización escrita del propietario para subarrendar (Ley 820 de 2003, art. 17).';
            }
            if (empty($auth['docName'])) {
                return 'Adjunta el documento de autorización del propietario antes de publicar un subarriendo.';
            }
        }
        return null;
    }
}

final class IcalSync
{
    public static function parse(string $ics): array
    {
        $text = preg_replace("/\r\n[ \t]/", '', $ics) ?? '';
        $text = str_replace("\r", "\n", $text);
        preg_match_all('/DTSTART[^:]*:(\d{8})(?:T\d{6}Z?)?/', $text, $starts);
        preg_match_all('/DTEND[^:]*:(\d{8})(?:T\d{6}Z?)?/', $text, $ends);
        $days = [];
        foreach ($starts[1] as $i => $raw) {
            $ini = DateTimeImmutable::createFromFormat('!Ymd', $raw, new DateTimeZone('UTC'));
            if ($ini === false) continue;
            $finRaw = $ends[1][$i] ?? null;
            $fin = $finRaw ? DateTimeImmutable::createFromFormat('!Ymd', $finRaw, new DateTimeZone('UTC')) : $ini->modify('+1 day');
            if ($fin === false) $fin = $ini->modify('+1 day');
            for ($d = $ini; $d < $fin; $d = $d->modify('+1 day')) {
                $days[$d->format('Y-m-d')] = true;
                if (count($days) > 730) break 2;
            }
        }
        $out = array_keys($days);
        sort($out);
        return $out;
    }

    public static function fetch(string $url, int $timeout = 15): array
    {
        $ctx = stream_context_create(['http' => [
            'header' => "User-Agent: BiohostelsSync/1.0\r\n",
            'timeout' => $timeout,
            'ignore_errors' => true,
        ]]);
        $text = @file_get_contents(trim($url), false, $ctx);
        if ($text === false) throw new RuntimeException('No se pudo descargar el calendario.');
        if (!preg_match('/BEGIN:VCALENDAR/i', $text)) throw new RuntimeException('No es un calendario iCal válido.');
        return self::parse($text);
    }
}

function allListings(): array
{
    return Store::read('listings', static fn(): array => Catalog::listings());
}

function saveListings(array $rows): void
{
    Store::write('listings', $rows);
}

function allChannels(): array
{
    return Store::read('listing-channels', static fn(): array => []);
}

function saveChannels(array $rows): void
{
    Store::write('listing-channels', $rows);
}

function allLeads(): array
{
    return Store::read('leads', static fn(): array => []);
}

function saveLeads(array $rows): void
{
    Store::write('leads', $rows);
}

function allAds(): array
{
    return Store::read('ads', static fn(): array => Catalog::all()['ads'] ?? []);
}

function saveAds(array $rows): void
{
    Store::write('ads', $rows);
}

function slugify(string $s): string
{
    $s = strtolower(trim($s));
    $s = preg_replace('/[^a-z0-9]+/', '-', $s) ?? '';
    return trim($s, '-') ?: 'alojamiento';
}

// Refresco perezoso: los canales vencidos (>20 min) se descargan como máximo
// una vez por petición, con tope de canales y timeout corto (best effort).
function refreshChannels(int $max = 2, int $timeout = 2): array
{
    static $done = false;
    $rows = allChannels();
    if ($done) return $rows;
    $done = true;

    $stale = [];
    foreach ($rows as $i => $ch) {
        if (empty($ch['icalUrl'])) continue;
        $last = (string)($ch['lastSync'] ?? '');
        $fresh = $last !== 'nunca' && ($ts = strtotime($last)) !== false && (time() - $ts) < 20 * 60;
        if (!$fresh) $stale[] = $i;
        if (count($stale) >= $max) break;
    }
    if (!$stale) return $rows;

    foreach ($stale as $i) {
        try {
            $rows[$i]['occupied'] = IcalSync::fetch((string)$rows[$i]['icalUrl'], $timeout);
            $rows[$i]['lastSync'] = gmdate('c');
        } catch (Throwable) {
            // best effort: conserva el último occupied cacheado
        }
    }
    saveChannels($rows);
    return $rows;
}

function canEditListing(array $me, string $listingId): bool
{
    if (($me['role'] ?? '') === 'admin') return true;
    foreach (allListings() as $l) {
        if (($l['id'] ?? '') === $listingId && ($l['ownerId'] ?? '') === $me['id']) return true;
    }
    return false;
}
