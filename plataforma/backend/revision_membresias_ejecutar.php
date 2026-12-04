<?php
// Ejecuta la revisión semanal de membresías/Stripe (ver revision_membresias.php).
//   - CLI (cron opcional): /usr/bin/php .../plataforma/backend/revision_membresias_ejecutar.php [--forzar]
//   - POST de un admin con CSRF (lo dispara solo _footer.php del admin cuando
//     toca, o «Revisar ahora» en Admin → Membresías con forzar=1).
if (php_sapi_name() === 'cli') {
    require_once __DIR__ . '/conexion.php';
    require_once __DIR__ . '/revision_membresias.php';
    $forzar = in_array('--forzar', $argv ?? [], true);
    if (!$forzar && !revision_membresias_toca($conn)) {
        echo "No toca todavía.\n";
        exit(0);
    }
    echo json_encode(revision_membresias_ejecutar($conn, 'cron'), JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT) . "\n";
    exit(0);
}

require_once __DIR__ . '/auth.php';
require_once __DIR__ . '/revision_membresias.php';
header('Content-Type: application/json');
header('Cache-Control: no-store');
if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !is_logged_in() || (current_user()['rol'] ?? '') !== 'admin' || !csrf_valido($_POST['csrf_token'] ?? null)) {
    http_response_code(403);
    echo json_encode(['ok' => false]);
    exit;
}
$forzar = ($_POST['forzar'] ?? '') === '1';
if (!$forzar && !revision_membresias_toca($conn)) {
    echo json_encode(['ok' => true, 'ejecutada' => false]);
    exit;
}
// La página del admin la pide en segundo plano (no espera la respuesta);
// si el admin cambia de página a la mitad, la revisión igual termina.
ignore_user_abort(true);
$resultado = revision_membresias_ejecutar($conn, $forzar ? 'admin' : 'auto');
echo json_encode(['ok' => true, 'ejecutada' => true, 'resultado' => $resultado], JSON_UNESCAPED_UNICODE);
