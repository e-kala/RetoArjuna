<?php
// Quiz dinámico: cuestionario con ramificación real (cualquier opción puede
// apuntar a cualquier otra pregunta del mismo quiz). Distinto del sistema
// `quizzes` (evaluación con puntaje, 1-a-1 con una lección) — este es
// reflexión/acompañamiento repetible, anexable a varios cursos/eventos.
require_once __DIR__ . '/auth.php';

function quiz_dinamico_de_contenido(mysqli $conn, string $tipo, int $contenidoId): array
{
    $stmt = $conn->prepare(
        "SELECT q.* FROM quiz_dinamico_contenidos qc
         JOIN quiz_dinamico q ON q.id = qc.quiz_id
         WHERE qc.tipo_contenido = ? AND qc.contenido_id = ? AND q.estado = 'publicado'
         ORDER BY q.titulo"
    );
    $stmt->bind_param('si', $tipo, $contenidoId);
    $stmt->execute();
    $rows = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
    $stmt->close();
    return $rows;
}

function quiz_dinamico_preguntas(mysqli $conn, int $quizId): array
{
    $stmt = $conn->prepare('SELECT * FROM quiz_dinamico_preguntas WHERE quiz_id = ? ORDER BY orden, id');
    $stmt->bind_param('i', $quizId);
    $stmt->execute();
    $preguntas = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
    $stmt->close();
    if (!$preguntas) return [];

    $ids = array_column($preguntas, 'id');
    $marcadores = implode(',', array_fill(0, count($ids), '?'));
    $stmt = $conn->prepare("SELECT * FROM quiz_dinamico_opciones WHERE pregunta_id IN ($marcadores) ORDER BY orden, id");
    $tipos = str_repeat('i', count($ids));
    $stmt->bind_param($tipos, ...$ids);
    $stmt->execute();
    $opciones = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
    $stmt->close();

    $opcionesPorPregunta = [];
    foreach ($opciones as $op) {
        $opcionesPorPregunta[(int) $op['pregunta_id']][] = $op;
    }
    foreach ($preguntas as &$p) {
        $p['opciones'] = $opcionesPorPregunta[(int) $p['id']] ?? [];
    }
    return $preguntas;
}

// Recorrido DFS con pila de "en curso" para detectar ciclos reales (A->B->A),
// y validación de que cada `siguiente_pregunta_id` apunte a una pregunta que
// exista en este mismo quiz. $preguntas ya debe incluir 'opciones' (ver
// quiz_dinamico_preguntas()). Devuelve null si el grafo es válido, o un
// mensaje describiendo el problema.
function quiz_dinamico_validar_grafo(array $preguntas, ?int $preguntaInicialId): ?string
{
    $idsValidos = array_map(static fn ($p) => (int) $p['id'], $preguntas);
    $idsValidos = array_flip($idsValidos);
    $etiquetas = [];
    foreach ($preguntas as $p) {
        $etiquetas[(int) $p['id']] = mb_strimwidth((string) $p['enunciado'], 0, 40, '…');
    }

    if ($preguntaInicialId !== null && !isset($idsValidos[$preguntaInicialId])) {
        return 'La pregunta inicial seleccionada no existe en este quiz.';
    }

    $siguientes = [];
    foreach ($preguntas as $p) {
        $destinos = [];
        if ($p['tipo'] === 'texto_libre') {
            if ($p['siguiente_pregunta_id'] !== null) {
                $destinos[] = (int) $p['siguiente_pregunta_id'];
            }
        } else {
            foreach ($p['opciones'] as $op) {
                if ($op['siguiente_pregunta_id'] !== null) {
                    $destinos[] = (int) $op['siguiente_pregunta_id'];
                }
            }
        }
        foreach ($destinos as $d) {
            if (!isset($idsValidos[$d])) {
                return 'La pregunta "' . mb_strimwidth((string) $p['enunciado'], 0, 40, '…') . '" tiene un salto a una pregunta que no existe.';
            }
        }
        $siguientes[(int) $p['id']] = $destinos;
    }

    $estado = []; // 0=no visitado, 1=en la pila actual, 2=resuelto sin ciclos
    $pila = [];
    $dfs = function (int $id) use (&$dfs, &$estado, &$siguientes, &$pila, &$etiquetas): ?string {
        $estado[$id] = 1;
        $pila[] = $id;
        foreach ($siguientes[$id] ?? [] as $destino) {
            if (($estado[$destino] ?? 0) === 1) {
                $ciclo = implode(' → ', array_map(static fn ($pid) => $etiquetas[$pid] ?? "#$pid", array_merge($pila, [$destino])));
                return "Se detectó un ciclo infinito entre preguntas: $ciclo.";
            }
            if (($estado[$destino] ?? 0) === 0) {
                $err = $dfs($destino);
                if ($err !== null) return $err;
            }
        }
        array_pop($pila);
        $estado[$id] = 2;
        return null;
    };

    foreach (array_keys($siguientes) as $id) {
        if (($estado[$id] ?? 0) === 0) {
            $err = $dfs($id);
            if ($err !== null) return $err;
        }
    }
    return null;
}

function quiz_dinamico_iniciar_sesion(mysqli $conn, int $usuarioId, int $quizId): int
{
    $stmt = $conn->prepare('SELECT pregunta_inicial_id FROM quiz_dinamico WHERE id = ?');
    $stmt->bind_param('i', $quizId);
    $stmt->execute();
    $preguntaInicial = $stmt->get_result()->fetch_assoc()['pregunta_inicial_id'] ?? null;
    $stmt->close();

    $stmt = $conn->prepare("INSERT INTO quiz_dinamico_sesiones (usuario_id, quiz_id, pregunta_actual_id, estado, iniciada_at) VALUES (?, ?, ?, 'en_progreso', NOW())");
    $stmt->bind_param('iii', $usuarioId, $quizId, $preguntaInicial);
    $stmt->execute();
    $sesionId = $stmt->insert_id;
    $stmt->close();
    return $sesionId;
}

// Registra la respuesta de la pregunta actual de la sesión, avanza
// pregunta_actual_id a la siguiente (según la opción elegida, o el
// siguiente_pregunta_id de la propia pregunta si es texto_libre), y marca la
// sesión como completada cuando no hay siguiente. Devuelve el id de la
// siguiente pregunta o null si el quiz terminó.
function quiz_dinamico_responder(mysqli $conn, int $sesionId, int $preguntaId, ?int $opcionId, ?string $texto): ?int
{
    $stmt = $conn->prepare('INSERT INTO quiz_dinamico_respuestas (sesion_id, pregunta_id, opcion_id, texto_respuesta) VALUES (?, ?, ?, ?)');
    $stmt->bind_param('iiis', $sesionId, $preguntaId, $opcionId, $texto);
    $stmt->execute();
    $stmt->close();

    $siguienteId = null;
    if ($opcionId !== null) {
        $stmt = $conn->prepare('SELECT siguiente_pregunta_id FROM quiz_dinamico_opciones WHERE id = ? AND pregunta_id = ?');
        $stmt->bind_param('ii', $opcionId, $preguntaId);
        $stmt->execute();
        $siguienteId = $stmt->get_result()->fetch_assoc()['siguiente_pregunta_id'] ?? null;
        $stmt->close();
    } else {
        $stmt = $conn->prepare('SELECT siguiente_pregunta_id FROM quiz_dinamico_preguntas WHERE id = ?');
        $stmt->bind_param('i', $preguntaId);
        $stmt->execute();
        $siguienteId = $stmt->get_result()->fetch_assoc()['siguiente_pregunta_id'] ?? null;
        $stmt->close();
    }
    $siguienteId = $siguienteId !== null ? (int) $siguienteId : null;

    if ($siguienteId === null) {
        $stmt = $conn->prepare("UPDATE quiz_dinamico_sesiones SET pregunta_actual_id = NULL, estado = 'completada', completada_at = NOW() WHERE id = ?");
        $stmt->bind_param('i', $sesionId);
    } else {
        $stmt = $conn->prepare('UPDATE quiz_dinamico_sesiones SET pregunta_actual_id = ? WHERE id = ?');
        $stmt->bind_param('ii', $siguienteId, $sesionId);
    }
    $stmt->execute();
    $stmt->close();

    return $siguienteId;
}

function quiz_dinamico_sesiones_usuario(mysqli $conn, int $usuarioId, int $limite = 10): array
{
    $stmt = $conn->prepare(
        "SELECT s.id, s.estado, s.iniciada_at, s.completada_at, q.titulo AS quiz_titulo
         FROM quiz_dinamico_sesiones s JOIN quiz_dinamico q ON q.id = s.quiz_id
         WHERE s.usuario_id = ? ORDER BY s.iniciada_at DESC LIMIT ?"
    );
    $stmt->bind_param('ii', $usuarioId, $limite);
    $stmt->execute();
    $rows = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
    $stmt->close();
    return $rows;
}

function quiz_dinamico_sesion_detalle(mysqli $conn, int $sesionId, int $usuarioId): array
{
    $stmt = $conn->prepare('SELECT s.*, q.titulo AS quiz_titulo FROM quiz_dinamico_sesiones s JOIN quiz_dinamico q ON q.id = s.quiz_id WHERE s.id = ? AND s.usuario_id = ?');
    $stmt->bind_param('ii', $sesionId, $usuarioId);
    $stmt->execute();
    $sesion = $stmt->get_result()->fetch_assoc();
    $stmt->close();
    if (!$sesion) return [];

    $stmt = $conn->prepare(
        "SELECT r.id, r.texto_respuesta, p.enunciado AS pregunta_enunciado, o.texto AS opcion_texto
         FROM quiz_dinamico_respuestas r
         JOIN quiz_dinamico_preguntas p ON p.id = r.pregunta_id
         LEFT JOIN quiz_dinamico_opciones o ON o.id = r.opcion_id
         WHERE r.sesion_id = ? ORDER BY r.id"
    );
    $stmt->bind_param('i', $sesionId);
    $stmt->execute();
    $respuestas = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
    $stmt->close();

    $sesion['respuestas'] = $respuestas;
    return $sesion;
}

// Un quiz con al menos una sesión de un usuario real ya no puede tener su
// estructura de preguntas/opciones editada (el guardado hace DELETE+reinsert
// total, que dejaría huérfanas las respuestas históricas vía CASCADE) — solo
// título/descripción/estado permanecen editables desde ese punto.
function quiz_dinamico_tiene_sesiones(mysqli $conn, int $quizId): bool
{
    $stmt = $conn->prepare('SELECT 1 FROM quiz_dinamico_sesiones WHERE quiz_id = ? LIMIT 1');
    $stmt->bind_param('i', $quizId);
    $stmt->execute();
    $existe = (bool) $stmt->get_result()->fetch_row();
    $stmt->close();
    return $existe;
}
