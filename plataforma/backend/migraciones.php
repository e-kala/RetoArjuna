<?php
// Aplica una vez cada archivo de plataforma/db/migraciones.
// No se llama desde las páginas: solo scripts/migrar.php.

function migraciones_directorio(): string
{
    return dirname(__DIR__) . '/db/migraciones';
}

function migraciones_asegurar_tabla(mysqli $conn): void
{
    $conn->query(
        "CREATE TABLE IF NOT EXISTS schema_migraciones (
            id VARCHAR(80) NOT NULL,
            aplicada_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY (id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
    );
}

/** @return string[] nombres de archivo pendientes, en orden. */
function migraciones_pendientes(mysqli $conn): array
{
    migraciones_asegurar_tabla($conn);
    $hechas = [];
    $r = $conn->query('SELECT id FROM schema_migraciones');
    if ($r) {
        while ($fila = $r->fetch_row()) $hechas[$fila[0]] = true;
    }
    $archivos = glob(migraciones_directorio() . '/*.sql') ?: [];
    sort($archivos, SORT_STRING);
    $pendientes = [];
    foreach ($archivos as $ruta) {
        $nombre = basename($ruta);
        if (!isset($hechas[$nombre])) $pendientes[] = $nombre;
    }
    return $pendientes;
}

/**
 * Aplica las pendientes. Devuelve los nombres aplicados.
 * Cada archivo es una lista de sentencias separadas por ';' al final de línea.
 */
function migraciones_aplicar(mysqli $conn): array
{
    $aplicadas = [];
    foreach (migraciones_pendientes($conn) as $nombre) {
        $sql = (string) file_get_contents(migraciones_directorio() . '/' . $nombre);
        foreach (migraciones_sentencias($sql) as $sentencia) {
            if (!$conn->query($sentencia)) {
                throw new RuntimeException($nombre . ': ' . $conn->error);
            }
        }
        $stmt = $conn->prepare('INSERT INTO schema_migraciones (id) VALUES (?)');
        $stmt->bind_param('s', $nombre);
        $stmt->execute();
        $stmt->close();
        $aplicadas[] = $nombre;
    }
    return $aplicadas;
}

/** @return string[] */
function migraciones_sentencias(string $sql): array
{
    $sql = preg_replace('/^\s*--.*$/m', '', $sql) ?? $sql;
    $trozos = preg_split('/;\s*(?:\R|$)/', $sql) ?: [];
    $sentencias = [];
    foreach ($trozos as $trozo) {
        $trozo = trim($trozo);
        if ($trozo !== '') $sentencias[] = $trozo;
    }
    return $sentencias;
}
