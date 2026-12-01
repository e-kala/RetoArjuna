<?php
// Fechas/horas que se muestran en la hora local de quien visita.
//
// Las fechas se guardan en hora del centro de México (conexion.php fija
// America/Mexico_City). El servidor imprime un <time> con la fecha en ISO
// con su desfase y un texto de respaldo en hora de CDMX; assets/hora_local.js
// lo reescribe con Intl en la zona horaria del navegador. Si alguien está en
// Argentina, Perú o España ve la hora real a la que tiene que conectarse.

const PF_ZONA_ORIGEN = 'America/Mexico_City';

function pf_hora_dt(string $fecha): ?DateTimeImmutable
{
    $fecha = trim($fecha);
    if ($fecha === '' || str_starts_with($fecha, '0000-00-00')) return null;
    try {
        return new DateTimeImmutable($fecha, new DateTimeZone(PF_ZONA_ORIGEN));
    } catch (Throwable $e) {
        return null;
    }
}

/** Texto de respaldo (sin JavaScript) en español y hora de CDMX. */
function pf_hora_texto(DateTimeImmutable $dt, string $formato, ?DateTimeImmutable $fin = null): string
{
    $dias = ['domingo', 'lunes', 'martes', 'miércoles', 'jueves', 'viernes', 'sábado'];
    $meses = ['', 'enero', 'febrero', 'marzo', 'abril', 'mayo', 'junio', 'julio', 'agosto', 'septiembre', 'octubre', 'noviembre', 'diciembre'];
    $fecha = $dias[(int) $dt->format('w')] . ' ' . (int) $dt->format('j') . ' de ' . $meses[(int) $dt->format('n')] . ' de ' . $dt->format('Y');
    $hora = $dt->format('H:i');
    if ($fin) $hora .= ' – ' . $fin->format('H:i');
    if ($formato === 'encuentro') {
        // «12 de diciembre de 2026 · 6:00 h» (tarjeta de sesión en vivo, content/leccion.php)
        return (int) $dt->format('j') . ' de ' . $meses[(int) $dt->format('n')] . ' de ' . $dt->format('Y') . ' · ' . $dt->format('G:i') . ' h (hora del centro de México)';
    }
    $texto = match ($formato) {
        'fecha' => $fecha,
        'hora' => $hora,
        default => $fecha . ', ' . $hora,
    };
    return $formato === 'fecha' ? $texto : $texto . ' (hora del centro de México)';
}

/**
 * <time> que el navegador convierte a la hora local de quien visita.
 * $formato: 'fecha_hora' (por defecto), 'fecha', 'hora' o 'encuentro' («12 de diciembre de 2026 · 6:00 h»). $fin: hora de término opcional (mismo día).
 */
function pf_hora_local(string $fecha, string $formato = 'fecha_hora', ?string $fin = null): string
{
    $dt = pf_hora_dt($fecha);
    if (!$dt) return '';
    $dtFin = $fin !== null ? pf_hora_dt($fin) : null;
    // Un rango solo se muestra junto si termina el mismo día.
    if ($dtFin && $dtFin->format('Y-m-d') !== $dt->format('Y-m-d')) $dtFin = null;
    $h = static fn($v) => htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8');
    return '<time class="pf-hora-local" datetime="' . $h($dt->format(DATE_ATOM)) . '" data-formato="' . $h($formato) . '"'
        . ($dtFin ? ' data-fin="' . $h($dtFin->format(DATE_ATOM)) . '"' : '')
        . '>' . $h(pf_hora_texto($dt, $formato, $dtFin)) . '</time>';
}

/**
 * Reemplaza en HTML las variables [hora:AAAA-MM-DD HH:MM] (opcional
 * [hora:AAAA-MM-DD HH:MM-HH:MM] para un rango) por la hora local de quien visita.
 */
function pf_hora_reemplazar_variables(string $html): string
{
    if (!str_contains($html, '[hora:')) return $html;
    return (string) preg_replace_callback(
        '/\[hora:\s*(\d{4}-\d{2}-\d{2})[ T](\d{1,2}:\d{2})(?:\s*[-–]\s*(\d{1,2}:\d{2}))?\s*\]/u',
        static fn($m) => pf_hora_local($m[1] . ' ' . $m[2], 'fecha_hora', !empty($m[3]) ? $m[1] . ' ' . $m[3] : null) ?: $m[0],
        $html
    );
}
