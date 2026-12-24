<?php
require_once __DIR__ . '/bootstrap.php';
require_once dirname(__DIR__) . '/backend/wizard_procesos.php';

$fallos = 0;
$fallos += prueba(
    'normalizar ignora mayúsculas y espacios',
    wizard_procesos_normalizar("  Mejorar   la comunicación ") === 'mejorar la comunicación'
);

wizard_procesos_asegurar_esquema($conn);
$conn->begin_transaction();
try {
    $correo = 'fixture-prueba-wizard-' . bin2hex(random_bytes(4)) . '@example.com';
    $nombre = 'FIXTURE prueba wizard';
    $stmt = $conn->prepare('INSERT INTO usuarios_perfil (username_cache, email_cache, es_prueba) VALUES (?, ?, 1)');
    $stmt->bind_param('ss', $nombre, $correo);
    $stmt->execute();
    $usuarioId = (int) $stmt->insert_id;
    $stmt->close();

    $titulo = 'FIXTURE wizard prueba';
    $stmt = $conn->prepare('INSERT INTO quiz_dinamico (titulo) VALUES (?)');
    $stmt->bind_param('s', $titulo);
    $stmt->execute();
    $quizId = (int) $stmt->insert_id;
    $stmt->close();

    $stmt = $conn->prepare('INSERT INTO quiz_dinamico_sesiones (usuario_id, quiz_id, iniciada_at) VALUES (?, ?, NOW())');
    $stmt->bind_param('ii', $usuarioId, $quizId);
    $stmt->execute();
    $sesionId = (int) $stmt->insert_id;
    $stmt->close();

    $procesos = [[
        'area' => 'Pareja',
        'cambio' => 'Escuchar sin interrumpir',
        'acciones' => [['descripcion' => 'Una comida sin celular']],
    ]];
    wizard_procesos_importar_resultado($conn, $usuarioId, $sesionId, $procesos);
    wizard_procesos_importar_resultado($conn, $usuarioId, $sesionId, [[
        'area' => '  pareja ',
        'cambio' => 'Escuchar   sin interrumpir',
        'acciones' => [['descripcion' => ' una comida sin celular ']],
    ]]);

    $stmt = $conn->prepare('SELECT COUNT(*) FROM usuario_wizard_procesos WHERE usuario_id = ?');
    $stmt->bind_param('i', $usuarioId);
    $stmt->execute();
    $nProcesos = (int) $stmt->get_result()->fetch_row()[0];
    $stmt->close();
    $stmt = $conn->prepare('SELECT COUNT(*) FROM usuario_wizard_acciones a JOIN usuario_wizard_procesos p ON p.id = a.proceso_id WHERE p.usuario_id = ?');
    $stmt->bind_param('i', $usuarioId);
    $stmt->execute();
    $nAcciones = (int) $stmt->get_result()->fetch_row()[0];
    $stmt->close();
    $fallos += prueba('el mismo cambio no se duplica', $nProcesos === 1, "procesos=$nProcesos");
    $fallos += prueba('la misma acción no se duplica', $nAcciones === 1, "acciones=$nAcciones");
} catch (Throwable $e) {
    $fallos += prueba('wizard completo', false, $e->getMessage());
} finally {
    $conn->rollback();
}

return $fallos;
