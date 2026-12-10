<?php
// Aviso push «Hay una versión nueva de la app» — automático cada vez que cambia APP_ANDROID_VERSION (auth.php).
// Cada dispositivo (push_dispositivos) recibe UNA sola push por versión: la columna aviso_actualizacion
// guarda la última versión que se le avisó. Se procesa en tandas desde
// notificaciones_programadas_procesar_pendientes() (cron + cada carga del admin).
require_once __DIR__ . '/push.php';

function app_actualizacion_asegurar_esquema(mysqli $conn): void
{
    static $listo = false;
    if ($listo) return;
    push_asegurar_esquema();
    $col = $conn->query("SHOW COLUMNS FROM push_dispositivos LIKE 'aviso_actualizacion'");
    if ($col && $col->num_rows === 0) {
        $conn->query("ALTER TABLE push_dispositivos ADD COLUMN aviso_actualizacion VARCHAR(30) NOT NULL DEFAULT '' AFTER app_version");
    }
    $listo = true;
}

/** @return int pushes enviadas en esta tanda */
function app_actualizacion_avisar(mysqli $conn, int $tanda = 40, ?callable $enviar = null): int
{
    // $enviar solo para pruebas locales (sustituye a push_enviar_destino).
    // Solo producción: pruebas.arjuna.mx puede tener tokens de celulares reales y nunca debe mandarles push.
    if ($enviar === null && (DB_NAME !== 'retoarju_platform' || stripos((string) SITE_URL, 'pruebas.') !== false)) return 0;
    if ($enviar === null && (!function_exists('push_esta_listo') || !push_esta_listo())) return 0; // sin FCM no se marca nada: se avisará cuando esté listo
    $enviar = $enviar ?? 'push_enviar_destino';
    app_actualizacion_asegurar_esquema($conn);
    $version = APP_ANDROID_VERSION;
    $s = $conn->prepare('SELECT id, token, app_version FROM push_dispositivos WHERE activo=1 AND aviso_actualizacion<>? ORDER BY id LIMIT ?');
    $s->bind_param('si', $version, $tanda);
    $s->execute();
    $dispositivos = $s->get_result()->fetch_all(MYSQLI_ASSOC);
    $s->close();
    $enviadas = 0;
    foreach ($dispositivos as $d) {
        $id = (int) $d['id'];
        // Se marca antes de enviar: si dos procesos corren a la vez, solo uno manda la push.
        $m = $conn->prepare('UPDATE push_dispositivos SET aviso_actualizacion=? WHERE id=? AND aviso_actualizacion<>?');
        $m->bind_param('sis', $version, $id, $version);
        $m->execute();
        $tomado = $m->affected_rows > 0;
        $m->close();
        if (!$tomado) continue;
        $actual = trim((string) $d['app_version']) !== '' ? (string) $d['app_version'] : '1.0';
        if (!version_compare($actual, $version, '<')) continue; // ya tiene la versión nueva
        $r = $enviar(
            'token',
            (string) $d['token'],
            'Actualiza la app Academia Arjuna',
            'Ya está la versión ' . $version . ' con mejoras. Toca aquí para descargarla e instalarla encima: no pierdes tu sesión.',
            BASE_URL . '/index.php?action=app&actualizar=1'
        );
        if ($r['ok']) {
            $enviadas++;
        } elseif ($r['invalido']) {
            $x = $conn->prepare('UPDATE push_dispositivos SET activo=0 WHERE id=?');
            $x->bind_param('i', $id);
            $x->execute();
            $x->close();
        }
    }
    return $enviadas;
}
