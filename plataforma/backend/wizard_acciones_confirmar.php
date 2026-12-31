<?php
/**
 * Confirma o descarta las acciones que el cierre del Wizard propuso para Mi proceso.
 * Nada se escribe sin esta confirmación. La vista previa solo simula.
 */
require_once __DIR__ . '/auth.php';
// quiz_dinamico.php define quiz_dinamico_asegurar_esquema(), que la confirmación usa.
// Sin él, «Continuar sin guardar» fallaba siempre aunque no hubiera nada que escribir.
require_once __DIR__ . '/quiz_dinamico.php';
require_once __DIR__ . '/wizard_procesos.php';
header('Content-Type: application/json');
requerir_csrf_json();
if (!is_logged_in()) {
    http_response_code(401);
    echo json_encode(['success' => false, 'message' => 'Debes iniciar sesión.']);
    exit;
}

$usuarioId = (int) $_SESSION['usuario_perfil_id'];
$sesionId = (int) ($_POST['sesion_id'] ?? 0);
$decision = (string) ($_POST['decision'] ?? '');
$seleccion = json_decode((string) ($_POST['seleccion'] ?? '[]'), true);
if (!is_array($seleccion)) $seleccion = [];

try {
    $resultado = wizard_acciones_confirmar($conn, $usuarioId, $sesionId, $decision, $seleccion);
} catch (DomainException $e) {
    echo json_encode(['success' => false, 'message' => $e->getMessage()]);
    exit;
} catch (Throwable $e) {
    // Código de correlación: se registra sin texto de la persona (solo sesión, decisión y tipo de error).
    $codigo = 'WA-' . strtoupper(bin2hex(random_bytes(3)));
    ra_registrar_error('wizard_acciones_confirmar ' . $codigo . ' sesión ' . $sesionId . ' decisión ' . preg_replace('/[^a-z]/', '', $decision) . ': ' . get_class($e) . ' ' . mb_strimwidth($e->getMessage(), 0, 200, '…'));
    echo json_encode(['success' => false, 'message' => 'No se pudo guardar. Intenta de nuevo. Código: ' . $codigo, 'codigo' => $codigo]);
    exit;
}

if (($resultado['decision'] ?? '') === 'descartada') {
    $mensaje = ($resultado['estado'] ?? '') === 'confirmada'
        ? 'Esas acciones ya se habían guardado.'
        : 'No se guardó nada en Mi proceso.';
    echo json_encode(['success' => true, 'message' => $mensaje]);
    exit;
}
if (!empty($resultado['ya'])) {
    echo json_encode(['success' => true, 'message' => 'Esas acciones ya estaban guardadas.']);
    exit;
}
$n = (int) ($resultado['creadas'] ?? 0);
if (!empty($resultado['simulada'])) {
    $mensaje = $n === 1
        ? 'Vista previa: no se escribió en Mi proceso. En una sesión real se habría agregado 1 acción.'
        : 'Vista previa: no se escribió en Mi proceso. En una sesión real se habrían agregado ' . $n . ' acciones.';
} else {
    $mensaje = $n === 1 ? 'Se agregó 1 acción a Mi proceso.' : 'Se agregaron ' . $n . ' acciones a Mi proceso.';
}
echo json_encode(['success' => true, 'message' => $mensaje, 'creadas' => $n]);
