<?php
// Cada endpoint del Wizard debe cargar por sí mismo lo que usa. Se revisa en un
// proceso aparte (las demás pruebas ya cargaron todo y ocultarían el fallo).
require_once __DIR__ . '/bootstrap.php';

$fallos = 0;
$php = PHP_BINARY;
$base = dirname(__DIR__) . '/backend/';
$casos = [
    'wizard_procesos.php' => 'quiz_dinamico_asegurar_esquema',
    'wizard_tarjeta.php' => 'wizard_tarjeta_armar',
];
foreach ($casos as $archivo => $funcion) {
    $codigo = 'require ' . var_export($base . $archivo, true) . '; echo function_exists(' . var_export($funcion, true) . ') ? "si" : "no";';
    $salida = trim((string) shell_exec(escapeshellarg($php) . ' -r ' . escapeshellarg($codigo) . ' 2>&1'));
    $fallos += prueba("$archivo deja disponible $funcion()", str_ends_with($salida, 'si'), $salida === 'si' ? '' : mb_strimwidth($salida, 0, 120, '…'));
}
$confirmar = (string) file_get_contents($base . 'wizard_acciones_confirmar.php');
$fallos += prueba('confirmar acciones carga quiz_dinamico.php', str_contains($confirmar, "require_once __DIR__ . '/quiz_dinamico.php'"));
return $fallos;
