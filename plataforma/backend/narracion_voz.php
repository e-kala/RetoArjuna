<?php
// Almacén permanente de narraciones con voz de IA. Cada texto se genera UNA
// vez y queda guardado como uploads/narraciones_voz/<sha1 del texto>.mp3.
// La clave depende solo del texto (no de la voz configurada): cambiar la
// voz de Asistente Arjuna no invalida lo ya generado; para cambiarlo se
// regenera a propósito. Solo el admin genera; los estudiantes solo leen.
//
// Compatibilidad: la caché anterior (asistente_arjuna_audio_cacheado, clave
// texto+configuración) se reaprovecha sin llamar a la API.

require_once __DIR__ . '/asistente_arjuna.php';

const NARRACION_VOZ_CARPETA = 'uploads/narraciones_voz';

function narracion_voz_normalizar(string $texto): string
{
    return trim(preg_replace('/\s+/u', ' ', $texto) ?? '');
}

function narracion_voz_ruta(string $texto): string
{
    return NARRACION_VOZ_CARPETA . '/' . sha1(narracion_voz_normalizar($texto)) . '.mp3';
}

function narracion_voz_absoluta(string $ruta): string
{
    return __DIR__ . '/../' . $ruta;
}

/** URL relativa (con versión para que el navegador no use una copia vieja) o null si no existe. */
function narracion_voz_existente(string $texto): ?string
{
    $ruta = narracion_voz_ruta($texto);
    $abs = narracion_voz_absoluta($ruta);
    if (!is_file($abs) || filesize($abs) < 100) return null;
    return $ruta . '?v=' . filemtime($abs);
}

function narracion_voz_guardar_bytes(string $ruta, string $bytes): void
{
    $abs = narracion_voz_absoluta($ruta);
    $dir = dirname($abs);
    if (!is_dir($dir) && !mkdir($dir, 0755, true) && !is_dir($dir)) {
        throw new RuntimeException('No se pudo crear la carpeta de narraciones (revisa permisos de uploads/).');
    }
    $tmp = $abs . '.tmp' . bin2hex(random_bytes(4));
    if (file_put_contents($tmp, $bytes) === false || !rename($tmp, $abs)) {
        @unlink($tmp);
        throw new RuntimeException('No se pudo guardar el audio en el servidor (revisa permisos de uploads/).');
    }
}

/** Pasa al almacén un audio que ya estaba en la caché anterior. true si lo encontró. */
function narracion_voz_migrar_cache(mysqli $conn, string $texto): bool
{
    $normal = narracion_voz_normalizar($texto);
    $config = asistente_arjuna_voz_obtener_config($conn);
    $legado = __DIR__ . '/../uploads/asistente_arjuna_voz/' . md5($normal . '|' . json_encode($config, JSON_UNESCAPED_UNICODE)) . '.mp3';
    if (!is_file($legado) || filesize($legado) < 100) return false;
    $bytes = file_get_contents($legado);
    if ($bytes === false) return false;
    narracion_voz_guardar_bytes(narracion_voz_ruta($normal), $bytes);
    return true;
}

/**
 * Estado de varios textos (solo lectura + migración de la caché anterior,
 * nunca llama a la API). Devuelve [['listo' => bool, 'url' => ?string], …].
 */
function narracion_voz_estado(mysqli $conn, array $textos): array
{
    $salida = [];
    foreach ($textos as $texto) {
        $texto = narracion_voz_normalizar((string) $texto);
        $url = $texto === '' ? null : narracion_voz_existente($texto);
        if ($url === null && $texto !== '') {
            try {
                if (narracion_voz_migrar_cache($conn, $texto)) $url = narracion_voz_existente($texto);
            } catch (Throwable $e) {
                error_log('[narracion_voz] migrar: ' . $e->getMessage());
            }
        }
        $salida[] = ['listo' => $url !== null, 'url' => $url];
    }
    return $salida;
}

/**
 * Genera (solo si hace falta, o si $regenerar) y guarda para siempre.
 * Lanza RuntimeException con el motivo (p. ej. clave del proveedor vencida).
 */
function narracion_voz_generar(mysqli $conn, string $texto, bool $regenerar = false): string
{
    $texto = narracion_voz_normalizar($texto);
    if ($texto === '') throw new RuntimeException('No hay texto para narrar.');
    if (!$regenerar) {
        $url = narracion_voz_existente($texto);
        if ($url !== null) return $url;
        if (narracion_voz_migrar_cache($conn, $texto)) return (string) narracion_voz_existente($texto);
    }
    $bytes = asistente_arjuna_generar_audio($texto, asistente_arjuna_voz_obtener_config($conn));
    if (strlen($bytes) < 100) throw new RuntimeException('El proveedor de voz devolvió un audio vacío.');
    narracion_voz_guardar_bytes(narracion_voz_ruta($texto), $bytes);
    return (string) narracion_voz_existente($texto);
}
