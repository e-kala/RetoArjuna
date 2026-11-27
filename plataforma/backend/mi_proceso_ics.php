<?php
// Archivo de calendario (.ics) de las acciones programadas de Mi Proceso.
//   ?accion_id=N  → una acción     ·   ?todas=1 → todas las que tienen fecha
// Solo del usuario de la sesión. No sincroniza: el calendario personal
// importa una copia (si la acción cambia, hay que volver a descargarla).
require_once __DIR__ . '/auth.php';
require_once __DIR__ . '/wizard_procesos.php';

if (!is_logged_in() || empty($_SESSION['usuario_perfil_id'])) {
    http_response_code(401);
    exit('Inicia sesión para descargar tu calendario.');
}
$usuarioId = (int) $_SESSION['usuario_perfil_id'];
$accionId = (int) ($_GET['accion_id'] ?? 0);
$programadas = wizard_procesos_acciones_programadas(wizard_procesos_usuario($conn, $usuarioId));
if ($accionId) $programadas = array_values(array_filter($programadas, static fn($a) => (int) $a['id'] === $accionId));
if (!$programadas) {
    http_response_code(404);
    exit($accionId ? 'Esa acción no tiene fecha o no es tuya.' : 'No tienes acciones con fecha.');
}

$esc = static fn(string $t) => str_replace(["\\", "\r\n", "\n", ',', ';'], ["\\\\", '\n', '\n', '\,', '\;'], $t);
// Líneas de máximo 75 octetos (RFC 5545), sin partir caracteres UTF-8.
$plegar = static function (string $linea): string {
    $salida = '';
    while (strlen($linea) > 75) {
        $corte = 75;
        while ($corte > 0 && (ord($linea[$corte]) & 0xC0) === 0x80) $corte--;
        $salida .= substr($linea, 0, $corte) . "\r\n ";
        $linea = substr($linea, $corte);
    }
    return $salida . $linea;
};
$host = preg_replace('/[^a-z0-9.\-]/i', '', (string) ($_SERVER['HTTP_HOST'] ?? 'arjuna.mx')) ?: 'arjuna.mx';
$base = (preg_match('#^https?://#', BASE_URL) ? '' : ((!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off' ? 'https://' : 'http://') . $host)) . BASE_URL;
$lineas = ['BEGIN:VCALENDAR', 'VERSION:2.0', 'PRODID:-//Reto Arjuna//Mi Proceso//ES', 'CALSCALE:GREGORIAN', 'X-WR-CALNAME:Mi Proceso · Reto Arjuna'];
foreach ($programadas as $a) {
    [$inicio, $fin, $todoElDia] = wizard_procesos_rango_accion($a);
    $lineas[] = 'BEGIN:VEVENT';
    $lineas[] = 'UID:accion-' . (int) $a['id'] . '@' . $host;
    $lineas[] = 'DTSTAMP:' . gmdate('Ymd\THis\Z');
    if ($todoElDia) {
        $lineas[] = 'DTSTART;VALUE=DATE:' . $inicio->format('Ymd');
        $lineas[] = 'DTEND;VALUE=DATE:' . $fin->format('Ymd');
    } else {
        // En UTC: cualquier calendario lo entiende sin bloque VTIMEZONE.
        $utc = new DateTimeZone('UTC');
        $lineas[] = 'DTSTART:' . (clone $inicio)->setTimezone($utc)->format('Ymd\THis\Z');
        $lineas[] = 'DTEND:' . (clone $fin)->setTimezone($utc)->format('Ymd\THis\Z');
    }
    $lineas[] = 'SUMMARY:' . $esc((string) $a['descripcion']);
    $lineas[] = 'DESCRIPTION:' . $esc('Cambio en Mi Proceso: ' . $a['cambio']);
    $lineas[] = 'URL:' . $base . '/panel/dashboard.php?action=mis_quizzes&cambio=' . (int) $a['proceso_id'];
    $lineas[] = 'END:VEVENT';
}
$lineas[] = 'END:VCALENDAR';

$nombre = $accionId ? 'arjuna-accion-' . $accionId . '.ics' : 'arjuna-mi-proceso.ics';
header('Content-Type: text/calendar; charset=utf-8');
header('Content-Disposition: attachment; filename="' . $nombre . '"');
header('Cache-Control: private, no-store');
echo implode("\r\n", array_map($plegar, $lineas)) . "\r\n";
