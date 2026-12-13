<?php
// Recursos interactivos (páginas HTML autocontenidas) ligados a una lección o
// sesión. Los archivos viven en plataforma/recursos_lecciones/, que el
// .htaccess raíz bloquea: solo se entregan por backend/leccion_recurso.php,
// que revalida en cada solicitud el mismo acceso que la lección.
//
// Para agregar uno: copiar el .html a recursos_lecciones/ y registrarlo aquí.
// La clave es la que va en la URL (?recurso=...).
const LECCION_RECURSOS = [
    // Reto Arjuna Online · Diciembre 2026 (evento 66), «Día 2 · Reto de la
    // Voluntad Propia». Pedido por Eka el 2026-12-13. Sus ligas «Preguntar y
    // conversar» apuntan a los temas 125–129 del foro de producción.
    'discernimiento-voluntad-propia' => [
        'leccion_id' => 62,
        'archivo' => 'discernimiento-voluntad-propia-v1-7.html',
        'titulo' => 'Del discernimiento a la voluntad propia',
        'descripcion' => 'Una exploración interactiva de señales, cerraduras y llaves para conectar el discernimiento con la voluntad propia.',
    ],
];

/** Recursos registrados para una lección, con su clave. */
function leccion_recursos_de(int $leccionId): array
{
    $recursos = [];
    foreach (LECCION_RECURSOS as $clave => $recurso) {
        if ((int) $recurso['leccion_id'] === $leccionId) $recursos[$clave] = $recurso;
    }
    return $recursos;
}

function leccion_recurso_url(string $clave): string
{
    return BASE_URL . '/backend/leccion_recurso.php?recurso=' . rawurlencode($clave);
}

/**
 * Mismas reglas que la lección y sus adjuntos (backend/leccion_adjunto.php):
 * admin siempre; si está publicada, vista previa gratuita para todos o, si no,
 * acceso al curso / inscripción al evento.
 */
function leccion_recurso_usuario_puede(mysqli $conn, int $leccionId, ?array $usuario): bool
{
    $stmt = $conn->prepare('SELECT curso_id, evento_id, vista_previa, estado_publicacion FROM lecciones WHERE id = ? LIMIT 1');
    $stmt->bind_param('i', $leccionId);
    $stmt->execute();
    $leccion = $stmt->get_result()->fetch_assoc();
    $stmt->close();
    if (!$leccion) return false;
    if ($usuario && ($usuario['rol'] ?? '') === 'admin') return true;
    if ($leccion['estado_publicacion'] !== 'publicado') return false;
    if ((int) $leccion['vista_previa'] === 1) return true;
    if (!$usuario) return false;
    if ($leccion['curso_id'] !== null) return usuario_tiene_acceso_curso((int) $usuario['id'], (int) $leccion['curso_id']);
    if ($leccion['evento_id'] !== null) return usuario_esta_inscrito_evento((int) $usuario['id'], (int) $leccion['evento_id']);
    return false;
}
