<?php
// Guarda en la sesión del admin el contenido actual del editor de landings
// (sin tocar la BD) para verlo en «Vista celular»: content/landing.php lo usa
// con ?preview=ID&borrador=1. Solo vive en la sesión de quien edita.
require_once __DIR__ . '/../../backend/auth.php';
require_once __DIR__ . '/../../backend/landing_pages.php';
require_role('admin');
requerir_csrf_json();
header('Content-Type: application/json');
$id = (int) ($_POST['id'] ?? 0);
if ($id < 1) {
    echo json_encode(['success' => false, 'message' => 'Guarda la landing una vez para poder verla en celular.']);
    exit;
}
$itemTipo = in_array($_POST['item_tipo'] ?? '', ['curso', 'evento', 'producto'], true) ? $_POST['item_tipo'] : null;
$itemId = (int) ($_POST['item_id'] ?? 0);
try {
    $_SESSION['landing_borrador'][$id] = [
        'contenido_html' => landing_limpiar_html_editor((string) ($_POST['editor_html'] ?? '')),
        'css_personalizado' => landing_limpiar_css((string) ($_POST['css_personalizado'] ?? '')),
        'item_tipo' => $itemTipo,
        'item_id' => $itemTipo && $itemId > 0 ? $itemId : null,
    ];
    echo json_encode(['success' => true]);
} catch (Throwable $e) {
    echo json_encode(['success' => false, 'message' => $e->getMessage()]);
}
