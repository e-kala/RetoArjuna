<?php
require_once __DIR__ . '/bootstrap.php';
require_once dirname(__DIR__) . '/backend/analitica.php';

$fallos = 0;
$fallos += prueba('bot de Meta no cuenta', analitica_es_bot('meta-externalagent/1.1'));
$fallos += prueba('un navegador normal no es bot', !analitica_es_bot('Mozilla/5.0'));
$fallos += prueba('celular', analitica_dispositivo('Mozilla/5.0 (iPhone)') === 'celular');
$fallos += prueba('utm de WhatsApp es red social', analitica_canal('', '/cursos?utm_source=whatsapp')[0] === 'red social');
$fallos += prueba('sin referer es directo', analitica_canal('', '/cursos')[0] === 'directo');
$limpia = analitica_limpiar_ruta('/ingresar?email=a@b.c&csrf=abc&volver=1');
$fallos += prueba('la ruta no guarda correo ni csrf', !str_contains($limpia, 'a@b.c') && !str_contains($limpia, 'abc') && str_contains($limpia, 'volver'));
$fallos += prueba('el panel admin no es visita', analitica_ruta_reservada('/plataforma/panel/admin/metricas.php'));
$fallos += prueba('el inicio del panel no es visita', analitica_ruta_reservada('/plataforma/panel/index.php'));
$fallos += prueba('el panel del estudiante sí cuenta', !analitica_ruta_reservada('/plataforma/panel/dashboard.php'));

$conn->begin_transaction();
try {
    $visitante = hash('sha256', 'prueba-analitica');
    $entro = analitica_registrar($conn, [
        'ruta' => '/cursos?token=secreto',
        'titulo' => 'Cursos',
        'referer' => 'https://google.com/search',
        'ua' => 'Mozilla/5.0',
        'usuario_id' => 0,
        'sitio' => 9,
        'visitante' => $visitante,
        'ahora' => '2026-12-24 12:00:00',
    ]);
    $stmt = $conn->prepare('SELECT ruta, canal FROM analitica_visitas WHERE sitio = 9 AND visitante = ?');
    $stmt->bind_param('s', $visitante);
    $stmt->execute();
    $fila = $stmt->get_result()->fetch_assoc();
    $stmt->close();
    $fallos += prueba('registra la vista y quita el token', $entro && $fila && $fila['ruta'] === '/cursos' && $fila['canal'] === 'buscador', json_encode($fila));
    $ignora = analitica_registrar($conn, [
        'ruta' => '/cursos',
        'ua' => 'meta-externalagent/1.1',
        'sitio' => 9,
        'visitante' => $visitante,
        'excluir' => false,
    ]);
    $fallos += prueba('un bot no inserta', $ignora === false);
    $panel = analitica_registrar($conn, [
        'ruta' => '/plataforma/panel/admin/metricas.php',
        'ua' => 'Mozilla/5.0',
        'sitio' => 9,
        'visitante' => $visitante,
    ]);
    $fallos += prueba('una ruta del panel admin no inserta', $panel === false);
    analitica_olvidar($conn, 9, $visitante, 0);
    $stmt = $conn->prepare('SELECT COUNT(*) FROM analitica_visitas WHERE sitio = 9 AND visitante = ?');
    $stmt->bind_param('s', $visitante);
    $stmt->execute();
    $quedan = (int) $stmt->get_result()->fetch_row()[0];
    $stmt->close();
    $fallos += prueba('olvidar borra las visitas de esa sesión', $quedan === 0, (string) $quedan);
} finally {
    $conn->rollback();
}

return $fallos;
