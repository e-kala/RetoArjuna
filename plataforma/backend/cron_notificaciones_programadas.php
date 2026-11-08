<?php
// Endpoint para un cron job externo (cPanel: "Cron Jobs" en el panel de
// hosting) que dispare las notificaciones programadas vencidas. No requiere
// sesión — se protege con un secreto en vez de login, porque un cron job no
// puede mantener cookies. Dar de alta en cPanel algo como:
//   curl -s "https://arjuna.mx/plataforma/backend/cron_notificaciones_programadas.php?secreto=TU_SECRETO"
// cada 5-10 minutos. El secreto real va en config.local.php (gitignored),
// nunca en este archivo. Mientras no se configure, _header.php del panel
// admin ya revisa pendientes vencidas en cada carga como respaldo (ver
// notificaciones_programadas_procesar_pendientes()), así que esto no es
// estrictamente necesario para que funcione — solo para que sea puntual
// incluso cuando nadie entra al admin.
require_once __DIR__ . '/auth.php';

header('Content-Type: application/json; charset=utf-8');

$secreto = (string) ($_GET['secreto'] ?? '');
if ($secreto === '' || CRON_NOTIFICACIONES_SECRETO === 'reemplazar_cron_notificaciones_secreto' || !hash_equals(CRON_NOTIFICACIONES_SECRETO, $secreto)) {
    http_response_code(403);
    echo json_encode(['success' => false, 'message' => 'Secreto inválido o sin configurar.']);
    exit;
}

$procesadas = notificaciones_programadas_procesar_pendientes($conn);
echo json_encode(['success' => true, 'procesadas' => $procesadas]);
