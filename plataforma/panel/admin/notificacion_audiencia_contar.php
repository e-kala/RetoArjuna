<?php
// «Llegará a N personas» de notificacion_difusion_form.php: resuelve la
// audiencia con las mismas funciones que el envío real
// (notificaciones_audiencia_desde_post + notificaciones_resolver_audiencia),
// así lo que se cuenta es exactamente a quien se enviará. No envía nada.
require_once __DIR__ . '/../../backend/auth.php';
require_role('admin');
requerir_csrf_form();
header('Content-Type: application/json');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['error' => 'Método no permitido.']);
    exit;
}

notificaciones_unificacion_asegurar_esquema($conn);
$quienes = notificaciones_audiencia_desde_post($_POST);
if ($quienes['error'] !== '') {
    echo json_encode(['error' => $quienes['error']]);
    exit;
}
$conteo = notificaciones_audiencia_contar($conn, $quienes['audiencia'], $quienes['evento_id'], $quienes['condiciones_json']);
echo json_encode($conteo + ['solo_prueba' => $quienes['audiencia'] === 'prueba']);
