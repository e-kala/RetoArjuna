<?php
// Registra que la persona vio (o completó) un tutorial guiado — lo llama
// content/_tutoriales.php al cerrar el recorrido. Sirve para no repetir los
// tutoriales «auto» y para las métricas de Admin → Tutoriales.
require_once __DIR__ . '/auth.php';
require_once __DIR__ . '/tutoriales.php';
header('Content-Type: application/json; charset=utf-8');
$usuario = current_user();
if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !$usuario || !csrf_valido($_POST['csrf_token'] ?? null)) {
    http_response_code(400);
    echo json_encode(['ok' => false]);
    exit;
}
tutoriales_asegurar_esquema($conn);
$t = tutorial_por_slug($conn, (string) ($_POST['slug'] ?? ''));
if ($t) tutorial_marcar_visto($conn, (int) $t['id'], (int) $usuario['id'], ($_POST['completado'] ?? '') === '1');
echo json_encode(['ok' => (bool) $t]);
