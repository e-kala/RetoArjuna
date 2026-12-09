<?php
// Admin → Usuarios → Opciones → «Fusionar con otra cuenta» (modal en
// _fusion_modal.php). Lógica en backend/usuarios_fusion.php.
//   GET  ?buscar=texto&excluir=id     → cuentas candidatas (máx. 10)
//   POST accion=previsualizar|fusionar, origen, destino (+ q/tipo del listado)
require_once __DIR__ . '/../../backend/auth.php';
require_role('admin');
require_once __DIR__ . '/../../backend/usuarios_fusion.php';
header('Content-Type: application/json');

$miId = (int) $_SESSION['usuario_perfil_id'];

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    $texto = trim((string) ($_GET['buscar'] ?? ''));
    $excluir = (int) ($_GET['excluir'] ?? 0);
    if (mb_strlen($texto) < 2) {
        echo json_encode(['success' => true, 'cuentas' => []]);
        exit;
    }
    $like = '%' . $texto . '%';
    $s = $conn->prepare('SELECT id, username_cache, email_cache, es_prueba, rol, DATE_FORMAT(created_at, "%d/%m/%Y") registrado FROM usuarios_perfil WHERE id <> ? AND (email_cache LIKE ? OR username_cache LIKE ?) ORDER BY id DESC LIMIT 10');
    $s->bind_param('iss', $excluir, $like, $like);
    $s->execute();
    echo json_encode(['success' => true, 'cuentas' => $s->get_result()->fetch_all(MYSQLI_ASSOC)]);
    $s->close();
    exit;
}

requerir_csrf_form();
$origen = (int) ($_POST['origen'] ?? 0);
$destino = (int) ($_POST['destino'] ?? 0);
$accion = $_POST['accion'] ?? '';
$publico = static fn(?array $u) => $u ? ['id' => (int) $u['id'], 'usuario' => $u['username_cache'], 'correo' => $u['email_cache']] : null;

if ($accion === 'previsualizar') {
    $plan = fusion_previsualizar($conn, $origen, $destino, $miId);
    echo json_encode(['success' => true, 'bloqueos' => $plan['bloqueos'], 'avisos' => $plan['avisos'], 'resumen' => $plan['resumen'], 'otros' => $plan['otros'], 'origen' => $publico($plan['origen']), 'destino' => $publico($plan['destino'])]);
    exit;
}

if ($accion === 'fusionar') {
    $r = fusion_ejecutar($conn, $origen, $destino, $miId);
    $respuesta = ['success' => $r['ok'], 'mensaje' => $r['mensaje'], 'origen_id' => $origen, 'destino_id' => $destino];
    if ($r['ok']) {
        // La fila de la cuenta que se queda se re-pinta (membresía, rol…) y la otra se quita.
        require_once __DIR__ . '/_usuarios_fila_render.php';
        $fila = pf_usuario_fila_datos($conn, $destino);
        $tipo = in_array($_POST['tipo'] ?? '', ['todos', 'reales', 'prueba'], true) ? $_POST['tipo'] : 'todos';
        $membresias = $conn->query('SELECT id, nombre FROM membresias WHERE activo = 1 ORDER BY orden ASC')->fetch_all(MYSQLI_ASSOC);
        if ($fila) $respuesta['fila_html'] = pf_render_fila_usuario($fila, $miId, trim((string) ($_POST['q'] ?? '')), $tipo, $membresias);
    }
    echo json_encode($respuesta);
    exit;
}

echo json_encode(['success' => false, 'mensaje' => 'Acción no válida.']);
