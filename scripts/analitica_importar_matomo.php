<?php
// php scripts/analitica_importar_matomo.php
// php scripts/analitica_importar_matomo.php --cerrar
require_once dirname(__DIR__) . '/plataforma/backend/conexion.php';
require_once dirname(__DIR__) . '/plataforma/backend/migraciones.php';
require_once dirname(__DIR__) . '/plataforma/backend/analitica_importar.php';

$cerrar = in_array('--cerrar', $argv ?? [], true);
if (migraciones_pendientes($conn)) {
    fwrite(STDERR, "Hay migraciones pendientes. Corre primero scripts/migrar.php\n");
    exit(1);
}
$iniRuta = dirname(__DIR__) . '/matomo/config/config.ini.php';
try {
    $r = analitica_importar_desde_ini($conn, $iniRuta, $cerrar);
} catch (Throwable $e) {
    fwrite(STDERR, 'Importación detenida: ' . $e->getMessage() . "\n");
    exit(1);
}
echo 'Días importados: ' . $r['dias'] . '. Páginas: ' . $r['paginas'] . '. Visitas: ' . $r['visitas'] . '.'
    . ($cerrar ? " Matomo cerrado en este entorno.\n" : " Sin cerrar (el API sigue de respaldo).\n");
