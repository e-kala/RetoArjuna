<?php
// Recalcula cuántos destinatarios tendría un segmento "Personalizado" ANTES
// de crear la campaña — ver el botón "(recalcular)" en email_campana_form.php.
// No guarda nada, solo cuenta.
require_once __DIR__ . '/../../backend/auth.php';
require_once __DIR__ . '/../../backend/email_campanas_segmentos.php';
require_role('admin');
header('Content-Type: application/json');
requerir_csrf_json();

[$condiciones, $operadorLogico] = email_condiciones_sanitizar($_POST);
$sql = email_condiciones_audiencia_sql($conn, $condiciones, $operadorLogico);
$total = (int) $conn->query("SELECT COUNT(*) AS n FROM ({$sql}) t")->fetch_assoc()['n'];

echo json_encode(['success' => true, 'total' => $total]);
