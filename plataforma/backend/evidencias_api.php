<?php
/** Acciones de «Experiencias y aprendizajes» y permisos para compartir (3a Actualización §5). */
require_once __DIR__ . '/auth.php';
require_once __DIR__ . '/evidencias.php';
header('Content-Type: application/json');
requerir_csrf_json();
if (!is_logged_in()) {
    http_response_code(401);
    echo json_encode(['success' => false, 'message' => 'Debes iniciar sesión.']);
    exit;
}
evidencias_asegurar_esquema($conn);
$usuarioId = (int) $_SESSION['usuario_perfil_id'];
$accion = (string) ($_POST['accion'] ?? '');
$id = (int) ($_POST['evidencia_id'] ?? 0);
try {
    switch ($accion) {
        case 'autoevaluar':
            evidencias_autoevaluar($conn, $id, $usuarioId, (string) ($_POST['resultado'] ?? ''));
            $msg = 'Resultado guardado.';
            break;
        case 'vincular':
            evidencias_vincular_proceso($conn, $id, $usuarioId, (string) ($_POST['tipo'] ?? 'ninguno'), (int) ($_POST['ref_id'] ?? 0), (string) ($_POST['area'] ?? ''));
            $msg = 'Vínculo con Mi proceso actualizado.';
            break;
        case 'aceptar_propuesta':
        case 'rechazar_propuesta':
            evidencias_responder_propuesta($conn, $id, $usuarioId, $accion === 'aceptar_propuesta');
            $msg = $accion === 'aceptar_propuesta' ? 'Se añadió a tus evidencias. No se comparte con nadie hasta que tú lo decidas.' : 'Propuesta rechazada.';
            break;
        case 'permiso':
            evidencias_permiso_cambiar($conn, $id, $usuarioId, (int) ($_POST['destinatario_id'] ?? 0), ($_POST['conceder'] ?? '') === '1');
            $msg = ($_POST['conceder'] ?? '') === '1' ? 'Permiso concedido para esta evidencia.' : 'Permiso retirado.';
            break;
        case 'diagnostico':
            if (($_POST['consentimiento'] ?? '') !== '1') throw new RuntimeException('Confirma que solicitas el diagnóstico.');
            $ids = json_decode((string) ($_POST['ids'] ?? '[]'), true);
            @set_time_limit(90);
            $diagId = evidencias_diagnostico_solicitar($conn, $usuarioId, is_array($ids) ? $ids : []);
            $s = $conn->prepare('SELECT estado, error FROM evidencia_diagnosticos WHERE id=?');
            $s->bind_param('i', $diagId);
            $s->execute();
            $d = $s->get_result()->fetch_assoc();
            $s->close();
            if ($d['estado'] === 'error') {
                echo json_encode(['success' => false, 'message' => 'No se pudo generar el diagnóstico: ' . $d['error']]);
                exit;
            }
            $msg = 'Diagnóstico listo.';
            break;
        // Facilitación: proponer una publicación del foro (queda pendiente de aceptación).
        case 'proponer':
            evidencias_proponer_foro($conn, $usuarioId, (string) ($_POST['origen_tipo'] ?? ''), (int) ($_POST['origen_id'] ?? 0),
                (string) ($_POST['categoria'] ?? ''), (string) ($_POST['criterio'] ?? ''), (string) ($_POST['resultado'] ?? 'pendiente'), (string) ($_POST['nota'] ?? ''));
            $msg = 'Propuesta enviada. La estudiante decidirá si la añade a sus evidencias.';
            break;
        // Revisión por una persona asignada con permiso.
        case 'revisar':
            evidencias_revisar($conn, $id, $usuarioId, (string) ($_POST['resultado'] ?? ''), (string) ($_POST['nota'] ?? ''));
            $msg = 'Revisión registrada.';
            break;
        default:
            throw new RuntimeException('Acción no válida.');
    }
    echo json_encode(['success' => true, 'message' => $msg]);
} catch (RuntimeException $e) {
    echo json_encode(['success' => false, 'message' => $e->getMessage()]);
} catch (Throwable $e) {
    error_log('evidencias_api: ' . $e->getMessage());
    echo json_encode(['success' => false, 'message' => 'No se pudo completar la acción.']);
}
