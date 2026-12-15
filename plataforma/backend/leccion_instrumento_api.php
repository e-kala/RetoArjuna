<?php
// Endpoint del estudiante para el instrumento interactivo de una lección.
// Acciones: estado | guardar (direccion: guardar|avanzar|anterior|ir) | editar | nuevo | mi_proceso.
// «ir» (modo presentación) mueve a la página que marca el audio/video.
// Cada acción revalida sesión, CSRF, acceso a la lección y las reglas de cada
// campo; el cliente nunca decide qué página sigue ni si una respuesta es válida.
require_once __DIR__ . '/auth.php';
require_once __DIR__ . '/leccion_instrumento.php';
header('Content-Type: application/json');
requerir_csrf_json();

function leccion_instrumento_responder(array $datos, int $codigo = 200): void
{
    http_response_code($codigo);
    echo json_encode($datos, JSON_UNESCAPED_UNICODE);
    exit;
}

if (!is_logged_in() || empty($_SESSION['usuario_perfil_id'])) {
    leccion_instrumento_responder(['success' => false, 'message' => 'Debes iniciar sesión para continuar.'], 401);
}

$usuarioSesion = current_user() ?? [];
$usuarioId = (int) $_SESSION['usuario_perfil_id'];
$usuario = ['id' => $usuarioId, 'rol' => (string) ($usuarioSesion['rol'] ?? '')];
$leccionId = (int) ($_POST['leccion_id'] ?? 0);
$accion = (string) ($_POST['accion'] ?? 'estado');
$revisionSolicitada = isset($_POST['revision_cambio']);

if ($leccionId <= 0 || !leccion_instrumento_usuario_puede($conn, $leccionId, $usuario, !$revisionSolicitada)) {
    leccion_instrumento_responder(['success' => false, 'message' => 'No tienes acceso a este instrumento.'], 403);
}

$instrumento = leccion_instrumento_obtener_por_leccion($conn, $leccionId);
if (!$instrumento || !$instrumento['activo']) {
    leccion_instrumento_responder(['success' => false, 'message' => 'Este instrumento no está disponible.'], 404);
}
$documento = $instrumento['documento'];

try {
    if ($revisionSolicitada) {
        $procesoId = (int) $_POST['revision_cambio'];
        $revision = $procesoId > 0 ? leccion_instrumento_revision_para_que($conn, $instrumento, $usuarioId, $procesoId) : null;
        if (!$revision) {
            leccion_instrumento_responder(['success' => false, 'message' => 'El paso del para qué no está disponible para este cambio.'], 404);
        }

        if ($accion === 'guardar') {
            $pagina = $revision['documento']['paginas'][$revision['indice']];
            $clave = $revision['campo'];
            $entrada = json_decode((string) ($_POST['valores'] ?? ''), true);
            if (($_POST['direccion'] ?? '') !== 'guardar' || ($_POST['pagina_key'] ?? '') !== $pagina['key']
                || !is_array($entrada) || !array_key_exists($clave, $entrada) || !is_string($entrada[$clave])) {
                leccion_instrumento_responder(['success' => false, 'message' => 'La pregunta cambió. Abre de nuevo el Wizard.'], 409);
            }
            $pagina['campos'] = array_values(array_filter($pagina['campos'], static fn($campo) => $campo['key'] === $clave));
            [$limpios, $errores] = leccion_instrumento_validar_pagina($pagina, [$clave => $entrada[$clave]], $revision['valores'], true);
            if ($errores) {
                leccion_instrumento_responder(['success' => false, 'message' => 'Revisa el campo marcado.', 'errores' => $errores], 422);
            }
            $paraQue = (string) $limpios[$clave];
            if (trim($paraQue) === '' || mb_strlen($paraQue) > 2000) {
                leccion_instrumento_responder(['success' => false, 'message' => 'Escribe un para qué de 1 a 2000 caracteres.'], 422);
            }
            if (($_POST['para_que_confirmado'] ?? '') !== $paraQue) {
                if (!isset($_POST['para_que_confirmado'])) {
                    leccion_instrumento_responder(['success' => false, 'message' => 'Vuelve a abrir el Wizard para confirmar tu para qué.'], 409);
                }
                leccion_instrumento_responder(['success' => true, 'confirmar_para_que' => $paraQue]);
            }
            wizard_procesos_asegurar_esquema($conn);
            $conn->begin_transaction();
            try {
                wizard_procesos_confirmar_para_que($conn, $procesoId, $usuarioId, $paraQue, $documento['titulo'], null, $leccionId);
                $conn->commit();
            } catch (Throwable $e) {
                $conn->rollback();
                throw $e;
            }
            $revision = leccion_instrumento_revision_para_que($conn, $instrumento, $usuarioId, $procesoId);
            if (!$revision) leccion_instrumento_responder(['success' => false, 'message' => 'El paso del para qué no está disponible para este cambio.'], 409);
        } elseif ($accion !== 'estado') {
            leccion_instrumento_responder(['success' => false, 'message' => 'Acción no disponible en esta revisión.'], 400);
        }

        $respuesta = leccion_instrumento_estado_para_cliente($conn, $instrumento, $usuarioId, $revision);
        $respuesta['revision_cambio'] = leccion_instrumento_mp_cliente($revision['proceso']);
        leccion_instrumento_responder($respuesta);
    }

    if ($accion === 'estado') {
        leccion_instrumento_responder(leccion_instrumento_estado_para_cliente($conn, $instrumento, $usuarioId));
    }

    // Audio de un tramo del guion del narrador (voz de Asistente Arjuna, con caché en disco).
    if ($accion === 'narracion') {
        $sincronia = $documento['sincronia'] ?? null;
        if (!$sincronia || ($sincronia['fuente'] ?? '') !== 'narrador') {
            leccion_instrumento_responder(['success' => false, 'message' => 'Este instrumento no tiene narrador.'], 400);
        }
        $guion = leccion_instrumento_guion_parsear((string) $sincronia['guion'], $documento['paginas']);
        $n = (int) ($_POST['n'] ?? -1);
        if (!isset($guion['voces'][$n])) {
            leccion_instrumento_responder(['success' => false, 'message' => 'Ese tramo de la narración no existe.'], 404);
        }
        // El estudiante solo reproduce lo que el admin ya generó y quedó guardado
        // (backend/narracion_voz.php); nunca dispara la generación con IA.
        require_once __DIR__ . '/narracion_voz.php';
        $estado = narracion_voz_estado($conn, [$guion['voces'][$n]])[0];
        if (!$estado['listo']) {
            leccion_instrumento_responder(['success' => false, 'pendiente' => true, 'message' => 'Esta parte de la narración todavía no está lista.'], 404);
        }
        leccion_instrumento_responder(['success' => true, 'url' => $estado['url']]);
    }

    if ($accion === 'editar') {
        $primera = $documento['paginas'][0]['key'];
        $valores = leccion_instrumento_valores_usuario($conn, $instrumento['id'], $usuarioId);
        $visibles = leccion_instrumento_paginas_visibles($documento, $valores);
        $paginaInicial = $documento['paginas'][$visibles[0]]['key'] ?? $primera;
        leccion_instrumento_guardar_estado($conn, $instrumento['id'], $usuarioId, $paginaInicial, false);
        leccion_instrumento_responder(leccion_instrumento_estado_para_cliente($conn, $instrumento, $usuarioId));
    }

    // Cambio activo de Mi Proceso: elegir otro o registrar uno nuevo sin salir del instrumento.
    if ($accion === 'elegir_cambio' || $accion === 'crear_cambio' || $accion === 'elegir_accion') {
        if (!leccion_instrumento_usa_cambio_activo($documento)) {
            leccion_instrumento_responder(['success' => false, 'message' => 'Este instrumento no usa Mi Proceso.'], 400);
        }
        $paginaKey = (string) ($_POST['pagina_key'] ?? '');
        if (!in_array($paginaKey, array_column($documento['paginas'], 'key'), true)) $paginaKey = $documento['paginas'][0]['key'];
        try {
            if ($accion === 'elegir_accion') {
                leccion_instrumento_elegir_accion($conn, $instrumento, $usuarioId, (int) ($_POST['accion_id'] ?? 0), $paginaKey);
            } elseif ($accion === 'elegir_cambio') {
                leccion_instrumento_elegir_cambio($conn, $instrumento, $usuarioId, (int) ($_POST['proceso_id'] ?? 0), $paginaKey);
            } else {
                $opcion = trim((string) ($_POST['area_opcion'] ?? ''));
                if ($opcion !== '__otra' && !in_array($opcion, wizard_procesos_opciones('areas'), true)) {
                    throw new RuntimeException('Elige un área de la lista o escribe una propia en «Otra».');
                }
                $area = $opcion === '__otra' ? (string) ($_POST['area_otra'] ?? '') : $opcion;
                leccion_instrumento_crear_cambio($conn, $instrumento, $usuarioId, $area, (string) ($_POST['cambio'] ?? ''), $paginaKey);
            }
        } catch (RuntimeException $e) {
            if ($e instanceof mysqli_sql_exception) throw $e;
            leccion_instrumento_responder(['success' => false, 'message' => $e->getMessage()], 422);
        }
        leccion_instrumento_responder(leccion_instrumento_estado_para_cliente($conn, $instrumento, $usuarioId));
    }

    if ($accion === 'nuevo') {
        $estado = leccion_instrumento_estado_usuario($conn, $instrumento['id'], $usuarioId);
        if (!$estado || $estado['completado_at'] === null) {
            leccion_instrumento_responder(['success' => false, 'message' => 'Termina este instrumento antes de empezar uno nuevo.'], 409);
        }
        if (($_POST['confirmar'] ?? '') !== '1') {
            leccion_instrumento_responder(['success' => false, 'message' => 'Confirma antes de empezar uno nuevo.'], 400);
        }
        leccion_instrumento_reiniciar($conn, $instrumento, $usuarioId);
        leccion_instrumento_responder(leccion_instrumento_estado_para_cliente($conn, $instrumento, $usuarioId));
    }

    if ($accion === 'mi_proceso') {
        $estado = leccion_instrumento_estado_usuario($conn, $instrumento['id'], $usuarioId);
        if (!$estado || $estado['completado_at'] === null) {
            leccion_instrumento_responder(['success' => false, 'message' => 'Termina el instrumento antes de agregarlo a Mi proceso.'], 409);
        }
        if (empty($documento['mi_proceso'])) {
            leccion_instrumento_responder(['success' => false, 'message' => 'Este instrumento no se conecta con Mi proceso.'], 409);
        }
        if (empty($estado['mi_proceso_at'])) {
            if (($_POST['confirmar'] ?? '') !== '1') {
                leccion_instrumento_responder(['success' => false, 'message' => 'Confirma antes de agregarlo a Mi proceso.'], 400);
            }
            leccion_instrumento_agregar_a_mi_proceso($conn, $instrumento, $usuarioId);
        }
        leccion_instrumento_responder(leccion_instrumento_estado_para_cliente($conn, $instrumento, $usuarioId));
    }

    if ($accion === 'guardar') {
        $estadoInstrumento = leccion_instrumento_estado_usuario($conn, $instrumento['id'], $usuarioId);
        if (!empty($estadoInstrumento['completado_at'])) {
            leccion_instrumento_responder(['success' => false, 'message' => 'Abre la opción Editar para continuar un instrumento completado.'], 409);
        }
        $direccion = (string) ($_POST['direccion'] ?? 'guardar');
        if (!in_array($direccion, ['guardar', 'avanzar', 'anterior', 'ir'], true)) {
            leccion_instrumento_responder(['success' => false, 'message' => 'Acción no válida.'], 400);
        }
        // «ir»: el audio/video del modo presentación llegó a otra página.
        $indiceDestino = null;
        if ($direccion === 'ir') {
            if (empty($documento['sincronia'])) {
                leccion_instrumento_responder(['success' => false, 'message' => 'Acción no válida.'], 400);
            }
            $claveDestino = (string) ($_POST['destino_key'] ?? '');
            foreach ($documento['paginas'] as $indice => $paginaDestino) {
                if ($paginaDestino['key'] === $claveDestino) { $indiceDestino = $indice; break; }
            }
            if ($indiceDestino === null) {
                leccion_instrumento_responder(['success' => false, 'message' => 'La página cambió. Se recargó tu progreso.', 'recargar' => true], 409);
            }
        }
        $valoresActuales = leccion_instrumento_valores_usuario($conn, $instrumento['id'], $usuarioId);
        $visiblesAntes = leccion_instrumento_paginas_visibles($documento, $valoresActuales);

        // Página sobre la que se responde: debe existir y estar visible ahora mismo.
        $claveActual = (string) ($_POST['pagina_key'] ?? '');
        $indiceActual = null;
        foreach ($documento['paginas'] as $indice => $pagina) {
            if ($pagina['key'] === $claveActual) { $indiceActual = $indice; break; }
        }
        if ($indiceActual === null || !in_array($indiceActual, $visiblesAntes, true)) {
            leccion_instrumento_responder(['success' => false, 'message' => 'La página cambió. Se recargó tu progreso.', 'recargar' => true], 409);
        }
        $pagina = $documento['paginas'][$indiceActual];

        $entrada = json_decode((string) ($_POST['valores'] ?? '{}'), true);
        if (!is_array($entrada)) $entrada = [];
        $clavesPagina = array_column($pagina['campos'], 'key');
        $entrada = array_intersect_key($entrada, array_flip($clavesPagina));

        // Al retroceder no se exigen requeridos: solo se guarda lo que haya.
        // Con «ir» hacia adelante sí se exigen, pero antes se guarda lo escrito
        // (el audio se pausa y el estudiante no pierde nada).
        $exigir = $direccion === 'avanzar' || ($direccion === 'ir' && $indiceDestino > $indiceActual);
        [$limpios, $errores] = leccion_instrumento_validar_pagina($pagina, $entrada, $valoresActuales, $direccion === 'ir' ? false : $exigir);
        if (!$errores && $direccion === 'ir' && $exigir) {
            [, $erroresRequeridos] = leccion_instrumento_validar_pagina($pagina, $entrada, $valoresActuales, true);
        }
        // La respuesta es un borrador del cambio hasta la confirmación al finalizar.
        $destinosParaQue = [];
        foreach ($pagina['campos'] as $campoPagina) {
            if (($campoPagina['mi_proceso_destino'] ?? '') === 'para_que' && array_key_exists($campoPagina['key'], $limpios)) {
                $destinosParaQue[$campoPagina['key']] = $limpios[$campoPagina['key']];
            }
        }
        $mpContexto = leccion_instrumento_mp_contexto($conn, $instrumento, $usuarioId, $estadoInstrumento);
        $cambioActivo = $mpContexto['activo'];
        $paraQue = trim((string) ($mpContexto['borrador_para_que'] ?? ''));
        $procesoId = (int) ($cambioActivo['id'] ?? 0);
        if ($destinosParaQue) {
            if (!$cambioActivo) {
                foreach ($destinosParaQue as $campoKey => $valor) {
                    if (!leccion_instrumento_valor_vacio($valor)) $errores[$campoKey] = 'Primero elige o registra el cambio con el que trabajas.';
                }
            } elseif ((int) ($_POST['proceso_en_edicion'] ?? 0) !== $procesoId) {
                leccion_instrumento_responder(['success' => false, 'message' => 'El cambio activo cambió. Vuelve a abrir el Wizard antes de guardar.'], 409);
            }
        }
        if ($errores) {
            leccion_instrumento_responder(['success' => false, 'message' => 'Revisa los campos marcados.', 'errores' => $errores], 422);
        }
        if ($cambioActivo && $destinosParaQue) {
            $paraQue = '';
            foreach ($destinosParaQue as $valor) if (!leccion_instrumento_valor_vacio($valor)) $paraQue = mb_substr(trim((string) $valor), 0, 2000);
            $stmt = $conn->prepare('INSERT INTO leccion_instrumento_estado(instrumento_id,usuario_id,pagina_key,borrador_para_que,borrador_para_que_proceso_id,proceso_activo_id)
                VALUES (?,?,?,?,?,?) ON DUPLICATE KEY UPDATE borrador_para_que=VALUES(borrador_para_que), borrador_para_que_proceso_id=VALUES(borrador_para_que_proceso_id)');
            $stmt->bind_param('iissii', $instrumento['id'], $usuarioId, $claveActual, $paraQue, $procesoId, $procesoId);
            $stmt->execute();
            $stmt->close();
        }

        foreach ($limpios as $campoKey => $valor) {
            if ($valor === null) {
                $stmt = $conn->prepare('DELETE FROM leccion_instrumento_respuestas WHERE instrumento_id = ? AND usuario_id = ? AND campo_key = ?');
                $stmt->bind_param('iis', $instrumento['id'], $usuarioId, $campoKey);
            } else {
                $json = json_encode($valor, JSON_UNESCAPED_UNICODE);
                $stmt = $conn->prepare('INSERT INTO leccion_instrumento_respuestas (instrumento_id, usuario_id, campo_key, valor_json) VALUES (?, ?, ?, ?)
                    ON DUPLICATE KEY UPDATE valor_json = VALUES(valor_json)');
                $stmt->bind_param('iiss', $instrumento['id'], $usuarioId, $campoKey, $json);
            }
            $stmt->execute();
            $stmt->close();
        }
        $valoresNuevos = $valoresActuales;
        foreach ($limpios as $campoKey => $valor) {
            if ($valor === null) unset($valoresNuevos[$campoKey]); else $valoresNuevos[$campoKey] = $valor;
        }

        if ($direccion === 'ir') {
            if (!empty($erroresRequeridos)) {
                leccion_instrumento_guardar_estado($conn, $instrumento['id'], $usuarioId, $pagina['key'], false);
                leccion_instrumento_responder(['success' => false, 'message' => 'Faltan respuestas obligatorias.', 'errores' => $erroresRequeridos, 'detenido' => true], 422);
            }
            [$indiceFinal, $detenido] = leccion_instrumento_destino_por_tiempo($documento, $valoresNuevos, $indiceActual, $indiceDestino);
            leccion_instrumento_guardar_estado($conn, $instrumento['id'], $usuarioId, $documento['paginas'][$indiceFinal]['key'], false);
            $respuesta = leccion_instrumento_estado_para_cliente($conn, $instrumento, $usuarioId);
            $respuesta['detenido_en'] = $detenido ? $documento['paginas'][$indiceFinal]['key'] : null;
            leccion_instrumento_responder($respuesta);
        } elseif ($direccion === 'guardar') {
            leccion_instrumento_guardar_estado($conn, $instrumento['id'], $usuarioId, $pagina['key'], false);
        } elseif ($direccion === 'anterior') {
            $anteriores = array_values(array_filter($visiblesAntes, static fn($i) => $i < $indiceActual));
            $destino = $anteriores ? $documento['paginas'][end($anteriores)]['key'] : $pagina['key'];
            leccion_instrumento_guardar_estado($conn, $instrumento['id'], $usuarioId, $destino, false);
        } else {
            $visiblesDespues = leccion_instrumento_paginas_visibles($documento, $valoresNuevos);
            $siguientes = array_values(array_filter($visiblesDespues, static fn($i) => $i > $indiceActual));
            if ($siguientes) {
                leccion_instrumento_guardar_estado($conn, $instrumento['id'], $usuarioId, $documento['paginas'][$siguientes[0]]['key'], false);
            } elseif ($paraQue !== '' && $procesoId) {
                if (($_POST['para_que_confirmado'] ?? '') !== $paraQue || (int) ($_POST['proceso_en_edicion'] ?? 0) !== $procesoId) {
                    leccion_instrumento_responder(['success' => true, 'confirmar_para_que' => $paraQue]);
                }
                wizard_procesos_asegurar_esquema($conn);
                $conn->begin_transaction();
                try {
                    $bloqueo = $conn->prepare('SELECT completado_at,borrador_para_que_proceso_id,borrador_para_que,proceso_activo_id
                        FROM leccion_instrumento_estado WHERE instrumento_id=? AND usuario_id=? FOR UPDATE');
                    $bloqueo->bind_param('ii', $instrumento['id'], $usuarioId);
                    $bloqueo->execute();
                    $actual = $bloqueo->get_result()->fetch_assoc();
                    $bloqueo->close();
                    if (!$actual || $actual['completado_at'] || (int) $actual['borrador_para_que_proceso_id'] !== $procesoId
                        || ((int) $actual['proceso_activo_id'] > 0 && (int) $actual['proceso_activo_id'] !== $procesoId)
                        || $actual['borrador_para_que'] !== $paraQue) {
                        throw new DomainException('El borrador cambió. Abre el Wizard de nuevo para revisar tu para qué.');
                    }
                    wizard_procesos_confirmar_para_que($conn, $procesoId, $usuarioId, $paraQue, $documento['titulo'], null, $leccionId);
                    leccion_instrumento_guardar_estado($conn, $instrumento['id'], $usuarioId, $pagina['key'], true);
                    $stmt = $conn->prepare('UPDATE leccion_instrumento_estado SET borrador_para_que=NULL,borrador_para_que_proceso_id=NULL WHERE instrumento_id=? AND usuario_id=?');
                    $stmt->bind_param('ii', $instrumento['id'], $usuarioId);
                    $stmt->execute();
                    $stmt->close();
                    $conn->commit();
                } catch (Throwable $e) {
                    $conn->rollback();
                    throw $e;
                }
            } else {
                leccion_instrumento_guardar_estado($conn, $instrumento['id'], $usuarioId, $pagina['key'], true);
            }
        }
        leccion_instrumento_responder(leccion_instrumento_estado_para_cliente($conn, $instrumento, $usuarioId));
    }

    leccion_instrumento_responder(['success' => false, 'message' => 'Acción no válida.'], 400);
} catch (DomainException $e) {
    leccion_instrumento_responder(['success' => false, 'message' => $e->getMessage()], 409);
} catch (Throwable $e) {
    error_log('[LeccionInstrumento] ' . $e->getMessage());
    leccion_instrumento_responder(['success' => false, 'message' => 'No se pudo guardar. Intenta de nuevo.'], 500);
}
