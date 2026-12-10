<?php
declare(strict_types=1);

// Asistente "Bio" + RAG léxico (TF-IDF/coseno), portado de src/lib/agent.ts,
// rag.ts y ai.ts. Funciona offline con reglas; si hay LLM configurado vía
// admin (/api/admin/ai-config) o variables AI_*, redacta la respuesta.

final class Rag
{
    private const STOP = ['el','la','los','las','un','una','de','del','en','y','o','u','que','se','con','por','para','como','su','al','lo','esto','esta','este','son','hay','muy','mas','sin','sus','entre','hasta','desde','the','and','for','with','from'];

    public static function tokenize(string $text): array
    {
        $t = normalize_text($text);
        $t = preg_replace('/[^a-z0-9 ]/', ' ', $t) ?? '';
        $tokens = [];
        foreach (preg_split('/\s+/', $t) ?: [] as $w) {
            if (strlen($w) > 2 && !in_array($w, self::STOP, true)) $tokens[] = $w;
        }
        return $tokens;
    }

    private static function tf(array $tokens): array
    {
        $counts = [];
        foreach ($tokens as $t) $counts[$t] = ($counts[$t] ?? 0) + 1;
        $n = max(1, count($tokens));
        foreach ($counts as $k => $v) $counts[$k] = $v / $n;
        return $counts;
    }

    private static function splitLong(string $text, int $max): array
    {
        if (strlen($text) <= $max) return [$text];
        $parts = [];
        $rest = trim($text);
        while (strlen($rest) > $max) {
            $cut = strrpos(substr($rest, 0, $max), ' ');
            $at = ($cut !== false && $cut > (int)floor($max * 0.5)) ? $cut : $max;
            $parts[] = trim(substr($rest, 0, $at));
            $rest = trim(substr($rest, $at));
        }
        if ($rest !== '') $parts[] = $rest;
        return $parts;
    }

    /** @param array<int,array{label:string,text:string}> $sections */
    private static function assemble(array $sections): array
    {
        $chunks = [];
        $group = [];
        $chars = 0;
        $flush = static function () use (&$chunks, &$group, &$chars): void {
            if (!$group) return;
            $chunks[] = [
                'label' => implode(' · ', array_column($group, 'label')),
                'text' => implode("\n", array_column($group, 'text')),
            ];
            $group = [];
            $chars = 0;
        };
        foreach ($sections as $s) {
            if (trim($s['text']) === '') continue;
            if (strlen($s['text']) >= 150) {
                $flush();
                $parts = self::splitLong($s['text'], 260);
                foreach ($parts as $j => $p) {
                    $chunks[] = ['label' => count($parts) > 1 ? $s['label'] . ' ' . ($j + 1) . '/' . count($parts) : $s['label'], 'text' => $p];
                }
                continue;
            }
            if ($group && $chars + strlen($s['text']) > 260) $flush();
            $group[] = $s;
            $chars += strlen($s['text']);
        }
        $flush();
        return $chunks;
    }

    public static function chunkListing(array $l): array
    {
        $sections = [
            ['label' => 'Perfil', 'text' => implode("\n", [
                'Título: ' . ($l['titulo'] ?? ''),
                'Ubicación: ' . ($l['ciudad'] ?? ''),
                'Categoría: ' . ($l['categoria'] ?? ''),
                'Capacidad: ' . ($l['huespedes'] ?? '') . ' huéspedes',
            ])],
            ['label' => 'Precio', 'text' => 'Precio por noche: ' . ($l['precioNoche'] ?? 0) . ' COP para ' . ($l['huespedes'] ?? '') . ' huéspedes'],
            ['label' => 'Descripción', 'text' => 'Descripción: ' . ($l['descripcion'] ?? '')],
            ['label' => 'Amenidades', 'text' => 'Amenidades: ' . implode(', ', (array)($l['amenidades'] ?? []))],
            ['label' => 'Políticas', 'text' => 'Políticas: ' . ($l['politicas'] ?? '')],
        ];
        if (!empty($l['theme']) && is_array($l['theme'])) {
            $th = $l['theme'];
            $sections[] = ['label' => 'Diseño', 'text' => sprintf(
                'Diseño del sitio: estilo %s, colores %s y %s, tipografía %s. %s',
                $th['preset'] ?? '', $th['primary'] ?? '', $th['accent'] ?? '', $th['font'] ?? 'sans', $th['rationale'] ?? ''
            )];
        }
        return self::assemble($sections);
    }

    public static function buildDocs(): array
    {
        $docs = [];
        $now = gmdate('c');
        foreach (allListings() as $l) {
            if (($l['active'] ?? true) === false) continue;
            $chunks = self::chunkListing($l);
            foreach ($chunks as $i => $c) {
                $docs[] = [
                    'id' => 'rag-' . $l['id'] . '-' . $i,
                    'listingId' => $l['id'],
                    'title' => $l['titulo'] ?? '',
                    'text' => $c['text'],
                    'label' => $c['label'],
                    'chunkIndex' => $i,
                    'chunkCount' => count($chunks),
                    'updatedAt' => $now,
                ];
            }
        }
        return $docs;
    }

    public static function docs(): array
    {
        $stored = Store::read('rag-docs', static fn(): array => []);
        if (is_array($stored) && $stored) return $stored;
        return self::buildDocs();
    }

    public static function reindex(): int
    {
        $activos = 0;
        foreach (allListings() as $l) if (($l['active'] ?? true) !== false) $activos++;
        Store::write('rag-docs', self::buildDocs());
        return $activos;
    }

    private static function bestSnippet(string $text, array $qTokens): string
    {
        $lines = array_values(array_filter(explode("\n", $text), static fn($l) => strlen(trim($l)) > 10));
        $content = array_values(array_filter($lines, static fn($l) => !preg_match('/^t[ií]tulo:/iu', trim($l))));
        $pool = $content ?: $lines;
        $best = $pool[0] ?? '';
        $bestScore = -1;
        foreach ($pool as $line) {
            $nl = normalize_text($line);
            $s = 0;
            foreach ($qTokens as $t) if (str_contains($nl, $t)) $s++;
            if ($s > $bestScore) { $bestScore = $s; $best = $line; }
        }
        return trim(substr($best, 0, 280));
    }

    private static function sourceOf(array $doc): string
    {
        $base = '«' . ($doc['title'] ?? '') . '»';
        $label = (string)($doc['label'] ?? '');
        if ($label === '') return $base;
        $parts = explode(' · ', $label);
        if (count($parts) === 1) return $base . ' — ' . $label;
        return $base . ' — ' . implode(' · ', array_slice($parts, 0, 2)) . (count($parts) > 2 ? ' (+' . (count($parts) - 2) . ' más)' : '');
    }

    public static function search(string $query, array $docs, int $topK = 3, ?string $listingId = null): array
    {
        $qTokens = self::tokenize($query);
        if (!$qTokens) return [];
        $pool = $listingId ? array_values(array_filter($docs, static fn($d) => ($d['listingId'] ?? '') === $listingId)) : $docs;
        $n = max(1, count($pool));
        $df = [];
        $docTokens = [];
        foreach ($pool as $doc) {
            $toks = self::tokenize((string)($doc['text'] ?? ''));
            foreach (array_unique($toks) as $t) $df[$t] = ($df[$t] ?? 0) + 1;
            $docTokens[] = $toks;
        }
        $idf = static fn($t): float => log(1 + $n / (1 + ($df[(string)$t] ?? 0)));
        $qTf = self::tf($qTokens);
        $qNormSq = 0.0;
        foreach ($qTf as $k => $v) $qNormSq += ($v * $idf((string)$k)) ** 2;
        $qNorm = sqrt($qNormSq) ?: 1.0;

        $scored = [];
        foreach ($pool as $i => $doc) {
            $dTf = self::tf($docTokens[$i]);
            $dot = 0.0;
            $dNormSq = 0.0;
            foreach ($dTf as $k => $v) {
                $w = $v * $idf((string)$k);
                $dNormSq += $w * $w;
                if (isset($qTf[$k])) $dot += $w * ($qTf[$k] * $idf((string)$k));
            }
            $score = $dot / ((sqrt($dNormSq) ?: 1.0) * $qNorm);
            if ($score > 0.02) {
                $scored[] = ['doc' => $doc, 'score' => $score, 'snippet' => self::bestSnippet((string)$doc['text'], $qTokens), 'source' => self::sourceOf($doc)];
            }
        }
        usort($scored, static fn($a, $b) => $b['score'] <=> $a['score']);
        $perListing = [];
        $out = [];
        foreach ($scored as $s) {
            $lid = (string)($s['doc']['listingId'] ?? '');
            $perListing[$lid] = ($perListing[$lid] ?? 0) + 1;
            if ($perListing[$lid] > 2) continue;
            $out[] = $s;
            if (count($out) >= $topK) break;
        }
        return $out;
    }
}

final class AiClient
{
    public const PROVIDERS = [
        ['id' => 'local', 'nombre' => 'Local extractivo', 'needsKey' => false, 'defaultModel' => 'extractivo-tfidf', 'baseUrl' => ''],
        ['id' => 'openai', 'nombre' => 'OpenAI (GPT)', 'needsKey' => true, 'defaultModel' => 'gpt-4o-mini', 'baseUrl' => 'https://api.openai.com/v1'],
        ['id' => 'anthropic', 'nombre' => 'Anthropic (Claude)', 'needsKey' => true, 'defaultModel' => 'claude-3-5-haiku-latest', 'baseUrl' => 'https://api.anthropic.com/v1'],
        ['id' => 'gemini', 'nombre' => 'Google Gemini', 'needsKey' => true, 'defaultModel' => 'gemini-2.0-flash', 'baseUrl' => 'https://generativelanguage.googleapis.com/v1beta/openai'],
        ['id' => 'openrouter', 'nombre' => 'OpenRouter', 'needsKey' => true, 'defaultModel' => 'openai/gpt-4o-mini', 'baseUrl' => 'https://openrouter.ai/api/v1'],
        ['id' => 'ollama', 'nombre' => 'Ollama (local)', 'needsKey' => false, 'defaultModel' => 'llama3.1', 'baseUrl' => 'http://localhost:11434/v1'],
    ];

    public static function config(): array
    {
        $stored = Store::read('ai-config', static fn(): array => []);
        $row = is_array($stored[0] ?? null) ? $stored[0] : (is_array($stored) && isset($stored['provider']) ? $stored : []);
        $cfg = [
            'provider' => (string)($row['provider'] ?? Config::get('AI_PROVIDER', 'local')),
            'model' => (string)($row['model'] ?? Config::get('AI_MODEL', '')),
            'apiKey' => (string)($row['apiKey'] ?? Config::get('AI_API_KEY', '')),
            'baseUrl' => (string)($row['baseUrl'] ?? Config::get('AI_BASE_URL', '')),
        ];
        $meta = self::meta($cfg['provider']);
        if ($cfg['model'] === '') $cfg['model'] = (string)($meta['defaultModel'] ?? '');
        if ($cfg['baseUrl'] === '') $cfg['baseUrl'] = (string)($meta['baseUrl'] ?? '');
        return $cfg;
    }

    public static function meta(string $id): array
    {
        foreach (self::PROVIDERS as $p) if ($p['id'] === $id) return $p;
        return self::PROVIDERS[0];
    }

    public static function publicConfig(): array
    {
        $cfg = self::config();
        return [
            'provider' => $cfg['provider'], 'model' => $cfg['model'], 'baseUrl' => $cfg['baseUrl'],
            'hasKey' => $cfg['apiKey'] !== '', 'providers' => self::PROVIDERS,
        ];
    }

    private static function postJson(string $url, array $payload, array $headers = [], int $timeout = 30): array
    {
        $lines = 'Content-Type: application/json' . "\r\n";
        foreach ($headers as $k => $v) $lines .= "$k: $v\r\n";
        $ctx = stream_context_create(['http' => [
            'method' => 'POST', 'header' => $lines, 'content' => json_encode($payload),
            'timeout' => $timeout, 'ignore_errors' => true,
        ]]);
        $raw = @file_get_contents($url, false, $ctx);
        if ($raw === false) throw new RuntimeException('Sin respuesta del proveedor IA.');
        $data = json_decode($raw, true);
        return is_array($data) ? $data : [];
    }

    private static function openAIChat(string $baseUrl, string $apiKey, string $model, string $system, string $user): string
    {
        $headers = $apiKey !== '' ? ['Authorization' => 'Bearer ' . $apiKey] : [];
        $d = self::postJson(rtrim($baseUrl, '/') . '/chat/completions', [
            'model' => $model, 'temperature' => 0.3, 'max_tokens' => 500,
            'messages' => [['role' => 'system', 'content' => $system], ['role' => 'user', 'content' => $user]],
        ], $headers);
        if (isset($d['error']['message'])) throw new RuntimeException((string)$d['error']['message']);
        $text = $d['choices'][0]['message']['content'] ?? '';
        if (trim((string)$text) === '') throw new RuntimeException('Respuesta vacía del modelo.');
        return trim((string)$text);
    }

    private static function anthropicChat(string $apiKey, string $model, string $system, string $user): string
    {
        $d = self::postJson('https://api.anthropic.com/v1/messages', [
            'model' => $model, 'max_tokens' => 500, 'system' => $system,
            'messages' => [['role' => 'user', 'content' => $user]],
        ], ['x-api-key' => $apiKey, 'anthropic-version' => '2023-06-01']);
        $text = '';
        foreach (($d['content'] ?? []) as $b) $text .= (string)($b['text'] ?? '');
        if (trim($text) === '') throw new RuntimeException('Respuesta vacía del modelo.');
        return trim($text);
    }

    public static function test(array $cfg): string
    {
        $provider = (string)($cfg['provider'] ?? 'local');
        if ($provider === 'local') return 'Modo local: no necesita conexión. Responde con el contenido indexado.';
        $apiKey = (string)($cfg['apiKey'] ?? '');
        $model = (string)($cfg['model'] ?? '');
        $meta = self::meta($provider);
        if (!empty($meta['needsKey']) && $apiKey === '' && $provider !== 'ollama') throw new RuntimeException('Falta la API key.');
        if ($provider === 'anthropic') return self::anthropicChat($apiKey, $model ?: 'claude-3-5-haiku-latest', 'Responde solo: OK', 'Responde solo: OK');
        $base = rtrim((string)($cfg['baseUrl'] ?? $meta['baseUrl'] ?? ''), '/');
        if ($base === '') throw new RuntimeException('Falta el Base URL.');
        if ($model === '') $model = (string)$meta['defaultModel'];
        return self::openAIChat($base, $apiKey, $model, 'Responde solo: OK', 'Responde solo: OK');
    }

    public static function polish(string $draft, string $context): ?string
    {
        $cfg = self::config();
        if ($cfg['provider'] === 'local') return null;
        if ($cfg['apiKey'] === '' && $cfg['provider'] !== 'ollama') return null;
        $system = 'Eres Bio, asistente de reservas de Biohostels Colombia. Reescribe el borrador de forma cálida y breve (máx 5 líneas), sin inventar datos ni precios. Conserva cifras y fechas exactas.';
        try {
            return $cfg['provider'] === 'anthropic'
                ? self::anthropicChat($cfg['apiKey'], $cfg['model'], $system, $context . "\n\nBorrador:\n" . $draft)
                : self::openAIChat($cfg['baseUrl'], $cfg['apiKey'], $cfg['model'], $system, $context . "\n\nBorrador:\n" . $draft);
        } catch (Throwable) {
            return null;
        }
    }

    /** @return array{answer:string,sources:string[],provider:string,grounded:bool} */
    public static function answerWithRag(string $question, ?string $listingId = null): array
    {
        $cfg = self::config();
        $hits = Rag::search($question, Rag::docs(), 4, $listingId);
        if (!$hits) {
            return [
                'answer' => 'Aún no tengo información sobre eso en los contenidos publicados. Pregunta por ubicación, precios, amenidades, políticas o disponibilidad.',
                'sources' => [], 'provider' => $cfg['provider'], 'grounded' => false,
            ];
        }
        $seen = [];
        foreach ($hits as $h) $seen[(string)$h['doc']['listingId']] = $h['doc']['title'] ?? '';
        $sources = array_values($seen);
        $bullets = implode("\n", array_map(static fn($h) => '• ' . $h['snippet'] . ' (fuente: ' . $h['source'] . ')', $hits));

        if ($cfg['provider'] === 'local' || ($cfg['apiKey'] === '' && $cfg['provider'] !== 'ollama')) {
            return ['answer' => "Según lo publicado:\n" . $bullets, 'sources' => $sources, 'provider' => 'local', 'grounded' => true];
        }
        $context = implode("\n\n", array_map(static fn($h, $i) => '[' . ($i + 1) . '] (alojamiento: ' . ($h['doc']['title'] ?? '') . ' · sección: ' . ($h['doc']['label'] ?? 'contenido') . ")\n" . $h['doc']['text'], $hits, array_keys($hits)));
        $system = 'Eres el asistente de Biohostels. Responde SOLO con la información del contexto sobre alojamientos. Sé breve (máx 4 líneas), en español, con precios en COP. Si el contexto no alcanza, dilo.';
        try {
            $text = $cfg['provider'] === 'anthropic'
                ? self::anthropicChat($cfg['apiKey'], $cfg['model'], $system, "Contexto:\n$context\n\nPregunta: $question")
                : self::openAIChat($cfg['baseUrl'], $cfg['apiKey'], $cfg['model'], $system, "Contexto:\n$context\n\nPregunta: $question");
            return ['answer' => $text, 'sources' => $sources, 'provider' => $cfg['provider'], 'grounded' => true];
        } catch (Throwable $e) {
            return ['answer' => 'El modelo falló (' . $e->getMessage() . "). Te respondo con lo publicado:\n" . $bullets, 'sources' => $sources, 'provider' => 'local-fallback', 'grounded' => true];
        }
    }
}

final class BioAgent
{
    private static function norm(string $s): string
    {
        return normalize_text($s);
    }

    private static function money(float $n): string
    {
        return '$' . number_format(round($n), 0, ',', '.');
    }

    private static function parseBudget(string $text): ?int
    {
        $t = self::norm($text);
        if (preg_match('/(barato|barata|economico|economica|lo mas barato)/', $t)) return -1;
        $hit = null;
        if (preg_match('/(?:hasta|menos de|maximo|presupuesto(?: de)?|de)\s*\$?\s*([\d.,]+)\s*(millones|millon|mil|k|m\b)?/', $t, $m)) $hit = $m;
        elseif (preg_match('/\$\s*([\d.,]+)\s*(millones|millon|mil|k|m\b)?/', $t, $m2)) $hit = $m2;
        if (!$hit) return null;
        $num = str_replace('.', '', $hit[1]);
        $num = str_replace(',', '.', $num);
        $n = (float)$num;
        if (!is_finite($n)) return null;
        $unit = $hit[2] ?? '';
        if (str_starts_with($unit, 'millon')) $n *= 1e6;
        elseif (in_array($unit, ['mil', 'k', 'm'], true)) $n *= 1000;
        elseif ($n < 5000) $n *= 1000;
        return (int)round($n);
    }

    private static function parseGuests(string $text): ?int
    {
        $t = self::norm($text);
        if (preg_match('/(\d+)\s*(personas|huespedes|ninos|adultos)/', $t, $m)) return (int)$m[1];
        if (preg_match('/para\s+(\d+)\b/', $t, $m)) return (int)$m[1];
        return null;
    }

    private static function parseType(string $text): ?string
    {
        $t = self::norm($text);
        if (preg_match('/\bsubarriendo\b|\bmensual\b|\bpor mes\b|\bmeses\b|\blarga estadia\b/', $t)) return 'subarriendo';
        if (preg_match('/\bcabana\b/', $t)) return 'Cabaña';
        if (preg_match('/\bhostel\b|\bhostal\b|\bcompartido\b|\bdormitorio\b/', $t)) return 'Hostel';
        if (preg_match('/\bhabitacion\b|\bprivad[ao]\b/', $t)) return 'Privada';
        return null;
    }

    private static function parseDates(string $text): ?array
    {
        if (preg_match('/(\d{4}-\d{2}-\d{2})\D+(\d{4}-\d{2}-\d{2})/', $text, $m) && $m[2] > $m[1]) {
            return ['checkIn' => $m[1], 'checkOut' => $m[2]];
        }
        return null;
    }

    /** @return array{reply:string,suggestions:array,followUp:?string} */
    public static function turn(array $messages): array
    {
        $clean = [];
        foreach (array_slice($messages, -10) as $m) {
            if (!is_array($m) || !isset($m['text']) || !is_string($m['text'])) continue;
            $clean[] = ['role' => ($m['role'] ?? '') === 'assistant' ? 'assistant' : 'user', 'text' => substr($m['text'], 0, 500)];
        }
        if (!$clean) Http::error('Sin mensajes.', 400);

        $history = implode("\n", array_column($clean, 'text'));
        $last = '';
        foreach (array_reverse($clean) as $m) if ($m['role'] === 'user') { $last = $m['text']; break; }
        $t = self::norm($history);

        if (preg_match('/^(hola|buenas|hey|buenos dias|buenas tardes|buenas noches|hello)\b/', self::norm($last)) && strlen($history) < 30) {
            return ['reply' => '¡Hola! Soy Bio, tu asistente de hospedaje. ¿Para qué ciudad buscas: Nocaima, Bogotá, Medellín, Cartagena, Santa Marta o Salento?', 'suggestions' => [], 'followUp' => 'ciudad'];
        }

        $listings = array_values(array_filter(allListings(), static fn($l) => ($l['active'] ?? true) !== false));
        $channels = refreshChannels(2, 2);
        $reservations = reservations();
        $cities = [];
        foreach ($listings as $l) $cities[$l['ciudad'] ?? ''] = true;
        $city = null;
        foreach (array_keys($cities) as $c) {
            if ($c !== '' && str_contains($t, self::norm((string)$c))) { $city = $c; break; }
        }
        $budget = self::parseBudget($history);
        $guests = self::parseGuests($history);
        $type = self::parseType($history);
        $dates = self::parseDates($history);

        $pool = array_values(array_filter($listings, static function ($l) use ($city, $type, $budget, $guests): bool {
            if ($city && ($l['ciudad'] ?? '') !== $city) return false;
            if ($type === 'subarriendo' && ($l['tipo'] ?? '') !== 'subarriendo') return false;
            if ($type && $type !== 'subarriendo' && ($l['categoria'] ?? '') !== $type) return false;
            if ($budget !== null && $budget > 0 && (float)($l['precioNoche'] ?? 0) > $budget) return false;
            if ($guests !== null && (int)($l['huespedes'] ?? 0) < $guests) return false;
            return true;
        }));

        $availOf = static function (array $l) use ($dates, $channels, $reservations): ?bool {
            if (!$dates) return null;
            $dias = Booking::nights($dates['checkIn'], $dates['checkOut']);
            foreach (array_merge($l['fechasOcupadasBooking'] ?? [], $l['fechasOcupadasAirbnb'] ?? []) as $d) {
                if (in_array($d, $dias, true)) return false;
            }
            foreach ($channels as $c) {
                if (($c['listingId'] ?? '') !== ($l['id'] ?? '')) continue;
                foreach (($c['occupied'] ?? []) as $d) if (in_array($d, $dias, true)) return false;
            }
            foreach ($reservations as $r) {
                if (($r['listingId'] ?? '') !== ($l['id'] ?? '')) continue;
                if (($r['status'] ?? '') === 'cancelada') continue;
                if ((string)$r['checkIn'] < $dates['checkOut'] && $dates['checkIn'] < (string)$r['checkOut']) return false;
            }
            return true;
        };

        $minAll = $pool ? min(array_map(static fn($l) => (float)($l['precioNoche'] ?? 0), $pool)) : 0.0;
        $decorated = array_map(static fn($l) => ['l' => $l, 'a' => $availOf($l)], $pool);
        usort($decorated, static function ($x, $y) use ($budget): int {
            if ($budget === -1) return ((float)$x['l']['precioNoche']) <=> ((float)$y['l']['precioNoche']);
            if ($x['a'] !== $y['a']) return $x['a'] === false ? 1 : -1;
            return ((float)($y['l']['rating'] ?? 0)) <=> ((float)($x['l']['rating'] ?? 0));
        });
        $pool = array_slice(array_column($decorated, 'l'), 0, 3);

        $ragHits = Rag::search($last, Rag::docs(), 1);

        if (!$city && !$pool) {
            return ['reply' => '¿Para qué ciudad buscas hospedaje? Por ahora conozco Nocaima, Bogotá, Medellín, Cartagena, Santa Marta y Salento. También dime tu presupuesto si tienes uno.', 'suggestions' => [], 'followUp' => 'ciudad'];
        }
        if (!$pool) {
            $extra = ($budget !== null && $budget > 0) ? ' hasta ' . self::money((float)$budget) : '';
            $extra .= $guests ? ' para ' . $guests : '';
            return ['reply' => "No encontré opciones " . ($city ? "en $city" : '') . $extra . '. Prueba con otra ciudad o subiendo el presupuesto. ¿Te muestro lo más económico disponible?', 'suggestions' => [], 'followUp' => 'filtros'];
        }

        $suggestions = [];
        foreach ($pool as $l) {
            $a = $availOf($l);
            $suggestions[] = [
                'listingId' => $l['id'], 'titulo' => $l['titulo'] ?? '', 'ciudad' => $l['ciudad'] ?? '',
                'precioNoche' => (float)($l['precioNoche'] ?? 0), 'rating' => $l['rating'] ?? 0,
                'resenas' => $l['resenas'] ?? 0, 'imagen' => $l['imagen'] ?? '',
                'slug' => $l['slug'] ?? $l['id'],
                'available' => $a,
                'note' => !$dates ? 'Confírmame fechas para verificar' : ($a ? 'Disponible en esas fechas' : 'Ocupado en esas fechas'),
            ];
        }

        $hasFilters = (bool)($city || ($budget !== null && $budget > 0) || $guests || $type || $dates);
        if (!$hasFilters) {
            $reply = '¿Qué tipo de hospedaje buscas? Puedo filtrar por ciudad (Nocaima, Bogotá, Medellín, Cartagena, Santa Marta, Salento), presupuesto, fechas y número de personas. Mientras tanto, esto es lo mejor valorado desde ' . self::money($minAll) . ' la noche:';
        } elseif (!$dates) {
            $reply = 'Encontré ' . count($pool) . ' opción(es)' . ($city ? " en $city" : '') . ' desde ' . self::money($minAll) . ' la noche. Toca "Ver" para detalles o dime tus fechas (AAAA-MM-DD a AAAA-MM-DD) y reviso las reservas de Biohostels y los calendarios iCal del anfitrión.';
        } else {
            $ok = count(array_filter($suggestions, static fn($s) => $s['available']));
            $reply = $ok > 0
                ? "Revisé {$dates['checkIn']} al {$dates['checkOut']}: $ok de " . count($suggestions) . ' disponible(s). Abre la que te guste y confirma: la reserva queda bloqueada en Biohostels y el anfitrión puede exportar el bloqueo por iCal.'
                : "Para {$dates['checkIn']} al {$dates['checkOut']} están ocupadas. Te sugiero mover las fechas unos días o mirar otra ciudad. ¿Pruebo con otras fechas?";
        }
        if ($hasFilters && $ragHits && $ragHits[0]['score'] > 0.05 && strlen($ragHits[0]['snippet']) > 40) {
            $reply .= "\nDato útil: " . $ragHits[0]['snippet'];
        }

        $ctx = 'Opciones: ' . implode(' | ', array_map(static fn($s) => $s['titulo'] . ' (' . $s['ciudad'] . ', $' . $s['precioNoche'] . ' COP, ' . $s['note'] . ')', $suggestions));
        $polished = AiClient::polish($reply, $ctx);
        if ($polished) $reply = $polished;

        return ['reply' => $reply, 'suggestions' => $suggestions, 'followUp' => $dates ? 'confirmar' : 'fechas'];
    }
}
