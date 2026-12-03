<?php
// Endpoint de «Ver como cuenta de prueba» (ver backend/ver_como.php).
// POST + CSRF. accion=entrar (usuario_id, destino, volver_admin) | salir.
require_once __DIR__ . '/auth.php';
require_once __DIR__ . '/ver_como.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !csrf_valido($_POST['csrf_token'] ?? null)) {
    http_response_code(403);
    header('Content-Type: text/plain; charset=utf-8');
    echo 'Sesión inválida, recarga la página e intenta de nuevo.';
    exit;
}

/** Destino tras entrar: ruta del propio sitio que no sea del admin (ahí la cuenta de prueba no tiene permiso). */
function ver_como_destino(string $url): string
{
    $url = trim($url);
    $porDefecto = BASE_URL . '/panel/dashboard.php';
    // Enlace completo pegado (https://este-sitio/…): se usa solo si es del mismo host.
    if (preg_match('#^https?://#i', $url)) {
        $host = strtolower((string) parse_url($url, PHP_URL_HOST));
        if ($host === '' || $host !== strtolower(explode(':', (string) ($_SERVER['HTTP_HOST'] ?? ''))[0])) return $porDefecto;
        $q = parse_url($url, PHP_URL_QUERY);
        $url = (string) parse_url($url, PHP_URL_PATH) . ($q ? '?' . $q : '');
    }
    if ($url === '' || $url[0] !== '/' || str_starts_with($url, '//') || str_contains($url, '://')) return $porDefecto;
    $path = (string) parse_url($url, PHP_URL_PATH);
    if (str_contains($path, '/panel/admin/') || str_ends_with($path, '/panel/index.php') || str_ends_with($path, '/panel/')) return $porDefecto;
    if (str_contains($path, '/backend/')) return $porDefecto;
    return $url;
}

$accion = $_POST['accion'] ?? '';
try {
    if ($accion === 'entrar') {
        ver_como_entrar($conn, (int) ($_POST['usuario_id'] ?? 0), ver_como_volver_admin((string) ($_POST['volver_admin'] ?? '')));
        header('Location: ' . ver_como_destino((string) ($_POST['destino'] ?? '')));
        exit;
    }
    if ($accion === 'salir') {
        $destino = ver_como_activo() ? ver_como_salir($conn, 'volvio') : BASE_URL . '/panel/index.php';
        header('Location: ' . $destino);
        exit;
    }
    throw new RuntimeException('Acción no válida.');
} catch (Throwable $e) {
    http_response_code(400);
    header('Content-Type: text/plain; charset=utf-8');
    echo $e->getMessage();
}
