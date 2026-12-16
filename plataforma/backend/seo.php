<?php
// Metadatos para vistas previas al compartir enlaces (WhatsApp, Facebook,
// Telegram, iMessage, etc.). Deben imprimirse dentro de <head> y usar URLs
// absolutas: los crawlers sociales no ejecutan JavaScript.

function seo_url_absoluta(string $ruta): string
{
    if (preg_match('~^https?://~i', $ruta)) return $ruta;
    if (str_starts_with($ruta, '//')) return 'https:' . $ruta;
    $origen = preg_replace('~' . preg_quote(BASE_URL, '~') . '$~', '', SITE_URL);
    if (str_starts_with($ruta, '/')) return rtrim($origen, '/') . $ruta;
    return rtrim(SITE_URL, '/') . '/' . ltrim($ruta, '/');
}

function seo_resumen(string $html, int $limite = 190): string
{
    // Espacio entre bloques (si no, «Reto Arjuna</h2><p>Un encuentro» se pega)
    // y sin variables de plantilla como [hora_inicio] o [compartir].
    $html = preg_replace('~<(br|/p|/h[1-6]|/div|/li|/span|/b|/strong|/section|/article)\b[^>]*>~i', '$0 ', $html);
    $texto = html_entity_decode(strip_tags($html), ENT_QUOTES | ENT_HTML5, 'UTF-8');
    $texto = preg_replace('/\[[a-z_]+(?::[^\]]*)?\]/iu', '', $texto);
    $texto = trim(preg_replace('/\s+/u', ' ', $texto));
    return mb_strimwidth($texto, 0, $limite, '…', 'UTF-8');
}

function seo_datos_pagina(mysqli $conn): array
{
    $datos = [
        'titulo' => 'Reto Arjuna — claridad, práctica y acompañamiento',
        'descripcion' => 'Cursos, eventos y una comunidad para transformar claridad en pasos posibles.',
        'imagen' => seo_url_absoluta('/banner.png'),
        'url' => seo_url_canonica(),
        'tipo' => 'website',
    ];
    $action = (string) ($_GET['action'] ?? 'inicio');
    if ($action === 'app') {
        $datos['titulo'] = 'Academia Arjuna para Android — Reto Arjuna';
        $datos['descripcion'] = 'Lleva cursos, eventos, comunidad y recursos de Academia Arjuna contigo desde la app para Android.';
        $datos['imagen'] = seo_url_absoluta('assets/img/academia-arjuna-app-social.jpg');
        $datos['imagen_optimizada'] = true;
        return $datos;
    }
    $slug = trim((string) ($_GET['slug'] ?? ''));
    if ($slug === '') return $datos;

    $config = match ($action) {
        'curso' => ['tabla' => 'cursos', 'titulo' => 'titulo', 'descripcion' => 'descripcion', 'imagen' => 'imagen_portada'],
        'evento' => ['tabla' => 'eventos', 'titulo' => 'titulo', 'descripcion' => 'descripcion', 'imagen' => 'imagen_portada'],
        'producto' => ['tabla' => 'productos', 'titulo' => 'nombre', 'descripcion' => 'descripcion', 'imagen' => 'imagen'],
        'noticia' => ['tabla' => 'noticias', 'titulo' => 'titulo', 'descripcion' => 'contenido', 'imagen' => 'imagen'],
        default => null,
    };
    if ($config) {
        $sql = "SELECT id, {$config['titulo']} AS titulo, {$config['descripcion']} AS descripcion, {$config['imagen']} AS imagen FROM {$config['tabla']} WHERE slug = ? AND activo = 1 LIMIT 1";
        $stmt = $conn->prepare($sql);
        $stmt->bind_param('s', $slug);
        $stmt->execute();
        $fila = $stmt->get_result()->fetch_assoc();
        $stmt->close();
        if ($fila) {
            $datos['titulo'] = trim((string) $fila['titulo']) . ' — Reto Arjuna';
            $resumen = seo_resumen((string) $fila['descripcion']);
            if ($resumen !== '') $datos['descripcion'] = $resumen;
            if (!empty($fila['imagen'])) {
                $version = substr(sha1((string) $fila['imagen']), 0, 10);
                $datos['imagen'] = SITE_URL . '/backend/og_imagen.php?tipo=' . urlencode($action) . '&id=' . (int) $fila['id'] . '&v=' . $version;
                $datos['imagen_optimizada'] = true;
            }
            $datos['tipo'] = $action === 'producto' ? 'product' : 'article';
            $datos['url'] = seo_url_canonica();
            $ld = seo_jsonld_item($conn, $action, (int) $fila['id'], $datos);
            if ($ld) $datos['jsonld'] = [$ld];
        }
    } elseif ($action === 'landing') {
        if ($slug === 'membresia-camino-arjuna') {
            $datos['titulo'] = 'Membresía Camino Arjuna';
            $datos['descripcion'] = 'Acompañamiento, práctica continua y comunidad para sostener tu camino.';
            $datos['imagen'] = seo_url_absoluta('img/logo-membresia-camino-arjuna.png');
        } else {
            // Compatibilidad durante despliegue: el admin agrega las columnas
            // dinámicas al abrir Landing pages. Hasta entonces el frontend
            // debe seguir sirviendo las landings HTML existentes.
            $tieneEditorDinamico = (bool) $conn->query("SHOW COLUMNS FROM landing_pages LIKE 'modo'")->fetch_assoc();
            $tieneSeoTitulo = (bool) $conn->query("SHOW COLUMNS FROM landing_pages LIKE 'seo_titulo'")->fetch_assoc();
            $sqlLandingSeo = $tieneEditorDinamico
                ? 'SELECT id,titulo,' . ($tieneSeoTitulo ? 'seo_titulo' : 'NULL seo_titulo') . ',contenido_html,contenido_json,modo,item_tipo,item_id,seo_descripcion,seo_imagen FROM landing_pages WHERE slug=? AND activo=1 LIMIT 1'
                : "SELECT id,titulo,NULL seo_titulo,contenido_html,NULL contenido_json,'html' modo,NULL item_tipo,NULL item_id,NULL seo_descripcion,NULL seo_imagen FROM landing_pages WHERE slug=? AND activo=1 LIMIT 1";
            $stmt = $conn->prepare($sqlLandingSeo);
            $stmt->bind_param('s', $slug);
            $stmt->execute();
            $fila = $stmt->get_result()->fetch_assoc();
            $stmt->close();
            if ($fila) {
                $tituloCompartir = trim((string) ($fila['seo_titulo'] ?? '')) ?: trim((string) $fila['titulo']);
                $datos['titulo'] = $tituloCompartir . ' — Reto Arjuna';
                $resumen = trim((string) ($fila['seo_descripcion'] ?? ''));
                if ($resumen === '' && ($fila['modo'] ?? 'html') === 'dinamica') {
                    $partes = [];
                    foreach (json_decode((string) ($fila['contenido_json'] ?? '[]'), true) ?: [] as $bloque) {
                        $partes[] = (string) ($bloque['titulo'] ?? ''); $partes[] = (string) ($bloque['contenido'] ?? '');
                    }
                    $resumen = seo_resumen(implode(' ', $partes));
                }
                // Editor visual v2: modo «dinamica» pero el contenido vive en contenido_html.
                if ($resumen === '') {
                    $resumen = seo_resumen((string) $fila['contenido_html']);
                }
                if ($resumen !== '') $datos['descripcion'] = $resumen;

                if (!empty($fila['seo_imagen'])) {
                    $imagenSeo = (string) $fila['seo_imagen'];
                    if (!preg_match('~^(https?:)?//~i', $imagenSeo)) {
                        $versionImagen = substr(sha1($imagenSeo), 0, 10);
                        $datos['imagen'] = SITE_URL . '/backend/og_imagen.php?tipo=landing&id=' . (int) $fila['id'] . '&v=' . $versionImagen;
                        $datos['imagen_optimizada'] = true;
                    } else {
                        $datos['imagen'] = seo_url_absoluta($imagenSeo);
                    }
                }

                // Una landing comercial vinculada a un curso/evento (ver
                // curso_detalle.php/evento_detalle.php, landing_page_id) no
                // tiene imagen propia — se usa la portada de ESE curso/evento
                // para que el link que de verdad se comparte para vender
                // (sin ?ver=1, que es el que redirige aquí) muestre su imagen
                // real en WhatsApp en vez del banner genérico del sitio.
                // Aplica a cualquier modo: las landings hechas con el editor
                // visual se guardan como «dinamica» y antes se quedaban con el
                // banner genérico al compartirse.
                if (empty($fila['seo_imagen'])) {
                $tipoItem = (string) ($fila['item_tipo'] ?? ''); $itemId = (int) ($fila['item_id'] ?? 0); $landingId = (int) $fila['id'];
                $candidatos = [
                    ['curso', "SELECT id, imagen_portada imagen, descripcion FROM cursos WHERE id = ? AND activo = 1 LIMIT 1", $tipoItem === 'curso' ? $itemId : 0],
                    ['evento', "SELECT id, imagen_portada imagen, descripcion FROM eventos WHERE id = ? AND activo = 1 LIMIT 1", $tipoItem === 'evento' ? $itemId : 0],
                    ['producto', "SELECT id, imagen, descripcion FROM productos WHERE id = ? AND activo = 1 LIMIT 1", $tipoItem === 'producto' ? $itemId : 0],
                    ['curso', "SELECT id, imagen_portada imagen, descripcion FROM cursos WHERE landing_page_id = ? AND activo = 1 AND imagen_portada <> '' LIMIT 1", $landingId],
                    ['evento', "SELECT id, imagen_portada imagen, descripcion FROM eventos WHERE landing_page_id = ? AND activo = 1 AND imagen_portada <> '' LIMIT 1", $landingId],
                ];
                foreach ($candidatos as [$tipoImg, $sqlImg, $valor]) {
                    if ($valor < 1) continue;
                    $stmtImgLanding = $conn->prepare($sqlImg);
                    $stmtImgLanding->bind_param('i', $valor);
                    $stmtImgLanding->execute();
                    $filaImg = $stmtImgLanding->get_result()->fetch_assoc();
                    $stmtImgLanding->close();
                    $imagenLanding = trim((string) ($filaImg['imagen'] ?? ''));
                    if ($imagenLanding === '') continue;
                    // Sin descripción propia de la landing, la del curso/evento
                    // es más legible que el texto de la página (avisos, contadores…).
                    if (trim((string) ($fila['seo_descripcion'] ?? '')) === '') {
                        $resumenItem = seo_resumen((string) ($filaImg['descripcion'] ?? ''));
                        if ($resumenItem !== '') $datos['descripcion'] = $resumenItem;
                    }
                    if (preg_match('~^(https?:)?//~i', $imagenLanding)) {
                        $datos['imagen'] = seo_url_absoluta($imagenLanding);
                    } else {
                        // JPEG 1200×630 cacheado: WhatsApp descarta portadas PNG pesadas.
                        $datos['imagen'] = SITE_URL . '/backend/og_imagen.php?tipo=' . $tipoImg . '&id=' . (int) $filaImg['id'] . '&v=' . substr(sha1($imagenLanding), 0, 10);
                        $datos['imagen_optimizada'] = true;
                    }
                    break;
                }
                }
            }
        }
    }
    return $datos;
}

// --- Buscadores (Google/Bing) -------------------------------------------
// La marca pública es «Academia Arjuna» en arjuna.mx (antes retoarjuna.org).
// alternateName hace que buscar «Reto Arjuna» o «Arjuna» lleve a este sitio.
const SEO_MARCA = 'Academia Arjuna';
const SEO_MARCA_ALTERNAS = ['Reto Arjuna', 'Arjuna', 'arjuna.mx'];

// Origen público (https://arjuna.mx, https://pruebas.arjuna.mx o el local).
function seo_origen(): string
{
    return rtrim(preg_replace('~' . preg_quote(BASE_URL, '~') . '$~', '', SITE_URL), '/');
}

// Portada pública (raíz del sitio, donde vive el index.php de la home).
function seo_raiz(): string
{
    return seo_origen() . preg_replace('~/plataforma$~', '', BASE_URL);
}

// URL canónica: sin parámetros de rastreo ni de sesión (ref de promotor,
// utm_*, fbclid…), que de otro modo Google indexa como páginas duplicadas.
// Solo se conservan los que cambian el contenido: action y slug.
function seo_url_canonica(): string
{
    // Dirección corta (arjuna.mx/curso/x) cuando la página la tiene.
    $corta = url_ruta_corta(array_filter([
        'action' => trim((string) ($_GET['action'] ?? '')),
        'slug' => trim((string) ($_GET['slug'] ?? '')),
    ], 'strlen'));
    if ($corta !== null) return seo_origen() . url_raiz() . $corta;
    $ruta = (string) parse_url((string) ($_SERVER['REQUEST_URI'] ?? '/'), PHP_URL_PATH);
    // Misma forma que los enlaces del sitio y el sitemap: …/plataforma/index.php?action=…
    if (str_ends_with($ruta, '/')) $ruta .= 'index.php';
    $q = [];
    foreach (['action', 'slug'] as $k) {
        $v = trim((string) ($_GET[$k] ?? ''));
        if ($v !== '') $q[$k] = $v;
    }
    if (($q['action'] ?? '') === 'inicio' && count($q) === 1) $q = [];
    return seo_origen() . $ruta . ($q ? '?' . http_build_query($q) : '');
}

// Pantallas que no deben aparecer en buscadores (formularios de cuenta,
// enlaces de un solo uso, lecciones que piden sesión).
function seo_es_indexable(): bool
{
    $action = (string) ($_GET['action'] ?? 'inicio');
    $privadas = ['ingreso', 'registro', 'olvide_contrasena', 'restablecer_contrasena', 'email_verificado',
        'grupo_unirse', 'regalo', 'leccion', 'quiz_dinamico', 'actividades', 'perfil_publico'];
    return !in_array($action, $privadas, true);
}

// Datos estructurados de la organización y el sitio (solo en la portada).
function seo_jsonld_sitio(): array
{
    $origen = seo_raiz();
    return [
        '@context' => 'https://schema.org',
        '@graph' => [
            [
                '@type' => 'EducationalOrganization',
                '@id' => $origen . '/#organizacion',
                'name' => SEO_MARCA,
                'alternateName' => SEO_MARCA_ALTERNAS,
                'url' => $origen . '/',
                'logo' => $origen . '/plataforma/digital-creative/img/logo.png',
                'description' => 'Cursos, eventos en vivo y comunidad para aplicar la sabiduría de la Bhagavad Gita y las enseñanzas de Sri Krishna a la vida diaria.',
                'knowsAbout' => ['Bhagavad Gita', 'Sri Krishna', 'Arjuna', 'Espiritualidad', 'Meditación', 'Desarrollo personal'],
                'inLanguage' => 'es-MX',
                'parentOrganization' => [
                    '@type' => 'Organization',
                    'name' => 'Krishna West México',
                    'url' => 'https://www.krishnawest.com/',
                    'sameAs' => [
                        'https://www.facebook.com/KrsnaWestMexico/',
                        'https://www.youtube.com/@krishnawestmexico',
                        'https://www.tiktok.com/@krishnaenmexico/',
                    ],
                ],
            ],
            [
                '@type' => 'WebSite',
                '@id' => $origen . '/#sitio',
                'name' => SEO_MARCA,
                'alternateName' => SEO_MARCA_ALTERNAS,
                'url' => $origen . '/',
                'inLanguage' => 'es-MX',
                'publisher' => ['@id' => $origen . '/#organizacion'],
            ],
        ],
    ];
}

// Datos estructurados de un curso o evento (resultados enriquecidos).
function seo_jsonld_item(mysqli $conn, string $tipo, int $id, array $datos): ?array
{
    $origen = seo_raiz();
    $proveedor = ['@type' => 'EducationalOrganization', 'name' => SEO_MARCA, 'url' => $origen . '/'];
    if ($tipo === 'curso') {
        $st = $conn->prepare('SELECT titulo, precio, gratuito, duracion_horas FROM cursos WHERE id = ?');
        $st->bind_param('i', $id); $st->execute(); $f = $st->get_result()->fetch_assoc(); $st->close();
        if (!$f) return null;
        $precio = (int) $f['gratuito'] === 1 ? 0 : (float) $f['precio'];
        return [
            '@context' => 'https://schema.org', '@type' => 'Course',
            'name' => trim((string) $f['titulo']), 'description' => $datos['descripcion'],
            'url' => $datos['url'], 'image' => $datos['imagen'], 'inLanguage' => 'es-MX', 'provider' => $proveedor,
            'offers' => ['@type' => 'Offer', 'category' => $precio > 0 ? 'Paid' : 'Free', 'price' => $precio, 'priceCurrency' => 'MXN'],
            'hasCourseInstance' => ['@type' => 'CourseInstance', 'courseMode' => 'Online']
                + ((float) $f['duracion_horas'] > 0 ? ['courseWorkload' => 'PT' . max(1, (int) round((float) $f['duracion_horas'])) . 'H'] : []),
        ];
    }
    if ($tipo === 'evento') {
        $st = $conn->prepare('SELECT titulo, tipo, ubicacion, fecha_inicio, fecha_fin, precio, gratuito FROM eventos WHERE id = ?');
        $st->bind_param('i', $id); $st->execute(); $f = $st->get_result()->fetch_assoc(); $st->close();
        if (!$f || empty($f['fecha_inicio'])) return null;
        $fecha = static fn ($v) => $v ? (new DateTime((string) $v))->format(DATE_ATOM) : null;
        $enLinea = !in_array(mb_strtolower((string) $f['tipo']), ['presencial'], true);
        $precio = (int) $f['gratuito'] === 1 ? 0 : (float) $f['precio'];
        $ld = [
            '@context' => 'https://schema.org', '@type' => 'Event',
            'name' => trim((string) $f['titulo']), 'description' => $datos['descripcion'],
            'url' => $datos['url'], 'image' => $datos['imagen'],
            'startDate' => $fecha($f['fecha_inicio']), 'endDate' => $fecha($f['fecha_fin'] ?: $f['fecha_inicio']),
            'eventStatus' => 'https://schema.org/EventScheduled',
            'eventAttendanceMode' => $enLinea ? 'https://schema.org/OnlineEventAttendanceMode' : 'https://schema.org/OfflineEventAttendanceMode',
            'location' => $enLinea
                ? ['@type' => 'VirtualLocation', 'url' => $datos['url']]
                : ['@type' => 'Place', 'name' => trim((string) $f['ubicacion']) ?: SEO_MARCA, 'address' => trim((string) $f['ubicacion']) ?: 'México'],
            'organizer' => $proveedor,
            'offers' => ['@type' => 'Offer', 'url' => $datos['url'], 'price' => $precio, 'priceCurrency' => 'MXN', 'availability' => 'https://schema.org/InStock'],
        ];
        return $ld;
    }
    return null;
}

function seo_render_meta(array $datos): void
{
    $e = static fn ($valor) => htmlspecialchars((string) $valor, ENT_QUOTES, 'UTF-8');
    echo '<title>' . $e($datos['titulo']) . '</title>' . "\n";
    echo '<meta name="description" content="' . $e($datos['descripcion']) . '">' . "\n";
    $indexable = $datos['indexable'] ?? seo_es_indexable();
    if (!$indexable) {
        // Ingreso y registro: tampoco seguir sus enlaces (robots en bucle, 2026-12-15).
        $sinSeguir = in_array((string) ($_GET['action'] ?? ''), ['ingreso', 'registro'], true);
        echo '<meta name="robots" content="noindex, ' . ($sinSeguir ? 'nofollow' : 'follow') . '">' . "\n";
    } else {
        echo '<link rel="canonical" href="' . $e($datos['canonica'] ?? seo_url_canonica()) . '">' . "\n";
    }
    echo '<meta property="og:locale" content="es_MX">' . "\n";
    echo '<meta property="og:site_name" content="' . SEO_MARCA . '">' . "\n";
    echo '<meta property="og:type" content="' . $e($datos['tipo'] ?? 'website') . '">' . "\n";
    echo '<meta property="og:title" content="' . $e($datos['titulo']) . '">' . "\n";
    echo '<meta property="og:description" content="' . $e($datos['descripcion']) . '">' . "\n";
    echo '<meta property="og:url" content="' . $e($datos['url']) . '">' . "\n";
    echo '<meta property="og:image" content="' . $e($datos['imagen']) . '">' . "\n";
    echo '<meta property="og:image:secure_url" content="' . $e($datos['imagen']) . '">' . "\n";
    if (!empty($datos['imagen_optimizada'])) {
        echo '<meta property="og:image:type" content="image/jpeg">' . "\n";
        echo '<meta property="og:image:width" content="1200">' . "\n";
        echo '<meta property="og:image:height" content="630">' . "\n";
    }
    echo '<meta property="og:image:alt" content="' . $e($datos['titulo']) . '">' . "\n";
    echo '<meta name="twitter:card" content="summary_large_image">' . "\n";
    echo '<meta name="twitter:title" content="' . $e($datos['titulo']) . '">' . "\n";
    echo '<meta name="twitter:description" content="' . $e($datos['descripcion']) . '">' . "\n";
    echo '<meta name="twitter:image" content="' . $e($datos['imagen']) . '">' . "\n";
    foreach ($datos['jsonld'] ?? [] as $ld) {
        echo '<script type="application/ld+json">' . json_encode($ld, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_HEX_TAG) . '</script>' . "\n";
    }
}
