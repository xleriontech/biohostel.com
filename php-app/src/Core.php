<?php
declare(strict_types=1);

// Configuración, persistencia y respuestas HTTP para el despliegue PHP.
// Precedencia: variables de entorno > src/config.local.php > valores por defecto.
final class Config
{
    private static ?array $local = null;

    private static function local(): array
    {
        if (self::$local === null) {
            $file = __DIR__ . '/config.local.php';
            $data = is_file($file) ? require $file : [];
            self::$local = is_array($data) ? $data : [];
        }
        return self::$local;
    }

    public static function get(string $key, string $default = ''): string
    {
        $v = getenv($key);
        if ($v !== false && $v !== '') return $v;
        $local = self::local()[strtolower($key)] ?? null;
        return is_string($local) && $local !== '' ? $local : $default;
    }

    public static function siteUrl(): string
    {
        return rtrim(self::get('SITE_URL', 'https://tropicalbiohostel.com/biohostels'), '/');
    }

    /** Ruta base cuando la app vive en una subcarpeta ('' en la raíz). */
    public static function basePath(): string
    {
        $v = getenv('BASE_PATH');
        if ($v === false || $v === '') $v = (string)(self::local()['base_path'] ?? '');
        if ($v === '') {
            $script = (string)($_SERVER['SCRIPT_NAME'] ?? '');
            if (str_ends_with($script, 'index.php')) {
                $d = rtrim(dirname($script), '/');
                $v = $d === '.' ? '' : $d;
            }
        }
        $v = rtrim((string)$v, '/');
        return $v === '/' ? '' : $v;
    }

    public static function dbUrl(): string
    {
        return self::get('DATABASE_URL', self::get('MYSQL_URL'));
    }
}

function normalize_text(string $s): string
{
    $s = strtolower($s);
    $s = str_replace(
        ['á', 'é', 'í', 'ó', 'ú', 'ñ', 'ü', 'à', 'è', 'ì', 'ò', 'ù', 'â', 'ê', 'î', 'ô', 'û', 'ä', 'ë', 'ï', 'ö', 'ü'],
        ['a', 'e', 'i', 'o', 'u', 'n', 'u', 'a', 'e', 'i', 'o', 'u', 'a', 'e', 'i', 'o', 'u', 'a', 'e', 'i', 'o', 'u'],
        $s,
    );
    return $s;
}

final class Http
{
    public static function json(mixed $data, int $status = 200): never
    {
        http_response_code($status);
        header('Content-Type: application/json; charset=utf-8');
        header('Cache-Control: no-store');
        echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        exit;
    }

    public static function error(string $message, int $status = 400, array $extra = []): never
    {
        self::json(array_merge(['ok' => false, 'error' => $message], $extra), $status);
    }

    public static function method(): string
    {
        return strtoupper($_SERVER['REQUEST_METHOD'] ?? 'GET');
    }

    public static function path(): string
    {
        $path = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/';
        $base = Config::basePath();
        if ($base !== '' && ($path === $base || str_starts_with($path, $base . '/'))) {
            $path = substr($path, strlen($base));
        }
        return $path === '' ? '/' : $path;
    }

    public static function body(): array
    {
        $raw = file_get_contents('php://input');
        if ($raw === false || $raw === '') return [];
        $data = json_decode($raw, true);
        return is_array($data) ? $data : [];
    }

    public static function query(string $key, string $default = ''): string
    {
        $v = $_GET[$key] ?? $default;
        return is_scalar($v) ? (string)$v : $default;
    }
}

final class Store
{
    private static ?PDO $pdo = null;
    private static bool $initialized = false;

    private static function pdo(): ?PDO
    {
        if (self::$initialized) return self::$pdo;
        self::$initialized = true;
        $url = Config::dbUrl();
        if ($url === '') return null;
        $parts = parse_url($url);
        if ($parts === false || empty($parts['host'])) return null;
        $db = ltrim((string)($parts['path'] ?? ''), '/');
        if ($db === '') return null;
        $dsn = sprintf(
            'mysql:host=%s;port=%d;dbname=%s;charset=utf8mb4',
            $parts['host'],
            (int)($parts['port'] ?? 3306),
            $db,
        );
        try {
            self::$pdo = new PDO($dsn, urldecode((string)($parts['user'] ?? '')), urldecode((string)($parts['pass'] ?? '')), [
                PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                PDO::ATTR_EMULATE_PREPARES => false,
            ]);
        } catch (Throwable) {
            self::$pdo = null;
        }
        return self::$pdo;
    }

    private static function file(string $name): string
    {
        $dir = dirname(__DIR__) . '/data';
        if (!is_dir($dir)) @mkdir($dir, 0775, true);
        return $dir . '/' . preg_replace('/[^a-zA-Z0-9_-]/', '', $name) . '.json';
    }

    private static function decode(string $raw): mixed
    {
        $raw = preg_replace('/^\xEF\xBB\xBF/', '', $raw) ?? $raw;
        return json_decode($raw, true);
    }

    public static function read(string $name, callable $seed): array
    {
        $pdo = self::pdo();
        if ($pdo) {
            try {
                $st = $pdo->prepare('SELECT v FROM kv_store WHERE k = ?');
                $st->execute([$name]);
                $raw = $st->fetchColumn();
                if (is_string($raw)) {
                    $rows = json_decode($raw, true);
                    return is_array($rows) ? $rows : $seed();
                }
                $initial = $seed();
                $ins = $pdo->prepare('INSERT INTO kv_store (k, v) VALUES (?, ?) ON DUPLICATE KEY UPDATE v = v');
                $ins->execute([$name, json_encode($initial, JSON_UNESCAPED_UNICODE)]);
                return $initial;
            } catch (Throwable) {
                // fall back to local JSON
            }
        }
        $file = self::file($name);
        if (is_file($file)) {
            $rows = self::decode((string)file_get_contents($file));
            if (is_array($rows)) return $rows;
        }
        $initial = $seed();
        self::write($name, $initial);
        return $initial;
    }

    public static function write(string $name, array $rows): void
    {
        $json = json_encode($rows, JSON_UNESCAPED_UNICODE);
        $pdo = self::pdo();
        if ($pdo) {
            try {
                $st = $pdo->prepare('REPLACE INTO kv_store (k, v) VALUES (?, ?)');
                $st->execute([$name, $json]);
                return;
            } catch (Throwable) {
                // fall back to local JSON
            }
        }
        @file_put_contents(self::file($name), $json, LOCK_EX);
    }

    /** Atomic read-modify-write with compare-and-swap. */
    public static function update(string $name, callable $seed, callable $fn): mixed
    {
        $pdo = self::pdo();
        if ($pdo) {
            for ($attempt = 0; $attempt < 5; $attempt++) {
                try {
                    $st = $pdo->prepare('SELECT v FROM kv_store WHERE k = ?');
                    $st->execute([$name]);
                    $raw = $st->fetchColumn();
                    if (!is_string($raw)) {
                        $ins = $pdo->prepare('INSERT INTO kv_store (k, v) VALUES (?, ?) ON DUPLICATE KEY UPDATE v = v');
                        $ins->execute([$name, json_encode($seed(), JSON_UNESCAPED_UNICODE)]);
                        $st->execute([$name]);
                        $raw = $st->fetchColumn();
                        if (!is_string($raw)) continue;
                    }
                    $rows = json_decode($raw, true);
                    $outcome = $fn(is_array($rows) ? $rows : $seed());
                    if ($outcome === null) return null;
                    $next = json_encode($outcome['rows'], JSON_UNESCAPED_UNICODE);
                    if ($next === $raw) return $outcome['result'];
                    $up = $pdo->prepare('UPDATE kv_store SET v = ? WHERE k = ? AND v = ?');
                    $up->execute([$next, $name, $raw]);
                    if ($up->rowCount() === 1) return $outcome['result'];
                } catch (Throwable) {
                    // retry full cycle
                }
            }
            Http::error('No se pudo completar la operación de forma atómica.', 409);
        }
        // local JSON with file lock
        $file = self::file($name);
        $fh = fopen($file, 'c+');
        if ($fh === false) Http::error('No se puede escribir el almacenamiento local.', 500);
        flock($fh, LOCK_EX);
        $raw = stream_get_contents($fh);
        $rows = ($raw !== false && $raw !== '') ? self::decode($raw) : null;
        $outcome = $fn(is_array($rows) ? $rows : $seed());
        $result = $outcome['result'] ?? null;
        if ($outcome !== null) {
            rewind($fh);
            ftruncate($fh, 0);
            fwrite($fh, json_encode($outcome['rows'], JSON_UNESCAPED_UNICODE));
        }
        flock($fh, LOCK_UN);
        fclose($fh);
        return $result;
    }
}
