<?php
// Recorrido del Wizard: narración con silencios, pausa por cansancio,
// salida directa y destinos que la IA puede proponer. No escribe nada.

/** Parte el texto en frases y silencios. El marcador de pausa no se pronuncia. */
function wizard_narracion_segmentos(string $texto): array
{
    $texto = str_replace(["\r\n", "\r"], "\n", $texto);
    $partes = preg_split('/\[\s*pausa(?:\s+de)?\s+(\d{1,2})\s*(?:s|segundos?)?\s*\]/iu', $texto, -1, PREG_SPLIT_DELIM_CAPTURE);
    if (!is_array($partes)) return [];
    $segmentos = [];
    $pendiente = '';
    foreach ($partes as $i => $parte) {
        if ($i % 2 === 1) {
            $dicho = trim($pendiente);
            $pausa = max(1, min(30, (int) $parte));
            $pendiente = '';
            if ($dicho !== '') {
                $segmentos[] = ['texto' => $dicho, 'pausa_despues' => $pausa];
            } elseif ($segmentos) {
                $segmentos[count($segmentos) - 1]['pausa_despues'] += $pausa;
            }
            continue;
        }
        $pendiente .= $parte;
    }
    $resto = trim($pendiente);
    if ($resto !== '') $segmentos[] = ['texto' => $resto, 'pausa_despues' => 0];
    return $segmentos;
}

function wizard_respuesta_es_salir(?string $texto): bool
{
    $t = mb_strtolower(trim((string) $texto));
    $t = preg_replace('/[.!¡¿?…]+$/u', '', $t) ?? $t;
    return in_array($t, ['guardar y salir', 'salir y guardar', 'salir'], true);
}

/**
 * W05: «quiero terminar» es ambiguo (¿salir por hoy, saltar la pregunta o
 * cerrar el Wizard?). No cierra nada: se aclara el alcance. «paso» es omitir y
 * «guardar y salir» es pausar; ninguno de los dos entra aquí.
 */
function wizard_respuesta_pide_terminar(?string $texto): bool
{
    $t = mb_strtolower(trim((string) $texto));
    $t = preg_replace('/[.!¡¿?…]+$/u', '', $t) ?? $t;
    if ($t === '' || mb_strlen($t) > 60 || wizard_respuesta_es_salir($t)) return false;
    return (bool) preg_match('/^(?:ya\s+)?(?:quiero|quisiera|me\s+gustaría|puedo)?\s*(?:terminar|acabar|parar|dejarlo|dejar\s+esto)(?:\s+(?:ya|aquí|aqui|por\s+hoy|el\s+wizard|esto))?$|^(?:ya\s+)?no\s+quiero\s+seguir$|^terminar$/u', $t);
}

/** Cansancio o malestar físico. Una negación («no estoy cansado») no cuenta. */
function wizard_respuesta_pide_pausa(?string $texto): bool
{
    $t = mb_strtolower(trim((string) $texto));
    if ($t === '' || wizard_respuesta_es_salir($t)) return false;
    if (preg_match('/\bno\s+(?:estoy|me\s+siento|tengo|ando)\s+(?:muy\s+|tan\s+|nada\s+)?(?:cansad|agotad)/u', $t)) return false;
    if (preg_match('/\bno\s+tengo\s+sueño/u', $t)) return false;
    if (preg_match('/\b(cansad[oa]s?|agotad[oa]s?|somnolient|no puedo más|malestar|me siento mal)\b/u', $t)) return true;
    return (bool) preg_match('/\b(?:tengo|con|mucho|tanto)\s+sueño\b/u', $t);
}

function wizard_pausa_hash(string $texto): string
{
    return hash('sha256', mb_strtolower(trim($texto)));
}

/**
 * Preguntas posteriores que se pueden saltar. Un bloque protegido no es destino
 * y tampoco se puede saltar por encima de él.
 */
function wizard_destinos_permitidos(mysqli $conn, int $quizId, int $preguntaId, ?int $opcionId): array
{
    $actual = quiz_dinamico_siguiente_predefinida($conn, $preguntaId, $opcionId);
    if (!$actual) return [];
    $stmt = $conn->prepare('SELECT id, siguiente_pregunta_id, permite_cubierto, bloque_protegido FROM quiz_dinamico_preguntas WHERE quiz_id=? AND sesion_id IS NULL');
    $stmt->bind_param('i', $quizId);
    $stmt->execute();
    $porId = [];
    foreach ($stmt->get_result()->fetch_all(MYSQLI_ASSOC) as $fila) $porId[(int) $fila['id']] = $fila;
    $stmt->close();

    $permitidos = [];
    $bloqueo = false;
    $vistos = [];
    for ($i = 0; $i < 12 && $actual && isset($porId[$actual]) && !isset($vistos[$actual]); $i++) {
        $vistos[$actual] = true;
        $nodo = $porId[$actual];
        $protegido = (int) ($nodo['bloque_protegido'] ?? 0) === 1;
        if (!$bloqueo && !$protegido && (int) ($nodo['permite_cubierto'] ?? 0) === 1) $permitidos[] = $actual;
        if ($protegido) $bloqueo = true;
        $actual = (int) ($nodo['siguiente_pregunta_id'] ?? 0);
    }
    return $permitidos;
}

/** ¿Queda una etapa obligatoria (bloque protegido) en la ruta desde $desdeId? Entonces la IA no puede terminar antes. */
function wizard_quedan_obligatorias(mysqli $conn, int $quizId, ?int $desdeId): bool
{
    if (!$desdeId) return false;
    $stmt = $conn->prepare('SELECT id, siguiente_pregunta_id, bloque_protegido, etapa_terminal FROM quiz_dinamico_preguntas WHERE quiz_id=? AND sesion_id IS NULL');
    $stmt->bind_param('i', $quizId);
    $stmt->execute();
    $porId = [];
    foreach ($stmt->get_result()->fetch_all(MYSQLI_ASSOC) as $fila) $porId[(int) $fila['id']] = $fila;
    $stmt->close();
    $actual = $desdeId;
    $vistos = [];
    while ($actual && isset($porId[$actual]) && !isset($vistos[$actual])) {
        $vistos[$actual] = true;
        if ((int) $porId[$actual]['bloque_protegido'] === 1) return true;
        if ((int) $porId[$actual]['etapa_terminal'] === 1) return false;
        $actual = (int) ($porId[$actual]['siguiente_pregunta_id'] ?? 0);
    }
    return false;
}

/** Turnos ya respondidos, para mostrarlos como conversación. */
function wizard_historial_chat(mysqli $conn, int $sesionId, int $usuarioId): array
{
    $detalle = quiz_dinamico_sesion_detalle($conn, $sesionId, $usuarioId);
    $chat = [];
    foreach ($detalle['respuestas'] ?? [] as $r) {
        if ((int) ($r['omitida'] ?? 0) === 1) continue;
        $dicho = trim((string) (($r['texto_respuesta'] ?? '') ?: ($r['opcion_texto'] ?? '')));
        $pregunta = trim((string) ($r['pregunta_enunciado'] ?? ''));
        // W03: la bienvenida/introducción (bloque informativo) no tiene respuesta,
        // pero se conserva en el historial para que nunca desaparezca.
        $informativa = (int) ($r['solo_informativa'] ?? 0) === 1;
        if ($pregunta === '' || ($dicho === '' && !$informativa)) continue;
        $chat[] = ['rol' => 'arjuna', 'texto' => $pregunta] + ($informativa ? ['informativa' => true] : []);
        if ($dicho !== '') $chat[] = ['rol' => 'tu', 'texto' => $dicho];
    }
    if ($chat) $chat[0]['bienvenida'] = true;
    return $chat;
}

/** Destinos que el modelo puede nombrar, con el objetivo que el admin escribió. */
function wizard_bloques_proponibles(mysqli $conn, int $quizId, int $preguntaId, ?int $opcionId): array
{
    $ids = wizard_destinos_permitidos($conn, $quizId, $preguntaId, $opcionId);
    if (!$ids) return [];
    $lista = implode(',', array_map('intval', $ids));
    $filas = $conn->query("SELECT id, enunciado, objetivo_bloque, criterio_avance FROM quiz_dinamico_preguntas WHERE id IN ($lista)")->fetch_all(MYSQLI_ASSOC);
    $porId = [];
    foreach ($filas as $fila) $porId[(int) $fila['id']] = $fila;
    $salida = [];
    foreach ($ids as $id) {
        if (!isset($porId[$id])) continue;
        $salida[] = [
            'id' => $id,
            'enunciado' => (string) $porId[$id]['enunciado'],
            'objetivo' => (string) ($porId[$id]['objetivo_bloque'] ?? ''),
            'criterio' => (string) ($porId[$id]['criterio_avance'] ?? ''),
        ];
    }
    return $salida;
}

/** Texto breve para quien regresa. Sale de las respuestas guardadas, sin otra llamada a la IA. */
function wizard_retoma_texto(array $respuestas): string
{
    $ultima = null;
    foreach ($respuestas as $r) {
        if ((int) ($r['omitida'] ?? 0) === 1) continue;
        $dicho = trim((string) (($r['texto_respuesta'] ?? '') ?: ($r['opcion_texto'] ?? '')));
        if ($dicho === '') continue;
        $ultima = [
            'pregunta' => trim((string) ($r['pregunta_enunciado'] ?? '')),
            'respuesta' => mb_strimwidth($dicho, 0, 180, '…'),
        ];
    }
    if (!$ultima || $ultima['pregunta'] === '') return '';
    return 'Estábamos en: ' . $ultima['pregunta'] . '. Mencionaste: «' . $ultima['respuesta'] . '». En ese momento pausaste el recorrido.';
}
