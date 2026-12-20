<?php
// Sesiones en vivo de un evento (p. ej. los 9 días del Reto Arjuna).
//
// Una "lección" de un evento NO recurrente es una sesión: tiene su propia
// fecha, hora de inicio/fin, zona horaria, enlace de Zoom y, después del
// encuentro, su grabación. Los eventos recurrentes siguen usando sus
// lecciones como "grabaciones" (fecha_sesion, ver eventos_recurrentes.php).
//
// sesion_inicio/sesion_fin se guardan en hora del centro de México, igual
// que el resto de fechas de la plataforma (así pf_hora_local() las muestra
// en la hora de quien visita). sesion_zona es solo la zona en la que el
// admin las capturó, para mostrárselas igual al volver a editar.

require_once __DIR__ . '/hora_local.php';

function sesiones_evento_asegurar_esquema(mysqli $conn): void
{
    static $listo = false;
    if ($listo) return;
    $columnas = [];
    foreach ($conn->query('SHOW COLUMNS FROM lecciones')->fetch_all(MYSQLI_ASSOC) as $c) $columnas[$c['Field']] = true;
    $nuevas = [
        'sesion_inicio' => 'DATETIME NULL',
        'sesion_fin' => 'DATETIME NULL',
        'sesion_zona' => 'VARCHAR(64) NULL',
        'zoom_url' => 'VARCHAR(500) NULL',
        'grabacion_url' => 'VARCHAR(500) NULL',
        // Dónde se pinta el bloque «Grabación de esta sesión»: antes o
        // después del contenido, o donde el admin escribió [grabacion].
        'grabacion_posicion' => "VARCHAR(10) NOT NULL DEFAULT 'final'",
    ];
    foreach ($nuevas as $col => $def) {
        if (!isset($columnas[$col])) $conn->query("ALTER TABLE lecciones ADD COLUMN IF NOT EXISTS $col $def");
    }
    $listo = true;
}

/** Posiciones válidas del bloque de grabación (valor => etiqueta). */
function sesiones_grabacion_posiciones(): array
{
    return [
        'inicio' => 'Antes del contenido',
        'final' => 'Después del contenido',
        'marcador' => 'Donde escriba [grabacion] en el contenido',
    ];
}

/** Zonas que se ofrecen al capturar una sesión (identificador => etiqueta). */
function sesiones_zonas(): array
{
    return [
        'America/Mexico_City' => 'América/Ciudad de México',
        'America/Cancun' => 'América/Cancún',
        'America/Monterrey' => 'América/Monterrey',
        'America/Chihuahua' => 'América/Chihuahua',
        'America/Hermosillo' => 'América/Hermosillo',
        'America/Tijuana' => 'América/Tijuana',
        'America/Bogota' => 'América/Bogotá',
        'America/Lima' => 'América/Lima',
        'America/Guatemala' => 'América/Guatemala',
        'America/Costa_Rica' => 'América/Costa Rica',
        'America/Caracas' => 'América/Caracas',
        'America/Santiago' => 'América/Santiago',
        'America/Argentina/Buenos_Aires' => 'América/Buenos Aires',
        'America/Montevideo' => 'América/Montevideo',
        'America/New_York' => 'América/Nueva York',
        'America/Chicago' => 'América/Chicago',
        'America/Denver' => 'América/Denver',
        'America/Los_Angeles' => 'América/Los Ángeles',
        'Europe/Madrid' => 'Europa/Madrid',
        'UTC' => 'UTC',
    ];
}

/** Etiqueta con el desfase actual, p. ej. "América/Ciudad de México (GMT-6)". */
function sesiones_zona_etiqueta(string $zona, ?string $fecha = null): string
{
    $etiqueta = sesiones_zonas()[$zona] ?? $zona;
    try {
        $dt = new DateTimeImmutable($fecha ?: 'now', new DateTimeZone($zona));
        $seg = $dt->getOffset();
        $h = intdiv(abs($seg), 3600);
        $m = intdiv(abs($seg) % 3600, 60);
        $etiqueta .= ' (GMT' . ($seg < 0 ? '-' : '+') . $h . ($m ? ':' . str_pad((string) $m, 2, '0', STR_PAD_LEFT) : '') . ')';
    } catch (Throwable $e) {
    }
    return $etiqueta;
}

function sesiones_zona_valida(string $zona): string
{
    return isset(sesiones_zonas()[$zona]) ? $zona : PF_ZONA_ORIGEN;
}

/** Fecha (Y-m-d) + hora (H:i) en $zona → 'Y-m-d H:i:s' en hora de CDMX, o null. */
function sesiones_a_origen(string $fecha, string $hora, string $zona): ?string
{
    if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $fecha) || !preg_match('/^\d{1,2}:\d{2}$/', $hora)) return null;
    try {
        $dt = new DateTimeImmutable($fecha . ' ' . $hora, new DateTimeZone(sesiones_zona_valida($zona)));
        return $dt->setTimezone(new DateTimeZone(PF_ZONA_ORIGEN))->format('Y-m-d H:i:s');
    } catch (Throwable $e) {
        return null;
    }
}

/** 'Y-m-d H:i:s' en CDMX → ['fecha' => 'Y-m-d', 'hora' => 'H:i'] en $zona. */
function sesiones_desde_origen(?string $valor, string $zona): array
{
    $dt = $valor ? pf_hora_dt($valor) : null;
    if (!$dt) return ['fecha' => '', 'hora' => ''];
    $dt = $dt->setTimezone(new DateTimeZone(sesiones_zona_valida($zona)));
    return ['fecha' => $dt->format('Y-m-d'), 'hora' => $dt->format('H:i')];
}

/**
 * URL de la grabación lista para un <iframe> (YouTube, Vimeo, Google Drive)
 * o, si es un archivo de video directo, ['tipo' => 'video'].
 */
function sesiones_grabacion_embed(string $url): array
{
    $url = trim($url);
    if ($url === '') return ['tipo' => '', 'url' => ''];
    if (preg_match('~\.(mp4|webm|m4v|mov)(\?.*)?$~i', $url)) return ['tipo' => 'video', 'url' => $url];
    if (preg_match('~vimeo\.com/(?:video/)?(\d+)~i', $url, $m) && !str_contains($url, 'player.vimeo.com')) {
        return ['tipo' => 'iframe', 'url' => 'https://player.vimeo.com/video/' . $m[1]];
    }
    if (preg_match('~drive\.google\.com/file/d/([\w-]+)~i', $url, $m)) {
        return ['tipo' => 'iframe', 'url' => 'https://drive.google.com/file/d/' . $m[1] . '/preview'];
    }
    if (function_exists('normalizar_url_youtube')) $url = normalizar_url_youtube($url);
    return ['tipo' => 'iframe', 'url' => $url];
}
