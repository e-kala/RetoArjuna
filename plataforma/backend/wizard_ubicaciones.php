<?php
/**
 * Ubicación, clonado y sustitución de Wizards (3a Actualización v1.4 §1).
 *
 * Reglas:
 * - Cada lección/sesión tiene como máximo UN Wizard vigente.
 * - Un Wizard pertenece a un solo curso o evento (puede repetirse en varias
 *   lecciones de ese mismo curso/evento).
 * - Clonar crea un Wizard con ID propio, en borrador y SIN destino.
 * - Vincular a una ubicación ocupada exige que la persona decida sustituir;
 *   la sustitución queda en quiz_dinamico_sustituciones y quien ya había
 *   iniciado el Wizard anterior puede terminarlo (nunca pasan respuestas).
 */
require_once __DIR__ . '/quiz_dinamico.php';
require_once __DIR__ . '/wizard_funciones.php';

function wizard_ubicaciones_asegurar_esquema(mysqli $conn): void
{
    static $listo = false;
    if ($listo) return;
    quiz_dinamico_asegurar_esquema($conn);
    $conn->query("CREATE TABLE IF NOT EXISTS quiz_dinamico_sustituciones (
        id INT UNSIGNED NOT NULL AUTO_INCREMENT,
        leccion_id INT UNSIGNED NOT NULL,
        quiz_anterior_id INT UNSIGNED NOT NULL,
        quiz_nuevo_id INT UNSIGNED NOT NULL,
        admin_id INT UNSIGNED DEFAULT NULL,
        created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
        PRIMARY KEY (id),
        KEY idx_qds_leccion (leccion_id),
        KEY idx_qds_anterior (quiz_anterior_id)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    $listo = true;
}

/** Curso o evento al que pertenece una lección: ['tipo' => 'curso'|'evento', 'id' => int, 'titulo' => string] */
function wizard_padre_de_leccion(mysqli $conn, int $leccionId): ?array
{
    $stmt = $conn->prepare('SELECT l.curso_id, l.evento_id, c.titulo AS curso_titulo, e.titulo AS evento_titulo FROM lecciones l LEFT JOIN cursos c ON c.id=l.curso_id LEFT JOIN eventos e ON e.id=l.evento_id WHERE l.id=?');
    $stmt->bind_param('i', $leccionId);
    $stmt->execute();
    $f = $stmt->get_result()->fetch_assoc();
    $stmt->close();
    if (!$f) return null;
    return $f['curso_id'] !== null
        ? ['tipo' => 'curso', 'id' => (int) $f['curso_id'], 'titulo' => (string) $f['curso_titulo']]
        : ['tipo' => 'evento', 'id' => (int) $f['evento_id'], 'titulo' => (string) $f['evento_titulo']];
}

/** Lecciones donde está vigente un Wizard, con su curso/evento. */
function wizard_ubicaciones_de(mysqli $conn, int $quizId): array
{
    $stmt = $conn->prepare("SELECT l.id AS leccion_id, l.titulo AS leccion_titulo, l.orden, l.curso_id, l.evento_id,
            c.titulo AS curso_titulo, e.titulo AS evento_titulo
        FROM quiz_dinamico_contenidos qc JOIN lecciones l ON l.id=qc.contenido_id
        LEFT JOIN cursos c ON c.id=l.curso_id LEFT JOIN eventos e ON e.id=l.evento_id
        WHERE qc.quiz_id=? AND qc.tipo_contenido='leccion' ORDER BY l.orden, l.id");
    $stmt->bind_param('i', $quizId);
    $stmt->execute();
    $filas = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
    $stmt->close();
    return $filas;
}

/** Wizard vigente de una lección (o null). */
function wizard_vigente_de_leccion(mysqli $conn, int $leccionId): ?array
{
    $stmt = $conn->prepare("SELECT q.id, q.titulo, q.estado FROM quiz_dinamico_contenidos qc JOIN quiz_dinamico q ON q.id=qc.quiz_id WHERE qc.tipo_contenido='leccion' AND qc.contenido_id=? ORDER BY qc.id DESC LIMIT 1");
    $stmt->bind_param('i', $leccionId);
    $stmt->execute();
    $f = $stmt->get_result()->fetch_assoc();
    $stmt->close();
    return $f ?: null;
}

/**
 * Valida que $quizId pueda quedar vigente en $leccionId. Devuelve el mensaje
 * de error o null. (La ocupación de la lección se resuelve al vincular.)
 */
function wizard_validar_destino(mysqli $conn, int $quizId, int $leccionId): ?string
{
    $padre = wizard_padre_de_leccion($conn, $leccionId);
    if (!$padre) return 'La lección o sesión elegida no existe.';
    foreach (wizard_ubicaciones_de($conn, $quizId) as $u) {
        $tipo = $u['curso_id'] !== null ? 'curso' : 'evento';
        $id = (int) ($u['curso_id'] ?? $u['evento_id']);
        if ($tipo !== $padre['tipo'] || $id !== $padre['id']) {
            $donde = $tipo === 'curso' ? 'al curso «' . $u['curso_titulo'] . '»' : 'al evento «' . $u['evento_titulo'] . '»';
            return 'El Wizard ID ' . $quizId . ' ya pertenece ' . $donde . '. Un Wizard solo puede usarse en un curso o evento; para otro destino, clónalo (recibe un ID nuevo).';
        }
    }
    return null;
}

/**
 * Deja $quizId como Wizard vigente de $leccionId.
 * - Si la lección tiene otro Wizard y $sustituir es false, no hace nada y
 *   devuelve ['ok' => false, 'ocupada' => [...vigente...]].
 * - Si $sustituir es true, registra la sustitución.
 */
function wizard_vincular(mysqli $conn, int $quizId, int $leccionId, bool $sustituir, ?int $adminId): array
{
    wizard_ubicaciones_asegurar_esquema($conn);
    $error = wizard_validar_destino($conn, $quizId, $leccionId);
    if ($error) return ['ok' => false, 'mensaje' => $error];
    $vigente = wizard_vigente_de_leccion($conn, $leccionId);
    if ($vigente && (int) $vigente['id'] === $quizId) return ['ok' => true, 'mensaje' => 'Ese Wizard ya es el vigente de la lección.'];
    if ($vigente && !$sustituir) {
        return ['ok' => false, 'ocupada' => $vigente, 'mensaje' => 'La lección ya tiene el Wizard ID ' . $vigente['id'] . ' «' . $vigente['titulo'] . '». Elige «Sustituir al vigente» o una lección libre.'];
    }
    $conn->begin_transaction();
    try {
        $del = $conn->prepare("DELETE FROM quiz_dinamico_contenidos WHERE tipo_contenido='leccion' AND contenido_id=?");
        $del->bind_param('i', $leccionId);
        $del->execute();
        $del->close();
        $ins = $conn->prepare("INSERT INTO quiz_dinamico_contenidos (quiz_id, tipo_contenido, contenido_id) VALUES (?, 'leccion', ?)");
        $ins->bind_param('ii', $quizId, $leccionId);
        $ins->execute();
        $ins->close();
        if ($vigente) wizard_registrar_sustitucion($conn, $leccionId, (int) $vigente['id'], $quizId, $adminId);
        $conn->commit();
    } catch (Throwable $e) {
        $conn->rollback();
        throw $e;
    }
    return ['ok' => true, 'mensaje' => $vigente ? 'Wizard ID ' . $quizId . ' vinculado; sustituye al ID ' . $vigente['id'] . '. Quien ya lo había iniciado puede terminarlo.' : 'Wizard ID ' . $quizId . ' vinculado a la lección.'];
}

function wizard_registrar_sustitucion(mysqli $conn, int $leccionId, int $anteriorId, int $nuevoId, ?int $adminId): void
{
    wizard_ubicaciones_asegurar_esquema($conn);
    $stmt = $conn->prepare('INSERT INTO quiz_dinamico_sustituciones (leccion_id, quiz_anterior_id, quiz_nuevo_id, admin_id) VALUES (?, ?, ?, ?)');
    $stmt->bind_param('iiii', $leccionId, $anteriorId, $nuevoId, $adminId);
    $stmt->execute();
    $stmt->close();
}

function wizard_desvincular(mysqli $conn, int $quizId, int $leccionId): void
{
    $stmt = $conn->prepare("DELETE FROM quiz_dinamico_contenidos WHERE quiz_id=? AND tipo_contenido='leccion' AND contenido_id=?");
    $stmt->bind_param('ii', $quizId, $leccionId);
    $stmt->execute();
    $stmt->close();
}

/**
 * Wizards anteriores (sustituidos) de una lección en los que el usuario tiene
 * un recorrido sin terminar: se le ofrece terminarlos en su versión.
 */
function wizard_sustituidos_en_curso(mysqli $conn, int $leccionId, int $usuarioId): array
{
    wizard_ubicaciones_asegurar_esquema($conn);
    $stmt = $conn->prepare("SELECT DISTINCT q.id, q.titulo FROM quiz_dinamico_sustituciones x
        JOIN quiz_dinamico q ON q.id=x.quiz_anterior_id
        JOIN quiz_dinamico_sesiones s ON s.quiz_id=q.id AND s.usuario_id=? AND s.es_preview=0 AND s.estado='en_progreso'
        WHERE x.leccion_id=?
          AND NOT EXISTS (SELECT 1 FROM quiz_dinamico_contenidos qc WHERE qc.quiz_id=q.id AND qc.tipo_contenido='leccion' AND qc.contenido_id=x.leccion_id)");
    $stmt->bind_param('ii', $usuarioId, $leccionId);
    $stmt->execute();
    $filas = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
    $stmt->close();
    return $filas;
}

/** ¿El Wizard dejó de estar vigente en todas partes porque fue sustituido? */
function wizard_solo_sustituido(mysqli $conn, int $quizId): bool
{
    wizard_ubicaciones_asegurar_esquema($conn);
    $stmt = $conn->prepare("SELECT
        EXISTS(SELECT 1 FROM quiz_dinamico_sustituciones WHERE quiz_anterior_id=?) AS sustituido,
        EXISTS(SELECT 1 FROM quiz_dinamico_contenidos WHERE quiz_id=?) AS vigente");
    $stmt->bind_param('ii', $quizId, $quizId);
    $stmt->execute();
    $f = $stmt->get_result()->fetch_assoc();
    $stmt->close();
    return (int) $f['sustituido'] === 1 && (int) $f['vigente'] === 0;
}

/**
 * Clona un Wizard: definición completa (preguntas de plantilla, opciones,
 * ramas, pregunta inicial, vínculo de para qué y funciones) con ID nuevo, en
 * borrador y sin destino. Nunca copia sesiones ni respuestas.
 */
function wizard_clonar(mysqli $conn, int $quizId, array $opciones = []): int
{
    // $opciones (las usa el clonado de eventos): 'transaccion' => false cuando
    // quien llama ya abrió una (anidarla haría commit implícito), 'titulo' y
    // 'estado' para conservar los del original en vez de «(clon de ID X)»/borrador.
    $propiaTransaccion = $opciones['transaccion'] ?? true;
    wizard_ubicaciones_asegurar_esquema($conn);
    $stmt = $conn->prepare('SELECT * FROM quiz_dinamico WHERE id=?');
    $stmt->bind_param('i', $quizId);
    $stmt->execute();
    $quiz = $stmt->get_result()->fetch_assoc();
    $stmt->close();
    if (!$quiz) throw new RuntimeException('El Wizard a clonar no existe.');

    $copiarFila = static function (mysqli $conn, string $tabla, array $fila, array $omitir, array $sobrescribir): int {
        foreach ($omitir as $c) unset($fila[$c]);
        foreach ($sobrescribir as $c => $v) $fila[$c] = $v;
        $cols = array_keys($fila);
        $sql = 'INSERT INTO `' . $tabla . '` (`' . implode('`,`', $cols) . '`) VALUES (' . implode(',', array_fill(0, count($cols), '?')) . ')';
        $stmt = $conn->prepare($sql);
        $vals = array_values($fila);
        $stmt->bind_param(str_repeat('s', count($vals)), ...$vals);
        $stmt->execute();
        $id = (int) $stmt->insert_id;
        $stmt->close();
        return $id;
    };

    if ($propiaTransaccion) $conn->begin_transaction();
    try {
        $nuevoId = $copiarFila($conn, 'quiz_dinamico', $quiz, ['id', 'created_at', 'updated_at', 'pregunta_inicial_id', 'pregunta_para_que_id', 'operacion_pregunta_id', 'config_definida_at'], [
            'titulo' => mb_substr($opciones['titulo'] ?? ($quiz['titulo'] . ' (clon de ID ' . $quizId . ')'), 0, 180),
            'estado' => $opciones['estado'] ?? 'borrador',
            'version' => 1,
            'clonado_de_id' => $quizId,
        ]);
        $stmt = $conn->prepare('SELECT * FROM quiz_dinamico_preguntas WHERE quiz_id=? AND sesion_id IS NULL ORDER BY orden, id');
        $stmt->bind_param('i', $quizId);
        $stmt->execute();
        $preguntas = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
        $stmt->close();
        $mapa = [];
        foreach ($preguntas as $p) {
            $mapa[(int) $p['id']] = $copiarFila($conn, 'quiz_dinamico_preguntas', $p, ['id', 'siguiente_pregunta_id', 'pregunta_origen_id'], ['quiz_id' => $nuevoId]);
        }
        $upd = $conn->prepare('UPDATE quiz_dinamico_preguntas SET siguiente_pregunta_id=? WHERE id=?');
        foreach ($preguntas as $p) {
            $sig = $p['siguiente_pregunta_id'] !== null ? ($mapa[(int) $p['siguiente_pregunta_id']] ?? null) : null;
            $nid = $mapa[(int) $p['id']];
            $upd->bind_param('ii', $sig, $nid);
            $upd->execute();
        }
        $upd->close();
        // La tarjeta comparativa apunta a preguntas del original: se traducen a las del clon.
        $updCmp = $conn->prepare('UPDATE quiz_dinamico_preguntas SET comparar_json=? WHERE id=?');
        foreach ($preguntas as $p) {
            if (empty($p['comparar_json'])) continue;
            $cmp = wizard_comparar_normalizar((string) $p['comparar_json'], static fn (string $f) => $mapa[(int) $f] ?? null);
            $nid = $mapa[(int) $p['id']];
            $updCmp->bind_param('si', $cmp, $nid);
            $updCmp->execute();
        }
        $updCmp->close();
        foreach ($preguntas as $p) {
            $stmt = $conn->prepare('SELECT * FROM quiz_dinamico_opciones WHERE pregunta_id=? ORDER BY orden, id');
            $pid = (int) $p['id'];
            $stmt->bind_param('i', $pid);
            $stmt->execute();
            foreach ($stmt->get_result()->fetch_all(MYSQLI_ASSOC) as $o) {
                $sig = $o['siguiente_pregunta_id'] !== null ? ($mapa[(int) $o['siguiente_pregunta_id']] ?? null) : null;
                $copiarFila($conn, 'quiz_dinamico_opciones', $o, ['id'], ['pregunta_id' => $mapa[$pid], 'siguiente_pregunta_id' => $sig]);
            }
            $stmt->close();
        }
        $inicial = $quiz['pregunta_inicial_id'] !== null ? ($mapa[(int) $quiz['pregunta_inicial_id']] ?? null) : null;
        $paraQue = $quiz['pregunta_para_que_id'] !== null ? ($mapa[(int) $quiz['pregunta_para_que_id']] ?? null) : null;
        $upd = $conn->prepare('UPDATE quiz_dinamico SET pregunta_inicial_id=?, pregunta_para_que_id=? WHERE id=?');
        $upd->bind_param('iii', $inicial, $paraQue, $nuevoId);
        $upd->execute();
        $upd->close();
        // Pregunta de origen de la operación (3a Actualización): se mapea al clon.
        if (!empty($quiz['operacion_pregunta_id']) && isset($mapa[(int) $quiz['operacion_pregunta_id']])) {
            $origenNuevo = $mapa[(int) $quiz['operacion_pregunta_id']];
            $upd = $conn->prepare('UPDATE quiz_dinamico SET operacion_pregunta_id=? WHERE id=?');
            $upd->bind_param('ii', $origenNuevo, $nuevoId);
            $upd->execute();
            $upd->close();
        }
        $funciones = recurso_funciones_de($conn, 'wizard', $quizId);
        if ($funciones['principal']) recurso_funciones_guardar($conn, 'wizard', $nuevoId, $funciones['principal'], $funciones['secundarias']);
        if ($propiaTransaccion) $conn->commit();
    } catch (Throwable $e) {
        if ($propiaTransaccion) $conn->rollback();
        throw $e;
    }
    return $nuevoId;
}

/** Cursos y eventos con sus lecciones, para el selector de destino. */
function wizard_destinos_disponibles(mysqli $conn): array
{
    $filas = $conn->query("SELECT l.id, l.titulo, l.orden, l.curso_id, l.evento_id, c.titulo AS curso_titulo, e.titulo AS evento_titulo,
            (SELECT CONCAT(q.id, '|', q.titulo) FROM quiz_dinamico_contenidos qc JOIN quiz_dinamico q ON q.id=qc.quiz_id WHERE qc.tipo_contenido='leccion' AND qc.contenido_id=l.id ORDER BY qc.id DESC LIMIT 1) AS vigente
        FROM lecciones l LEFT JOIN cursos c ON c.id=l.curso_id LEFT JOIN eventos e ON e.id=l.evento_id
        ORDER BY (l.curso_id IS NULL), COALESCE(c.titulo, e.titulo), l.orden, l.id")->fetch_all(MYSQLI_ASSOC);
    $grupos = [];
    foreach ($filas as $f) {
        $clave = $f['curso_id'] !== null ? 'curso:' . $f['curso_id'] : 'evento:' . $f['evento_id'];
        if (!isset($grupos[$clave])) {
            $grupos[$clave] = ['clave' => $clave, 'titulo' => ($f['curso_id'] !== null ? 'Curso · ' . $f['curso_titulo'] : 'Evento · ' . $f['evento_titulo']), 'lecciones' => []];
        }
        $vig = null;
        if ($f['vigente']) { [$vid, $vt] = explode('|', $f['vigente'], 2); $vig = ['id' => (int) $vid, 'titulo' => $vt]; }
        $grupos[$clave]['lecciones'][] = ['id' => (int) $f['id'], 'titulo' => $f['titulo'], 'orden' => (int) $f['orden'], 'vigente' => $vig];
    }
    return array_values($grupos);
}
