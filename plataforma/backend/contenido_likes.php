<?php

/**
 * Likes de los contenidos principales de la plataforma. La tabla es
 * polimorfica a proposito: el par tipo/contenido_id identifica curso,
 * evento, producto o leccion y el indice unico impide duplicar el voto de
 * una misma cuenta.
 */
function contenido_likes_asegurar_esquema(mysqli $conn): void
{
    static $listo = false;
    if ($listo) return;

    $conn->query(
        "CREATE TABLE IF NOT EXISTS contenido_likes (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            usuario_id INT UNSIGNED NOT NULL,
            tipo ENUM('curso','evento','producto','leccion') NOT NULL,
            contenido_id INT UNSIGNED NOT NULL,
            created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY (id),
            UNIQUE KEY uq_contenido_likes_usuario (usuario_id,tipo,contenido_id),
            KEY idx_contenido_likes_objetivo (tipo,contenido_id),
            CONSTRAINT fk_contenido_likes_usuario
              FOREIGN KEY (usuario_id) REFERENCES usuarios_perfil (id) ON DELETE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
    );
    $listo = true;
}

function contenido_like_tipo_valido(string $tipo): bool
{
    return in_array($tipo, ['curso', 'evento', 'producto', 'leccion'], true);
}

function contenido_like_resumen(mysqli $conn, string $tipo, int $contenidoId, ?int $usuarioId = null): array
{
    contenido_likes_asegurar_esquema($conn);
    if (!contenido_like_tipo_valido($tipo) || $contenidoId < 1) {
        return ['total' => 0, 'activo' => false];
    }

    $stmt = $conn->prepare(
        'SELECT COUNT(*) AS total,
                COALESCE(MAX(CASE WHEN usuario_id = ? THEN 1 ELSE 0 END), 0) AS activo
         FROM contenido_likes WHERE tipo = ? AND contenido_id = ?'
    );
    $usuarioConsulta = $usuarioId ?? 0;
    $stmt->bind_param('isi', $usuarioConsulta, $tipo, $contenidoId);
    $stmt->execute();
    $fila = $stmt->get_result()->fetch_assoc() ?: [];
    $stmt->close();

    return ['total' => (int) ($fila['total'] ?? 0), 'activo' => (bool) ($fila['activo'] ?? false)];
}

/**
 * Total de Me gusta de un curso/evento PARA EL CATÁLOGO: cuenta usuarios
 * distintos que dieron like al curso/evento en sí O a cualquiera de sus
 * lecciones — si el mismo usuario le dio like al producto y además a una
 * lección suya, cuenta una sola vez (ver pedido del usuario: "si son 2
 * corazones diferidos sigue contando como 1"). `tipo` es 'curso' o 'evento'.
 */
function contenido_likes_total_producto(mysqli $conn, string $tipo, int $contenidoId): int
{
    contenido_likes_asegurar_esquema($conn);
    if (!in_array($tipo, ['curso', 'evento'], true) || $contenidoId < 1) return 0;

    $columnaFk = $tipo === 'curso' ? 'curso_id' : 'evento_id';
    $stmt = $conn->prepare(
        "SELECT COUNT(DISTINCT usuario_id) AS total FROM contenido_likes
         WHERE (tipo = ? AND contenido_id = ?)
            OR (tipo = 'leccion' AND contenido_id IN (
                  SELECT id FROM lecciones WHERE {$columnaFk} = ?
                ))"
    );
    $stmt->bind_param('sii', $tipo, $contenidoId, $contenidoId);
    $stmt->execute();
    $fila = $stmt->get_result()->fetch_assoc() ?: [];
    $stmt->close();

    return (int) ($fila['total'] ?? 0);
}

/**
 * Igual que contenido_likes_total_producto() pero para un catálogo completo
 * de una sola vez (evita una query por tarjeta). Devuelve [contenido_id =>
 * total] solo para los ids pedidos; los que no tienen ningún like no
 * aparecen en el arreglo (tratarlos como 0).
 */
function contenido_likes_totales_catalogo(mysqli $conn, string $tipo, array $ids): array
{
    contenido_likes_asegurar_esquema($conn);
    $ids = array_values(array_unique(array_map('intval', $ids)));
    if (!in_array($tipo, ['curso', 'evento'], true) || !$ids) return [];

    $columnaFk = $tipo === 'curso' ? 'curso_id' : 'evento_id';
    // Los ids vienen de las filas ya consultadas para el catalogo y se
    // normalizan a enteros arriba. Incluirlos directamente evita el problema
    // de mysqli::bind_param con una cantidad dinamica de argumentos por
    // referencia, especialmente en instalaciones PHP 8.x distintas.
    $listaIds = implode(',', $ids);
    $sql = "SELECT producto_id, COUNT(DISTINCT usuario_id) AS total FROM (
                SELECT contenido_id AS producto_id, usuario_id
                  FROM contenido_likes WHERE tipo = '{$tipo}' AND contenido_id IN ({$listaIds})
                UNION ALL
                SELECT l.{$columnaFk} AS producto_id, cl.usuario_id
                  FROM contenido_likes cl
                  JOIN lecciones l ON l.id = cl.contenido_id
                 WHERE cl.tipo = 'leccion' AND l.{$columnaFk} IN ({$listaIds})
            ) fusion GROUP BY producto_id";
    $stmt = $conn->prepare($sql);
    $stmt->execute();
    $filas = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
    $stmt->close();

    $totales = [];
    foreach ($filas as $fila) {
        $totales[(int) $fila['producto_id']] = (int) $fila['total'];
    }
    return $totales;
}

/** Comprueba que no se pueda votar por ids inventados u ocultos. */
function contenido_like_objetivo_permitido(mysqli $conn, string $tipo, int $contenidoId, array $usuario): bool
{
    if (!contenido_like_tipo_valido($tipo) || $contenidoId < 1) return false;
    $esAdmin = ($usuario['rol'] ?? '') === 'admin';

    if ($tipo !== 'leccion') {
        $tabla = ['curso' => 'cursos', 'evento' => 'eventos', 'producto' => 'productos'][$tipo];
        $stmt = $conn->prepare("SELECT activo FROM {$tabla} WHERE id = ? LIMIT 1");
        $stmt->bind_param('i', $contenidoId);
        $stmt->execute();
        $fila = $stmt->get_result()->fetch_assoc();
        $stmt->close();
        return (bool) $fila && ($esAdmin || (int) $fila['activo'] === 1);
    }

    $stmt = $conn->prepare(
        'SELECT curso_id, evento_id, vista_previa, estado_publicacion
         FROM lecciones WHERE id = ? LIMIT 1'
    );
    $stmt->bind_param('i', $contenidoId);
    $stmt->execute();
    $leccion = $stmt->get_result()->fetch_assoc();
    $stmt->close();
    if (!$leccion || $esAdmin) return (bool) $leccion;
    if ($leccion['estado_publicacion'] !== 'publicado') return false;
    if ((int) $leccion['vista_previa'] === 1) return true;

    $usuarioId = (int) $usuario['id'];
    return $leccion['curso_id'] !== null
        ? usuario_tiene_acceso_curso($usuarioId, (int) $leccion['curso_id'])
        : usuario_esta_inscrito_evento($usuarioId, (int) $leccion['evento_id']);
}
