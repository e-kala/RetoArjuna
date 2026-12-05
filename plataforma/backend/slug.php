<?php
// Slugs (identificadores de URL) — un solo lugar para generarlos. Antes cada
// formulario del admin tenía su propia línea:
//   - preg_replace('/[^a-z0-9]+/i', '-', $titulo) partía las palabras en cada
//     acento: «Introducción» → «introducci-n»;
//   - iconv('UTF-8', 'ASCII//TRANSLIT') depende de la librería del servidor:
//     en algunos da «Introducci'on» (y el apóstrofo acaba en guion).
// Aquí la conversión usa una tabla fija, igual en cualquier servidor.

/**
 * «Introducción a la Meditación» → «introduccion-a-la-meditacion».
 * $respaldo se usa si el texto no deja ningún carácter válido (ej. solo emojis).
 */
function ra_slug(string $texto, string $respaldo = 'item'): string
{
    $t = mb_strtolower(trim($texto), 'UTF-8');
    $t = strtr($t, [
        'á' => 'a', 'à' => 'a', 'â' => 'a', 'ä' => 'a', 'ã' => 'a', 'å' => 'a',
        'é' => 'e', 'è' => 'e', 'ê' => 'e', 'ë' => 'e',
        'í' => 'i', 'ì' => 'i', 'î' => 'i', 'ï' => 'i',
        'ó' => 'o', 'ò' => 'o', 'ô' => 'o', 'ö' => 'o', 'õ' => 'o', 'ø' => 'o',
        'ú' => 'u', 'ù' => 'u', 'û' => 'u', 'ü' => 'u',
        'ñ' => 'n', 'ç' => 'c', 'ß' => 'ss', 'æ' => 'ae', 'œ' => 'oe',
    ]);
    // Cualquier otra letra con marca (si el servidor tiene intl): se separa
    // la marca de la letra y se descarta la marca.
    if (class_exists('Normalizer')) {
        $descompuesto = Normalizer::normalize($t, Normalizer::FORM_D);
        if (is_string($descompuesto)) {
            $t = preg_replace('/\p{Mn}+/u', '', $descompuesto) ?? $t;
        }
    }
    $t = trim((string) preg_replace('/[^a-z0-9]+/', '-', $t), '-');
    return $t !== '' ? $t : $respaldo;
}

/**
 * Devuelve $base si ninguna otra fila de $tabla la usa; si no, $base-2,
 * $base-3… $idActual es la fila que se está editando (no choca consigo misma).
 * $tabla siempre es un literal del código (va interpolado en el SQL).
 */
function ra_slug_unico(mysqli $conn, string $tabla, string $base, int $idActual = 0): string
{
    if (!preg_match('/^[a-z_]+$/', $tabla)) {
        throw new InvalidArgumentException('Tabla no válida: ' . $tabla);
    }
    $stmt = $conn->prepare("SELECT 1 FROM {$tabla} WHERE slug = ? AND id <> ? LIMIT 1");
    $slug = $base;
    for ($n = 2; ; $n++) {
        $stmt->bind_param('si', $slug, $idActual);
        $stmt->execute();
        if (!$stmt->get_result()->fetch_row()) {
            $stmt->close();
            return $slug;
        }
        $slug = $base . '-' . $n;
    }
}

/**
 * Patrón de los formularios del admin: si el admin escribió un slug se
 * respeta tal cual (puede ser la URL ya publicada y compartida; si choca con
 * otro, el INSERT/UPDATE falla y el formulario avisa como siempre); si lo
 * dejó vacío, se genera desde el título y se garantiza que no se repita.
 */
function ra_slug_de_formulario(mysqli $conn, string $tabla, string $slugEscrito, string $titulo, int $idActual = 0, string $respaldo = 'item'): string
{
    $slugEscrito = trim($slugEscrito);
    if ($slugEscrito !== '') {
        return $slugEscrito;
    }
    return ra_slug_unico($conn, $tabla, ra_slug($titulo, $respaldo), $idActual);
}
