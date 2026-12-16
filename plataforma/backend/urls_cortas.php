<?php
// Enlaces cortos (Fase 1, 2026-12-16): arjuna.mx/cursos en vez de
// arjuna.mx/plataforma/index.php?action=cursos.
//
// Cómo funciona (no se movió ningún archivo):
// - El .htaccess de la raíz traduce por dentro cada dirección corta a la de
//   siempre (/curso/x → plataforma/index.php?action=curso&slug=x). El código
//   de la página recibe el mismo $_GET de antes.
// - Las direcciones viejas siguen funcionando: plataforma/index.php y
//   panel/dashboard.php las mandan con 301 a la corta (urls_redirigir_a_corta).
// - En una dirección corta, el navegador resolvería las rutas relativas
//   (assets/…, ?action=…, ../) contra /curso/ y no contra /plataforma/.
//   Por eso esas páginas llevan <base href="/plataforma/index.php"> (urls_base_html)
//   y las redirecciones relativas de PHP se vuelven absolutas
//   (urls_activar_modo_corto).
//
// Para armar un enlace nuevo: url_publica('curso', $slug). Lo que no tiene
// dirección corta devuelve la de siempre.

// action → ruta corta (sin slug).
const URLS_CORTAS_FIJAS = [
    'cursos' => 'cursos',
    'eventos' => 'eventos',
    'membresia' => 'membresia',
    'tienda' => 'tienda',
    'noticias' => 'noticias',
    'app' => 'app',
    'proximo_evento' => 'proximo-evento',
    'ingreso' => 'ingresar',
    'registro' => 'registro',
];
// action → prefijo; la ruta es prefijo/slug.
const URLS_CORTAS_CON_SLUG = ['curso', 'evento', 'producto', 'noticia', 'ruta'];
// Nombres que una landing NO puede usar: la landing vive en la raíz
// (arjuna.mx/{slug}) y chocaría con una sección o carpeta del sitio.
const URLS_CORTAS_RESERVADAS = [
    'cursos', 'eventos', 'membresia', 'tienda', 'noticias', 'app', 'proximo-evento', 'ingresar', 'registro',
    'curso', 'evento', 'producto', 'noticia', 'ruta', 'mi-espacio', 'perfil', 'leccion', 'wizard',
    'plataforma', 'foro', 'matomo', 'logs', 'scripts', 'cgi-bin', 'downloads', 'uploads', 'assets', 'img',
    'index', 'sitemap', 'robots', 'llms', 'admin', 'panel', 'api', 'login', 'l', 'well-known',
];

/** Raíz pública del sitio sin «/» final: '' en arjuna.mx, '/RetoArjuna' en local. */
function url_raiz(): string
{
    return rtrim(str_replace('\\', '/', dirname(BASE_URL)), '/');
}

/** ¿El slug puede servirse como landing en la raíz (arjuna.mx/{slug})? */
function url_slug_landing_valido(string $slug): bool
{
    return (bool) preg_match('~^[A-Za-z0-9][A-Za-z0-9_.-]*$~', $slug) && !preg_match('~\.(php|html?|txt|md|xml|json|js|css)$~i', $slug)
        && !in_array(strtolower($slug), URLS_CORTAS_RESERVADAS, true);
}

/**
 * Ruta corta (desde la raíz del sitio, con «/» inicial y sin url_raiz())
 * para una action y sus parámetros, o null si esa página no tiene dirección
 * corta. Los parámetros que no forman parte de la ruta se conservan como
 * query string (auto=1, volver, cupon, ref, utm_*…).
 */
function url_ruta_corta(array $params): ?string
{
    $accion = (string) ($params['action'] ?? '');
    unset($params['action']);
    if (isset(URLS_CORTAS_FIJAS[$accion])) {
        $ruta = '/' . URLS_CORTAS_FIJAS[$accion];
    } elseif (in_array($accion, URLS_CORTAS_CON_SLUG, true) || $accion === 'landing') {
        $slug = trim((string) ($params['slug'] ?? ''));
        if ($slug === '' || isset($params['preview'])) return null;
        if ($accion === 'landing') {
            if (!url_slug_landing_valido($slug)) return null;
            $ruta = '/' . $slug;
        } else {
            $ruta = '/' . $accion . '/' . rawurlencode($slug);
        }
        unset($params['slug']);
    } else {
        return null;
    }
    $query = http_build_query($params, '', '&', PHP_QUERY_RFC3986);
    return $ruta . ($query !== '' ? '?' . $query : '');
}

/**
 * Enlace público para usar en href/Location: url_publica('curso', 'x'),
 * url_publica('cursos'), url_publica('ingreso', '', ['volver' => …]),
 * url_publica('mi_espacio'). Sin dirección corta, la de siempre.
 */
function url_publica(string $accion, string $slug = '', array $extra = []): string
{
    if ($accion === 'mi_espacio') {
        // Mi espacio tiene su propio ?action= (pestañas): va en $extra.
        $query = http_build_query($extra, '', '&', PHP_QUERY_RFC3986);
        return url_raiz() . '/mi-espacio' . ($query !== '' ? '?' . $query : '');
    }
    $params = ['action' => $accion] + ($slug !== '' ? ['slug' => $slug] : []) + $extra;
    $corta = url_ruta_corta($params);
    if ($corta !== null) return url_raiz() . $corta;
    return BASE_URL . '/index.php?' . http_build_query($params, '', '&', PHP_QUERY_RFC3986);
}

/**
 * Convierte un enlace guardado con la forma vieja (los del menú en
 * navbar_links: «plataforma/index.php?action=cursos») a su dirección corta.
 * Cualquier otro enlace se devuelve sin tocar.
 */
function url_corta_de_enlace(string $url): string
{
    if (preg_match('~^(https?:)?//~i', $url)) return $url;
    $partes = parse_url($url);
    $ruta = (string) ($partes['path'] ?? '');
    if (!preg_match('~(^|/)plataforma/(index\.php)?$~', $ruta) && $ruta !== BASE_URL . '/index.php' && $ruta !== BASE_URL . '/') {
        if (preg_match('~(^|/)plataforma/panel/dashboard\.php$~', $ruta)) {
            return url_raiz() . '/mi-espacio' . (isset($partes['query']) ? '?' . $partes['query'] : '') . (isset($partes['fragment']) ? '#' . $partes['fragment'] : '');
        }
        return $url;
    }
    parse_str((string) ($partes['query'] ?? ''), $params);
    $corta = url_ruta_corta($params);
    if ($corta === null) return $url;
    return url_raiz() . $corta . (isset($partes['fragment']) ? '#' . $partes['fragment'] : '');
}

/** ¿Esta petición llegó por una dirección corta (no por /plataforma/…)? */
function url_es_corta(): bool
{
    $ruta = (string) parse_url((string) ($_SERVER['REQUEST_URI'] ?? ''), PHP_URL_PATH);
    return $ruta !== '' && !str_starts_with($ruta, BASE_URL . '/');
}

/**
 * Llamar antes de imprimir nada en una página que puede servirse por una
 * dirección corta. $script: URL pública del script real (BASE_URL .
 * '/index.php' o BASE_URL . '/panel/dashboard.php'). Las redirecciones
 * relativas (header('Location: ../index.php?…'), '?action=…') se resuelven
 * contra ese script, igual que antes, y no contra la dirección corta.
 */
function urls_activar_modo_corto(string $script): void
{
    if (!url_es_corta()) return;
    header_register_callback(static function () use ($script) {
        foreach (headers_list() as $h) {
            if (stripos($h, 'Location:') !== 0) continue;
            $destino = trim(substr($h, 9));
            if ($destino === '' || $destino[0] === '/' || preg_match('~^[a-z][a-z0-9+.-]*:~i', $destino)) return;
            $absoluto = $destino[0] === '?' ? $script . $destino : dirname($script) . '/' . $destino;
            header('Location: ' . $absoluto, true);
            return;
        }
    });
}

/**
 * <base href> para una página servida por dirección corta + arreglo de los
 * enlaces internos «#sección», que con <base> saltarían al script real.
 * $script como en urls_activar_modo_corto(): con el archivo (no la carpeta)
 * para que '?action=…' siga yendo al mismo script. Va lo más arriba posible
 * del <head>. No imprime nada en direcciones viejas.
 */
function urls_base_html(string $script): string
{
    if (!url_es_corta()) return '';
    return '<base href="' . htmlspecialchars($script, ENT_QUOTES, 'UTF-8') . '">' . "\n"
        . '<script>window.addEventListener("click",function(e){if(e.defaultPrevented||e.button!==0||e.metaKey||e.ctrlKey||e.shiftKey||e.altKey)return;'
        . 'var a=e.target.closest&&e.target.closest("a[href^=\'#\']");if(!a||a.target&&a.target!=="_self")return;'
        . 'e.preventDefault();var h=a.getAttribute("href");if(h.length>1)location.hash=h;});</script>' . "\n";
}

/**
 * Dirección vieja → 301 a la corta. Solo GET/HEAD normales (no Ajax ni
 * formularios), para no romper envíos ni el Wizard en modal.
 * $params: los de la dirección vieja ($_GET).
 */
function urls_redirigir_a_corta(array $params): void
{
    if (url_es_corta()) return;
    if (!in_array($_SERVER['REQUEST_METHOD'] ?? 'GET', ['GET', 'HEAD'], true)) return;
    if (($_SERVER['HTTP_X_REQUESTED_WITH'] ?? '') === 'XMLHttpRequest') return;
    $corta = url_ruta_corta($params);
    if ($corta === null) return;
    header('Location: ' . url_raiz() . $corta, true, 301);
    exit;
}
