<?php
// Registro transversal de procesos de cambio. Las respuestas del Wizard siguen
// siendo la fuente original; estas tablas ofrecen una vista estructurada,
// editable e historica para reutilizarla entre cursos.

function wizard_procesos_asegurar_esquema(mysqli $conn): void
{
    static $preparado = false;
    if ($preparado) return;

    $sentencias = [
        "CREATE TABLE IF NOT EXISTS usuario_wizard_procesos (
          id INT UNSIGNED NOT NULL AUTO_INCREMENT,
          usuario_id INT UNSIGNED NOT NULL,
          area VARCHAR(180) NOT NULL,
          cambio VARCHAR(500) NOT NULL,
          motivacion TEXT DEFAULT NULL,
          estado ENUM('activo','pausado','completado','archivado') NOT NULL DEFAULT 'activo',
          confirmado_at DATETIME DEFAULT NULL,
          created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
          updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
          PRIMARY KEY (id),
          KEY idx_uwp_usuario_estado (usuario_id,estado),
          CONSTRAINT fk_uwpr_usuario FOREIGN KEY (usuario_id) REFERENCES usuarios_perfil (id) ON DELETE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",
        "CREATE TABLE IF NOT EXISTS usuario_wizard_acciones (
          id INT UNSIGNED NOT NULL AUTO_INCREMENT,
          proceso_id INT UNSIGNED NOT NULL,
          descripcion VARCHAR(700) NOT NULL,
          estado ENUM('pendiente','en_progreso','realizada','descartada') NOT NULL DEFAULT 'pendiente',
          efectividad ENUM('sin_evaluar','efectiva','parcial','no_efectiva') NOT NULL DEFAULT 'sin_evaluar',
          notas TEXT DEFAULT NULL,
          completada_at DATETIME DEFAULT NULL,
          created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
          updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
          PRIMARY KEY (id),
          KEY idx_uwa_proceso_estado (proceso_id,estado),
          CONSTRAINT fk_uwa_proceso FOREIGN KEY (proceso_id) REFERENCES usuario_wizard_procesos (id) ON DELETE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",
        "CREATE TABLE IF NOT EXISTS usuario_wizard_fuentes (
          id INT UNSIGNED NOT NULL AUTO_INCREMENT,
          proceso_id INT UNSIGNED NOT NULL,
          accion_id INT UNSIGNED DEFAULT NULL,
          sesion_id INT UNSIGNED NOT NULL,
          respuesta_id INT UNSIGNED DEFAULT NULL,
          aporte ENUM('area','cambio','motivacion','accion','progreso') NOT NULL,
          origen_clave CHAR(64) NOT NULL,
          created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
          PRIMARY KEY (id),
          UNIQUE KEY uq_uwf_origen_clave (origen_clave),
          KEY idx_uwf_sesion (sesion_id),
          CONSTRAINT fk_uwf_proceso FOREIGN KEY (proceso_id) REFERENCES usuario_wizard_procesos (id) ON DELETE CASCADE,
          CONSTRAINT fk_uwf_accion FOREIGN KEY (accion_id) REFERENCES usuario_wizard_acciones (id) ON DELETE CASCADE,
          CONSTRAINT fk_uwf_sesion FOREIGN KEY (sesion_id) REFERENCES quiz_dinamico_sesiones (id) ON DELETE CASCADE,
          CONSTRAINT fk_uwf_respuesta FOREIGN KEY (respuesta_id) REFERENCES quiz_dinamico_respuestas (id) ON DELETE SET NULL
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",
        "CREATE TABLE IF NOT EXISTS usuario_wizard_acciones_historial (
          id INT UNSIGNED NOT NULL AUTO_INCREMENT,
          accion_id INT UNSIGNED NOT NULL,
          usuario_id INT UNSIGNED NOT NULL,
          estado_anterior VARCHAR(30) DEFAULT NULL,
          estado_nuevo VARCHAR(30) NOT NULL,
          efectividad_anterior VARCHAR(30) DEFAULT NULL,
          efectividad_nueva VARCHAR(30) NOT NULL,
          notas TEXT DEFAULT NULL,
          created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
          PRIMARY KEY (id),
          KEY idx_uwah_accion_fecha (accion_id,created_at),
          CONSTRAINT fk_uwah_accion FOREIGN KEY (accion_id) REFERENCES usuario_wizard_acciones (id) ON DELETE CASCADE,
          CONSTRAINT fk_uwah_usuario FOREIGN KEY (usuario_id) REFERENCES usuarios_perfil (id) ON DELETE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",
    ];
    foreach ($sentencias as $sql) {
        if (!$conn->query($sql)) {
            throw new RuntimeException('No se pudo preparar el registro de procesos: ' . $conn->error);
        }
    }
    $preparado = true;
}

function wizard_procesos_usuario(mysqli $conn, int $usuarioId, bool $incluirArchivados = false): array
{
    wizard_procesos_asegurar_esquema($conn);
    $sql = 'SELECT * FROM usuario_wizard_procesos WHERE usuario_id=?';
    if (!$incluirArchivados) $sql .= " AND estado<>'archivado'";
    $sql .= " ORDER BY FIELD(estado,'activo','pausado','completado','archivado'), updated_at DESC, id DESC";
    $stmt = $conn->prepare($sql);
    $stmt->bind_param('i', $usuarioId);
    $stmt->execute();
    $procesos = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
    $stmt->close();
    if (!$procesos) return [];

    $ids = array_map('intval', array_column($procesos, 'id'));
    $lista = implode(',', $ids);
    $acciones = $conn->query("SELECT * FROM usuario_wizard_acciones WHERE proceso_id IN ($lista) ORDER BY FIELD(estado,'en_progreso','pendiente','realizada','descartada'), updated_at DESC, id DESC")->fetch_all(MYSQLI_ASSOC);
    $porProceso = [];
    foreach ($acciones as $accion) $porProceso[(int)$accion['proceso_id']][] = $accion;
    $fuentes = $conn->query("SELECT DISTINCT f.proceso_id,f.sesion_id,q.titulo AS wizard_titulo,s.iniciada_at
      FROM usuario_wizard_fuentes f
      JOIN quiz_dinamico_sesiones s ON s.id=f.sesion_id
      JOIN quiz_dinamico q ON q.id=s.quiz_id
      WHERE f.proceso_id IN ($lista)
      ORDER BY s.iniciada_at DESC")->fetch_all(MYSQLI_ASSOC);
    $fuentesPorProceso = [];
    foreach ($fuentes as $fuente) $fuentesPorProceso[(int)$fuente['proceso_id']][] = $fuente;
    foreach ($procesos as &$proceso) {
        $proceso['acciones'] = $porProceso[(int)$proceso['id']] ?? [];
        $proceso['fuentes'] = $fuentesPorProceso[(int)$proceso['id']] ?? [];
    }
    unset($proceso);
    return $procesos;
}

function wizard_procesos_contexto_usuario(mysqli $conn, int $usuarioId): array
{
    $contexto = [];
    foreach (wizard_procesos_usuario($conn, $usuarioId) as $proceso) {
        if (!in_array($proceso['estado'], ['activo','pausado'], true)) continue;
        $acciones = [];
        foreach ($proceso['acciones'] as $accion) {
            if ($accion['estado'] === 'descartada') continue;
            $acciones[] = [
                'descripcion' => (string)$accion['descripcion'],
                'estado' => (string)$accion['estado'],
                'efectividad' => (string)$accion['efectividad'],
            ];
        }
        $contexto[] = [
            'proceso_id' => (int)$proceso['id'],
            'area' => (string)$proceso['area'],
            'cambio' => (string)$proceso['cambio'],
            'motivacion' => (string)($proceso['motivacion'] ?? ''),
            'estado' => (string)$proceso['estado'],
            'acciones' => $acciones,
        ];
    }
    return $contexto;
}

function wizard_procesos_normalizar(string $valor): string
{
    $valor = mb_strtolower(trim($valor));
    $valor = preg_replace('/\s+/u', ' ', $valor) ?? $valor;
    return mb_strimwidth($valor, 0, 500, '');
}

/**
 * Materializa los procesos respaldados por el resultado final de IA. Los IDs
 * de respuesta se validan contra la misma sesion antes de crear fuentes.
 */
function wizard_procesos_importar_resultado(mysqli $conn, int $usuarioId, int $sesionId, array $procesos): void
{
    wizard_procesos_asegurar_esquema($conn);
    $stmt = $conn->prepare('SELECT r.id FROM quiz_dinamico_respuestas r JOIN quiz_dinamico_sesiones s ON s.id=r.sesion_id WHERE r.sesion_id=? AND s.usuario_id=? AND s.es_preview=0');
    $stmt->bind_param('ii', $sesionId, $usuarioId);
    $stmt->execute();
    $idsValidos = array_flip(array_map('intval', array_column($stmt->get_result()->fetch_all(MYSQLI_ASSOC), 'id')));
    $stmt->close();

    foreach (array_slice($procesos, 0, 5) as $dato) {
        $area = mb_strimwidth(trim((string)($dato['area'] ?? '')), 0, 180, '…');
        $cambio = mb_strimwidth(trim((string)($dato['cambio'] ?? '')), 0, 500, '…');
        $motivacion = mb_strimwidth(trim((string)($dato['motivacion'] ?? '')), 0, 2000, '…');
        if ($area === '' || $cambio === '') continue;

        $normalArea = wizard_procesos_normalizar($area);
        $normalCambio = wizard_procesos_normalizar($cambio);
        $procesoId = 0;
        foreach (wizard_procesos_usuario($conn, $usuarioId, true) as $existente) {
            if ($existente['estado'] === 'archivado') continue;
            if (wizard_procesos_normalizar((string)$existente['area']) === $normalArea
                && wizard_procesos_normalizar((string)$existente['cambio']) === $normalCambio) {
                $procesoId = (int)$existente['id'];
                if ($motivacion !== '' && trim((string)$existente['motivacion']) === '') {
                    $up = $conn->prepare('UPDATE usuario_wizard_procesos SET motivacion=? WHERE id=? AND usuario_id=?');
                    $up->bind_param('sii', $motivacion, $procesoId, $usuarioId); $up->execute(); $up->close();
                }
                break;
            }
        }
        if (!$procesoId) {
            $ins = $conn->prepare("INSERT INTO usuario_wizard_procesos(usuario_id,area,cambio,motivacion,estado) VALUES(?,?,?,?,'activo')");
            $ins->bind_param('isss', $usuarioId, $area, $cambio, $motivacion); $ins->execute();
            $procesoId = (int)$ins->insert_id; $ins->close();
        }

        $respuestaIds = array_values(array_unique(array_filter(array_map('intval', (array)($dato['response_ids'] ?? [])), static fn($id) => isset($idsValidos[$id]))));
        foreach ($respuestaIds as $respuestaId) {
            foreach (['area','cambio','motivacion'] as $aporte) {
                $clave = hash('sha256', implode(':', [$procesoId, 0, $sesionId, $respuestaId, $aporte]));
                $fuente = $conn->prepare('INSERT IGNORE INTO usuario_wizard_fuentes(proceso_id,sesion_id,respuesta_id,aporte,origen_clave) VALUES(?,?,?,?,?)');
                $fuente->bind_param('iiiss', $procesoId, $sesionId, $respuestaId, $aporte, $clave); $fuente->execute(); $fuente->close();
            }
        }

        foreach (array_slice((array)($dato['acciones'] ?? []), 0, 12) as $accionDato) {
            $descripcion = mb_strimwidth(trim((string)($accionDato['descripcion'] ?? '')), 0, 700, '…');
            if ($descripcion === '') continue;
            $normalAccion = wizard_procesos_normalizar($descripcion);
            $accionId = 0;
            $stmtAcciones = $conn->prepare('SELECT id,descripcion FROM usuario_wizard_acciones WHERE proceso_id=?');
            $stmtAcciones->bind_param('i', $procesoId); $stmtAcciones->execute();
            foreach ($stmtAcciones->get_result()->fetch_all(MYSQLI_ASSOC) as $existente) {
                if (wizard_procesos_normalizar((string)$existente['descripcion']) === $normalAccion) { $accionId=(int)$existente['id']; break; }
            }
            $stmtAcciones->close();
            if (!$accionId) {
                $ins = $conn->prepare("INSERT INTO usuario_wizard_acciones(proceso_id,descripcion,estado,efectividad) VALUES(?,?,'pendiente','sin_evaluar')");
                $ins->bind_param('is', $procesoId, $descripcion); $ins->execute(); $accionId=(int)$ins->insert_id; $ins->close();
            }
            $accionRespuestas = array_values(array_unique(array_filter(array_map('intval', (array)($accionDato['response_ids'] ?? [])), static fn($id) => isset($idsValidos[$id]))));
            foreach ($accionRespuestas as $respuestaId) {
                $clave = hash('sha256', implode(':', [$procesoId, $accionId, $sesionId, $respuestaId, 'accion']));
                $fuente = $conn->prepare("INSERT IGNORE INTO usuario_wizard_fuentes(proceso_id,accion_id,sesion_id,respuesta_id,aporte,origen_clave) VALUES(?,?,?,?,'accion',?)");
                $fuente->bind_param('iiiis', $procesoId, $accionId, $sesionId, $respuestaId, $clave); $fuente->execute(); $fuente->close();
            }
        }
    }
}
