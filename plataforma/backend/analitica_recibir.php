<?php
// Recibe una página vista del navegador. Siempre responde 204.
// La sesión se abre igual que auth.php para reconocer al mismo usuario
// (y no contar admins ni cuentas de prueba) sin cargar el resto de la app.
if (session_status() === PHP_SESSION_NONE) {
    session_set_cookie_params([
        'lifetime' => 0,
        'path' => '/',
        'httponly' => true,
        'samesite' => 'Lax',
        'secure' => !empty($_SERVER['HTTPS']),
    ]);
    session_start();
}
require_once __DIR__ . '/analitica.php';

header('Cache-Control: no-store');
http_response_code(204);

$host = strtolower((string) ($_SERVER['HTTP_HOST'] ?? ''));
$origen = (string) ($_SERVER['HTTP_ORIGIN'] ?? '');
$refererHeader = (string) ($_SERVER['HTTP_REFERER'] ?? '');
$hostOrigen = strtolower((string) (parse_url($origen, PHP_URL_HOST) ?: parse_url($refererHeader, PHP_URL_HOST) ?: ''));
if ($host === '' || $hostOrigen === '' || $hostOrigen !== preg_replace('/:\d+$/', '', $host)) {
    exit;
}
$rutaEntrada = (string) ($_POST['ruta'] ?? '');
if (analitica_excluir_visita() || analitica_ruta_reservada($rutaEntrada)) {
    analitica_marcar_exclusion();
    try {
        $sitio = analitica_sitio();
        analitica_olvidar($conn, $sitio, analitica_visitante($sitio), (int) ($_SESSION['usuario_perfil_id'] ?? 0));
    } catch (Throwable $e) {
        // Medir no debe romper la visita.
    }
    exit;
}

$ruta = (string) ($_POST['ruta'] ?? '');
if (session_status() === PHP_SESSION_ACTIVE) {
    $marca = $_SESSION['ra_analitica_ultima'] ?? ['', 0];
    if ($marca[0] === $ruta && (time() - (int) $marca[1]) < 2) exit;
    $_SESSION['ra_analitica_ultima'] = [$ruta, time()];
}

try {
    analitica_registrar($conn, [
        'ruta' => $ruta,
        'titulo' => (string) ($_POST['titulo'] ?? ''),
        'referer' => (string) ($_POST['ref'] ?? ''),
        'ua' => (string) ($_SERVER['HTTP_USER_AGENT'] ?? ''),
        'usuario_id' => (int) ($_SESSION['usuario_perfil_id'] ?? 0),
    ]);
} catch (Throwable $e) {
    // Medir no debe romper la visita.
}
