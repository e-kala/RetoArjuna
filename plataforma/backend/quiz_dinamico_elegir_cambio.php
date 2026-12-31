<?php
// Elige (o cambia) a media sesión el cambio de Mi proceso con el que se
// trabaja en un Wizard, desde la tarjeta «Tus cambios» de una pregunta.
// Solo fija el contexto de la sesión (proceso_id): no crea ni modifica
// cambios, y no toca la ruta del «para qué» ya decidida al iniciar.
require_once __DIR__ . '/auth.php';
require_once __DIR__ . '/quiz_dinamico.php';
require_once __DIR__ . '/wizard_procesos.php';
require_once __DIR__ . '/wizard_cadenas.php';
header('Content-Type: application/json');
requerir_csrf_json();

if (!is_logged_in()) {
    http_response_code(401);
    echo json_encode(['success' => false, 'message' => 'Debes iniciar sesión.']);
    exit;
}

$sesionId = (int) ($_POST['sesion_id'] ?? 0);
$cambioId = (int) ($_POST['cambio_id'] ?? 0);
$usuarioId = (int) $_SESSION['usuario_perfil_id'];

try {
    $stmt = $conn->prepare("SELECT quiz_id,es_preview,proceso_id,pregunta_para_que_id,config_json FROM quiz_dinamico_sesiones WHERE id=? AND usuario_id=? AND estado='en_progreso'");
    $stmt->bind_param('ii', $sesionId, $usuarioId);
    $stmt->execute();
    $sesion = $stmt->get_result()->fetch_assoc();
    $stmt->close();
    if (!$sesion) throw new DomainException('Este recorrido ya no está en curso.');
    wizard_ensayo_permitir(!empty($sesion['es_preview']));

    $cambio = quiz_dinamico_cambio_propio($conn, $usuarioId, $cambioId);
    if (!$cambio) throw new DomainException('Este cambio no está disponible en tu Mi proceso.');
    // Con un cambio ligado, cada pregunta exige acceso a la lección/sesión del
    // Wizard; la vista previa (solo admins) funciona aunque no esté publicado.
    if (empty($sesion['es_preview']) && !quiz_dinamico_acceso_cambio($conn, (int) $sesion['quiz_id'], current_user())) {
        throw new DomainException('Para ligar un cambio necesitas acceso a la lección o sesión de este Wizard.');
    }

    $preview = !empty($sesion['es_preview']);
    if (!wizard_sesion_con_vinculo($conn, $sesion)) {
        // W02: referencia temporal. No cambia el vínculo de la sesión ni su cadena.
        wizard_sesion_guardar_referencia($conn, $sesionId, $usuarioId, $sesion['config_json'] ?? null, $cambioId, null);
        echo json_encode(['success' => true, 'referencia' => true, 'cambio_id' => $cambioId,
            'message' => 'Usarás «' . $cambio['cambio'] . '» como referencia en este recorrido. No se guarda nada en ese cambio.'], JSON_UNESCAPED_UNICODE);
        exit;
    }
    if (!empty($sesion['proceso_id']) && (int) $sesion['proceso_id'] !== $cambioId) {
        // W02: con vínculo, cada cambio es su propia práctica. Esta queda en
        // pausa tal como está y se abre (o recupera) la del otro cambio.
        echo json_encode(['success' => true, 'cambio_id' => $cambioId,
            'redirigir' => wizard_url_otra_practica((int) $sesion['quiz_id'], $preview, $cambioId),
            'message' => 'Tu recorrido actual queda en pausa. Abriendo el de «' . $cambio['cambio'] . '»…'], JSON_UNESCAPED_UNICODE);
        exit;
    }
    if ((int) $sesion['proceso_id'] !== $cambioId) {
        // Primer vínculo de la sesión (la operación del Wizard escribe en este cambio).
        $stmt = $conn->prepare('UPDATE quiz_dinamico_sesiones SET proceso_id=?, accion_id=NULL WHERE id=? AND usuario_id=?');
        $stmt->bind_param('iii', $cambioId, $sesionId, $usuarioId);
        $stmt->execute();
        $stmt->close();
        if (!$preview) wizard_cadena_sincronizar($conn, $sesionId);
    }
    echo json_encode(['success' => true, 'cambio_id' => $cambioId, 'message' => 'Trabajarás este Wizard con «' . $cambio['cambio'] . '».'], JSON_UNESCAPED_UNICODE);
} catch (DomainException $e) {
    echo json_encode(['success' => false, 'message' => $e->getMessage()]);
}
