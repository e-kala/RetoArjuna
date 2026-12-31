<?php
// Tarjeta comparativa de la pregunta actual del Wizard.
//   operacion=obtener: la arma la primera vez (con IA si está disponible) y después la devuelve guardada.
//   operacion=corregir: la persona reemplaza un valor (perspectiva, aspecto) con sus palabras.
require_once __DIR__ . '/auth.php';
require_once __DIR__ . '/wizard_tarjeta.php';
header('Content-Type: application/json');
requerir_csrf_json();

if (!is_logged_in()) {
    http_response_code(401);
    echo json_encode(['success' => false, 'message' => 'Debes iniciar sesión.']);
    exit;
}

$sesionId = (int) ($_POST['sesion_id'] ?? 0);
$preguntaId = (int) ($_POST['pregunta_id'] ?? 0);
$operacion = (string) ($_POST['operacion'] ?? 'obtener');
$usuarioId = (int) $_SESSION['usuario_perfil_id'];

try {
    $stmt = $conn->prepare("SELECT s.id, s.quiz_id, s.pregunta_actual_id, s.consentimiento_ia_at, s.tarjetas_json, q.ia_activa
        FROM quiz_dinamico_sesiones s JOIN quiz_dinamico q ON q.id = s.quiz_id
        WHERE s.id=? AND s.usuario_id=? AND s.estado='en_progreso'");
    $stmt->bind_param('ii', $sesionId, $usuarioId);
    $stmt->execute();
    $sesion = $stmt->get_result()->fetch_assoc();
    $stmt->close();
    if (!$sesion) throw new DomainException('Este recorrido ya no está en curso.');
    if ((int) $sesion['pregunta_actual_id'] !== $preguntaId) throw new DomainException('La pregunta cambió. Recarga el Wizard.');

    $stmt = $conn->prepare('SELECT id, pregunta_origen_id, comparar_json FROM quiz_dinamico_preguntas WHERE id=? AND quiz_id=?');
    $stmt->bind_param('ii', $preguntaId, $sesion['quiz_id']);
    $stmt->execute();
    $pregunta = $stmt->get_result()->fetch_assoc();
    $stmt->close();
    $config = $pregunta ? wizard_tarjeta_config($pregunta) : null;
    if (!$config) throw new DomainException('Esta pregunta no tiene tarjeta comparativa.');

    // Se guarda por bloque original: si la pregunta se personaliza o se regresa a ella, es la misma tarjeta.
    $clave = (string) ((int) ($pregunta['pregunta_origen_id'] ?: $pregunta['id']));
    $tarjetas = wizard_tarjetas_de_sesion($sesion['tarjetas_json']);
    $tarjeta = $tarjetas[$clave] ?? null;

    if ($operacion === 'corregir') {
        if (!$tarjeta) throw new DomainException('Vuelve a cargar la tarjeta antes de corregirla.');
        $p = (int) ($_POST['perspectiva'] ?? -1);
        $c = (int) ($_POST['campo'] ?? -1);
        $texto = mb_strimwidth(trim((string) ($_POST['texto'] ?? '')), 0, 300, '…');
        if (!isset($tarjeta['perspectivas'][$p]['valores'][$c])) throw new DomainException('No encontramos ese dato de la tarjeta.');
        $tarjeta['perspectivas'][$p]['valores'][$c] = $texto === '' ? ['tipo' => 'vacio', 'texto' => ''] : ['tipo' => 'corregido', 'texto' => $texto];
    } elseif (!$tarjeta) {
        $tarjeta = wizard_tarjeta_armar($conn, $sesion, $config);
    } else {
        echo json_encode(['success' => true, 'tarjeta' => $tarjeta + ['esquema' => !empty($config['esquema'])]]);
        exit;
    }

    $tarjetas[$clave] = $tarjeta;
    $json = json_encode($tarjetas, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    $stmt = $conn->prepare("UPDATE quiz_dinamico_sesiones SET tarjetas_json=? WHERE id=? AND usuario_id=? AND estado='en_progreso'");
    $stmt->bind_param('sii', $json, $sesionId, $usuarioId);
    $stmt->execute();
    $stmt->close();
    echo json_encode(['success' => true, 'tarjeta' => $tarjeta + ['esquema' => !empty($config['esquema'])], 'message' => $operacion === 'corregir' ? 'Corrección guardada.' : null]);
} catch (DomainException $e) {
    echo json_encode(['success' => false, 'message' => $e->getMessage()]);
} catch (Throwable $e) {
    ra_registrar_error('quiz_dinamico_tarjeta: ' . mb_strimwidth($e->getMessage(), 0, 400, '…'));
    http_response_code(500);
    echo json_encode(['success' => false, 'message' => 'No se pudo preparar la tarjeta. Intenta de nuevo.']);
}
