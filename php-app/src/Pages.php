<?php
declare(strict_types=1);

final class Pages
{
    private static function e(mixed $v): string
    {
        return htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8');
    }

    /** URL de asset con version por contenido (?v=hash) para evitar cachés viejas. */
    private static function asset(string $file): string
    {
        foreach ([__DIR__ . '/../public/' . $file, __DIR__ . '/../' . $file] as $path) {
            if (is_file($path)) return $file . '?v=' . substr((string)md5_file($path), 0, 8);
        }
        return $file;
    }

    /** Isotipo oficial del manual: hoja/pin Bio Green + nodos Sync Teal. */
    private static function brandMark(int $size = 26, bool $invert = false): string
    {
        $leaf = $invert ? '#ffffff' : 'currentColor';
        $core = $invert ? '#0f3328' : '#ffffff';
        $coreOpacity = $invert ? '0.3' : '0.2';
        $vein = $invert ? '#0f3328' : 'currentColor';
        return '<svg viewBox="0 0 100 100" width="' . $size . '" height="' . $size . '" aria-hidden="true" style="display:block">'
            . '<path d="M50 8C32 8 18 22 18 40c0 18 17 38 32 52 15-14 32-34 32-52C82 22 68 8 50 8Z" fill="' . $leaf . '"/>'
            . '<path d="M50 20c-12 0-22 10-22 22 0 12 12 24 22 34 10-10 22-22 22-34 0-12-10-22-22-22Z" fill="' . $core . '" opacity="' . $coreOpacity . '"/>'
            . '<path d="M50 30v34M50 44l-9-7M50 56l9-7" stroke="' . $vein . '" stroke-width="3.4" stroke-linecap="round" opacity="0.55" fill="none"/>'
            . '<g fill="var(--emerald, #00c9a7)"><circle cx="35" cy="35" r="3.6"/><circle cx="65" cy="45" r="3.6"/><circle cx="50" cy="24" r="3.6"/></g>'
            . '</svg>';
    }

    private static function head(string $title, ?array $user = null, string $mode = 'plain', string $announcement = '', array $seo = []): void
    {
        header('Content-Type: text/html; charset=utf-8');
        $jsUser = null;
        if ($user !== null) {
            $jsUser = ['id' => $user['id'] ?? '', 'name' => $user['name'] ?? '', 'plan' => $user['plan'] ?? 'gratuito', 'role' => $user['role'] ?? 'user', 'favorites' => $user['favorites'] ?? [], 'follows' => $user['follows'] ?? []];
        }
        $desc = trim((string)($seo['description'] ?? 'El booking verde de Colombia: reservas por noche y subarriendos mensuales con calendarios iCal de Booking y Airbnb, perfiles de anfitriones y planes para alojamientos.'));
        $desc = substr($desc, 0, 300);
        $robots = (string)($seo['robots'] ?? 'index,follow');
        $ogType = (string)($seo['type'] ?? 'website');
        $base = Config::siteUrl();
        $canonical = $base . (Http::path() === '' ? '/' : Http::path());
        $ogImageRaw = trim((string)($seo['image'] ?? ''));
        $ogImage = $ogImageRaw !== '' ? (str_starts_with($ogImageRaw, 'http') ? $ogImageRaw : $base . $ogImageRaw) : '';
        echo '<!doctype html><html lang="es"><head><meta charset="utf-8">';
        echo '<meta name="viewport" content="width=device-width,initial-scale=1">';
        echo '<title>' . self::e($title) . '</title>';
        echo '<base href="' . self::e(Config::basePath() . '/') . '">';
        echo '<link rel="icon" type="image/svg+xml" href="' . self::asset('assets/icon.svg') . '">';
        echo '<meta name="description" content="' . self::e($desc) . '">';
        echo '<meta name="robots" content="' . self::e($robots) . '">';
        echo '<meta name="theme-color" content="#1b4d3e">';
        echo '<link rel="canonical" href="' . self::e($canonical) . '">';
        echo '<link rel="preconnect" href="https://fonts.googleapis.com"><link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>';
        echo '<meta property="og:type" content="' . self::e($ogType) . '">';
        echo '<meta property="og:site_name" content="Biohostels.com">';
        echo '<meta property="og:title" content="' . self::e($title) . '">';
        echo '<meta property="og:description" content="' . self::e($desc) . '">';
        echo '<meta property="og:url" content="' . self::e($canonical) . '">';
        echo '<meta property="og:locale" content="es_CO">';
        if ($ogImage !== '') echo '<meta property="og:image" content="' . self::e($ogImage) . '">';
        echo '<meta name="twitter:card" content="' . ($ogImage !== '' ? 'summary_large_image' : 'summary') . '">';
        echo '<meta name="twitter:title" content="' . self::e($title) . '">';
        echo '<meta name="twitter:description" content="' . self::e($desc) . '">';
        if ($ogImage !== '') echo '<meta name="twitter:image" content="' . self::e($ogImage) . '">';
        echo '<link rel="stylesheet" href="' . self::asset('assets/site.css') . '">';
        echo '<link rel="stylesheet" href="' . self::asset('assets/extra.css') . '">';
        echo '<script>window.BIO_USER=' . json_encode($jsUser, JSON_UNESCAPED_UNICODE) . ';</script>';
        echo '<script>(function(){try{var t=localStorage.getItem("bio-theme");document.documentElement.dataset.theme=(t==="dark"||t==="light")?t:"light";}catch(e){}})();</script>';
        echo '<script defer src="' . self::asset('assets/app.js') . '"></script></head><body>';
        if ($mode === 'micro') return;
        if ($mode === 'ld') {
            echo '<div class="ld">';
            echo '<div class="topbar">' . self::e($announcement !== '' ? $announcement : 'BIOHOSTELS.COM · RESERVAS DIRECTAS · CALENDARIOS iCal DE BOOKING + AIRBNB') . '</div>';
            echo '<header class="header"><div class="page header-in">';
            echo '<a class="brand" href="#top"><span class="brand-mark">' . self::brandMark(24) . '</span><span>Biohostels<span class="brand-tld">.com</span></span></a>';
            echo '<nav class="nav" aria-label="Secciones"><a href="#explorar">Explorar</a><a href="#subarriendos">Subarriendos</a><a href="#planes">Planes</a><a href="#perfiles">Comunidad</a><a href="#publicidad">Proveedores</a></nav>';
            echo '<div class="hactions">';
            echo '<span class="hide-mobile"><select id="currencySelect" aria-label="Moneda"></select></span>';
            echo '<span class="hide-mobile"><button id="themeBtn" class="btn btn-ghost" aria-label="Cambiar tema">☾</button></span>';
            echo '<div class="usermenu"><button class="ld-icon-btn" id="userMenuBtn" aria-label="Menú" aria-expanded="false">☰ 👤</button>';
            echo '<div class="udropdown" id="userMenu" hidden>';
            if ($user !== null) echo '<div class="uhead">Hola, <strong>' . self::e(explode(' ', (string)($user['name'] ?? ''))[0]) . '</strong> · plan ' . self::e($user['plan'] ?? '') . '</div>';
            echo '<a href="#explorar">🔍 Explorar</a><a href="#subarriendos">🏠 Subarriendos</a><a href="#planes">💳 Planes</a><a href="#perfiles">👥 Comunidad</a><a href="#publicidad">👁 Proveedores</a><hr>';
            if ($user !== null) {
                echo '<a href="panel">🧳 Mis reservas y panel</a><a href="panel">🛏 Panel anfitrión</a>';
                if (($user['role'] ?? '') === 'admin') echo '<a href="admin">✓ Admin maestro</a>';
                echo '<button type="button" id="logoutBtn">⏏ Cerrar sesión</button>';
            } else {
                echo '<a href="panel">👤 Entrar / Crear cuenta</a>';
            }
            echo '</div></div>';
            echo '<a class="ld-btn ld-btn--dark ld-btn--sm" href="panel">＋ Publicar</a>';
            echo '</div></div></header>';
            self::assistantWidget();
            return;
        }
        echo '<div class="topbar">Alojamientos ecológicos en Colombia · RNT verificado · Reserva segura</div>';
        echo '<header class="header"><div class="page header-in">';
        echo '<button type="button" class="btn btn-ghost" id="backBtn" aria-label="Volver a la página anterior">← Volver</button>';
        echo '<a class="brand" href=""><span class="brand-mark">' . self::brandMark(24) . '</span><span>Biohostels<span class="brand-tld">.com</span></span></a>';
        echo '<nav class="nav"><a href="">Explorar</a><a href="reserva">Reservar</a><a href="panel">Panel</a><a href="admin">Admin</a></nav>';
        echo '<div class="hactions"><button id="themeBtn" class="btn btn-ghost" aria-label="Cambiar tema">☾</button>';
        echo '<select id="currencySelect" class="currency" aria-label="Moneda"></select>';
        if ($user !== null) echo '<a class="btn btn-ghost" href="panel">' . self::e($user['name']) . '</a>';
        else echo '<a class="btn btn-green" href="panel">Entrar</a>';
        echo '</div></div></header>';
    }

    private static function assistantWidget(): void
    {
        echo '<button id="bioFab" class="bio-fab" aria-label="Hablar con Bio, asistente IA">' . self::brandMark(30, true) . '</button>';
        echo '<div id="bioPanel" class="bio-panel" hidden>';
        echo '<div class="bio-head"><div style="display:flex;align-items:center;gap:10px">' . self::brandMark(26, true) . '<div><strong>Bio · Asistente</strong><br><small>Conoce todo el catálogo</small></div></div>';
        echo '<button id="bioClose" class="bio-close" aria-label="Cerrar chat">✕</button></div>';
        echo '<div id="bioMessages" class="bio-messages"></div>';
        echo '<div id="bioSugs" class="bio-sugs"></div>';
        echo '<div class="bio-quick"><button data-q="Busco en Cartagena">Cartagena</button><button data-q="Subarriendo en Bogotá">Subarriendo Bogotá</button><button data-q="Lo más barato">Lo más barato</button><button data-q="Hola">Hola</button></div>';
        echo '<form id="bioForm" class="bio-form"><input id="bioInput" placeholder="Escribe ciudad, presupuesto o fechas…" autocomplete="off"><button type="submit">➤</button></form>';
        echo '</div>';
    }

    public static function home(array $listings, array $settings, ?array $user = null): void
    {
        $seoTitle = (string)($settings['seo']['title'] ?? 'Biohostels.com · Reserva hostels y subarriendos');
        $ogImage = trim((string)($settings['seo']['ogImage'] ?? ''));
        if ($ogImage === '') $ogImage = (string)($listings[0]['imagen'] ?? '');
        self::head($seoTitle, $user, 'ld', (string)($settings['announcement'] ?? ''), [
            'description' => (string)($settings['seo']['description'] ?? ''),
            'image' => $ogImage,
        ]);
        $hero = $settings['hero'] ?? [];
        $heroTitle = (string)($hero['title'] ?? 'Reserva hostels y subarriendos con calendarios conectados.');
        $heroHighlight = (string)($hero['highlight'] ?? 'y subarriendos');
        $titleHtml = self::e($heroTitle);
        $pos = $heroHighlight !== '' ? strpos($heroTitle, $heroHighlight) : false;
        if ($pos !== false) {
            $titleHtml = self::e(substr($heroTitle, 0, $pos)) . '<em>' . self::e($heroHighlight) . '</em>' . self::e(substr($heroTitle, $pos + strlen($heroHighlight)));
        }
        $in = gmdate('Y-m-d');
        $out = gmdate('Y-m-d', time() + 86400 * 2);
        $featured = $listings[0] ?? null;
        $favorites = $user['favorites'] ?? [];
        $follows = $user['follows'] ?? [];
        $catalog = Catalog::all();
        $plans = $catalog['plans'] ?? [];
        $ads = $catalog['ads'] ?? [];
        $sponsors = $catalog['sponsors'] ?? [];
        $packs = $catalog['packages'] ?? [];

        $itemList = [];
        foreach (array_values($listings) as $i => $l) {
            $itemList[] = ['@type' => 'ListItem', 'position' => $i + 1, 'name' => $l['titulo'] ?? '', 'url' => Config::siteUrl() . '/p/' . ($l['slug'] ?? $l['id'] ?? '')];
        }
        echo '<script type="application/ld+json">' . json_encode([
            '@context' => 'https://schema.org',
            '@graph' => [
                ['@type' => 'WebSite', 'name' => 'Biohostels.com', 'url' => Config::siteUrl() . '/', 'inLanguage' => 'es-CO'],
                ['@type' => 'ItemList', 'name' => 'Alojamientos en Biohostels.com', 'itemListElement' => $itemList],
            ],
        ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) . '</script>';
        /* ----- Hero (como site.tsx) ----- */
        echo '<main><section class="ld-hero" id="top"><div class="page"><div class="ld-hero-grid"><div class="ld-hero-copy">';
        echo '<p class="ld-eyebrow"><span class="dot"></span>' . self::e($hero['eyebrow'] ?? 'COMO BOOKING + AIRBNB, PERO VERDE') . '</p>';
        echo '<h1>' . $titleHtml . '</h1>';
        echo '<p class="ld-sub">' . self::e($hero['subtitle'] ?? 'Cruzamos tus fechas con las reservas de Biohostels.com y los calendarios iCal que cada anfitrión importa desde Booking o Airbnb. Si hay conflicto te proponemos alternativas; si está libre, confirmamos y generamos el bloqueo para exportarlo.') . '</p>';
        echo '<div class="ld-hero-actions"><a class="ld-btn ld-btn--lime" href="#explorar">Explorar alojamientos →</a><a class="ld-btn ld-btn--ghost" href="panel">Publicar mi alojamiento</a></div>';
        echo '<div class="ld-proof">';
        echo '<div class="ld-proof-item"><span class="ico">♻</span><span>Calendarios iCal de Booking + Airbnb</span></div>';
        echo '<div class="ld-proof-item"><span class="ico">🛏</span><span>Reservas por noche y por mes</span></div>';
        echo '<div class="ld-proof-item"><span class="ico">🌳</span><span>1 reserva = 1 árbol</span></div>';
        echo '</div></div>';
        echo '<div class="ld-hero-visual" aria-hidden="true"><div class="ld-shot">';
        if ($featured && !empty($featured['imagen'])) echo '<img src="' . self::e($featured['imagen']) . '" alt="">';
        else echo '<div class="ld-shot-fallback"><strong>Biohostels.com</strong></div>';
        if ($featured) {
            echo '<div class="ld-shot-shade"></div><div class="ld-shot-body"><span class="ld-shot-kicker">' . self::e(strtoupper((string)($featured['categoria'] ?? ''))) . ' · ' . self::e(strtoupper((string)($featured['ciudad'] ?? ''))) . '</span><strong>' . self::e($featured['titulo'] ?? '') . '</strong>';
            echo '<div class="ld-shot-meta"><span>⭐ ' . self::e($featured['rating'] ?? '') . '</span><span>' . self::e($featured['resenas'] ?? 0) . ' reseñas</span><span>🛏 <span data-cop="' . (float)($featured['precioNoche'] ?? 0) . '">' . number_format((float)($featured['precioNoche'] ?? 0)) . ' COP</span>/noche</span></div></div>';
        }
        echo '</div>';
        echo '<div class="ld-float ld-float--a"><span class="ld-float-ico">♻</span><div><strong>Fechas verificadas</strong><small>Booking · Airbnb · iCal</small></div></div>';
        echo '</div></div>';
        echo '<form class="ld-search" id="searchForm">';
        echo '<label class="ld-field" for="filterText"><span>Destino</span><input id="filterText" placeholder="Nocaima, Cartagena…"></label>';
        echo '<label class="ld-field" for="filterCity"><span>Ciudad</span><select id="filterCity"><option value="">Todas</option></select></label>';
        echo '<label class="ld-field" for="ld-check-in"><span>Entrada</span><input id="ld-check-in" type="date" name="checkIn" value="' . $in . '"></label>';
        echo '<label class="ld-field" for="ld-check-out"><span>Salida</span><input id="ld-check-out" type="date" name="checkOut" value="' . $out . '"></label>';
        echo '<input type="hidden" name="guests" value="1">';
        echo '<button class="ld-btn ld-btn--dark" type="submit">🔍 Buscar</button></form>';
        echo '</div></section>';
        echo '<section class="ld-strip" aria-label="Canales compatibles"><div class="page ld-strip-in"><div class="ld-channels"><span>CALENDARIOS COMPATIBLES</span><span class="ld-channel">Booking.com (iCal)</span><span class="ld-channel">Airbnb (iCal)</span><span class="ld-channel">iCal</span><span class="ld-channel">Reserva directa</span></div><span class="ld-strip-note">✓ Menos fechas duplicadas, más control</span></div></section>';

        /* Pestaña lateral derecha: se despliega al acercar el cursor al borde */
        echo '<a class="edge-tab" id="edgeTab" href="#como-funciona" aria-label="1 reserva = 1 árbol. Turismo que regenera">';
        echo '<span class="edge-tab-handle"><svg viewBox="0 0 100 100" width="26" height="26" aria-hidden="true"><path d="M50 8C32 8 18 22 18 40c0 18 17 38 32 52 15-14 32-34 32-52C82 22 68 8 50 8Z" fill="currentColor"/><path d="M50 20c-12 0-22 10-22 22 0 12 12 24 22 34 10-10 22-22 22-34 0-12-10-22-22-22Z" fill="#ffffff" opacity="0.2"/><path d="M50 30v34M50 44l-9-7M50 56l9-7" stroke="currentColor" stroke-width="3.4" stroke-linecap="round" opacity="0.55" fill="none"/><g fill="var(--emerald, #00c9a7)"><circle cx="35" cy="35" r="3.6"/><circle cx="65" cy="45" r="3.6"/><circle cx="50" cy="24" r="3.6"/></g></svg></span>';
        echo '<span class="edge-tab-body"><strong>1 reserva = 1 árbol</strong><small>Turismo que regenera</small></span></a>';

        /* ----- Catálogo ----- */
        echo '<section class="ld-section page" id="explorar"><div class="ld-section-head"><div>';
        echo '<p class="ld-eyebrow"><span class="dot"></span>Catálogo</p><h2>Encuentra tu próximo refugio</h2>';
        echo '<p class="ld-sub">Reservas por noche y subarriendos mensuales en toda Colombia. Filtra, guarda favoritos y sigue a tus anfitriones.</p></div>';
        echo '<div class="ld-count"><strong id="resultsCount">' . count($listings) . '</strong><span id="resultsNote">alojamientos activos</span></div></div>';
        echo '<div id="subarriendos"><div class="ld-toolbar"><div class="ld-tabs" aria-label="Tipo de alojamiento">';
        echo '<button type="button" class="ld-tab on" data-tipo-filter="">Todo</button>';
        echo '<button type="button" class="ld-tab" data-tipo-filter="reserva">🛏 Reservas por noche</button>';
        echo '<button type="button" class="ld-tab" data-tipo-filter="subarriendo">🏠 Subarriendos mensuales</button>';
        echo '<button type="button" class="ld-tab" id="onlyAvailable">Solo disponibles</button>';
        echo '<button type="button" class="ld-tab" id="onlyFav">♥ Favoritos</button>';
        echo '</div>';
        echo '<span class="ld-rate">🌐 Precios en <span id="currencyCode">COP</span> · <span id="ratesDate">tasa de referencia</span></span>';
        echo '<span class="ld-rate" id="searchStatus"></span>';
        echo '</div>';
        if ($listings) {
            echo '<div class="ld-grid">';
            foreach ($listings as $l) {
                $slug = self::e($l['slug'] ?? $l['id']);
                $isFav = in_array((string)($l['id'] ?? ''), $favorites, true);
                $host = $l['anfitrion'] ?? [];
                $hostName = (string)($host['nombre'] ?? '');
                $isFollow = in_array($hostName, $follows, true);
                $search = implode(' ', [$l['titulo'] ?? '', $l['ciudad'] ?? '', $l['categoria'] ?? '', $l['tipo'] ?? '', $l['descripcion'] ?? '']);
                $monthly = ($l['tipo'] ?? '') === 'subarriendo' && !empty($l['precioMes']);
                echo '<article class="ld-card" data-listing="' . self::e($l['id']) . '" data-city="' . self::e($l['ciudad']) . '" data-tipo="' . self::e($l['tipo'] ?? '') . '" data-search="' . self::e(normalize_text($search)) . '" data-available="unknown">';
                echo '<div class="ld-media"><a href="p/' . $slug . '">';
                if (!empty($l['imagen'])) echo '<img loading="lazy" src="' . self::e($l['imagen']) . '" alt="' . self::e($l['titulo'] ?? '') . '">';
                echo '</a><div class="ld-media-top"><div class="ld-tags">';
                echo '<span class="ld-tag ' . (($l['tipo'] ?? '') === 'reserva' ? 'ld-tag--lime' : 'ld-tag--dark') . '">' . (($l['tipo'] ?? '') === 'reserva' ? '🛏 RESERVA' : '🏠 SUBARRIENDO') . '</span>';
                if (($host['plan'] ?? '') === 'premium') echo '<span class="ld-tag">⭐ PREMIUM</span>';
                if (($host['plan'] ?? '') === 'corporativo') echo '<span class="ld-tag">✓ PRO</span>';
                echo '</div><button type="button" class="ld-fav' . ($isFav ? ' on' : '') . '" data-fav="' . self::e($l['id']) . '" aria-label="Guardar en favoritos">♥</button></div>';
                echo '<span class="ld-media-price">' . ($monthly
                    ? '<span data-cop="' . (float)$l['precioMes'] . '">' . number_format((float)$l['precioMes']) . ' COP</span> <small>/mes</small>'
                    : '<span data-cop="' . (float)($l['precioNoche'] ?? 0) . '">' . number_format((float)($l['precioNoche'] ?? 0)) . ' COP</span> <small>/noche</small>') . '</span></div>';
                echo '<div class="ld-card-body">';
                echo '<span class="ld-card-loc">📍 ' . self::e($l['ciudad'] ?? '') . ' · ' . self::e($l['categoria'] ?? '') . '</span>';
                echo '<h3><a href="p/' . $slug . '">' . self::e($l['titulo'] ?? '') . '</a></h3>';
                echo '<div class="ld-host"><span class="ld-avatar">' . self::e($host['avatar'] ?? strtoupper(substr($hostName, 0, 1))) . '</span>';
                echo '<div class="ld-host-txt"><strong>' . self::e($hostName) . (!empty($host['verificado']) ? ' ✓' : '') . '</strong><small>' . number_format((float)($host['seguidores'] ?? 0)) . ' seguidores</small></div>';
                echo '<button type="button" class="ld-follow' . ($isFollow ? ' on' : '') . '" data-follow="' . self::e($hostName) . '" aria-pressed="' . ($isFollow ? 'true' : 'false') . '">' . ($isFollow ? '✓ Siguiendo' : '+ Seguir') . '</button></div>';
                echo '<span class="ld-avail avail" data-avail-badge>Disponibilidad sin consultar</span>';
                $amen = array_slice((array)($l['amenidades'] ?? []), 0, 3);
                if ($amen) {
                    echo '<div class="ld-chips">';
                    foreach ($amen as $a) echo '<span class="ld-chip">✓ ' . self::e($a) . '</span>';
                    echo '</div>';
                }
                echo '<div class="ld-card-foot"><div><span class="ld-price">' . ($monthly
                    ? '<span data-cop="' . (float)$l['precioMes'] . '">' . number_format((float)$l['precioMes']) . ' COP</span> <small>/mes</small>'
                    : '<span data-cop="' . (float)($l['precioNoche'] ?? 0) . '">' . number_format((float)($l['precioNoche'] ?? 0)) . ' COP</span> <small>/noche</small>') . '</span>';
                if (($l['tipo'] ?? '') === 'reserva' && !empty($l['precioMes'])) echo '<span class="ld-price-month"><span data-cop="' . (float)$l['precioMes'] . '">' . number_format((float)$l['precioMes']) . ' COP</span>/mes</span>';
                echo '<span class="ld-ai">✓ Fechas verificadas</span></div>';
                echo '<a class="ld-btn ld-btn--dark ld-btn--sm" href="p/' . $slug . '">Ver y reservar →</a></div>';
                echo '</div></article>';
            }
            echo '</div>';
        }
        echo '<div class="ld-empty" id="emptyState" style="display:none"><span class="ld-empty-ico">🔍</span><h3>No encontramos alojamientos con esos filtros</h3><p>Prueba con otra ciudad, otras fechas o limpia los filtros para ver todo el catálogo.</p><button type="button" class="ld-btn ld-btn--dark" id="clearFilters">Limpiar filtros</button></div>';
        echo '</div></section>';

        /* ----- Cómo funciona ----- */
        echo '<section class="ld-dark" id="como-funciona"><div class="page">';
        echo '<p class="ld-eyebrow"><span class="dot"></span>Cómo funciona</p><h2>Una reserva. Calendarios conectados. Menos fechas duplicadas.</h2>';
        echo '<p class="ld-sub">Antes de confirmar revisamos las reservas de Biohostels.com y los calendarios iCal importados. Cuando confirmas, generamos un feed para devolver el bloqueo a las otras plataformas.</p><div class="ld-steps">';
        echo '<div class="ld-step"><span class="ld-step-num">01</span><h3>Explora y elige</h3><p>Reservas por noche o subarriendos mensuales con fotos, reglas de la casa y calendarios actualizados.</p></div>';
        echo '<div class="ld-step"><span class="ld-step-num">02</span><span class="ld-step-ico">🤖</span><h3>Verificamos las fechas</h3><p>Cruzamos tus fechas con las reservas de Biohostels.com y los calendarios iCal importados antes de confirmar.</p></div>';
        echo '<div class="ld-step"><span class="ld-step-num">03</span><h3>Confirma y exporta el bloqueo</h3><p>La reserva queda bloqueada en Biohostels.com y generamos un feed iCal para que lo cargues en Booking o Airbnb.</p></div>';
        echo '</div><a class="ld-btn ld-btn--lime" href="#explorar">Explorar alojamientos →</a></div></section>';

        /* ----- Planes ----- */
        if ($plans) {
            echo '<section class="ld-section page" id="planes"><div class="ld-section-head"><div><p class="ld-eyebrow"><span class="dot"></span>Planes de anfitrión</p><h2>Publica gratis. Crece cuando quieras.</h2><p class="ld-sub">Elige un plan cuando tu alojamiento lo necesite. La activación la aprueba el equipo tras el pago.</p></div></div>';
            echo '<div class="ld-plan-sim"><div class="ld-tabs" aria-label="Simulador de comisión">';
            $first = true;
            foreach ($plans as $p) {
                echo '<button type="button" class="ld-tab' . ($first ? ' on' : '') . '" data-plan="' . self::e($p['id']) . '" data-rate="' . (float)($p['comisionValor'] ?? 0) . '">' . self::e($p['nombre']) . '</button>';
                $first = false;
            }
            echo '</div><p class="ld-sim-note" id="planSimNote"></p></div><div class="ld-plans">';
            foreach ($plans as $p) {
                $hot = !empty($p['destacado']);
                $isMine = ($user['plan'] ?? '') === ($p['id'] ?? '');
                echo '<div class="ld-plan' . ($hot ? ' hot' : '') . '">';
                if ($hot) echo '<span class="ld-plan-badge">RECOMENDADO</span>';
                echo '<h3>' . self::e($p['nombre']) . '</h3>';
                echo '<p class="ld-plan-price">' . ((int)($p['precioCOP'] ?? 0) === 0 ? '$0' : '<span data-cop="' . (float)$p['precioCOP'] . '">' . number_format((float)$p['precioCOP']) . ' COP</span>') . ' <span>' . self::e($p['periodo'] ?? '') . '</span></p>';
                echo '<p class="ld-plan-meta">👁 ' . self::e($p['limiteFotos'] ?? '') . ' · ' . self::e($p['limiteDescripcion'] ?? '') . ' 💳 ' . (int)round(((float)($p['comisionValor'] ?? 0)) * 100) . '% por reserva</p><ul>';
                foreach ((array)($p['features'] ?? []) as $f) echo '<li>✓ ' . self::e($f) . '</li>';
                echo '</ul><a class="ld-btn ' . ($hot ? 'ld-btn--lime' : 'ld-btn--dark') . '" href="panel">' . ($isMine ? '✓ Tu plan actual' : 'Solicitar ' . self::e($p['nombre'])) . '</a></div>';
            }
            echo '</div></section>';
        }

        /* ----- Comunidad ----- */
        if ($listings) {
            echo '<section class="ld-section page" id="perfiles"><div class="ld-section-head"><div><p class="ld-eyebrow"><span class="dot"></span>Comunidad</p><h2>Anfitriones reales, confianza real.</h2><p class="ld-sub">Sigue a tus anfitriones, revisa sus alojamientos y conversa con ellos antes de reservar.</p></div></div><div class="ld-profiles">';
            foreach (array_slice($listings, 0, 3) as $l) {
                $host = $l['anfitrion'] ?? [];
                $hostName = (string)($host['nombre'] ?? '');
                $isFollow = in_array($hostName, $follows, true);
                echo '<article class="ld-profile"><div class="ld-profile-cover"></div><div class="ld-profile-avatar">' . self::e($host['avatar'] ?? strtoupper(substr($hostName, 0, 1))) . '</div>';
                echo '<strong>' . self::e($hostName) . (!empty($host['verificado']) ? ' ✓' : '') . '</strong>';
                echo '<span class="ld-profile-meta">Anfitrión ' . self::e($host['plan'] ?? '') . ' · ' . self::e($l['ciudad'] ?? '') . '</span>';
                echo '<p class="ld-profile-desc">' . self::e(substr((string)($l['descripcion'] ?? ''), 0, 110)) . '…</p>';
                echo '<div class="ld-profile-stats"><span>⭐ ' . self::e($l['rating'] ?? '') . '</span><span>' . self::e($l['resenas'] ?? 0) . ' reseñas</span><span>👥 ' . number_format((float)($host['seguidores'] ?? 0)) . '</span></div>';
                echo '<div class="ld-profile-actions"><button type="button" class="ld-btn ld-btn--ghost ld-btn--sm ld-follow' . ($isFollow ? ' on' : '') . '" data-follow="' . self::e($hostName) . '">' . ($isFollow ? '✓ Siguiendo' : '+ Seguir') . '</button>';
                echo '<button type="button" class="ld-btn ld-btn--ghost ld-btn--sm" data-lead data-titulo="Mensaje a ' . self::e($hostName) . '" data-tipo="mensaje" data-detalle="' . self::e($hostName) . '">💬 Mensaje</button></div></article>';
            }
            echo '</div></section>';
        }

        /* ----- Proveedores ----- */
        if ($ads || $sponsors || $packs) {
            echo '<section class="ld-section page" id="publicidad"><div class="ld-section-head"><div><p class="ld-eyebrow"><span class="dot"></span>Proveedores</p><h2>Marcas que acompañan cada estancia.</h2><p class="ld-sub">Tecnología, descanso, higiene y energía para anfitriones que quieren mejorar la experiencia.</p></div></div>';
            if ($ads) {
                echo '<div class="ld-ads">';
                foreach ($ads as $a) {
                    echo '<div class="ld-ad"><div class="ld-ad-head" style="background:' . self::e($a['color'] ?? '#1b4d3e') . '">';
                    if (!empty($a['image'])) echo '<img src="' . self::e($a['image']) . '" alt="' . self::e($a['empresa'] ?? '') . '">';
                    else echo '<strong>' . self::e($a['empresa'] ?? '') . '</strong>';
                    echo '<span class="ld-ad-cat">' . self::e(strtoupper((string)($a['categoria'] ?? ''))) . '</span></div>';
                    echo '<div class="ld-ad-body"><strong>' . self::e($a['titulo'] ?? '') . '</strong><p>' . self::e($a['texto'] ?? '') . '</p>';
                    echo '<button type="button" class="ld-btn ld-btn--ghost ld-btn--sm" data-lead data-titulo="Espacio publicitario (' . self::e($a['categoria'] ?? '') . ')" data-tipo="publicidad" data-detalle="' . self::e($a['empresa'] ?? '') . '">Anunciarme</button></div></div>';
                }
                echo '</div>';
            }
            if ($sponsors) {
                echo '<div class="ld-subsection"><h3>Sponsors y fundaciones</h3><div class="ld-sponsors">';
                foreach ($sponsors as $s) echo '<div class="ld-sponsor"><strong>' . self::e($s['nombre'] ?? '') . '</strong><span>' . self::e($s['aporte'] ?? '') . '</span></div>';
                echo '<div class="ld-sponsor"><strong>+ Tu fundación aquí</strong><span>Visibilidad en 6 países</span><span><button type="button" class="ld-btn ld-btn--ghost ld-btn--sm" data-lead data-titulo="Alta de fundación sponsor" data-tipo="sponsor">Ser sponsor</button></span></div>';
                echo '</div></div>';
            }
            if ($packs) {
                echo '<div class="ld-subsection"><h3>Paquetes para anfitriones</h3><div class="ld-packs">';
                foreach ($packs as $p) {
                    echo '<div class="ld-pack"><span class="ld-pack-ico">📦</span><h3>' . self::e($p['nombre'] ?? '') . '</h3>';
                    echo '<strong><span data-cop="' . (float)($p['precioCOP'] ?? 0) . '">' . number_format((float)($p['precioCOP'] ?? 0)) . ' COP</span> <small>' . self::e($p['precioNota'] ?? '') . '</small></strong><p>' . self::e($p['desc'] ?? '') . '</p>';
                    echo '<button type="button" class="ld-btn ld-btn--lime ld-btn--sm" data-lead data-titulo="Paquete ' . self::e($p['nombre'] ?? '') . '" data-tipo="paquete" data-detalle="' . self::e($p['id'] ?? '') . '">Quiero este</button></div>';
                }
                echo '</div></div>';
            }
            echo '</section>';
        }

        /* ----- FAQ ----- */
        $faqs = [
            ['¿Cómo se evitan las fechas duplicadas?', 'Antes de confirmar cruzamos tus fechas con las reservas de Biohostels.com y los calendarios iCal que el anfitrión importó desde Booking, Airbnb u otras plataformas. Si hay conflicto te proponemos otras fechas u otro alojamiento. La sincronización con esas plataformas no es automática en tiempo real: depende de que el anfitrión mantenga sus calendarios actualizados.'],
            ['¿Puedo reservar sin crear una cuenta?', 'Sí. Para reservar sin cuenta pedimos nombre, correo y un teléfono de contacto. Con cuenta puedes guardar favoritos, seguir anfitriones y consultar tus reservas desde el menú.'],
            ['¿Qué diferencia hay entre reserva por noche y subarriendo?', 'Las reservas por noche se cobran por estancia y tienen check-in y check-out. Los subarriendos son estancias mensuales pensadas para vivir o trabajar unos meses; el precio se muestra por mes.'],
            ['¿Cómo funcionan los planes para anfitriones?', 'Puedes empezar con el plan gratuito. Cuando necesitas más fotos, más alojamientos o una comisión menor, solicitas un plan desde el panel y el equipo lo activa cuando confirma el pago.'],
            ['¿Cómo se protegen mis datos?', 'Usamos conexión cifrada y solo compartimos los datos necesarios con los proveedores que intervienen en la reserva. Puedes revisar el detalle en la política de privacidad y ejercer tus derechos ARCO.'],
        ];
        echo '<section class="ld-faq" id="faq"><div class="page ld-faq-grid"><div class="ld-faq-intro">';
        echo '<p class="ld-eyebrow"><span class="dot"></span>Preguntas frecuentes</p><h2>Lo que suelen preguntar</h2><p class="ld-sub">Si no encuentras tu respuesta, escríbenos y te respondemos en menos de 24 horas.</p>';
        echo '<button type="button" class="ld-btn ld-btn--ghost" data-lead data-titulo="Hablar con el equipo" data-tipo="contacto">💬 Escribir al equipo</button></div><div class="ld-faq-list">';
        foreach ($faqs as $i => $f) {
            echo '<div class="ld-faq-item' . ($i === 0 ? ' open' : '') . '"><button type="button" class="ld-faq-q" aria-expanded="' . ($i === 0 ? 'true' : 'false') . '"><span>' . self::e($f[0]) . '</span><span class="ld-faq-chev">＋</span></button><div class="ld-faq-a">' . self::e($f[1]) . '</div></div>';
        }
        echo '</div></div></section>';
        echo '<section class="ld-cta"><div class="page"><div class="ld-cta-in"><div class="ld-cta-copy"><p class="ld-eyebrow"><span class="dot"></span>Para anfitriones</p><h2>Tu espacio puede generar más, con menos riesgo.</h2><p>Publica gratis, importa tus calendarios y reduce el riesgo de fechas duplicadas.</p></div>';
        echo '<div class="ld-cta-actions"><a class="ld-btn ld-btn--lime" href="panel">Publicar mi alojamiento →</a><button type="button" class="ld-btn ld-btn--on-dark" data-lead data-titulo="Hablar con el equipo" data-tipo="contacto">Hablar con el equipo</button></div>';
        echo '</div></div></section>';

        /* ----- Footer ----- */
        echo '</main><footer class="footer"><div class="page"><div class="ld-footer-grid"><div>';
        echo '<span class="ld-foot-brand">' . self::brandMark(22) . ' Biohostels.com</span><p class="ld-foot-tag">' . self::e($settings['brand']['tagline'] ?? 'Tecnología que regenera') . '</p>';
        echo '<div class="ld-foot-contact"><a href="mailto:hola@biohostels.com">hola@biohostels.com</a></div>';
        echo '<div class="ld-foot-seal">🌿 1 reserva = 1 árbol</div></div>';
        echo '<div><h3>Explorar</h3><div class="ld-foot-links"><a href="#explorar">Explorar</a><a href="#subarriendos">Subarriendos</a><a href="#planes">Planes</a><a href="#perfiles">Comunidad</a><a href="#publicidad">Proveedores</a></div></div>';
        echo '<div><h3>Cuenta</h3><div class="ld-foot-links"><a href="panel">Panel anfitrión</a><a href="terminos">Términos</a><a href="privacidad">Privacidad</a><a href="cookies">Cookies</a></div></div>';
        echo '</div><div class="ld-foot-bottom"><span>© ' . date('Y') . ' Biohostels.com. Todos los derechos reservados.</span><span>Hecho en Colombia · 1 reserva = 1 árbol</span></div></div></footer>';

        /* ----- Modal de contacto (como el LeadModal original) ----- */
        echo '<div class="overlay" id="leadModal" hidden><div class="modal" style="max-width:480px"><div class="modal-in">';
        echo '<div class="row" style="justify-content:space-between"><span class="eyebrow" id="leadTipo">CONTACTO</span><button type="button" class="btn btn-ghost" id="leadClose" aria-label="Cerrar">✕</button></div>';
        echo '<h3 id="leadTitulo">Escríbenos</h3>';
        echo '<form id="leadForm"><div class="field"><label>Tu nombre</label><input name="name" value="' . self::e($user['name'] ?? '') . '" required></div>';
        echo '<div class="field"><label>Tu correo</label><input type="email" name="email" value="' . self::e($user['email'] ?? '') . '" required></div>';
        echo '<div class="field"><label>Cuéntanos más</label><textarea name="message" rows="4" placeholder="Fechas, necesidades, presupuesto…"></textarea></div>';
        echo '<input type="hidden" name="detalle" id="leadDetalle"><div class="aibox warn" id="leadMsg" hidden></div>';
        echo '<button type="submit" class="btn btn-green" id="leadSubmit" style="width:100%;justify-content:center">Enviar solicitud</button></form>';
        echo '</div></div></div>';
        echo '</div></body></html>';
    }

    public static function listing(array $l, ?array $user = null): void
    {
        self::head((string)($l['titulo'] ?? 'Alojamiento') . ' — Biohostels.com', $user, 'micro', '', [
            'description' => substr((string)($l['descripcion'] ?? ''), 0, 160),
            'image' => (string)($l['galeria'][0] ?? $l['imagen'] ?? ''),
        ]);
        $id = (string)($l['id'] ?? '');
        $schema = [
            '@context' => 'https://schema.org', '@type' => 'LodgingBusiness',
            'name' => $l['titulo'] ?? '', 'description' => $l['descripcion'] ?? '',
            'image' => $l['galeria'] ?? [$l['imagen'] ?? ''],
            'address' => ['@type' => 'PostalAddress', 'streetAddress' => $l['direccion'] ?? '', 'addressLocality' => $l['ciudad'] ?? '', 'addressCountry' => 'CO'],
            'aggregateRating' => ['@type' => 'AggregateRating', 'ratingValue' => $l['rating'] ?? 5, 'reviewCount' => $l['resenas'] ?? 0],
            'priceRange' => '$' . number_format((float)($l['precioNoche'] ?? 0)) . ' COP',
            'amenityFeature' => array_map(static fn($a) => ['@type' => 'LocationFeatureSpecification', 'name' => $a], (array)($l['amenidades'] ?? [])),
        ];
        echo '<script type="application/ld+json">' . json_encode($schema, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) . '</script>';
        /* Tokens del micrositio desde el tema del alojamiento (como micrositeThemeCss) */
        $theme = is_array($l['theme'] ?? null) ? $l['theme'] : [];
        $hex = static fn($v, $def) => (is_string($v) && preg_match('/^#(?:[0-9a-fA-F]{3}|[0-9a-fA-F]{6})$/', trim($v))) ? trim($v) : $def;
        $p = $hex($theme['primary'] ?? null, '#1b4d3e');
        $a = $hex($theme['accent'] ?? null, '#d4a373');
        echo '<style>.ms-theme.ms-theme{--green:' . $p . '!important;--eyebrow:' . $p . '!important;--green-deep:color-mix(in srgb,' . $p . ' 76%,black)!important;--emerald:' . $a . '!important;--sage:' . $a . '!important;--lime:' . $a . '!important;--cream:color-mix(in srgb,' . $p . ' 4%,#ffffff)!important;--warm-cream:color-mix(in srgb,' . $p . ' 4%,#ffffff)!important;--muted:color-mix(in srgb,' . $p . ' 38%,#6b7280)!important;--line:color-mix(in srgb,' . $p . ' 16%,#ffffff)!important;--surface:#ffffff!important;--surface-2:color-mix(in srgb,' . $p . ' 7%,#ffffff)!important;--ink:color-mix(in srgb,' . $p . ' 24%,#16181a)!important;--heading:color-mix(in srgb,' . $p . ' 82%,black)!important;--tint:color-mix(in srgb,' . $p . ' 10%,#ffffff)!important;--ms-on-primary:#ffffff!important;--ms-primary-solid:linear-gradient(135deg,' . $p . ',color-mix(in srgb,' . $p . ' 76%,black))!important}.ms-theme.ms-theme .btn-green{background:var(--ms-primary-solid)!important;color:var(--ms-on-primary)!important}.ms-theme.ms-theme .btn-green:hover{background:var(--green-deep)!important}</style>';
        echo '<main class="ms-theme">';
        echo '<header class="ms-header"><a class="ms-logo" href="" title="' . self::e($l['titulo'] ?? '') . '">' . self::e($l['titulo'] ?? '') . '</a>';
        echo '<nav class="ms-nav" aria-label="Secciones del alojamiento"><a href="#inicio">Inicio</a><a href="#estancia">Estancia</a>';
        if (!empty($l['amenidades'])) echo '<a href="#amenidades">Amenidades</a>';
        echo '<a href="#experiencias">Experiencias</a><a href="#disponibilidad">Disponibilidad</a><a href="#resenas">Reseñas</a></nav>';
        echo '<div style="display:flex;align-items:center;gap:10px"><a href="" style="font-weight:700;font-size:13px;color:var(--green)">Volver</a><a href="#reserva" class="btn btn-green">Reservar</a></div></header>';

        $heroImg = $l['galeria'][0] ?? $l['imagen'] ?? '';
        echo '<section id="inicio" class="ms-hero">';
        if ($heroImg) echo '<img class="ms-hero-bg" src="' . self::e($heroImg) . '" alt="">';
        echo '<div class="ms-hero-in"><h1>' . self::e($l['titulo'] ?? '') . '</h1><p class="lead">' . self::e($l['descripcion'] ?? '') . '</p>';
        echo '<div class="ms-tags"><span class="ms-tag">' . self::e($l['categoria'] ?? '') . '</span><span class="ms-tag ghost">' . self::e($l['ciudad'] ?? '') . '</span>';
        echo '<span class="ms-tag dark">Check-in ' . self::e($l['checkIn'] ?? 'por confirmar') . '</span><span class="ms-tag dark">Check-out ' . self::e($l['checkOut'] ?? 'por confirmar') . '</span>';
        echo '<span class="ms-tag dark">⭐ ' . self::e($l['rating'] ?? '') . ' (' . self::e($l['resenas'] ?? 0) . ' reseñas)</span>';
        echo '<span class="ms-tag dark"><span data-cop="' . (float)($l['precioNoche'] ?? 0) . '">' . number_format((float)($l['precioNoche'] ?? 0)) . ' COP</span> / noche</span></div></div></section>';

        $gallery = array_values(array_filter((array)($l['galeria'] ?? [])));
        if ($gallery) {
            echo '<section class="ms-section" style="padding-bottom:0"><div class="ms-gallery">';
            foreach ($gallery as $img) echo '<img loading="lazy" src="' . self::e($img) . '" alt="' . self::e($l['titulo'] ?? '') . '">';
            echo '</div></section>';
        }

        $minStay = max(1, (int)($l['minStay'] ?? 1));
        $mapsQuery = trim((string)($l['direccion'] ?? '')) !== '' ? $l['direccion'] : (($l['ciudad'] ?? '') . ', Colombia');
        $mapCenter = (!empty($l['lat']) && !empty($l['lng'])) ? $l['lat'] . ',' . $l['lng'] : $mapsQuery;
        $mapsUrl = 'https://www.google.com/maps/search/?api=1&query=' . urlencode($mapsQuery);
        echo '<section id="estancia" class="ms-section"><div class="ms-card"><h2>Información de estancia</h2><div class="ms-info">';
        echo '<div><span class="lab">Check-in</span><span class="val">' . self::e($l['checkIn'] ?? 'Por confirmar') . '</span></div>';
        echo '<div><span class="lab">Check-out</span><span class="val">' . self::e($l['checkOut'] ?? 'Por confirmar') . '</span></div>';
        echo '<div><span class="lab">Mín. estancia</span><span class="val">' . $minStay . ' noche' . ($minStay > 1 ? 's' : '') . '</span></div>';
        echo '<div><span class="lab">Desayuno</span><span class="val" style="color:' . (!empty($l['breakfastIncluded']) ? 'var(--green)' : 'var(--muted)') . '">' . (!empty($l['breakfastIncluded']) ? 'Incluido' : 'No incluido') . '</span></div>';
        echo '<div><span class="lab">RNT · Registro Nacional de Turismo</span><span class="val">' . self::e($l['rnt'] ?? 'Pendiente de registro') . '</span></div>';
        echo '<div><span class="lab">Huéspedes</span><span class="val">Hasta ' . self::e($l['huespedes'] ?? 1) . '</span></div>';
        echo '</div>';
        if (!empty($l['cancellationPolicy'])) echo '<div class="ms-block"><span class="lab">Política de cancelación</span><p style="margin:0;font-size:14px;line-height:1.6;color:var(--ink)">' . self::e($l['cancellationPolicy']) . '</p></div>';
        if (!empty($l['houseRules'])) {
            echo '<div class="ms-block"><span class="lab">Reglas de la casa</span><ul style="margin:0;padding-left:18px;color:var(--ink);font-size:14px;line-height:1.8">';
            foreach ((array)$l['houseRules'] as $r) echo '<li>' . self::e($r) . '</li>';
            echo '</ul></div>';
        }
        echo '<div class="ms-block"><span class="lab">Ubicación</span><p style="font-size:14px;color:var(--ink);margin:0 0 12px">' . self::e($mapsQuery) . '</p>';
        echo '<div class="ms-map"><iframe title="Ubicación" loading="lazy" allowfullscreen src="https://www.google.com/maps?q=' . urlencode($mapCenter) . '&z=15&output=embed"></iframe></div></div>';
        echo '</div></section>';

        if (!empty($l['amenidades'])) {
            echo '<section id="amenidades" class="ms-section" style="padding-top:0"><div class="ms-card"><h2 style="font-size:2rem">Amenidades</h2><div class="ms-pills">';
            foreach ((array)$l['amenidades'] as $am) echo '<span class="ms-pill">' . self::e($am) . '</span>';
            echo '</div></div></section>';
        }

        echo '<section id="experiencias" class="ms-section" style="padding-top:0"><h2 style="font-family:var(--display);font-size:2rem;font-weight:800;color:var(--green)">Experiencias</h2><div class="ms-exps">';
        echo '<div class="ms-exp"><h3>Naturaleza</h3><p>Actividades al aire libre y entorno natural de la zona. Consulta con el anfitrión al reservar.</p></div>';
        echo '<div class="ms-exp"><h3>Yoga / Bienestar</h3><p>Espacios de descanso y prácticas de bienestar. Consulta con el anfitrión al reservar.</p></div>';
        echo '<div class="ms-exp"><h3>Gastronomía</h3><p>Sabores y productos locales del territorio. Consulta con el anfitrión al reservar.</p></div>';
        echo '</div><a href="#reserva" style="display:inline-block;margin-top:20px;font-weight:700;color:var(--green);text-decoration:underline">Consultar disponibilidad y reservar →</a></section>';

        $sources = [];
        try {
            $sources = Booking::occupancy($l, refreshChannels(2, 2), reservations());
        } catch (Throwable) {
            $sources = [];
        }
        echo '<section id="disponibilidad" class="ms-section" style="padding-top:0"><div class="ms-card"><h2>Disponibilidad</h2>';
        if ($sources) {
            echo '<ul style="margin:0;padding-left:18px;font-size:14px;line-height:1.8;color:var(--ink)">';
            foreach ($sources as $s) echo '<li><strong>' . self::e($s['platform']) . '</strong>: ' . count($s['dates']) . ' noche(s) ocupada(s)' . (!empty($s['dates']) ? ' — próximas: ' . self::e(implode(', ', array_slice($s['dates'], 0, 5))) : '') . '</li>';
            echo '</ul>';
        } else {
            echo '<p style="margin:0;font-size:14px;color:var(--ink)">Sin bloqueos registrados en este momento. Confirma tus fechas en el formulario de reserva.</p>';
        }
        echo '<p style="font-size:13px;color:var(--muted)">Cruzamos tus fechas con las reservas de Biohostels.com y los calendarios iCal importados antes de confirmar.</p></div></section>';

        echo '<section id="reserva" class="ms-section" style="padding-top:0"><div class="ms-card">';
        self::bookingForm([$l], $id);
        echo '</div></section>';
        echo '<section id="resenas" class="ms-section" style="padding-top:0"><div class="ms-card"><h2>Opiniones</h2><div id="reviews" data-listing="' . self::e($id) . '"><p>Cargando…</p></div></div></section>';
        echo '<footer class="ms-footer"><p style="font-weight:700">' . self::e($l['titulo'] ?? '') . '</p>';
        echo '<p><a href="">Biohostels.com</a> · <a href="' . self::e($mapsUrl) . '" target="_blank" rel="noopener">Ver en Google Maps</a></p></footer>';
        echo '</main></body></html>';
    }

    public static function bookingPage(array $listings, ?array $user = null): void
    {
        self::head('Reservar — Biohostels.com', $user, 'plain', '', ['description' => 'Reserva tu alojamiento en Biohostels.com: cabañas, hostels y subarriendos en Colombia con disponibilidad verificada.']);
        echo '<div class="wrap"><h1>Reservar</h1>';
        self::bookingForm($listings);
        echo '</div><footer>Biohostels © ' . date('Y') . '</footer></body></html>';
    }

    private static function apiScript(): void
    {
        echo '<script>
        async function api(url, method = "GET", body) {
          const r = await fetch(url, {method, headers:{"Content-Type":"application/json"}, body: body ? JSON.stringify(body) : undefined});
          const j = await r.json().catch(() => ({}));
          if (!r.ok) throw new Error(j.error || ("HTTP " + r.status));
          return j;
        }
        function show(id, text, bad) {
          const box = document.getElementById(id);
          if (!box) return;
          box.className = "msg"; box.style.background = bad ? "#fde8e8" : "#e7f3e7";
          box.textContent = text;
        }
        </script>';
    }

    public static function panel(?array $user, array $listings, array $reservations, array $channels): void
    {
        self::head('Panel de anfitrión — Biohostels', $user, 'plain', '', ['robots' => 'noindex,nofollow', 'description' => 'Panel privado de anfitriones de Biohostels.com.']);
        self::apiScript();
        echo '<div class="wrap">';
        if ($user === null) {
            echo '<div class="auth-shell"><aside class="auth-side">' . self::brandMark(54, true);
            echo '<h2>Tu espacio, con calma.</h2><p>Publica tu alojamiento, conecta tus calendarios de Booking y Airbnb y recibe reservas sin fechas duplicadas.</p>';
            echo '<ul class="auth-checks"><li>✓ Reserva por noche o subarriendo mensual</li><li>✓ Sincronización iCal con tus canales</li><li>✓ 1 reserva = 1 árbol</li></ul></aside>';
            echo '<div class="auth-main"><div class="auth-tabs"><button type="button" class="auth-tab on" id="tabLogin">Iniciar sesión</button><button type="button" class="auth-tab" id="tabRegister">Crear cuenta</button></div>';
            echo '<form id="login" class="auth-form"><label>Correo</label><input type="email" name="email" required>';
            echo '<label>Contraseña</label><input type="password" name="password" required><button type="submit">Entrar</button><div id="msg"></div></form>';
            echo '<form id="register" class="auth-form" hidden><label>Nombre</label><input name="name" required><label>Correo</label><input type="email" name="email" required>';
            echo '<label>Contraseña</label><input type="password" name="password" required>';
            echo '<label><input type="checkbox" name="consent" value="1" required> Acepto el tratamiento de datos</label><button type="submit">Crear cuenta</button><div id="msg2"></div></form>';
            echo '</div></div>';
            echo '<script>
            const tL=document.getElementById("tabLogin"), tR=document.getElementById("tabRegister"), fL=document.getElementById("login"), fR=document.getElementById("register");
            function authTab(login){ tL.classList.toggle("on",login); tR.classList.toggle("on",!login); fL.hidden=!login; fR.hidden=login; }
            tL.onclick=()=>authTab(true); tR.onclick=()=>authTab(false);
            document.getElementById("login").onsubmit = async e => { e.preventDefault();
              try { await api("api/auth/login", "POST", Object.fromEntries(new FormData(e.target))); location.reload(); }
              catch (err) { show("msg", err.message, true); } };
            document.getElementById("register").onsubmit = async e => { e.preventDefault();
              const d = Object.fromEntries(new FormData(e.target)); d.consent = !!d.consent;
              try { await api("api/auth/register", "POST", d); location.reload(); }
              catch (err) { show("msg2", err.message, true); } };
            </script></div></body></html>';
            return;
        }

        $mine = array_values(array_filter($listings, static fn($l) => ($l['ownerId'] ?? '') === $user['id']));
        $mineIds = array_column($mine, 'id');
        $received = array_values(array_filter($reservations, static fn($r) => in_array($r['listingId'] ?? '', $mineIds, true)));
        $ownTrips = array_values(array_filter($reservations, static fn($r) => ($r['email'] ?? '') === $user['email'] && !in_array($r['listingId'] ?? '', $mineIds, true)));
        $myChannels = array_values(array_filter($channels, static fn($c) => in_array($c['listingId'] ?? '', $mineIds, true)));
        $titles = [];
        foreach ($mine as $l) $titles[$l['id']] = $l['titulo'] ?? $l['id'];
        $confirmed = count(array_filter($received, static fn($r) => ($r['status'] ?? '') === 'confirmada'));
        $income = 0;
        foreach ($received as $r) if (($r['status'] ?? '') === 'confirmada') $income += (float)($r['total'] ?? 0);
        $activos = count(array_filter($mine, static fn($l) => ($l['active'] ?? true) !== false));

        echo '<p class="eyebrow">Hola, ' . self::e($user['name']) . '</p><h1>Panel de anfitrión</h1>';
        echo '<p class="dash-sub">Plan <strong>' . self::e($user['plan']) . '</strong> · ' . self::e($user['email']) . '</p><div id="msg"></div>';
        echo '<div class="kpis">';
        echo '<div class="kpi"><strong>' . count($mine) . '</strong><span class="label">Mis alojamientos · ' . $activos . ' activos</span></div>';
        echo '<div class="kpi"><strong>' . count($received) . '</strong><span class="label">Reservas recibidas · ' . $confirmed . ' confirmadas</span></div>';
        echo '<div class="kpi"><strong>$' . number_format($income) . '</strong><span class="label">Ingresos confirmados (COP)</span></div>';
        echo '<div class="kpi"><strong>' . count($myChannels) . '</strong><span class="label">Canales iCal conectados</span></div>';
        echo '</div>';
        echo '<nav class="dash-nav" aria-label="Flujo del panel"><a href="#p-mis">1 · Alojamientos</a><a href="#p-publicar">2 · Publicar</a><a href="#p-reservas">3 · Reservas</a><a href="#p-canales">4 · Canales iCal</a><a href="#p-cuenta">5 · Cuenta</a></nav>';

        echo '<section class="dash-card" id="p-mis"><h2><span class="step-num">1</span> Mis alojamientos</h2><p class="dash-sub">Activa, pausa o elimina tus publicaciones. Los subarriendos nacen pausados hasta adjuntar la autorización.</p>';
        if (!$mine) {
            echo '<p class="empty-note">Aún no publicas nada. <a href="#p-publicar"><strong>Publica tu primer alojamiento ↓</strong></a></p>';
        } else {
            foreach ($mine as $l) {
                $on = ($l['active'] ?? true) !== false;
                echo '<div class="listing-row"><div><strong>' . self::e($l['titulo']) . '</strong><br><small>' . self::e($l['ciudad'] ?? '') . ' · ' . self::e($l['categoria'] ?? '') . ' · ' . self::e($l['tipo'] ?? '') . '</small></div>';
                echo '<span class="badge ' . ($on ? 'st-ok' : 'st-off') . '">' . ($on ? 'Activo' : 'Pausado') . '</span>';
                echo '<span class="listing-price">$' . number_format((float)($l['precioNoche'] ?? 0)) . ' COP/noche</span>';
                echo '<div class="act-row"><a class="btn btn-ghost" href="p/' . self::e($l['slug'] ?? $l['id']) . '">Ver</a>';
                echo '<button type="button" class="btn btn-ghost" onclick="toggleActive(\'' . self::e($l['id']) . '\',' . ($on ? 'false' : 'true') . ')">' . ($on ? 'Pausar' : 'Activar') . '</button>';
                echo '<button type="button" class="btn btn-ghost btn-danger" onclick="delListing(\'' . self::e($l['id']) . '\')">Eliminar</button></div></div>';
            }
        }
        echo '</section>';

        echo '<section class="dash-card" id="p-publicar"><h2><span class="step-num">2</span> Publicar alojamiento</h2><p class="dash-sub">El RNT es obligatorio (Decreto 1836 de 2021). Tu plan actual: <strong>' . self::e($user['plan']) . '</strong>.</p>';
        echo '<form id="newListing"><div class="field-row">';
        echo '<label>Título<input name="titulo" required></label><label>Ciudad<input name="ciudad"></label>';
        echo '<label>Tipo<select name="tipo"><option value="reserva">Reserva por noche</option><option value="subarriendo">Subarriendo mensual</option></select></label><label>RNT<input name="rnt" required placeholder="Ej. 1234567890"></label>';
        echo '<label>Precio noche (COP)<input type="number" name="precioNoche" required></label><label>Precio mes (subarriendo)<input type="number" name="precioMes"></label>';
        echo '<label>Huéspedes<input type="number" name="huespedes" value="2" min="1"></label><label>URL de imagen<input name="imagen" required placeholder="https://…"></label>';
        echo '</div><label>Descripción<textarea name="descripcion" rows="3"></textarea></label>';
        echo '<label><input type="checkbox" name="subleaseDeclared" value="1"> Declaro que cuento con autorización escrita del propietario para subarrendar (Ley 820 de 2003, art. 17)</label>';
        echo '<button type="submit">Publicar alojamiento</button><div id="msgNew"></div></form></section>';

        echo '<section class="dash-card" id="p-reservas"><h2><span class="step-num">3</span> Reservas</h2><p class="dash-sub">Recibidas en tus alojamientos y tus propios viajes.</p>';
        $rows = array_merge($received, $ownTrips);
        if (!$rows) {
            echo '<p class="empty-note">Todavía no hay reservas. Cuando lleguen, aparecerán aquí con fechas, huésped y total.</p>';
        } else {
            echo '<div class="tbl-wrap"><table class="tbl"><thead><tr><th>Código</th><th>Origen</th><th>Huésped</th><th>Fechas</th><th>Total</th><th>Estado</th></tr></thead><tbody>';
            foreach ($rows as $r) {
                $isRec = in_array($r['listingId'] ?? '', $mineIds, true);
                $st = (string)($r['status'] ?? '');
                $badge = $st === 'confirmada' ? 'st-ok' : ($st === 'pendiente_pago' ? 'st-warn' : 'st-off');
                echo '<tr><td><strong>' . self::e($r['code'] ?? $r['id'] ?? '') . '</strong></td><td>' . ($isRec ? 'Recibida' : 'Tu viaje') . '</td>';
                echo '<td>' . self::e($r['name'] ?? $r['guestName'] ?? '') . '<br><small>' . self::e($r['email'] ?? $r['guestEmail'] ?? '') . '</small></td>';
                echo '<td>' . self::e($r['checkIn'] ?? '') . ' → ' . self::e($r['checkOut'] ?? '') . '</td>';
                echo '<td>$' . number_format((float)($r['total'] ?? 0)) . ' COP</td>';
                echo '<td><span class="badge ' . $badge . '">' . self::e($st === 'pendiente_pago' ? 'Pendiente de pago' : $st) . '</span></td></tr>';
            }
            echo '</tbody></table></div>';
        }
        echo '</section>';

        echo '<section class="dash-card" id="p-canales"><h2><span class="step-num">4</span> Canales iCal</h2><p class="dash-sub">Importa el calendario de Airbnb/Booking para evitar fechas duplicadas y sincroniza cuando quieras.</p>';
        echo '<form id="newChannel"><div class="field-row">';
        echo '<label>Alojamiento<select name="listingId">';
        foreach ($mine as $l) echo '<option value="' . self::e($l['id']) . '">' . self::e($l['titulo']) . '</option>';
        echo '</select></label><label>Plataforma<input name="platform" value="Airbnb"></label>';
        echo '</div><label>URL iCal<input name="icalUrl" placeholder="https://…/calendar.ics"></label>';
        echo '<button type="submit">Agregar canal</button><div id="msgCh"></div></form>';
        if ($myChannels) {
            echo '<div class="tbl-wrap"><table class="tbl"><thead><tr><th>Plataforma</th><th>Alojamiento</th><th>Última sync</th><th>Noches bloqueadas</th><th>Acción</th></tr></thead><tbody>';
            foreach ($myChannels as $ch) {
                echo '<tr><td><strong>' . self::e($ch['platform'] ?? '') . '</strong></td><td>' . self::e($titles[$ch['listingId'] ?? ''] ?? ($ch['listingId'] ?? '')) . '</td>';
                echo '<td>' . self::e($ch['lastSync'] ?? 'nunca') . '</td><td>' . count($ch['occupied'] ?? []) . '</td>';
                echo '<td><button type="button" class="btn btn-ghost" onclick="syncChannel(\'' . self::e($ch['id']) . '\')">Sincronizar</button></td></tr>';
            }
            echo '</tbody></table></div>';
        } else {
            echo '<p class="empty-note">Sin canales conectados todavía.</p>';
        }
        echo '</section>';

        echo '<section class="dash-card" id="p-cuenta"><h2><span class="step-num">5</span> Cuenta y contacto</h2><p class="dash-sub">Tus datos de acceso y un canal directo con el equipo.</p><div class="dash-grid2">';
        echo '<div class="mini-card"><h3>Mi cuenta</h3><p><strong>' . self::e($user['name']) . '</strong><br>' . self::e($user['email']) . '<br>Plan: ' . self::e($user['plan']) . '</p>';
        echo '<button type="button" class="btn btn-ghost" id="panelLogout">Cerrar sesión</button></div>';
        echo '<form id="leadForm"><h3 style="margin:0 0 4px">Escríbenos</h3><label>Correo<input type="email" name="email" required></label><label>Mensaje<textarea name="message" rows="3"></textarea></label><button type="submit">Enviar</button><div id="msgLead"></div></form>';
        echo '</div></section>';
        echo '<script>
        document.getElementById("newListing").onsubmit = async e => { e.preventDefault();
          const d = Object.fromEntries(new FormData(e.target)); d.subleaseDeclared = !!d.subleaseDeclared;
          d.imagenes = d.imagen ? [d.imagen] : [];
          try { await api("api/listings", "POST", d); location.reload(); } catch (err) { show("msgNew", err.message, true); } };
        document.getElementById("newChannel").onsubmit = async e => { e.preventDefault();
          try { await api("api/listing-channels", "POST", Object.fromEntries(new FormData(e.target))); location.reload(); }
          catch (err) { show("msgCh", err.message, true); } };
        document.getElementById("leadForm").onsubmit = async e => { e.preventDefault();
          try { await api("api/leads", "POST", Object.fromEntries(new FormData(e.target))); show("msgLead", "Enviado. Te contactamos en 24h.", false); }
          catch (err) { show("msgLead", err.message, true); } };
        const lo = document.getElementById("panelLogout");
        if (lo) lo.onclick = async () => { try { await api("api/auth/logout", "POST", {}); } catch (e) {} location.href = "./"; };
        async function toggleActive(id, active) { try { await api("api/listings", "PATCH", {id, active}); location.reload(); } catch (err) { show("msg", err.message, true); } }
        async function delListing(id) { if (!confirm("¿Eliminar este alojamiento?")) return; try { await api("api/listings?id=" + encodeURIComponent(id), "DELETE"); location.reload(); } catch (err) { show("msg", err.message, true); } }
        async function syncChannel(id) { try { const j = await api("api/listing-channels", "PATCH", {id}); show("msg", "Sincronizadas " + j.nights + " noches ocupadas.", false); } catch (err) { show("msg", err.message, true); } }
        </script></div><footer>Biohostels © ' . date('Y') . '</footer></body></html>';
    }

    public static function admin(?array $user, array $users): void
    {
        self::head('Administración — Biohostels', $user, 'plain', '', ['robots' => 'noindex,nofollow', 'description' => 'Administración privada de Biohostels.com.']);
        self::apiScript();
        echo '<div class="wrap">';
        if ($user === null || ($user['role'] ?? '') !== 'admin') {
            $hasAdmin = (bool)array_filter($users, static fn($u) => ($u['role'] ?? '') === 'admin');
            echo '<div class="auth-shell"><aside class="auth-side">' . self::brandMark(54, true);
            echo '<h2>Administración</h2><p>' . ($hasAdmin ? 'Esta zona es privada. Inicia sesión con una cuenta administradora desde el panel.' : 'Aún no hay administrador. Crea el primero con la clave de instalación del servidor.') . '</p>';
            echo '<ul class="auth-checks"><li>✓ Usuarios, alojamientos y reservas</li><li>✓ Leads y proveedores</li><li>✓ Configuración del sitio y del asistente IA</li></ul></aside>';
            echo '<div class="auth-main">';
            if ($hasAdmin) {
                echo '<h2 style="margin-top:0">Acceso restringido</h2><p>Si ya tienes cuenta administradora, inicia sesión:</p><p><a class="btn btn-green" href="panel">Ir al panel e iniciar sesión</a></p>';
            } else {
                echo '<h2 style="margin-top:0">Crear administrador</h2><form id="boot" class="auth-form"><label>Clave de instalación</label><input name="setupKey" required><label>Nombre</label><input name="name">';
                echo '<label>Correo</label><input type="email" name="email" required><label>Contraseña</label><input type="password" name="password">';
                echo '<button type="submit">Crear administrador</button><div id="msg"></div></form>';
                echo '<script>document.getElementById("boot").onsubmit = async e => { e.preventDefault();
                  try { await api("api/admin/bootstrap", "POST", Object.fromEntries(new FormData(e.target))); location.reload(); }
                  catch (err) { show("msg", err.message, true); } };
                </script>';
            }
            echo '</div></div></div></body></html>';
            return;
        }

        echo '<p class="eyebrow">Administración</p><h1>Centro de control</h1>';
        echo '<p class="dash-sub">Hola, <strong>' . self::e($user['name']) . '</strong> · Flujo: métricas → usuarios → operación → configuración.</p><div id="msg"></div>';
        echo '<div class="kpis" id="stats">';
        echo '<div class="kpi"><strong id="statUsers">—</strong><span class="label">Usuarios</span></div>';
        echo '<div class="kpi"><strong id="statListings">—</strong><span class="label">Alojamientos activos</span></div>';
        echo '<div class="kpi"><strong id="statConfirmed">—</strong><span class="label">Reservas confirmadas</span></div>';
        echo '<div class="kpi"><strong id="statGmv">—</strong><span class="label">GMV (COP)</span></div>';
        echo '<div class="kpi"><strong id="statComm">—</strong><span class="label">Comisiones (COP)</span></div>';
        echo '<div class="kpi"><strong id="statOcc">—</strong><span class="label">Ocupación proyectada</span></div>';
        echo '</div>';
        echo '<nav class="dash-nav" aria-label="Flujo de administración"><a href="#a-usuarios">1 · Usuarios</a><a href="#a-alojamientos">2 · Alojamientos</a><a href="#a-reservas">3 · Reservas</a><a href="#a-leads">4 · Leads</a><a href="#a-config">5 · Sitio</a><a href="#a-ia">6 · IA Bio</a></nav>';

        echo '<section class="dash-card" id="a-usuarios"><h2><span class="step-num">1</span> Usuarios</h2><p class="dash-sub">Roles, planes y acceso. La clave temporal se muestra una sola vez al resetear.</p><div class="tbl-wrap"><table class="tbl"><thead><tr><th>Usuario</th><th>Plan</th><th>Rol</th><th>Estado</th><th>Acciones</th></tr></thead><tbody id="users"><tr><td colspan="5">Cargando…</td></tr></tbody></table></div></section>';
        echo '<section class="dash-card" id="a-alojamientos"><h2><span class="step-num">2</span> Alojamientos</h2><p class="dash-sub">Todo el catálogo: activa o pausa publicaciones cuando sea necesario.</p><div class="tbl-wrap"><table class="tbl"><thead><tr><th>Título</th><th>Ciudad</th><th>Tipo</th><th>Anfitrión</th><th>Estado</th><th>Acciones</th></tr></thead><tbody id="listings"><tr><td colspan="6">Cargando…</td></tr></tbody></table></div></section>';
        echo '<section class="dash-card" id="a-reservas"><h2><span class="step-num">3</span> Reservas</h2><p class="dash-sub">Operación diaria: confirma o cancela reservas (cancelar una pagada no reembolsa automáticamente).</p><div class="tbl-wrap"><table class="tbl"><thead><tr><th>Código</th><th>Huésped</th><th>Alojamiento</th><th>Fechas</th><th>Total</th><th>Estado</th><th>Acciones</th></tr></thead><tbody id="reservations"><tr><td colspan="7">Cargando…</td></tr></tbody></table></div></section>';
        echo '<section class="dash-card" id="a-leads"><h2><span class="step-num">4</span> Leads</h2><p class="dash-sub">Solicitudes de contacto, proveedores y mensajes del sitio.</p><div class="tbl-wrap"><table class="tbl"><thead><tr><th>Correo</th><th>Mensaje</th><th>Fecha</th></tr></thead><tbody id="leads"><tr><td colspan="3">Cargando…</td></tr></tbody></table></div></section>';

        echo '<section class="dash-card" id="a-config"><h2><span class="step-num">5</span> Configuración del sitio</h2><p class="dash-sub">Título SEO y subtítulo del hero de la landing.</p>';
        echo '<form id="settings"><div class="field-row"><label>Título SEO<input name="title"></label><label>Subtítulo hero<input name="subtitle"></label></div><button type="submit">Guardar configuración</button><div id="msgSet"></div></form></section>';

        echo '<section class="dash-card" id="a-ia"><h2><span class="step-num">6</span> Asistente IA (Bio)</h2><p class="dash-sub">Proveedor del asistente y del RAG. Sin API key responde en modo local con el contenido indexado.</p>';
        echo '<form id="aiForm"><div class="field-row">';
        echo '<label>Proveedor<select name="provider" id="aiProvider"></select></label><label>Modelo<input name="model" id="aiModel"></label>';
        echo '<label>Base URL<input name="baseUrl" id="aiBase"></label><label>API key (vacío = conservar)<input name="apiKey" type="password" autocomplete="off"></label>';
        echo '</div><p style="font-size:12px;margin:0">Estado: <span id="aiState"></span></p>';
        echo '<div class="act-row"><button type="submit">Guardar IA</button><button type="button" id="aiTest" class="btn btn-ghost">Probar conexión</button><button type="button" id="ragReindex" class="btn btn-ghost">Reindexar RAG</button></div><div id="msgAi"></div></form></section>';

        echo '<script>
        const esc = s => String(s ?? "").replace(/&/g, "&amp;").replace(/</g, "&lt;").replace(/>/g, "&gt;").replace(/"/g, "&quot;").replace(/\'/g, "&#39;");
        const money = n => "$" + Number(n||0).toLocaleString("es-CO") + " COP";
        function badge(txt, cls){ return "<span class=\\"badge " + cls + "\\">" + esc(txt) + "</span>"; }
        function resBadge(st){ return st==="confirmada" ? badge("Confirmada","st-ok") : st==="pendiente_pago" ? badge("Pendiente de pago","st-warn") : badge(st||"—","st-off"); }
        async function load() {
          const s = await api("api/admin/overview");
          document.getElementById("statUsers").textContent = s.users + " (" + s.admins + " admins)";
          document.getElementById("statListings").textContent = s.activeListings + " / " + s.listings;
          document.getElementById("statConfirmed").textContent = s.confirmed;
          document.getElementById("statGmv").textContent = money(s.gmv);
          document.getElementById("statComm").textContent = money(s.commissions);
          document.getElementById("statOcc").textContent = s.ocupacionProyectada + "%";
          const us = await api("api/admin/users");
          document.getElementById("users").innerHTML = us.users.length ? us.users.map(u => {
            const banned = !!u.banned;
            return "<tr><td><strong>" + esc(u.email) + "</strong><br><small>" + esc(u.name) + "</small></td>" +
            "<td>" + esc(u.plan) + "</td><td>" + badge(u.role, u.role==="admin" ? "st-info" : "st-ok") + "</td>" +
            "<td>" + (banned ? badge("Baneado","st-off") : badge("Activo","st-ok")) + "</td>" +
            "<td><div class=\\"act-row\\">" +
            "<button type=\\"button\\" class=\\"btn btn-ghost\\" onclick=\\"setUserRole(\\\u0027" + u.id + "\\\u0027,\\\u0027" + (u.role==="admin" ? "user" : "admin") + "\\\u0027)\\">" + (u.role==="admin" ? "Quitar admin" : "Hacer admin") + "</button>" +
            "<button type=\\"button\\" class=\\"btn btn-ghost\\" onclick=\\"setBanned(\\\u0027" + u.id + "\\\u0027," + (!banned) + ")\\">" + (banned ? "Desbanear" : "Banear") + "</button>" +
            "<button type=\\"button\\" class=\\"btn btn-ghost\\" onclick=\\"resetPass(\\\u0027" + u.id + "\\\u0027)\\">Clave</button>" +
            "<button type=\\"button\\" class=\\"btn btn-ghost btn-danger\\" onclick=\\"deleteUser(\\\u0027" + u.id + "\\\u0027)\\">Eliminar</button>" +
            "</div></td></tr>";
          }).join("") : "<tr><td colspan=\\"5\\">Sin usuarios.</td></tr>";
          const ls = await api("api/admin/listings");
          document.getElementById("listings").innerHTML = ls.listings.length ? ls.listings.map(l => {
            const on = l.active !== false;
            return "<tr><td><strong>" + esc(l.titulo) + "</strong></td><td>" + esc(l.ciudad) + "</td><td>" + esc(l.tipo) + "</td><td>" + esc(l.anfitrion?.nombre || "—") + "</td>" +
            "<td>" + (on ? badge("Activo","st-ok") : badge("Pausado","st-off")) + "</td>" +
            "<td><div class=\\"act-row\\"><a class=\\"btn btn-ghost\\" href=\\"p/" + encodeURIComponent(l.slug || l.id) + "\\">Ver</a>" +
            "<button type=\\"button\\" class=\\"btn btn-ghost\\" onclick=\\"setListing(\\\u0027" + l.id + "\\\u0027," + (!on) + ")\\">" + (on ? "Pausar" : "Activar") + "</button></div></td></tr>";
          }).join("") : "<tr><td colspan=\\"6\\">Sin alojamientos.</td></tr>";
          const rs = await api("api/admin/reservations");
          document.getElementById("reservations").innerHTML = rs.reservations.length ? rs.reservations.map(r =>
            "<tr><td><strong>" + esc(r.code || r.id) + "</strong></td><td>" + esc(r.email || r.guestEmail || "—") + "</td><td>" + esc(r.listingTitle || r.listingId || "—") + "</td>" +
            "<td>" + esc(r.checkIn) + " → " + esc(r.checkOut) + "</td><td>" + money(r.total) + "</td><td>" + resBadge(r.status) + "</td>" +
            "<td><div class=\\"act-row\\">" +
            (r.status!=="confirmada" ? "<button type=\\"button\\" class=\\"btn btn-ghost\\" onclick=\\"setReservation(\\\u0027" + r.id + "\\\u0027,\\\u0027confirmada\\\u0027)\\">Confirmar</button>" : "") +
            (r.status!=="cancelada" ? "<button type=\\"button\\" class=\\"btn btn-ghost btn-danger\\" onclick=\\"setReservation(\\\u0027" + r.id + "\\\u0027,\\\u0027cancelada\\\u0027)\\">Cancelar</button>" : "") +
            "</div></td></tr>"
          ).join("") : "<tr><td colspan=\\"7\\">Sin reservas.</td></tr>";
          const ld = await api("api/leads");
          document.getElementById("leads").innerHTML = ld.leads.length ? ld.leads.map(x =>
            "<tr><td>" + esc(x.email) + "</td><td>" + esc(x.message) + "</td><td>" + esc((x.createdAt||"").slice(0,10)) + "</td></tr>"
          ).join("") : "<tr><td colspan=\\"3\\">Sin leads todavía.</td></tr>";
        }
        async function setUserRole(id, role) { try { await api("api/admin/users", "PATCH", {id, role}); load(); } catch (e) { show("msg", e.message, true); } }
        async function setBanned(id, banned) { try { await api("api/admin/users", "PATCH", {id, banned}); load(); } catch (e) { show("msg", e.message, true); } }
        async function resetPass(id) { try { const r = await api("api/admin/users", "POST", {id, action:"reset-password"}); show("msg", "Clave temporal para " + id + ": " + r.tempPassword, false); } catch (e) { show("msg", e.message, true); } }
        async function deleteUser(id) { if (!confirm("¿Eliminar este usuario?")) return; try { await api("api/admin/users?id=" + encodeURIComponent(id), "DELETE"); load(); } catch (e) { show("msg", e.message, true); } }
        async function setListing(id, active) { try { await api("api/admin/listings", "PATCH", {id, active}); load(); } catch (e) { show("msg", e.message, true); } }
        async function setReservation(id, status) { try { await api("api/admin/reservations", "PATCH", {id, status}); load(); } catch (e) { show("msg", e.message, true); } }
        document.getElementById("settings").onsubmit = async e => { e.preventDefault();
          const d = Object.fromEntries(new FormData(e.target));
          const cfg = {seo:{title:d.title}, hero:{subtitle:d.subtitle}};
          try { await api("api/admin/settings", "PATCH", cfg); show("msgSet", "Guardado", false); } catch (err) { show("msgSet", err.message, true); } };
        async function loadAi() {
          const c = await api("api/admin/ai-config");
          const sel = document.getElementById("aiProvider");
          sel.innerHTML = c.providers.map(p => "<option value=\\"" + p.id + "\\"" + (p.id === c.provider ? " selected" : "") + ">" + esc(p.nombre) + "</option>").join("");
          document.getElementById("aiModel").value = c.model || "";
          document.getElementById("aiBase").value = c.baseUrl || "";
          document.getElementById("aiState").textContent = c.provider + (c.hasKey ? " · key configurada" : " · sin key");
        }
        document.getElementById("aiForm").onsubmit = async e => { e.preventDefault();
          const d = Object.fromEntries(new FormData(e.target));
          if (!d.apiKey) delete d.apiKey;
          try { await api("api/admin/ai-config", "PATCH", d); show("msgAi", "IA guardada", false); loadAi(); } catch (err) { show("msgAi", err.message, true); } };
        document.getElementById("aiTest").onclick = async () => {
          const d = Object.fromEntries(new FormData(document.getElementById("aiForm")));
          if (!d.apiKey) delete d.apiKey;
          try { const r = await api("api/admin/ai-config/test", "POST", d); show("msgAi", r.message, false); } catch (err) { show("msgAi", err.message, true); } };
        document.getElementById("ragReindex").onclick = async () => {
          try { const r = await api("api/admin/rag/reindex", "POST", {}); show("msgAi", "RAG reindexado: " + r.listings + " alojamientos, " + r.docs + " fragmentos", false); } catch (err) { show("msgAi", err.message, true); } };
        loadAi().catch(e => show("msgAi", e.message, true));
        load().catch(e => show("msg", e.message, true));
        </script>';
        echo '</div><footer>Biohostels © ' . date('Y') . '</footer></body></html>';
    }

    public static function bookingForm(array $listings, string $selectedId = ''): void
    {
        echo '<form class="card-form" id="booking"><h2>Reservar</h2><label>Alojamiento</label><select name="listingId">';
        foreach ($listings as $l) {
            $sel = (($l['id'] ?? '') === $selectedId) ? ' selected' : '';
            echo '<option value="' . self::e($l['id']) . '"' . $sel . '>' . self::e($l['titulo']) . '</option>';
        }
        echo '</select><label>Entrada</label><input type="date" name="checkIn" required>';
        echo '<label>Salida</label><input type="date" name="checkOut" required>';
        echo '<label>Huéspedes</label><input type="number" name="guests" min="1" value="2">';
        echo '<label>Nombre</label><input name="nombre" required><label>Correo</label><input type="email" name="email" required>';
        echo '<label>Teléfono</label><input name="telefono" required>';
        echo '<label><input type="checkbox" name="consent" value="1" required> Acepto el tratamiento de datos (Ley 1581 de 2012)</label>';
        echo '<button type="submit" class="btn btn-green">Solicitar reserva</button><div id="result"></div></form>';
        echo '<script>
        document.getElementById("booking").addEventListener("submit", async (e) => {
          e.preventDefault();
          const f = e.target, d = Object.fromEntries(new FormData(f));
          d.consent = !!d.consent; d.guests = Number(d.guests || 1);
          const r = await fetch("api/reservations", {method:"POST", headers:{"Content-Type":"application/json"}, body:JSON.stringify(d)});
          const j = await r.json();
          const box = document.getElementById("result");
          box.className = "msg";
          if (!r.ok) { box.textContent = j.error || "No se pudo reservar"; return; }
          box.innerHTML = "Reserva <strong>" + j.reservation.code + "</strong> · $" + j.reservation.total + " COP" +
            (j.payment && j.payment.url ? " · <a href=\\"" + j.payment.url + "\\">Pagar en línea</a>" : " · Pago coordinado con el anfitrión");
        });
        </script>';
    }
}
