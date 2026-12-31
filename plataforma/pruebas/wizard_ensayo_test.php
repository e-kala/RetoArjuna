<?php
// W08 / QA29: en la vista previa, «Agregar cambio» y «Agregar acción» viven
// solo en la sesión de PHP; Mi proceso real no cambia.
require_once __DIR__ . '/bootstrap.php';
require_once dirname(__DIR__) . '/backend/wizard_procesos.php';

$fallos = 0;
$respaldo = $_SESSION ?? null;
$_SESSION = [];
$contar = static function (mysqli $conn): array {
    return $conn->query('SELECT (SELECT COUNT(*) FROM usuario_wizard_procesos) p, (SELECT COUNT(*) FROM usuario_wizard_acciones) a')->fetch_row();
};
$antes = $contar($conn);

$_SESSION['rol'] = 'estudiante';
$fallos += prueba('un estudiante no puede activar el ensayo', wizard_ensayo_permitir(true) === false);

$_SESSION['rol'] = 'admin';
$fallos += prueba('un admin en vista previa sí', wizard_ensayo_permitir(true) === true);
$cambio = wizard_ensayo_crear_cambio('Dormir mejor', 'Salud');
$accion = wizard_ensayo_crear_accion((int) $cambio['id'], 'Apagar pantallas a las 22:00');
$fallos += prueba('los ids de ensayo no chocan con ids reales', wizard_ensayo_es_id((int) $cambio['id']) && wizard_ensayo_es_id((int) $accion['id']) && $accion['id'] !== $cambio['id']);
$fallos += prueba('los ids caben en INT UNSIGNED', (int) $accion['id'] <= 4294967295);
$propio = quiz_dinamico_cambio_propio($conn, 1, (int) $cambio['id']);
$fallos += prueba('cambio_propio encuentra el cambio de ensayo', ($propio['cambio'] ?? '') === 'Dormir mejor');
$lista = wizard_procesos_usuario($conn, 0);
$fallos += prueba('la lista de cambios incluye el de ensayo con su acción',
    ($lista[0]['id'] ?? 0) === $cambio['id'] && ($lista[0]['acciones'][0]['descripcion'] ?? '') === 'Apagar pantallas a las 22:00');
$contexto = wizard_procesos_contexto_usuario($conn, 0);
$fallos += prueba('el contexto para la IA también lo ve', ($contexto[0]['proceso_id'] ?? 0) === $cambio['id']);

wizard_ensayo_permitir(false);
$fallos += prueba('fuera de la vista previa el ensayo no existe',
    quiz_dinamico_cambio_propio($conn, 1, (int) $cambio['id']) === null && wizard_procesos_usuario($conn, 0) === []);
$fallos += prueba('Mi proceso real no cambió (QA29)', $contar($conn) === $antes);

if ($respaldo === null) unset($_SESSION); else $_SESSION = $respaldo;
return $fallos;
