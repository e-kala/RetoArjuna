<?php
// Entrega un recurso interactivo de lección (ver backend/leccion_recursos.php)
// solo a quien puede ver esa lección. Se sirve con una CSP estricta: el HTML
// puede usar su propio CSS/JS en línea e imágenes data:, pero no cargar ni
// enviar nada a otros sitios ni leer cookies de la plataforma por fetch.
require_once __DIR__ . '/auth.php';
require_once __DIR__ . '/leccion_recursos.php';

$clave = (string) ($_GET['recurso'] ?? '');
$recurso = LECCION_RECURSOS[$clave] ?? null;
$ruta = $recurso ? __DIR__ . '/../recursos_lecciones/' . basename($recurso['archivo']) : '';
if (!$recurso || !is_file($ruta)) {
    http_response_code(404);
    header('Content-Type: text/plain; charset=utf-8');
    exit('Recurso no encontrado.');
}

$leccionId = (int) $recurso['leccion_id'];
$urlLeccion = BASE_URL . '/index.php?action=leccion&id=' . $leccionId;
$usuario = current_user();
if (!leccion_recurso_usuario_puede($conn, $leccionId, $usuario)) {
    if (!$usuario) {
        // Igual que la liga directa a una lección: iniciar sesión y volver aquí.
        header('Location: ' . BASE_URL . '/index.php?action=ingreso&motivo=leccion&volver=' . urlencode((string) $_SERVER['REQUEST_URI']));
        exit;
    }
    http_response_code(403);
    header('Content-Type: text/html; charset=utf-8');
    echo '<!doctype html><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">'
        . '<div style="font-family:system-ui,sans-serif;max-width:520px;margin:15vh auto;padding:0 20px;text-align:center">'
        . '<p>Este recurso es para participantes de la sesión.</p>'
        . '<p><a href="' . htmlspecialchars($urlLeccion) . '">Ir a la sesión</a></p></div>';
    exit;
}

$html = (string) file_get_contents($ruta);
// Barra para regresar a la sesión (en la app no hay botón «atrás» visible).
$barra = '<div style="position:sticky;top:0;z-index:2147483000;background:#111;color:#fff;font:600 14px/1.2 system-ui,-apple-system,sans-serif;padding:10px 16px;display:flex;align-items:center;gap:12px">'
    . '<a href="' . htmlspecialchars($urlLeccion) . '" style="color:#ffc400;text-decoration:none">← Volver a la sesión</a>'
    . '<span style="opacity:.75;font-weight:400;overflow:hidden;text-overflow:ellipsis;white-space:nowrap">' . htmlspecialchars($recurso['titulo']) . '</span></div>';
$conBarra = preg_replace('~<body([^>]*)>~i', '<body$1>' . $barra, $html, 1, $reemplazos);
if ($reemplazos === 1) $html = $conBarra;

header('Content-Type: text/html; charset=utf-8');
header("Content-Security-Policy: default-src 'none'; script-src 'unsafe-inline'; style-src 'unsafe-inline'; img-src data:; font-src data:; base-uri 'none'; form-action 'none'; frame-ancestors 'self'");
header('X-Content-Type-Options: nosniff');
header('Referrer-Policy: same-origin');
header('Cache-Control: private, no-store, max-age=0');
echo $html;
