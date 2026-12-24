<?php
// php scripts/migrar.php            aplica las migraciones pendientes
// php scripts/migrar.php --pendientes   solo las lista
require_once dirname(__DIR__) . '/plataforma/backend/conexion.php';
require_once dirname(__DIR__) . '/plataforma/backend/migraciones.php';

$soloListar = in_array('--pendientes', $argv ?? [], true);
$pendientes = migraciones_pendientes($conn);
if ($soloListar) {
    echo $pendientes ? implode("\n", $pendientes) . "\n" : "No hay migraciones pendientes.\n";
    exit(0);
}
if (!$pendientes) {
    echo "No hay migraciones pendientes.\n";
    exit(0);
}
$aplicadas = migraciones_aplicar($conn);
echo 'Aplicadas: ' . implode(', ', $aplicadas) . "\n";
