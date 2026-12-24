<?php
// Vincular el mismo pago dos veces no debe sumar otra comisión.
require_once __DIR__ . '/bootstrap.php';
require_once dirname(__DIR__) . '/backend/comisiones.php';

$fallos = 0;
comisiones_asegurar_esquema($conn);

$promotor = $conn->query("SELECT id, usuario_id FROM comision_promotores WHERE estado = 'activo' ORDER BY id LIMIT 1")->fetch_assoc();
$comprador = $conn->query("SELECT id FROM usuarios_perfil WHERE rol <> 'admin' AND es_prueba = 0 ORDER BY id LIMIT 1")->fetch_assoc();
if (!$promotor || !$comprador) {
    echo "AVISO  comisión: faltan promotor o comprador locales; no se corrió el caso.\n";
    return 0;
}

$conn->begin_transaction();
try {
    $uid = (int) $comprador['id'];
    $slug = 'fixture-comision-' . bin2hex(random_bytes(3));
    $tituloCurso = 'FIXTURE comision';
    $stmt = $conn->prepare('INSERT INTO cursos (titulo, slug, precio, gratuito) VALUES (?, ?, 100, 0)');
    $stmt->bind_param('ss', $tituloCurso, $slug);
    if (!$stmt->execute()) throw new RuntimeException($stmt->error);
    $cursoId = (int) $stmt->insert_id;
    $stmt->close();
    $monto = 100.0;
    $metodo = 'transferencia';
    $stmt = $conn->prepare("INSERT INTO pagos (usuario_id, monto, metodo_pago, modo, curso_id, estado) VALUES (?, ?, ?, 'live', ?, 'confirmado')");
    // estado puede no existir o tener otro enum: si falla, el catch lo dice.
    $stmt->bind_param('idsi', $uid, $monto, $metodo, $cursoId);
    if (!$stmt->execute()) {
        throw new RuntimeException($stmt->error);
    }
    $pagoId = (int) $stmt->insert_id;
    $stmt->close();

    $forzado = ['id' => (int) $promotor['id'], 'usuario_id' => (int) $promotor['usuario_id']];
    comisiones_vincular_pago($conn, $pagoId, $forzado, 'prueba_local');
    $n1 = comision_filas_pago($conn, $pagoId);
    comisiones_vincular_pago($conn, $pagoId, $forzado, 'prueba_local');
    $n2 = comision_filas_pago($conn, $pagoId);
    $fallos += prueba('vincular dos veces no agrega filas', $n1 === $n2, "antes=$n1 después=$n2");
    $fallos += prueba('la primera pasada dejó comisión o venta', $n1 >= 1, "filas=$n1");
} catch (Throwable $e) {
    $fallos += prueba('comisión completa', false, $e->getMessage());
} finally {
    $conn->rollback();
}

return $fallos;

function comision_filas_pago(mysqli $conn, int $pagoId): int
{
    $n = 0;
    foreach (['comisiones', 'comision_ventas'] as $tabla) {
        $stmt = $conn->prepare("SELECT COUNT(*) FROM $tabla WHERE pago_id = ?");
        $stmt->bind_param('i', $pagoId);
        $stmt->execute();
        $n += (int) $stmt->get_result()->fetch_row()[0];
        $stmt->close();
    }
    return $n;
}
