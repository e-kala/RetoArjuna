<?php
// Mapa del sitio para buscadores: /sitemap.xml (regla en el .htaccess de la
// raíz) → este archivo. Se arma en cada petición con lo publicado: portada,
// catálogos, cursos, eventos próximos, productos, noticias y landings.
// Un curso/evento con landing vinculada se lista solo por su landing (para
// un visitante sin acceso, que es como entra Google, la ficha redirige ahí).
// Nada exclusivo para miembros ni pantallas de cuenta.
require_once __DIR__ . '/backend/conexion.php';
require_once __DIR__ . '/backend/seo.php';

header('Content-Type: application/xml; charset=utf-8');
header('X-Robots-Tag: noindex');

$origen = seo_origen();
$plataforma = $origen . BASE_URL . '/index.php';
$urls = [];
$agregar = static function (string $loc, ?string $lastmod = null, string $prioridad = '0.6') use (&$urls) {
    $urls[$loc] = [$loc, $lastmod ? date('Y-m-d', strtotime($lastmod)) : null, $prioridad];
};

$agregar(seo_raiz() . '/', null, '1.0');
foreach (['cursos' => '0.9', 'eventos' => '0.9', 'membresia' => '0.8', 'tienda' => '0.7', 'noticias' => '0.6', 'proximo_evento' => '0.8', 'app' => '0.5'] as $accion => $prio) {
    $agregar($plataforma . '?action=' . $accion, null, $prio);
}

$landingsActivas = [];
foreach ($conn->query('SELECT id, slug, updated_at FROM landing_pages WHERE activo = 1 AND slug <> ""')->fetch_all(MYSQLI_ASSOC) as $l) {
    $landingsActivas[(int) $l['id']] = true;
    $agregar($plataforma . '?action=landing&slug=' . rawurlencode($l['slug']), $l['updated_at'], '0.8');
}
$conLanding = static fn (array $f) => !empty($f['landing_page_id']) && isset($landingsActivas[(int) $f['landing_page_id']]);

foreach ($conn->query('SELECT slug, landing_page_id, updated_at FROM cursos WHERE activo = 1 AND slug <> ""')->fetch_all(MYSQLI_ASSOC) as $c) {
    if (!$conLanding($c)) $agregar($plataforma . '?action=curso&slug=' . rawurlencode($c['slug']), $c['updated_at'], '0.8');
}
$eventos = $conn->query(
    'SELECT slug, landing_page_id, updated_at FROM eventos
     WHERE activo = 1 AND solo_miembros = 0 AND slug <> ""
       AND (COALESCE(fecha_fin, fecha_inicio) >= NOW() OR recurrencia_activa = 1)'
)->fetch_all(MYSQLI_ASSOC);
foreach ($eventos as $ev) {
    if (!$conLanding($ev)) $agregar($plataforma . '?action=evento&slug=' . rawurlencode($ev['slug']), $ev['updated_at'], '0.8');
}
foreach ($conn->query('SELECT slug, updated_at FROM productos WHERE activo = 1 AND slug <> ""')->fetch_all(MYSQLI_ASSOC) as $p) {
    $agregar($plataforma . '?action=producto&slug=' . rawurlencode($p['slug']), $p['updated_at'], '0.5');
}
foreach ($conn->query('SELECT slug, COALESCE(publicada_at, created_at) f FROM noticias WHERE activo = 1 AND slug <> ""')->fetch_all(MYSQLI_ASSOC) as $n) {
    $agregar($plataforma . '?action=noticia&slug=' . rawurlencode($n['slug']), $n['f'], '0.5');
}

$x = static fn ($v) => htmlspecialchars((string) $v, ENT_XML1 | ENT_QUOTES, 'UTF-8');
echo '<?xml version="1.0" encoding="UTF-8"?>' . "\n";
echo '<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">' . "\n";
foreach ($urls as [$loc, $lastmod, $prio]) {
    echo '  <url><loc>' . $x($loc) . '</loc>' . ($lastmod ? '<lastmod>' . $lastmod . '</lastmod>' : '') . '<priority>' . $prio . '</priority></url>' . "\n";
}
echo '</urlset>' . "\n";
