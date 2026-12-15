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
    $sentencias[] = "CREATE TABLE IF NOT EXISTS usuario_wizard_areas (
          usuario_id INT UNSIGNED NOT NULL,
          area_clave CHAR(64) NOT NULL,
          area VARCHAR(180) NOT NULL,
          satisfaccion ENUM('satisfactoria','insatisfactoria','no_seguro') DEFAULT NULL,
          updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
          PRIMARY KEY (usuario_id, area_clave),
          CONSTRAINT fk_uwar_usuario FOREIGN KEY (usuario_id) REFERENCES usuarios_perfil (id) ON DELETE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci";
    $sentencias[] = "CREATE TABLE IF NOT EXISTS usuario_wizard_procesos_historial (
          id INT UNSIGNED NOT NULL AUTO_INCREMENT,
          proceso_id INT UNSIGNED NOT NULL,
          usuario_id INT UNSIGNED NOT NULL,
          descripcion VARCHAR(300) NOT NULL,
          created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
          PRIMARY KEY (id),
          KEY idx_uwph_proceso_fecha (proceso_id, created_at),
          CONSTRAINT fk_uwph_proceso FOREIGN KEY (proceso_id) REFERENCES usuario_wizard_procesos (id) ON DELETE CASCADE,
          CONSTRAINT fk_uwph_usuario FOREIGN KEY (usuario_id) REFERENCES usuarios_perfil (id) ON DELETE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci";
    $sentencias[] = "CREATE TABLE IF NOT EXISTS usuario_wizard_para_que_versiones (
          id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
          proceso_id INT UNSIGNED NOT NULL,
          sesion_id INT UNSIGNED DEFAULT NULL,
          leccion_id INT UNSIGNED DEFAULT NULL,
          titulo_origen VARCHAR(180) DEFAULT NULL,
          texto TEXT NOT NULL,
          confirmada_at DATETIME DEFAULT NULL,
          PRIMARY KEY (id),
          KEY idx_uwpq_proceso (proceso_id,id),
          CONSTRAINT fk_uwpq_proceso FOREIGN KEY (proceso_id) REFERENCES usuario_wizard_procesos (id) ON DELETE CASCADE,
          CONSTRAINT fk_uwpq_sesion FOREIGN KEY (sesion_id) REFERENCES quiz_dinamico_sesiones (id) ON DELETE SET NULL
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci";
    foreach ($sentencias as $sql) {
        if (!$conn->query($sql)) {
            throw new RuntimeException('No se pudo preparar el registro de procesos: ' . $conn->error);
        }
    }

    // Dimensiones de Mi Proceso (2026-11-24). Solo se alteran si faltan, para
    // que bases ya creadas (pruebas/producción) se pongan al día solas.
    $columnas = [];
    $res = $conn->query("SELECT TABLE_NAME, COLUMN_NAME, COLUMN_TYPE FROM information_schema.COLUMNS
        WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME IN ('usuario_wizard_procesos','usuario_wizard_acciones')");
    foreach ($res->fetch_all(MYSQLI_ASSOC) as $c) $columnas[$c['TABLE_NAME'] . '.' . $c['COLUMN_NAME']] = $c['COLUMN_TYPE'];
    $alter = [];
    $nuevas = [
        'avance' => "ENUM('no_comenzado','en_marcha','logrado','no_seguro') DEFAULT NULL",
        'conveniencia' => "ENUM('conveniente','inconveniente','no_seguro') DEFAULT NULL",
        'origen_foco' => "ENUM('elegido','presentado','mixto','no_seguro') DEFAULT NULL",
        'origen_foco_nota' => 'TEXT DEFAULT NULL',
        'contexto' => 'TEXT DEFAULT NULL',
        'origen' => 'VARCHAR(180) DEFAULT NULL',
    ];
    foreach ($nuevas as $columna => $tipo) {
        if (!isset($columnas['usuario_wizard_procesos.' . $columna])) $alter[] = "ALTER TABLE usuario_wizard_procesos ADD COLUMN $columna $tipo";
    }
    // Programación de acciones (2026-11-27): tarea o evento, con fecha y hora opcionales.
    $nuevasAcciones = [
        'tipo' => "ENUM('tarea','evento') NOT NULL DEFAULT 'tarea'",
        'fecha' => 'DATE DEFAULT NULL',
        'hora' => 'TIME DEFAULT NULL',
    ];
    foreach ($nuevasAcciones as $columna => $tipo) {
        if (!isset($columnas['usuario_wizard_acciones.' . $columna])) $alter[] = "ALTER TABLE usuario_wizard_acciones ADD COLUMN $columna $tipo";
    }
    if (strpos($columnas['usuario_wizard_procesos.estado'] ?? '', 'soltado') === false) {
        $alter[] = "ALTER TABLE usuario_wizard_procesos MODIFY estado ENUM('activo','pausado','soltado','completado','archivado') NOT NULL DEFAULT 'activo'";
    }
    if (strpos($columnas['usuario_wizard_acciones.estado'] ?? '', 'en_consideracion') === false) {
        $alter[] = "ALTER TABLE usuario_wizard_acciones MODIFY estado ENUM('en_consideracion','pendiente','en_progreso','realizada','descartada') NOT NULL DEFAULT 'pendiente'";
    }
    if (strpos($columnas['usuario_wizard_acciones.efectividad'] ?? '', 'negativa') === false) {
        $alter[] = "ALTER TABLE usuario_wizard_acciones MODIFY efectividad ENUM('sin_evaluar','efectiva','parcial','no_efectiva','negativa') NOT NULL DEFAULT 'sin_evaluar'";
    }
    foreach ($alter as $sql) {
        if (!$conn->query($sql)) {
            throw new RuntimeException('No se pudo actualizar el registro de procesos: ' . $conn->error);
        }
    }
    $preparado = true;
}

/** Textos visibles de cada dimensión de Mi Proceso (valor interno => etiqueta). */
function wizard_procesos_opciones(string $dimension): array
{
    static $opciones = [
        'areas' => ['Trabajo / profesión', 'Relación de pareja', 'Relación con mis padres', 'Relación con mis hijos',
            'Salud / cuidado personal', 'Dinero / administración', 'Estudios / aprendizaje',
            'Proyecto personal / creativo', 'Servicio / comunidad', 'Hogar / organización'],
        'satisfaccion' => ['satisfactoria' => 'Satisfactoria', 'insatisfactoria' => 'Insatisfactoria', 'no_seguro' => 'No estoy seguro'],
        'avance' => ['no_comenzado' => 'No ha comenzado', 'en_marcha' => 'Está en marcha', 'logrado' => 'Se ha logrado', 'no_seguro' => 'No estoy seguro'],
        'conveniencia' => ['conveniente' => 'Conveniente', 'inconveniente' => 'Inconveniente', 'no_seguro' => 'No estoy seguro'],
        // Estado de participación (wireframe Mi Proceso · Acciones, 2026-12-04):
        // distinto del avance percibido; se elige en el encabezado del detalle
        // y en las acciones rápidas de la lista (mismo campo, con historial).
        'estado' => ['activo' => 'Participando', 'pausado' => 'Lo puse en pausa', 'soltado' => 'Lo he soltado'],
        'estado_todos' => ['activo' => 'Participando', 'pausado' => 'Lo puse en pausa', 'soltado' => 'Lo he soltado', 'completado' => 'Completado', 'archivado' => 'Archivado'],
        'origen_foco' => [
            'elegido' => 'Lo elegí entre varias posibilidades.',
            'presentado' => 'La situación se presentó claramente y decidí trabajar con ella.',
            'mixto' => 'Una parte la elegí y otra se presentó ante mí.',
            'no_seguro' => 'No estoy seguro.',
        ],
        'accion_estado' => ['en_consideracion' => 'En consideración', 'pendiente' => 'Pendiente', 'en_progreso' => 'En curso', 'realizada' => 'Realizada', 'descartada' => 'Descartada'],
        'accion_tipo' => ['tarea' => 'Tarea pendiente', 'evento' => 'Evento'],
        'accion_efecto' => ['efectiva' => 'Ayudó', 'parcial' => 'Ayudó en parte', 'no_efectiva' => 'No ayudó', 'negativa' => 'Tuvo efectos negativos', 'sin_evaluar' => 'Todavía no sé'],
    ];
    return $opciones[$dimension] ?? [];
}

/** Etiqueta visible de un valor; «Sin valorar» si está vacío. */
function wizard_procesos_etiqueta(string $dimension, ?string $valor): string
{
    if ($valor === null || $valor === '') return 'Sin valorar';
    return wizard_procesos_opciones($dimension)[$valor] ?? $valor;
}

function wizard_procesos_area_clave(string $area): string
{
    return hash('sha256', wizard_procesos_normalizar($area));
}

/** Satisfacción por área del usuario: [clave => fila]. */
function wizard_procesos_areas_usuario(mysqli $conn, int $usuarioId): array
{
    wizard_procesos_asegurar_esquema($conn);
    $stmt = $conn->prepare('SELECT area_clave, area, satisfaccion FROM usuario_wizard_areas WHERE usuario_id = ?');
    $stmt->bind_param('i', $usuarioId);
    $stmt->execute();
    $areas = [];
    foreach ($stmt->get_result()->fetch_all(MYSQLI_ASSOC) as $fila) $areas[$fila['area_clave']] = $fila;
    $stmt->close();
    return $areas;
}

/** Deja una línea en el historial del cambio. */
function wizard_procesos_registrar(mysqli $conn, int $procesoId, int $usuarioId, string $descripcion): void
{
    wizard_procesos_asegurar_esquema($conn);
    $descripcion = mb_strimwidth($descripcion, 0, 300, '…');
    $stmt = $conn->prepare('INSERT INTO usuario_wizard_procesos_historial (proceso_id, usuario_id, descripcion) VALUES (?, ?, ?)');
    $stmt->bind_param('iis', $procesoId, $usuarioId, $descripcion);
    $stmt->execute();
    $stmt->close();
}

function wizard_procesos_versiones_para_que(mysqli $conn, int $procesoId, int $usuarioId): array
{
    $stmt = $conn->prepare('SELECT v.* FROM usuario_wizard_para_que_versiones v
        JOIN usuario_wizard_procesos p ON p.id=v.proceso_id WHERE p.id=? AND p.usuario_id=? ORDER BY v.id DESC');
    $stmt->bind_param('ii', $procesoId, $usuarioId);
    $stmt->execute();
    $versiones = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
    $stmt->close();
    return $versiones;
}

/** Llamar dentro de la transacción de confirmación, con el esquema ya preparado. */
function wizard_procesos_confirmar_para_que(
    mysqli $conn, int $procesoId, int $usuarioId, string $texto, string $titulo, ?int $sesionId, ?int $leccionId
): void {
    $texto = trim($texto);
    if ($texto === '' || mb_strlen($texto) > 2000) throw new DomainException('Escribe un para qué de 1 a 2000 caracteres.');
    $stmt = $conn->prepare("SELECT motivacion FROM usuario_wizard_procesos WHERE id=? AND usuario_id=? AND estado<>'archivado' FOR UPDATE");
    $stmt->bind_param('ii', $procesoId, $usuarioId);
    $stmt->execute();
    $cambio = $stmt->get_result()->fetch_assoc();
    $stmt->close();
    if (!$cambio) throw new DomainException('Este cambio ya no está disponible.');
    $previo = trim((string) $cambio['motivacion']);
    $versiones = wizard_procesos_versiones_para_que($conn, $procesoId, $usuarioId);
    // Conserva el texto anterior disponible; no se inventa fecha ni origen.
    if ($previo !== '' && $previo !== ($versiones[0]['texto'] ?? null)) {
        $stmt = $conn->prepare('INSERT INTO usuario_wizard_para_que_versiones(proceso_id,texto) VALUES (?,?)');
        $stmt->bind_param('is', $procesoId, $previo);
        $stmt->execute();
        $stmt->close();
    }
    $stmt = $conn->prepare('INSERT INTO usuario_wizard_para_que_versiones(proceso_id,sesion_id,leccion_id,titulo_origen,texto,confirmada_at)
        VALUES (?,?,?,?,?,NOW())');
    $stmt->bind_param('iiiss', $procesoId, $sesionId, $leccionId, $titulo, $texto);
    $stmt->execute();
    $stmt->close();
    $stmt = $conn->prepare('UPDATE usuario_wizard_procesos SET motivacion=?, updated_at=NOW() WHERE id=? AND usuario_id=?');
    $stmt->bind_param('sii', $texto, $procesoId, $usuarioId);
    $stmt->execute();
    $stmt->close();
    wizard_procesos_registrar($conn, $procesoId, $usuarioId, 'Se confirmó el para qué en «' . $titulo . '».');
}

/** Historial de un cambio (más reciente primero), con los cambios de sus acciones. */
function wizard_procesos_historial(mysqli $conn, int $procesoId, int $usuarioId): array
{
    wizard_procesos_asegurar_esquema($conn);
    $stmt = $conn->prepare("SELECT h.created_at, h.descripcion FROM usuario_wizard_procesos_historial h
        JOIN usuario_wizard_procesos p ON p.id = h.proceso_id
        WHERE h.proceso_id = ? AND p.usuario_id = ?
        UNION ALL
        SELECT ah.created_at, CONCAT('Acción «', LEFT(a.descripcion, 80), '»: ', ah.estado_nuevo, ' · ', ah.efectividad_nueva)
        FROM usuario_wizard_acciones_historial ah
        JOIN usuario_wizard_acciones a ON a.id = ah.accion_id
        JOIN usuario_wizard_procesos p ON p.id = a.proceso_id
        WHERE a.proceso_id = ? AND p.usuario_id = ? AND ah.estado_anterior IS NOT NULL
        ORDER BY created_at DESC LIMIT 60");
    $stmt->bind_param('iiii', $procesoId, $usuarioId, $procesoId, $usuarioId);
    $stmt->execute();
    $filas = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
    $stmt->close();
    $estados = wizard_procesos_opciones('accion_estado');
    $efectos = wizard_procesos_opciones('accion_efecto');
    foreach ($filas as &$fila) {
        // Las líneas de acciones guardan claves internas: se traducen al leerlas.
        $fila['descripcion'] = preg_replace_callback('/: ([a-z_]+) · ([a-z_]+)$/', static function ($m) use ($estados, $efectos) {
            return ': ' . ($estados[$m[1]] ?? $m[1]) . ' · ' . ($efectos[$m[2]] ?? $m[2]);
        }, $fila['descripcion']) ?? $fila['descripcion'];
    }
    unset($fila);
    return $filas;
}

/**
 * Cambio con el que trabaja el estudiante cuando no eligió otro: el último
 * que editó (activo o en pausa; si no hay, cualquiera no archivado).
 */
function wizard_procesos_ultimo_editado(array $procesos): ?array
{
    $candidatos = array_values(array_filter($procesos, static fn($p) => in_array($p['estado'], ['activo', 'pausado'], true)))
        ?: array_values(array_filter($procesos, static fn($p) => $p['estado'] !== 'archivado'));
    if (!$candidatos) return null;
    usort($candidatos, static fn($a, $b) => [$b['updated_at'], (int) $b['id']] <=> [$a['updated_at'], (int) $a['id']]);
    return $candidatos[0];
}

function wizard_procesos_usuario(mysqli $conn, int $usuarioId, bool $incluirArchivados = false): array
{
    wizard_procesos_asegurar_esquema($conn);
    $sql = 'SELECT * FROM usuario_wizard_procesos WHERE usuario_id=?';
    if (!$incluirArchivados) $sql .= " AND estado<>'archivado'";
    $sql .= " ORDER BY FIELD(estado,'activo','pausado','soltado','completado','archivado'), updated_at DESC, id DESC";
    $stmt = $conn->prepare($sql);
    $stmt->bind_param('i', $usuarioId);
    $stmt->execute();
    $procesos = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
    $stmt->close();
    if (!$procesos) return [];

    $ids = array_map('intval', array_column($procesos, 'id'));
    $lista = implode(',', $ids);
    $acciones = $conn->query("SELECT * FROM usuario_wizard_acciones WHERE proceso_id IN ($lista) ORDER BY FIELD(estado,'en_progreso','pendiente','en_consideracion','realizada','descartada'), updated_at DESC, id DESC")->fetch_all(MYSQLI_ASSOC);
    $porProceso = [];
    foreach ($acciones as $accion) $porProceso[(int)$accion['proceso_id']][] = $accion;
    $fuentes = $conn->query("SELECT f.proceso_id,f.sesion_id,q.titulo AS wizard_titulo,s.iniciada_at,s.completada_at,
        MAX(f.aporte='motivacion') AS aporto_para_que
      FROM usuario_wizard_fuentes f
      JOIN quiz_dinamico_sesiones s ON s.id=f.sesion_id
      JOIN quiz_dinamico q ON q.id=s.quiz_id
      WHERE f.proceso_id IN ($lista)
      GROUP BY f.proceso_id,f.sesion_id,q.titulo,s.iniciada_at,s.completada_at
      ORDER BY COALESCE(s.completada_at,s.iniciada_at) DESC,f.sesion_id DESC")->fetch_all(MYSQLI_ASSOC);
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
        if ($area === '' || $cambio === '') continue;

        $normalArea = wizard_procesos_normalizar($area);
        $normalCambio = wizard_procesos_normalizar($cambio);
        $procesoId = 0;
        // La IA puede señalar un cambio ya registrado por su id (antes solo se
        // comparaba el texto y, si la IA omitía el cambio existente, la sesión
        // no dejaba ningún rastro en Mi proceso).
        $idExistente = (int)($dato['proceso_id_existente'] ?? 0);
        foreach (wizard_procesos_usuario($conn, $usuarioId, true) as $existente) {
            if ($existente['estado'] === 'archivado') continue;
            if (($idExistente > 0 && (int)$existente['id'] === $idExistente)
                || (wizard_procesos_normalizar((string)$existente['area']) === $normalArea
                && wizard_procesos_normalizar((string)$existente['cambio']) === $normalCambio)) {
                $procesoId = (int)$existente['id'];
                break;
            }
        }
        if (!$procesoId) {
            $ins = $conn->prepare("INSERT INTO usuario_wizard_procesos(usuario_id,area,cambio,estado) VALUES(?,?,?,'activo')");
            $ins->bind_param('iss', $usuarioId, $area, $cambio); $ins->execute();
            $procesoId = (int)$ins->insert_id; $ins->close();
        }

        $respuestaIds = array_values(array_unique(array_filter(array_map('intval', (array)($dato['response_ids'] ?? [])), static fn($id) => isset($idsValidos[$id]))));
        foreach ($respuestaIds as $respuestaId) {
            foreach (['area','cambio'] as $aporte) {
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

/** Fecha/hora legible de una acción programada («27 nov 2026 · 09:00»); '' si no tiene fecha. */
function wizard_procesos_fecha_accion(array $accion): string
{
    if (empty($accion['fecha'])) return '';
    $meses = ['ene', 'feb', 'mar', 'abr', 'may', 'jun', 'jul', 'ago', 'sep', 'oct', 'nov', 'dic'];
    $t = strtotime((string) $accion['fecha']);
    $texto = (int) date('j', $t) . ' ' . $meses[(int) date('n', $t) - 1] . ' ' . date('Y', $t);
    if (!empty($accion['hora'])) $texto .= ' · ' . substr((string) $accion['hora'], 0, 5);
    return $texto;
}

/** Inicio y fin (DateTime) de una acción con fecha: eventos 60 min, tareas 30 min; sin hora = todo el día. */
function wizard_procesos_rango_accion(array $accion): array
{
    $todoElDia = empty($accion['hora']);
    $inicio = new DateTime($accion['fecha'] . ' ' . ($todoElDia ? '00:00' : substr((string) $accion['hora'], 0, 5)));
    $fin = (clone $inicio)->modify($todoElDia ? '+1 day' : (($accion['tipo'] ?? 'tarea') === 'evento' ? '+60 minutes' : '+30 minutes'));
    return [$inicio, $fin, $todoElDia];
}

/** Enlace para crear el evento en Google Calendar (plantilla; no sincroniza). */
function wizard_procesos_google_calendar_url(array $accion, string $cambio): string
{
    [$inicio, $fin, $todoElDia] = wizard_procesos_rango_accion($accion);
    $formato = $todoElDia ? 'Ymd' : 'Ymd\THis';
    return 'https://calendar.google.com/calendar/render?action=TEMPLATE'
        . '&text=' . rawurlencode((string) $accion['descripcion'])
        . '&dates=' . $inicio->format($formato) . '/' . $fin->format($formato)
        . '&ctz=' . rawurlencode(date_default_timezone_get())
        . '&details=' . rawurlencode('Cambio en Mi Proceso: ' . $cambio);
}

/** Acciones con fecha de todos los cambios del usuario (para el calendario y la agenda). */
function wizard_procesos_acciones_programadas(array $procesos, bool $incluirDescartadas = false): array
{
    $lista = [];
    foreach ($procesos as $p) {
        foreach ($p['acciones'] as $a) {
            if (empty($a['fecha']) || (!$incluirDescartadas && $a['estado'] === 'descartada')) continue;
            $a['cambio'] = (string) $p['cambio'];
            $a['proceso_id'] = (int) $p['id'];
            $lista[] = $a;
        }
    }
    usort($lista, static fn($x, $y) => [(string) $x['fecha'], (string) ($x['hora'] ?? '')] <=> [(string) $y['fecha'], (string) ($y['hora'] ?? '')]);
    return $lista;
}

/** «4 dic 2026 · 09:00» a partir de un DATETIME/TIMESTAMP. */
function wizard_procesos_fecha_hora(string $momento): string
{
    $meses = ['ene', 'feb', 'mar', 'abr', 'may', 'jun', 'jul', 'ago', 'sep', 'oct', 'nov', 'dic'];
    $t = strtotime($momento);
    return (int) date('j', $t) . ' ' . $meses[(int) date('n', $t) - 1] . ' ' . date('Y', $t) . ' · ' . date('H:i', $t);
}

/**
 * Historial con fecha y hora del estado de participación y de la conveniencia
 * de cada cambio: [proceso_id => ['estado' => [['fecha' => '4 dic 2026 · 09:00', 'valor' => 'Sigo trabajando'], …], 'conveniencia' => […]]]
 * (más reciente primero). Sale de usuario_wizard_procesos_historial, que ya
 * guardaba cada cambio; las etiquetas viejas (Activo / En pausa / Soltado)
 * se muestran con las nuevas.
 */
function wizard_procesos_historial_valores(mysqli $conn, int $usuarioId, array $procesoIds): array
{
    $procesoIds = array_values(array_filter(array_map('intval', $procesoIds)));
    if (!$procesoIds) return [];
    wizard_procesos_asegurar_esquema($conn);
    $lista = implode(',', $procesoIds);
    $stmt = $conn->prepare("SELECT h.proceso_id, h.descripcion, h.created_at FROM usuario_wizard_procesos_historial h
        JOIN usuario_wizard_procesos p ON p.id = h.proceso_id
        WHERE p.usuario_id = ? AND h.proceso_id IN ($lista)
          AND (h.descripcion LIKE 'Estado del proceso:%' OR h.descripcion LIKE 'Conveniencia percibida:%'
               OR h.descripcion LIKE '%el estado del proceso (%' OR h.descripcion LIKE '%la conveniencia (%')
        ORDER BY h.created_at DESC, h.id DESC");
    $stmt->bind_param('i', $usuarioId);
    $stmt->execute();
    $filas = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
    $stmt->close();
    $viejas = ['Activo' => 'Participando', 'Sigo trabajando' => 'Participando', 'En pausa' => 'Lo puse en pausa', 'Soltado' => 'Lo he soltado'];
    $salida = [];
    foreach ($filas as $f) {
        $d = (string) $f['descripcion'];
        foreach (['estado' => ['/^Estado del proceso: (.+)\.$/u', '/el estado del proceso \(([^)]+)\)/u'],
                  'conveniencia' => ['/^Conveniencia percibida: (.+)\.$/u', '/la conveniencia \(([^)]+)\)/u']] as $campo => $patrones) {
            foreach ($patrones as $patron) {
                if (preg_match($patron, $d, $m)) {
                    $salida[(int) $f['proceso_id']][$campo][] = ['fecha' => wizard_procesos_fecha_hora((string) $f['created_at']), 'valor' => $viejas[$m[1]] ?? $m[1]];
                    break;
                }
            }
        }
    }
    return $salida;
}

/**
 * Sugerencias de acciones para un cambio («Pedir ideas a Arjuna»). Usa el
 * cambio, su área, su para qué y las acciones que ya tiene como contexto; no
 * guarda nada: la persona elige cuáles añadir. Devuelve
 * [['descripcion' => …, 'tipo' => 'tarea'|'evento', 'categoria' => …], …].
 */
function wizard_procesos_sugerir_acciones(mysqli $conn, array $proceso): array
{
    require_once __DIR__ . '/wizard_ia.php';
    require_once __DIR__ . '/asistente_arjuna.php';
    if (!wizard_ia_esta_lista()) throw new RuntimeException('El asistente no está disponible en este momento.');
    $acciones = array_map(static fn($a) => ['descripcion' => (string) $a['descripcion'], 'estado' => wizard_procesos_etiqueta('accion_estado', (string) $a['estado'])],
        array_values(array_filter($proceso['acciones'] ?? [], static fn($a) => $a['estado'] !== 'descartada')));
    $entrada = [
        'area' => (string) $proceso['area'],
        'cambio' => (string) $proceso['cambio'],
        'para_que' => (string) ($proceso['motivacion'] ?? ''),
        'acciones_actuales' => array_slice($acciones, 0, 20),
    ];
    $schema = [
        'type' => 'object', 'additionalProperties' => false, 'required' => ['ideas'],
        'properties' => ['ideas' => ['type' => 'array', 'items' => [
            'type' => 'object', 'additionalProperties' => false, 'required' => ['descripcion', 'tipo', 'categoria'],
            'properties' => [
                'descripcion' => ['type' => 'string'],
                'tipo' => ['type' => 'string', 'enum' => ['tarea', 'evento']],
                'categoria' => ['type' => 'string'],
            ],
        ]]],
    ];
    $instrucciones = asistente_arjuna_system_prompt($conn) . "\n\n"
        . 'Tarea: la persona trabaja en un cambio de su vida y necesita ideas de acciones concretas para participar en él. '
        . 'Propón entre 4 y 5 acciones pequeñas, concretas y realizables (una frase en infinitivo, máximo 110 caracteres cada una), '
        . 'pertinentes al área, al cambio y a su para qué, y DISTINTAS de las acciones actuales. '
        . '«tipo» es «evento» solo si es un encuentro o reunión con fecha; si no, «tarea». '
        . '«categoria» es una palabra en minúsculas (p. ej. comunicación, invitación, organización, práctica, estudio, cuidado). '
        . 'Responde en español de México, con un tono cálido y respetuoso; no inventes nombres de personas.';
    $r = wizard_ia_solicitar_estructura($entrada, $schema, 'ideas_acciones', $instrucciones, 1200);
    $ideas = [];
    foreach ((array) ($r['ideas'] ?? []) as $idea) {
        $texto = mb_strimwidth(trim((string) ($idea['descripcion'] ?? '')), 0, 300, '…');
        if ($texto === '') continue;
        $ideas[] = ['descripcion' => $texto, 'tipo' => ($idea['tipo'] ?? '') === 'evento' ? 'evento' : 'tarea',
            'categoria' => mb_strimwidth(mb_strtolower(trim((string) ($idea['categoria'] ?? ''))), 0, 40, '')];
    }
    return array_slice($ideas, 0, 6);
}

