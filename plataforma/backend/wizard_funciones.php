<?php
/**
 * Catálogo gobernado de «Funciones» del discernimiento (3a Actualización
 * Wizards y mis evidencias, v1.4 §4).
 *
 * - Cada función tiene un ID estable que nunca cambia; el nombre público es la
 *   etiqueta limpia que ven las personas (sin estado editorial).
 * - El estado normativo (normativa / no canonizada), la referencia documental
 *   y la versión solo se muestran en administración.
 * - Al guardar el catálogo se crea una versión nueva con una instantánea
 *   inmutable (wizard_funciones_versiones). Las asignaciones ya guardadas
 *   conservan la versión del catálogo con la que se hicieron.
 * - Un recurso (Wizard o instrumento) tiene una función principal y puede
 *   tener secundarias (recurso_funciones).
 */

const WIZARD_FUNCIONES_INICIALES = [
    // [clave, nombre público, estado normativo]
    ['vision_abierta', 'Visión Abierta', 'normativa'],
    ['intencion_mas_clara', 'Intención Más Clara', 'normativa'],
    ['identidad_estable', 'Identidad Estable', 'normativa'],
    ['vision_profunda', 'Visión Profunda', 'normativa'],
    ['mente_enfocada', 'Mente Enfocada', 'normativa'],
    ['confiar_y_soltar', 'Confiar y Soltar', 'normativa'],
    ['ofrenda_cotidiana', 'Ofrenda Cotidiana', 'normativa'],
    ['bhakti_amor_en_accion', 'Bhakti — Amor en acción', 'normativa'],
    ['mente_en_su_lugar', 'Mente en su Lugar', 'no_canonizada'],
    ['mente_regulada', 'Mente Regulada', 'no_canonizada'],
    ['voluntad_propia', 'Voluntad Propia', 'no_canonizada'],
];
const WIZARD_FUNCIONES_REFERENCIA_INICIAL = 'Marco Fundacional de Cartografía Ontológica del Sistema Arjuna v1.2';

function wizard_funciones_asegurar_esquema(mysqli $conn): void
{
    static $listo = false;
    if ($listo) return;
    $conn->query("CREATE TABLE IF NOT EXISTS wizard_funciones (
        id INT UNSIGNED NOT NULL AUTO_INCREMENT,
        clave VARCHAR(60) NOT NULL,
        nombre_publico VARCHAR(120) NOT NULL,
        orden INT NOT NULL DEFAULT 0,
        estado_normativo ENUM('normativa','no_canonizada') NOT NULL DEFAULT 'normativa',
        referencia_documento VARCHAR(255) DEFAULT NULL,
        version VARCHAR(20) NOT NULL DEFAULT '1.0',
        activo TINYINT(1) NOT NULL DEFAULT 1,
        created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
        updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
        PRIMARY KEY (id), UNIQUE KEY uq_wf_clave (clave)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    $conn->query("CREATE TABLE IF NOT EXISTS wizard_funciones_versiones (
        id INT UNSIGNED NOT NULL AUTO_INCREMENT,
        version VARCHAR(20) NOT NULL,
        vigente_desde DATE NOT NULL,
        nota VARCHAR(500) DEFAULT NULL,
        snapshot_json MEDIUMTEXT NOT NULL,
        creado_por INT UNSIGNED DEFAULT NULL,
        created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
        PRIMARY KEY (id), UNIQUE KEY uq_wfv_version (version)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    $conn->query("CREATE TABLE IF NOT EXISTS recurso_funciones (
        recurso_tipo ENUM('wizard','instrumento') NOT NULL,
        recurso_id INT UNSIGNED NOT NULL,
        funcion_id INT UNSIGNED NOT NULL,
        principal TINYINT(1) NOT NULL DEFAULT 0,
        catalogo_version VARCHAR(20) NOT NULL,
        created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
        PRIMARY KEY (recurso_tipo, recurso_id, funcion_id),
        KEY idx_rf_funcion (funcion_id),
        CONSTRAINT fk_rf_funcion FOREIGN KEY (funcion_id) REFERENCES wizard_funciones (id)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

    $hay = (int) $conn->query('SELECT COUNT(*) FROM wizard_funciones')->fetch_row()[0];
    if ($hay === 0) {
        $stmt = $conn->prepare('INSERT IGNORE INTO wizard_funciones (clave, nombre_publico, orden, estado_normativo, referencia_documento, version) VALUES (?, ?, ?, ?, ?, ?)');
        $version = '1.0';
        foreach (WIZARD_FUNCIONES_INICIALES as $i => [$clave, $nombre, $estado]) {
            $orden = ($i + 1) * 10;
            $ref = $estado === 'normativa' ? WIZARD_FUNCIONES_REFERENCIA_INICIAL : null;
            $stmt->bind_param('ssisss', $clave, $nombre, $orden, $estado, $ref, $version);
            $stmt->execute();
        }
        $stmt->close();
    }
    if ((int) $conn->query('SELECT COUNT(*) FROM wizard_funciones_versiones')->fetch_row()[0] === 0) {
        wizard_funciones_registrar_version($conn, '1.0', date('Y-m-d'), 'Catálogo inicial: ocho funciones normativas y tres etiquetas no canonizadas.', null);
    }
    $listo = true;
}

/** Funciones activas en orden (para selectores y filtros: solo nombre público). */
function wizard_funciones_catalogo(mysqli $conn, bool $incluirInactivas = false): array
{
    wizard_funciones_asegurar_esquema($conn);
    $sql = 'SELECT * FROM wizard_funciones' . ($incluirInactivas ? '' : ' WHERE activo = 1') . ' ORDER BY orden, id';
    return $conn->query($sql)->fetch_all(MYSQLI_ASSOC);
}

function wizard_funciones_version_vigente(mysqli $conn): string
{
    wizard_funciones_asegurar_esquema($conn);
    $fila = $conn->query("SELECT version FROM wizard_funciones_versiones WHERE vigente_desde <= CURDATE() ORDER BY vigente_desde DESC, id DESC LIMIT 1")->fetch_row();
    if ($fila) return (string) $fila[0];
    $fila = $conn->query('SELECT version FROM wizard_funciones_versiones ORDER BY id DESC LIMIT 1')->fetch_row();
    return $fila ? (string) $fila[0] : '1.0';
}

function wizard_funciones_versiones(mysqli $conn): array
{
    wizard_funciones_asegurar_esquema($conn);
    return $conn->query('SELECT v.*, u.username_cache AS creado_por_nombre FROM wizard_funciones_versiones v LEFT JOIN usuarios_perfil u ON u.id = v.creado_por ORDER BY v.id DESC')->fetch_all(MYSQLI_ASSOC);
}

function wizard_funciones_registrar_version(mysqli $conn, string $version, string $vigente, ?string $nota, ?int $adminId): void
{
    $filas = $conn->query('SELECT id, clave, nombre_publico, orden, estado_normativo, referencia_documento, version, activo FROM wizard_funciones ORDER BY orden, id')->fetch_all(MYSQLI_ASSOC);
    $snapshot = json_encode($filas, JSON_UNESCAPED_UNICODE);
    $stmt = $conn->prepare('INSERT INTO wizard_funciones_versiones (version, vigente_desde, nota, snapshot_json, creado_por) VALUES (?, ?, ?, ?, ?)');
    $stmt->bind_param('ssssi', $version, $vigente, $nota, $snapshot, $adminId);
    $stmt->execute();
    $stmt->close();
}

/**
 * Guarda el catálogo como versión nueva. $filas: [id|0 => [nombre_publico, orden,
 * estado_normativo, referencia_documento, activo]]. Una función nueva exige
 * referencia documental. Nunca se borra una función: se desactiva.
 */
function wizard_funciones_guardar_catalogo(mysqli $conn, array $filas, array $nueva, string $version, string $vigente, string $nota, int $adminId): void
{
    wizard_funciones_asegurar_esquema($conn);
    $version = trim($version);
    if (!preg_match('~^\d+(\.\d+){0,3}$~', $version)) throw new RuntimeException('La versión del catálogo debe ser un número como 1.1 o 2.0.');
    $existe = $conn->prepare('SELECT 1 FROM wizard_funciones_versiones WHERE version = ?');
    $existe->bind_param('s', $version);
    $existe->execute();
    if ($existe->get_result()->fetch_row()) throw new RuntimeException('Ya existe la versión ' . $version . ' del catálogo; usa un número nuevo.');
    $existe->close();
    if (!preg_match('~^\d{4}-\d{2}-\d{2}$~', $vigente)) $vigente = date('Y-m-d');

    $conn->begin_transaction();
    try {
        $previas = [];
        foreach ($conn->query('SELECT * FROM wizard_funciones')->fetch_all(MYSQLI_ASSOC) as $p) $previas[(int) $p['id']] = $p;
        $upd = $conn->prepare('UPDATE wizard_funciones SET nombre_publico=?, orden=?, estado_normativo=?, referencia_documento=?, activo=?, version=? WHERE id=?');
        foreach ($filas as $id => $f) {
            if (!isset($previas[(int) $id])) continue;
            $nombre = trim((string) ($f['nombre_publico'] ?? ''));
            if ($nombre === '') throw new RuntimeException('Ninguna función puede quedar sin nombre público.');
            $orden = (int) ($f['orden'] ?? 0);
            $estado = ($f['estado_normativo'] ?? '') === 'no_canonizada' ? 'no_canonizada' : 'normativa';
            $ref = trim((string) ($f['referencia_documento'] ?? '')) ?: null;
            $activo = !empty($f['activo']) ? 1 : 0;
            $idInt = (int) $id;
            $prev = $previas[$idInt];
            // Solo las funciones que cambian toman el número de la versión nueva.
            if ($prev['nombre_publico'] === $nombre && (int) $prev['orden'] === $orden && $prev['estado_normativo'] === $estado
                && (string) $prev['referencia_documento'] === (string) $ref && (int) $prev['activo'] === $activo) continue;
            $upd->bind_param('sissisi', $nombre, $orden, $estado, $ref, $activo, $version, $idInt);
            $upd->execute();
        }
        $upd->close();
        $nombreNueva = trim((string) ($nueva['nombre_publico'] ?? ''));
        if ($nombreNueva !== '') {
            $refNueva = trim((string) ($nueva['referencia_documento'] ?? ''));
            if ($refNueva === '') throw new RuntimeException('Para agregar una función indica el documento y versión normativa que la respalda.');
            $clave = trim(preg_replace('~[^a-z0-9]+~', '_', strtolower(iconv('UTF-8', 'ASCII//TRANSLIT', $nombreNueva) ?: $nombreNueva)), '_') ?: 'funcion';
            $base = $clave; $n = 2;
            while ($conn->query("SELECT 1 FROM wizard_funciones WHERE clave='" . $conn->real_escape_string($clave) . "'")->fetch_row()) $clave = $base . '_' . $n++;
            $estadoNueva = ($nueva['estado_normativo'] ?? '') === 'no_canonizada' ? 'no_canonizada' : 'normativa';
            $ordenNueva = (int) ($nueva['orden'] ?? 0) ?: ((int) $conn->query('SELECT COALESCE(MAX(orden),0) FROM wizard_funciones')->fetch_row()[0] + 10);
            $ins = $conn->prepare('INSERT INTO wizard_funciones (clave, nombre_publico, orden, estado_normativo, referencia_documento, version) VALUES (?, ?, ?, ?, ?, ?)');
            $ins->bind_param('ssisss', $clave, $nombreNueva, $ordenNueva, $estadoNueva, $refNueva, $version);
            $ins->execute();
            $ins->close();
        }
        wizard_funciones_registrar_version($conn, $version, $vigente, trim($nota) ?: null, $adminId);
        $conn->commit();
    } catch (Throwable $e) {
        $conn->rollback();
        throw $e;
    }
}

/** Funciones de un recurso: ['principal' => ?int, 'secundarias' => int[], 'filas' => [...]]. */
function recurso_funciones_de(mysqli $conn, string $tipo, int $recursoId): array
{
    wizard_funciones_asegurar_esquema($conn);
    $stmt = $conn->prepare('SELECT rf.*, f.nombre_publico FROM recurso_funciones rf JOIN wizard_funciones f ON f.id = rf.funcion_id WHERE rf.recurso_tipo = ? AND rf.recurso_id = ? ORDER BY rf.principal DESC, f.orden');
    $stmt->bind_param('si', $tipo, $recursoId);
    $stmt->execute();
    $filas = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
    $stmt->close();
    $principal = null; $secundarias = [];
    foreach ($filas as $f) {
        if ((int) $f['principal'] === 1) $principal = (int) $f['funcion_id'];
        else $secundarias[] = (int) $f['funcion_id'];
    }
    return ['principal' => $principal, 'secundarias' => $secundarias, 'filas' => $filas];
}

/**
 * Reemplaza las funciones de un recurso. La principal no se repite como
 * secundaria. Las que no cambian conservan su versión de catálogo original.
 */
function recurso_funciones_guardar(mysqli $conn, string $tipo, int $recursoId, ?int $principal, array $secundarias): void
{
    wizard_funciones_asegurar_esquema($conn);
    $validas = array_map('intval', array_column(wizard_funciones_catalogo($conn, true), 'id'));
    $principal = $principal && in_array($principal, $validas, true) ? $principal : null;
    $secundarias = array_values(array_unique(array_filter(array_map('intval', $secundarias), static fn($id) => in_array($id, $validas, true) && $id !== $principal)));
    if (!$principal && $secundarias) throw new RuntimeException('Elige primero la función principal; las secundarias son opcionales.');

    $nuevas = [];
    if ($principal) $nuevas[$principal] = 1;
    foreach ($secundarias as $s) $nuevas[$s] = 0;
    $actuales = [];
    foreach (recurso_funciones_de($conn, $tipo, $recursoId)['filas'] as $f) $actuales[(int) $f['funcion_id']] = (int) $f['principal'];
    if ($actuales == $nuevas) return;

    $version = wizard_funciones_version_vigente($conn);
    foreach (array_diff_key($actuales, $nuevas) as $fid => $_) {
        $del = $conn->prepare('DELETE FROM recurso_funciones WHERE recurso_tipo=? AND recurso_id=? AND funcion_id=?');
        $del->bind_param('sii', $tipo, $recursoId, $fid);
        $del->execute();
        $del->close();
    }
    foreach ($nuevas as $fid => $esPrincipal) {
        if (!array_key_exists($fid, $actuales)) {
            $ins = $conn->prepare('INSERT INTO recurso_funciones (recurso_tipo, recurso_id, funcion_id, principal, catalogo_version) VALUES (?, ?, ?, ?, ?)');
            $ins->bind_param('siiis', $tipo, $recursoId, $fid, $esPrincipal, $version);
            $ins->execute();
            $ins->close();
        } elseif ($actuales[$fid] !== $esPrincipal) {
            $up = $conn->prepare('UPDATE recurso_funciones SET principal=? WHERE recurso_tipo=? AND recurso_id=? AND funcion_id=?');
            $up->bind_param('isii', $esPrincipal, $tipo, $recursoId, $fid);
            $up->execute();
            $up->close();
        }
    }
}

/** Fragmento de formulario: función principal + secundarias (Bootstrap). */
function recurso_funciones_campos_html(mysqli $conn, ?int $principal, array $secundarias, string $prefijo = 'funcion'): string
{
    $catalogo = wizard_funciones_catalogo($conn);
    $h = '<div class="row g-2" data-funciones-campos>';
    $h .= '<div class="col-md-5"><label class="form-label">Función principal</label><select class="form-select" name="' . $prefijo . '_principal" data-funcion-principal><option value="">— Sin asignar —</option>';
    foreach ($catalogo as $f) {
        $h .= '<option value="' . (int) $f['id'] . '"' . ((int) $f['id'] === $principal ? ' selected' : '') . '>' . htmlspecialchars($f['nombre_publico']) . '</option>';
    }
    $h .= '</select></div><div class="col-md-7"><label class="form-label">Funciones secundarias <span class="text-muted small">(opcionales)</span></label><div class="d-flex flex-wrap gap-2">';
    foreach ($catalogo as $f) {
        $fid = (int) $f['id'];
        $h .= '<label class="border rounded px-2 py-1 small" data-funcion-secundaria="' . $fid . '"><input type="checkbox" class="form-check-input me-1" name="' . $prefijo . '_secundarias[]" value="' . $fid . '"' . (in_array($fid, $secundarias, true) ? ' checked' : '') . '>' . htmlspecialchars($f['nombre_publico']) . '</label>';
    }
    $h .= '</div><div class="form-text">Agrega secundarias solo si el recurso las trabaja de forma sustantiva. Las funciones clasifican el propósito pedagógico; no deciden qué dato de Mi proceso se modifica.</div></div></div>';
    $h .= '<script>(function(){var c=document.currentScript.previousElementSibling;var s=c.querySelector("[data-funcion-principal]");function f(){c.querySelectorAll("[data-funcion-secundaria]").forEach(function(l){var o=l.getAttribute("data-funcion-secundaria")===s.value;l.classList.toggle("d-none",o);if(o)l.querySelector("input").checked=false;});}s.addEventListener("change",f);f();})();</script>';
    return $h;
}
