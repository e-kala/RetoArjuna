<?php
/**
 * Arquitectura Red Arjuna v1.1, fase 1 / P0, sobre comisiones.php y red_mercadeo.php:
 *
 *  - Planes versionados (comision_planes): tasas N1/N2/N3, tope y retención
 *    por producto (lista de contenidos) o por categoría, con vigencia.
 *    Estados guardados: borrador → aprobado → archivado. «Programado»,
 *    «vigente» y «finalizado» salen de la vigencia de un plan aprobado. Un
 *    plan ya usado en ventas no se edita: se crea una versión nueva.
 *  - Resolución (por cada venta): plan del producto → % específico del
 *    contenido (comision_reglas) → plan de su categoría → general (config).
 *    Presenciales y físicos NO heredan la general («no activar por herencia
 *    accidental»): solo pagan con un plan propio.
 *  - Base neta = cobrado sin IVA (config.iva_pct). Tope por venta.
 *  - Retención por tipo, calculada al confirmar el pago; en presenciales,
 *    al menos N días después del evento.
 *  - Instantánea inmutable por venta (comision_ventas): plan, base, impuesto,
 *    beneficiarios, rango de cada uno, cadena y retención. El nivel 2 y el 3
 *    se fijan al CONFIRMAR el pago, con el rango de ese momento.
 *  - Reembolsos parciales/totales y contracargos (comisiones_reconciliar):
 *    nunca se borra nada. Lo que no se ha cobrado se cancela; lo cobrado o
 *    parcial genera ajustes (filas movimiento='ajuste', monto negativo o
 *    compensatorio), idempotentes porque se calcula contra un objetivo.
 *
 * Todo esto solo corre con comision_config.motor_planes = 1 («bandera»).
 * Apagado, comisiones.php se comporta exactamente como antes; solo se
 * guarda además la instantánea de cada venta (plan «GENERAL-LEGADO»).
 *
 * P1/P0 restante (origen, invitaciones, reparto 70/30, descuentos y becas,
 * recurrencia): backend/red_relaciones.php, con sus propios interruptores.
 */

require_once __DIR__ . '/red_relaciones.php';

const PLANES_CATEGORIAS = [
    'autogestivo' => 'Cursos autogestivos',
    'evento_online' => 'Eventos online (Reto)',
    'presencial' => 'Eventos presenciales',
    'fisico' => 'Productos físicos',
    'membresia' => 'Membresías',
];
const PLANES_SIN_HERENCIA = ['presencial', 'fisico'];

function planes_asegurar_esquema(mysqli $conn): void
{
    static $listo = false;
    if ($listo) return;
    $listo = true;
    $sql = [
        "ALTER TABLE comision_config ADD COLUMN IF NOT EXISTS motor_planes TINYINT(1) NOT NULL DEFAULT 0",
        "ALTER TABLE comision_config ADD COLUMN IF NOT EXISTS tope_ordinario_pct DECIMAL(5,2) NOT NULL DEFAULT 35.00",
        "ALTER TABLE comision_config ADD COLUMN IF NOT EXISTS iva_pct DECIMAL(5,2) NOT NULL DEFAULT 16.00",
        "ALTER TABLE comision_config ADD COLUMN IF NOT EXISTS retencion_online SMALLINT UNSIGNED NOT NULL DEFAULT 15",
        "ALTER TABLE comision_config ADD COLUMN IF NOT EXISTS retencion_membresia SMALLINT UNSIGNED NOT NULL DEFAULT 10",
        "ALTER TABLE comision_config ADD COLUMN IF NOT EXISTS retencion_presencial_post SMALLINT UNSIGNED NOT NULL DEFAULT 7",
        "ALTER TABLE comision_config ADD COLUMN IF NOT EXISTS retencion_fisico SMALLINT UNSIGNED NOT NULL DEFAULT 15",
        "CREATE TABLE IF NOT EXISTS comision_planes (id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY, clave VARCHAR(60) NOT NULL, version SMALLINT UNSIGNED NOT NULL DEFAULT 1, nombre VARCHAR(140) NOT NULL, alcance ENUM('categoria','items') NOT NULL DEFAULT 'categoria', categoria VARCHAR(30) NULL, n1_pct DECIMAL(5,2) NOT NULL DEFAULT 0, n2_pct DECIMAL(5,2) NOT NULL DEFAULT 0, n3_pct DECIMAL(5,2) NOT NULL DEFAULT 0, tope_pct DECIMAL(5,2) NOT NULL DEFAULT 35, dias_retencion SMALLINT UNSIGNED NULL, estado ENUM('borrador','aprobado','archivado') NOT NULL DEFAULT 'borrador', vigencia_desde DATETIME NULL, vigencia_hasta DATETIME NULL, motivo TEXT NULL, excepcion_motivo TEXT NULL, autor_id INT UNSIGNED NULL, aprobado_por INT UNSIGNED NULL, aprobado_at DATETIME NULL, sustituye_id INT UNSIGNED NULL, created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP, updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP, UNIQUE KEY uq_plan_clave_version (clave,version), KEY idx_plan_estado (estado,categoria)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",
        "CREATE TABLE IF NOT EXISTS comision_plan_items (plan_id INT UNSIGNED NOT NULL, tipo ENUM('curso','evento','producto','membresia') NOT NULL, item_id INT UNSIGNED NOT NULL, PRIMARY KEY (plan_id,tipo,item_id), KEY idx_plan_items_item (tipo,item_id), CONSTRAINT fk_plan_items_plan FOREIGN KEY (plan_id) REFERENCES comision_planes(id) ON DELETE CASCADE) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",
        "CREATE TABLE IF NOT EXISTS comision_ventas (id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY, pago_id INT UNSIGNED NULL, membresia_suscripcion_id INT UNSIGNED NULL, comprador_id INT UNSIGNED NOT NULL, tipo ENUM('curso','evento','producto','membresia') NOT NULL, item_id INT UNSIGNED NOT NULL, categoria VARCHAR(30) NULL, motor ENUM('legado','v11') NOT NULL DEFAULT 'legado', fuente VARCHAR(30) NULL, plan_id INT UNSIGNED NULL, plan_clave VARCHAR(60) NULL, plan_version SMALLINT UNSIGNED NULL, moneda CHAR(3) NOT NULL DEFAULT 'MXN', monto_cobrado DECIMAL(10,2) NOT NULL, impuesto DECIMAL(10,2) NOT NULL DEFAULT 0, base DECIMAL(10,2) NOT NULL, tope_pct DECIMAL(5,2) NULL, presupuesto_max DECIMAL(10,2) NULL, comision_devengada DECIMAL(10,2) NOT NULL DEFAULT 0, margen_no_devengado DECIMAL(10,2) NULL, fraccion_reembolsada DECIMAL(9,6) NOT NULL DEFAULT 0, contracargo ENUM('ninguno','abierto','perdido','ganado') NOT NULL DEFAULT 'ninguno', confirmada_at DATETIME NULL, instantanea LONGTEXT NULL, created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP, updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP, UNIQUE KEY uq_ventas_pago (pago_id), UNIQUE KEY uq_ventas_membresia (membresia_suscripcion_id), KEY idx_ventas_plan (plan_id), CONSTRAINT fk_ventas_comprador FOREIGN KEY (comprador_id) REFERENCES usuarios_perfil(id) ON DELETE CASCADE, CONSTRAINT fk_ventas_pago FOREIGN KEY (pago_id) REFERENCES pagos(id) ON DELETE SET NULL) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",
        "CREATE TABLE IF NOT EXISTS comision_auditoria (id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY, actor_id INT UNSIGNED NULL, accion VARCHAR(60) NOT NULL, entidad VARCHAR(40) NOT NULL, entidad_id BIGINT UNSIGNED NULL, motivo TEXT NULL, detalle LONGTEXT NULL, created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP, KEY idx_aud_entidad (entidad,entidad_id), KEY idx_aud_fecha (created_at)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",
        "ALTER TABLE comisiones ADD COLUMN IF NOT EXISTS venta_id BIGINT UNSIGNED NULL",
        "ALTER TABLE comisiones ADD COLUMN IF NOT EXISTS movimiento ENUM('comision','ajuste') NOT NULL DEFAULT 'comision'",
        "ALTER TABLE comisiones ADD COLUMN IF NOT EXISTS ajuste_de_id BIGINT UNSIGNED NULL",
        "ALTER TABLE comisiones ADD COLUMN IF NOT EXISTS ajuste_motivo VARCHAR(255) NULL",
        "ALTER TABLE comisiones ADD COLUMN IF NOT EXISTS cancelada_ref VARCHAR(120) NULL",
        "ALTER TABLE comisiones ADD KEY IF NOT EXISTS idx_comisiones_venta (venta_id)",
        "ALTER TABLE comisiones ADD KEY IF NOT EXISTS idx_comisiones_ajuste (ajuste_de_id)",
        "ALTER TABLE comision_retiros ADD COLUMN IF NOT EXISTS recalculado_at DATETIME NULL",
    ];
    foreach ($sql as $consulta) {
        if (!$conn->query($consulta)) throw new RuntimeException('No se pudieron preparar los planes de comisión: ' . $conn->error);
    }
    // Planes propuestos en la v1.1 (sección 05), como BORRADOR: no pagan nada
    // hasta que administración los apruebe. Solo la primera vez.
    if (!(int) $conn->query('SELECT COUNT(*) FROM comision_planes')->fetch_row()[0]) {
        $conn->query("INSERT INTO comision_planes (clave,version,nombre,alcance,categoria,n1_pct,n2_pct,n3_pct,tope_pct,vigencia_desde,vigencia_hasta,motivo,excepcion_motivo) VALUES
            ('RAO-2026-12-PILOTO',1,'Piloto diciembre','items',NULL,33,5,3,41,'2026-12-01 00:00:00','2026-12-31 23:59:59','Arquitectura Red Arjuna v1.1, sección 05 (pendiente de aprobación).','Excepción temporal del piloto de diciembre: tope 41% (máximo teórico con ambos niveles calificados).'),
            ('RETO-ONLINE',1,'Reto online','categoria','evento_online',23,7,5,35,NULL,NULL,'Arquitectura Red Arjuna v1.1, sección 05 (pendiente de aprobación).',NULL),
            ('AUTOGESTIVOS',1,'Cursos autogestivos','categoria','autogestivo',25,7,3,35,NULL,NULL,'Arquitectura Red Arjuna v1.1, sección 05 (pendiente de aprobación).',NULL),
            ('MEMBRESIAS',1,'Membresías','categoria','membresia',15,5,3,23,NULL,NULL,'Arquitectura Red Arjuna v1.1, sección 05 (pendiente de aprobación).',NULL)");
    }
    red11_asegurar_esquema($conn);
}

function comisiones_motor_activo(mysqli $conn): bool
{
    return (int) (comisiones_config($conn)['motor_planes'] ?? 0) === 1;
}

function comisiones_auditar(mysqli $conn, ?int $actorId, string $accion, string $entidad, ?int $entidadId, ?string $motivo = null, $detalle = null): void
{
    $json = $detalle === null ? null : json_encode($detalle, JSON_UNESCAPED_UNICODE);
    $s = $conn->prepare('INSERT INTO comision_auditoria (actor_id,accion,entidad,entidad_id,motivo,detalle) VALUES (?,?,?,?,?,?)');
    $s->bind_param('ississ', $actorId, $accion, $entidad, $entidadId, $motivo, $json);
    $s->execute();
    $s->close();
}

/** Categoría comercial de un contenido (para planes por categoría y retención). */
function comisiones_categoria(mysqli $conn, string $tipo, int $itemId): string
{
    if ($tipo === 'curso') return 'autogestivo';
    if ($tipo === 'producto') return 'fisico';
    if ($tipo === 'membresia') return 'membresia';
    $s = $conn->prepare('SELECT tipo FROM eventos WHERE id=?');
    $s->bind_param('i', $itemId);
    $s->execute();
    $t = (string) ($s->get_result()->fetch_row()[0] ?? 'online');
    $s->close();
    return $t === 'presencial' ? 'presencial' : 'evento_online';
}

/** Estado que se muestra: borrador | programado | vigente | finalizado | archivado. */
function planes_estado_efectivo(array $p, ?string $ahora = null): string
{
    if ($p['estado'] !== 'aprobado') return $p['estado'];
    $ahora = $ahora ?? date('Y-m-d H:i:s');
    if (!empty($p['vigencia_desde']) && $ahora < $p['vigencia_desde']) return 'programado';
    if (!empty($p['vigencia_hasta']) && $ahora >= $p['vigencia_hasta']) return 'finalizado';
    return 'vigente';
}

function planes_items(mysqli $conn, int $planId): array
{
    $s = $conn->prepare('SELECT tipo,item_id FROM comision_plan_items WHERE plan_id=? ORDER BY tipo,item_id');
    $s->bind_param('i', $planId);
    $s->execute();
    $r = $s->get_result()->fetch_all(MYSQLI_ASSOC);
    $s->close();
    return $r;
}

/** Recorta N3, luego N2, luego N1 para que la suma no pase del tope. */
function planes_aplicar_tope(float $n1, float $n2, float $n3, float $tope): array
{
    $recorte = false;
    foreach ([3, 2, 1] as $nivel) {
        $suma = $n1 + $n2 + $n3;
        if ($suma <= $tope + 0.0001) break;
        $exceso = $suma - $tope;
        $recorte = true;
        if ($nivel === 3) $n3 = max(0, $n3 - $exceso);
        elseif ($nivel === 2) $n2 = max(0, $n2 - $exceso);
        else $n1 = max(0, $n1 - $exceso);
    }
    return [round($n1, 2), round($n2, 2), round($n3, 2), $recorte];
}

/**
 * Qué paga un contenido con el motor v1.1 (no mira la bandera: la vista
 * previa del admin también lo usa). null = no genera comisión.
 * Devuelve fuente, plan (fila o null), n1/n2/n3, tope, dias_retencion (null =
 * por categoría), categoria y recortado (si el tope recortó niveles).
 */
function planes_resolver(mysqli $conn, string $tipo, int $itemId, ?array $cfg = null, ?string $fecha = null): ?array
{
    $cfg = $cfg ?? comisiones_config($conn);
    if (!(int) $cfg['activo']) return null;
    $regla = comisiones_regla($conn, $tipo, $itemId);
    $estadoRegla = comisiones_regla_estado($regla);
    if ($estadoRegla === 'excluido' || comisiones_item_gratuito($conn, $tipo, $itemId)) return null;
    $fecha = $fecha ?? date('Y-m-d H:i:s');
    $categoria = comisiones_categoria($conn, $tipo, $itemId);
    $vigente = "p.estado='aprobado' AND (p.vigencia_desde IS NULL OR p.vigencia_desde<=?) AND (p.vigencia_hasta IS NULL OR p.vigencia_hasta>?)";

    $s = $conn->prepare("SELECT p.* FROM comision_planes p JOIN comision_plan_items i ON i.plan_id=p.id WHERE i.tipo=? AND i.item_id=? AND $vigente ORDER BY p.vigencia_desde DESC, p.id DESC LIMIT 1");
    $s->bind_param('siss', $tipo, $itemId, $fecha, $fecha);
    $s->execute();
    $plan = $s->get_result()->fetch_assoc() ?: null;
    $s->close();
    $fuente = $plan ? 'plan_producto' : null;
    $tope = (float) $cfg['tope_ordinario_pct'];

    if (!$plan && $estadoRegla === 'vigente') {
        $fuente = 'especifica';
        $n1 = (float) ($regla['porcentaje'] !== null ? $regla['porcentaje'] : $cfg['porcentaje_default']);
        $n2 = (float) $cfg['nivel2_pct'];
        $n3 = (float) $cfg['nivel3_pct'];
    }
    if (!$plan && !$fuente) {
        $s = $conn->prepare("SELECT p.* FROM comision_planes p WHERE p.alcance='categoria' AND p.categoria=? AND $vigente ORDER BY p.vigencia_desde DESC, p.id DESC LIMIT 1");
        $s->bind_param('sss', $categoria, $fecha, $fecha);
        $s->execute();
        $plan = $s->get_result()->fetch_assoc() ?: null;
        $s->close();
        if ($plan) $fuente = 'plan_categoria';
    }
    if ($plan) {
        $n1 = (float) $plan['n1_pct'];
        $n2 = (float) $plan['n2_pct'];
        $n3 = (float) $plan['n3_pct'];
        $tope = (float) $plan['tope_pct'];
    } elseif (!$fuente) {
        if (in_array($categoria, PLANES_SIN_HERENCIA, true) || !(int) ($cfg['general_activa'] ?? 1)) return null;
        $fuente = 'general';
        $n1 = (float) $cfg['porcentaje_default'];
        $n2 = (float) $cfg['nivel2_pct'];
        $n3 = (float) $cfg['nivel3_pct'];
    }
    if (!(int) ($cfg['red_activa'] ?? 0)) { $n2 = 0.0; $n3 = 0.0; }
    [$n1, $n2, $n3, $recortado] = planes_aplicar_tope($n1, $n2, $n3, $tope);
    if ($n1 <= 0 && $n2 <= 0 && $n3 <= 0) return null;
    return [
        'fuente' => $fuente, 'plan' => $plan, 'n1' => $n1, 'n2' => $n2, 'n3' => $n3, 'tope' => $tope,
        'dias_retencion' => $plan && $plan['dias_retencion'] !== null ? (int) $plan['dias_retencion'] : null,
        'categoria' => $categoria, 'recortado' => $recortado,
    ];
}

/** Monto cobrado → [base, impuesto] con el IVA de la config (precios con IVA incluido). */
function planes_base_neta(float $cobrado, array $cfg): array
{
    $iva = max(0, (float) ($cfg['iva_pct'] ?? 0));
    $base = round($cobrado / (1 + $iva / 100), 2);
    return [$base, round($cobrado - $base, 2)];
}

/** Texto de la retención para el promotor (única o por tipo si el motor v1.1 está encendido). */
function comisiones_texto_retencion(array $cfg): string
{
    if (!(int) ($cfg['motor_planes'] ?? 0)) return (int) $cfg['dias_retencion'] . ' días';
    return (int) $cfg['retencion_online'] . ' días en cursos y eventos online, ' . (int) $cfg['retencion_membresia'] . ' en membresías y, en eventos presenciales, hasta ' . (int) $cfg['retencion_presencial_post'] . ' días después del evento';
}

/* ───────────── Venta: registro, confirmación e instantánea ───────────── */

function comisiones_venta_por(mysqli $conn, string $campo, int $refId, string $cobroRef = ''): ?array
{
    if (!in_array($campo, ['pago_id', 'membresia_suscripcion_id'], true)) return null;
    $s = $conn->prepare("SELECT * FROM comision_ventas WHERE $campo=? AND cobro_ref=?");
    $s->bind_param('is', $refId, $cobroRef);
    $s->execute();
    $v = $s->get_result()->fetch_assoc() ?: null;
    $s->close();
    return $v;
}

/**
 * Crea la venta y su comisión directa (nivel 1) con el motor v1.1. Los
 * niveles 2 y 3 se generan al confirmar el pago (comisiones_venta_confirmar).
 */
function comisiones_venta_registrar_v11(mysqli $conn, string $campo, int $refId, int $compradorId, string $tipo, int $itemId, float $cobrado, ?array $promotor, ?array $atribucion = null, string $cobroRef = '', ?int $cuponId = null): void
{
    $cfg = comisiones_config($conn);
    $res = planes_resolver($conn, $tipo, $itemId, $cfg);
    if (!$res) return;
    [$base, $impuesto] = planes_base_neta($cobrado, $cfg);
    if ($base <= 0) return;
    $reparto = $atribucion['reparto'] ?? null;
    $detalle = $atribucion['detalle'] ?? ['escenario' => $promotor ? 'vendedor' : 'sin_beneficiario'];
    if (!$promotor && !$reparto) return;
    $plan = $res['plan'];
    $planId = $plan ? (int) $plan['id'] : null;
    $clave = $plan ? $plan['clave'] : ($res['fuente'] === 'especifica' ? 'ESPECIFICA' : 'GENERAL');
    $version = $plan ? (int) $plan['version'] : null;
    $presupuesto = round($base * $res['tope'] / 100, 2);
    $inst = [
        'version_instantanea' => 2,
        'plan' => ['id' => $planId, 'clave' => $clave, 'version' => $version, 'nombre' => $plan['nombre'] ?? null, 'fuente' => $res['fuente'],
            'n1' => $res['n1'], 'n2' => $res['n2'], 'n3' => $res['n3'], 'tope' => $res['tope'], 'recortado' => $res['recortado'],
            'dias_retencion' => $res['dias_retencion']],
        'importe' => ['cobrado' => $cobrado, 'moneda' => 'MXN', 'iva_pct' => (float) $cfg['iva_pct'], 'impuesto' => $impuesto, 'base' => $base, 'cupon_id' => $cuponId],
        'origen' => ['modalidad' => comisiones_ref_cookie_codigo() !== null ? 'enlace' : 'cliente_permanente', 'promotor_id' => $promotor ? (int) $promotor['id'] : null, 'usuario_id' => $promotor ? (int) $promotor['usuario_id'] : null],
        'atribucion' => $detalle,
        'reparto' => $reparto ? ['pct_origen' => $reparto['pct_origen'], 'eleccion' => $reparto['eleccion'], 'origen_promotor_id' => $reparto['origen'] ? (int) $reparto['origen']['id'] : null, 'origen_usuario_id' => $reparto['origen_usuario_id'] ?? null, 'vendedor_promotor_id' => (int) $reparto['vendedor']['id'], 'redondeo' => 'c=round(base*n1/100,2); origen=round(c*pct,2); vendedor=c-origen', 'cadena' => 'vendedor'] : null,
        'cobro_ref' => $cobroRef,
        'retencion' => ['categoria' => $res['categoria'], 'cfg' => ['online' => (int) $cfg['retencion_online'], 'membresia' => (int) $cfg['retencion_membresia'], 'presencial_post' => (int) $cfg['retencion_presencial_post'], 'fisico' => (int) $cfg['retencion_fisico']]],
        'registrada_at' => date('c'),
    ];
    $json = json_encode($inst, JSON_UNESCAPED_UNICODE);
    $pagoId = $campo === 'pago_id' ? $refId : null;
    $susId = $campo === 'membresia_suscripcion_id' ? $refId : null;
    $escenario = mb_substr((string) ($detalle['escenario'] ?? ''), 0, 40);
    $origenU = $detalle['origen_usuario_id'] ?? null;
    $vendU = $detalle['vendedor_usuario_id'] ?? ($promotor ? (int) $promotor['usuario_id'] : null);
    $eleccion = $reparto['eleccion'] ?? null;
    $s = $conn->prepare("INSERT IGNORE INTO comision_ventas (pago_id,membresia_suscripcion_id,cobro_ref,comprador_id,tipo,item_id,categoria,motor,fuente,plan_id,plan_clave,plan_version,monto_cobrado,impuesto,base,tope_pct,presupuesto_max,instantanea,escenario,origen_usuario_id,vendedor_usuario_id,eleccion_comprador,cupon_id) VALUES (?,?,?,?,?,?,?,'v11',?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)");
    $s->bind_param('iisisissisidddddssiisi', $pagoId, $susId, $cobroRef, $compradorId, $tipo, $itemId, $res['categoria'], $res['fuente'], $planId, $clave, $version, $cobrado, $impuesto, $base, $res['tope'], $presupuesto, $json, $escenario, $origenU, $vendU, $eleccion, $cuponId);
    $s->execute();
    $nueva = $s->affected_rows > 0;
    $s->close();
    // Ya registrada (reintento del mismo cobro): no se vuelve a calcular nada.
    if (!$nueva) return;
    $venta = comisiones_venta_por($conn, $campo, $refId, $cobroRef);
    if (!$venta || $venta['motor'] !== 'v11') return;
    $ventaId = (int) $venta['id'];
    foreach (red11_filas_directas($base, (float) $res['n1'], $promotor, $reparto) as $f) {
        $s = $conn->prepare("INSERT IGNORE INTO comisiones (promotor_id,nivel,comprador_id,pago_id,membresia_suscripcion_id,cobro_ref,tipo,item_id,monto_base,porcentaje,monto_comision,venta_id,reparto_rol) VALUES (?,1,?,?,?,?,?,?,?,?,?,?,?)");
        $s->bind_param('iiiissidddis', $f['promotor']['id'], $compradorId, $pagoId, $susId, $cobroRef, $tipo, $itemId, $f['base'], $f['pct'], $f['monto'], $ventaId, $f['rol']);
        $s->execute();
        $s->close();
    }
}

/** Instantánea mínima de una venta del motor anterior (para auditoría y reembolsos). */
function comisiones_venta_registrar_legado(mysqli $conn, string $campo, int $refId): void
{
    $s = $conn->prepare("SELECT * FROM comisiones WHERE $campo=? AND nivel=1 AND movimiento='comision'");
    $s->bind_param('i', $refId);
    $s->execute();
    $c = $s->get_result()->fetch_assoc();
    $s->close();
    if (!$c) return;
    $cfg = comisiones_config($conn);
    $inst = json_encode(['version_instantanea' => 1, 'plan' => ['clave' => 'GENERAL-LEGADO', 'n1' => (float) $c['porcentaje'], 'n2' => (float) $cfg['nivel2_pct'], 'n3' => (float) $cfg['nivel3_pct'], 'tope' => null], 'importe' => ['cobrado' => (float) $c['monto_base'], 'base' => (float) $c['monto_base'], 'impuesto' => 0], 'retencion' => ['dias' => (int) $cfg['dias_retencion']], 'registrada_at' => date('c')], JSON_UNESCAPED_UNICODE);
    $pagoId = $campo === 'pago_id' ? $refId : null;
    $susId = $campo === 'membresia_suscripcion_id' ? $refId : null;
    $cat = comisiones_categoria($conn, $c['tipo'], (int) $c['item_id']);
    $s = $conn->prepare("INSERT IGNORE INTO comision_ventas (pago_id,membresia_suscripcion_id,comprador_id,tipo,item_id,categoria,motor,fuente,plan_clave,monto_cobrado,impuesto,base,instantanea) VALUES (?,?,?,?,?,?,'legado','general','GENERAL-LEGADO',?,0,?,?)");
    $s->bind_param('iiisisdds', $pagoId, $susId, $c['comprador_id'], $c['tipo'], $c['item_id'], $cat, $c['monto_base'], $c['monto_base'], $inst);
    $s->execute();
    $s->close();
    $v = comisiones_venta_por($conn, $campo, $refId);
    if ($v) $conn->query("UPDATE comisiones SET venta_id=" . (int) $v['id'] . " WHERE $campo=" . (int) $refId . " AND venta_id IS NULL");
}

/** Fecha en que se libera una venta v1.1 confirmada ahora. */
function comisiones_venta_disponible_at(mysqli $conn, array $venta): string
{
    $inst = json_decode((string) $venta['instantanea'], true) ?: [];
    $ret = $inst['retencion']['cfg'] ?? [];
    $dias = $inst['plan']['dias_retencion'] ?? null;
    $cat = (string) $venta['categoria'];
    if ($dias === null) {
        $dias = match ($cat) {
            'membresia' => (int) ($ret['membresia'] ?? 10),
            'fisico' => (int) ($ret['fisico'] ?? 15),
            default => (int) ($ret['online'] ?? 15),
        };
    }
    $ts = time() + max(0, (int) $dias) * 86400;
    if ($cat === 'presencial' && $venta['tipo'] === 'evento') {
        $s = $conn->prepare('SELECT COALESCE(fecha_fin, fecha_inicio) FROM eventos WHERE id=?');
        $s->bind_param('i', $venta['item_id']);
        $s->execute();
        $fin = $s->get_result()->fetch_row()[0] ?? null;
        $s->close();
        if ($fin) $ts = max($ts, strtotime((string) $fin) + max(0, (int) ($ret['presencial_post'] ?? 7)) * 86400);
    }
    return date('Y-m-d H:i:s', $ts);
}

/**
 * Pago confirmado de una venta v1.1: fija retención, genera niveles 2 y 3
 * con el rango de este momento y completa la instantánea. Idempotente.
 */
function comisiones_venta_confirmar(mysqli $conn, array $venta): void
{
    if ($venta['confirmada_at']) return;
    $campo = $venta['pago_id'] !== null ? 'pago_id' : 'membresia_suscripcion_id';
    $refId = (int) ($venta['pago_id'] ?? $venta['membresia_suscripcion_id']);
    $disponible = comisiones_venta_disponible_at($conn, $venta);
    $s = $conn->prepare("UPDATE comisiones SET estado='pendiente', disponible_at=? WHERE venta_id=? AND estado='esperando_pago'");
    $s->bind_param('si', $disponible, $venta['id']);
    $s->execute();
    $s->close();
    $inst = json_decode((string) $venta['instantanea'], true) ?: [];
    red_generar_niveles($conn, $campo, $refId, [2 => (float) ($inst['plan']['n2'] ?? 0), 3 => (float) ($inst['plan']['n3'] ?? 0)], (int) $venta['id']);
    $benef = [];
    $total = 0.0;
    foreach ($conn->query("SELECT c.id,c.nivel,c.reparto_rol,c.promotor_id,c.porcentaje,c.monto_comision,p.usuario_id FROM comisiones c JOIN comision_promotores p ON p.id=c.promotor_id WHERE c.venta_id=" . (int) $venta['id'] . " AND c.movimiento='comision' AND c.estado<>'cancelada' ORDER BY c.nivel") as $c) {
        $rango = red_rango($conn, (int) $c['usuario_id']);
        $benef[] = ['nivel' => (int) $c['nivel'], 'reparto_rol' => $c['reparto_rol'], 'comision_id' => (int) $c['id'], 'promotor_id' => (int) $c['promotor_id'], 'usuario_id' => (int) $c['usuario_id'], 'rango' => $rango['rango']['nombre'] ?? null, 'rango_origen' => $rango['origen'] ?? null, 'pct' => (float) $c['porcentaje'], 'monto' => (float) $c['monto_comision']];
        $total += (float) $c['monto_comision'];
    }
    $inst['beneficiarios'] = $benef;
    $inst['retencion']['disponible_at'] = $disponible;
    $inst['confirmada_at'] = date('c');
    $json = json_encode($inst, JSON_UNESCAPED_UNICODE);
    $margen = $venta['presupuesto_max'] !== null ? round((float) $venta['presupuesto_max'] - $total, 2) : null;
    $s = $conn->prepare('UPDATE comision_ventas SET confirmada_at=NOW(), comision_devengada=?, margen_no_devengado=?, instantanea=? WHERE id=? AND confirmada_at IS NULL');
    $s->bind_param('ddsi', $total, $margen, $json, $venta['id']);
    $s->execute();
    $s->close();
}

/* ───────────── Reembolsos, contracargos y ajustes ───────────── */

/** Recalcula el monto de un retiro abierto después de un ajuste y lo marca para revisión. */
function comisiones_retiro_recalcular(mysqli $conn, int $retiroId, string $nota): void
{
    $s = $conn->prepare("UPDATE comision_retiros r SET monto=(SELECT COALESCE(SUM(c.monto_comision),0) FROM comisiones c WHERE c.retiro_id=r.id AND c.estado='solicitada'), recalculado_at=NOW(), nota=CONCAT_WS(' · ', NULLIF(nota,''), ?) WHERE r.id=? AND r.estado='solicitado'");
    $s->bind_param('si', $nota, $retiroId);
    $s->execute();
    $s->close();
}

/**
 * Lleva lo revertido de una venta a la fracción objetivo (0 = nada, 1 = todo).
 * Idempotente: compara contra lo ya revertido de cada comisión y solo mueve
 * la diferencia (repetir un webhook no duplica nada). Nunca borra:
 *   - sin cobrar (esperando pago / en retención / disponible / solicitada) y
 *     reversión total sin ajustes previos → se cancela (si estaba en un retiro
 *     abierto, sale de él y el retiro se recalcula);
 *   - en otro caso → fila de ajuste (negativa, o positiva para compensar un
 *     contracargo ganado), en el estado que corresponde a la comisión.
 * Devuelve el monto neto movido (negativo = se descontó).
 */
function comisiones_reconciliar(mysqli $conn, int $ventaId, float $objetivo, string $ref, string $motivo): float
{
    $objetivo = max(0.0, min(1.0, $objetivo));
    $movido = 0.0;
    $retirosTocados = [];
    $propia = !$conn->begin_transaction() ? false : true;
    try {
        $filas = $conn->query("SELECT * FROM comisiones WHERE venta_id=$ventaId AND movimiento='comision' FOR UPDATE")->fetch_all(MYSQLI_ASSOC);
        foreach ($filas as $c) {
            $id = (int) $c['id'];
            $monto = (float) $c['monto_comision'];
            $ajustes = (float) $conn->query("SELECT COALESCE(SUM(monto_comision),0) FROM comisiones WHERE ajuste_de_id=$id AND movimiento='ajuste' AND estado<>'cancelada'")->fetch_row()[0];
            $ya = $c['estado'] === 'cancelada' ? $monto : -$ajustes;
            $meta = round($monto * $objetivo, 2);
            $delta = round($meta - $ya, 2);
            if (abs($delta) < 0.01) continue;
            if ($delta > 0) {
                $total = abs($ajustes) < 0.005 && $meta >= $monto - 0.005;
                if ($c['estado'] === 'esperando_pago' || ($total && in_array($c['estado'], ['pendiente', 'disponible', 'solicitada'], true))) {
                    $s = $conn->prepare("UPDATE comisiones SET estado='cancelada', cancelada_ref=?, retiro_id=NULL WHERE id=?");
                    $s->bind_param('si', $ref, $id);
                    $s->execute();
                    $s->close();
                    if ($c['estado'] === 'solicitada' && $c['retiro_id']) $retirosTocados[(int) $c['retiro_id']] = true;
                    $movido -= $monto - $ya;
                    continue;
                }
                $movido += comisiones_insertar_ajuste($conn, $c, -$delta, $ref, $motivo, $retirosTocados);
            } else {
                if ($c['estado'] === 'cancelada') {
                    // Contracargo ganado (o reembolso revertido): la comisión vuelve a retención.
                    $s = $conn->prepare("UPDATE comisiones SET estado='pendiente', cancelada_ref=NULL, disponible_at=GREATEST(COALESCE(disponible_at,NOW()),NOW()) WHERE id=?");
                    $s->bind_param('i', $id);
                    $s->execute();
                    $s->close();
                    $movido += $monto;
                    $c['estado'] = 'pendiente';
                    if ($meta > 0) $movido += comisiones_insertar_ajuste($conn, $c, -$meta, $ref, $motivo, $retirosTocados);
                    continue;
                }
                $movido += comisiones_insertar_ajuste($conn, $c, -$delta, $ref . ':compensa', $motivo, $retirosTocados);
            }
        }
        foreach (array_keys($retirosTocados) as $retiroId) comisiones_retiro_recalcular($conn, $retiroId, 'Recalculado por ' . $motivo);
        if ($propia) $conn->commit();
    } catch (Throwable $e) {
        if ($propia) $conn->rollback();
        throw $e;
    }
    // Comisiones vivas + sus ajustes (los ajustes también llevan venta_id).
    $total = (float) $conn->query("SELECT COALESCE(SUM(monto_comision),0) FROM comisiones WHERE venta_id=$ventaId AND estado<>'cancelada'")->fetch_row()[0];
    $conn->query("UPDATE comision_ventas SET comision_devengada=" . round($total, 2) . ", margen_no_devengado=IF(presupuesto_max IS NULL,NULL,presupuesto_max-" . round($total, 2) . ") WHERE id=$ventaId");
    return round($movido, 2);
}

/** Inserta un ajuste (monto con signo) de la comisión $c. Devuelve el monto. */
function comisiones_insertar_ajuste(mysqli $conn, array $c, float $monto, string $ref, string $motivo, array &$retirosTocados): float
{
    $monto = round($monto, 2);
    if (abs($monto) < 0.01) return 0.0;
    $original = (float) $c['monto_comision'];
    $base = $original != 0.0 ? round((float) $c['monto_base'] * $monto / $original, 2) : 0.0;
    $estado = match ($c['estado']) {
        'pendiente', 'esperando_pago' => 'pendiente',
        'solicitada' => 'solicitada',
        default => 'disponible',
    };
    $retiro = $estado === 'solicitada' ? (int) $c['retiro_id'] : null;
    if ($retiro) $retirosTocados[$retiro] = true;
    $disp = $estado === 'pendiente' ? ($c['disponible_at'] ?: date('Y-m-d H:i:s')) : date('Y-m-d H:i:s');
    $nota = mb_substr($motivo, 0, 200) . ' [' . mb_substr($ref, 0, 50) . ']';
    $s = $conn->prepare("INSERT INTO comisiones (promotor_id,nivel,origen_promotor_id,comprador_id,tipo,item_id,monto_base,porcentaje,monto_comision,estado,disponible_at,retiro_id,venta_id,movimiento,ajuste_de_id,ajuste_motivo) VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,'ajuste',?,?)");
    $s->bind_param('iiiisidddssiiis', $c['promotor_id'], $c['nivel'], $c['origen_promotor_id'], $c['comprador_id'], $c['tipo'], $c['item_id'], $base, $c['porcentaje'], $monto, $estado, $disp, $retiro, $c['venta_id'], $c['id'], $nota);
    $s->execute();
    $s->close();
    return $monto;
}

/** Fracción que debe estar revertida según reembolsos y contracargo. */
function comisiones_venta_objetivo(array $venta): float
{
    if (in_array($venta['contracargo'], ['abierto', 'perdido'], true)) return 1.0;
    return (float) $venta['fraccion_reembolsada'];
}

/**
 * Registra un reembolso (fracción ACUMULADA del cobro, 0–1) o un cambio de
 * contracargo y reconcilia. Con el motor apagado y ventas del motor
 * anterior: reversión total → cancelar como siempre; parcial → no hace nada.
 */
function comisiones_venta_reversion(mysqli $conn, string $campo, int $refId, ?float $fraccion, ?string $contracargo, string $ref, string $motivo, ?int $actorId = null): ?float
{
    comisiones_asegurar_esquema($conn);
    $venta = comisiones_venta_por($conn, $campo, $refId);
    if (!$venta) {
        comisiones_venta_registrar_legado($conn, $campo, $refId);
        $venta = comisiones_venta_por($conn, $campo, $refId);
        if (!$venta) return null;
    }
    $frac = $fraccion === null ? (float) $venta['fraccion_reembolsada'] : max((float) $venta['fraccion_reembolsada'], max(0.0, min(1.0, $fraccion)));
    $cc = $contracargo ?? $venta['contracargo'];
    $s = $conn->prepare('UPDATE comision_ventas SET fraccion_reembolsada=?, contracargo=? WHERE id=?');
    $s->bind_param('dsi', $frac, $cc, $venta['id']);
    $s->execute();
    $s->close();
    $venta['fraccion_reembolsada'] = $frac;
    $venta['contracargo'] = $cc;
    $objetivo = comisiones_venta_objetivo($venta);
    comisiones_auditar($conn, $actorId, 'reversion', 'venta', (int) $venta['id'], $motivo, ['ref' => $ref, 'fraccion_reembolsada' => $frac, 'contracargo' => $cc, 'objetivo' => $objetivo]);
    if ($venta['motor'] === 'v11' || comisiones_motor_activo($conn)) return comisiones_reconciliar($conn, (int) $venta['id'], $objetivo, $ref, $motivo);
    if ($objetivo >= 0.999) {
        $s = $conn->prepare("UPDATE comisiones SET estado='cancelada', cancelada_ref=? WHERE $campo=? AND estado<>'pagada'");
        $s->bind_param('si', $ref, $refId);
        $s->execute();
        $s->close();
    }
    return null;
}

/* ───────────── Stripe: reembolsos y contracargos ───────────── */

function comisiones_pago_por_intent(mysqli $conn, string $intentId): ?int
{
    if ($intentId === '') return null;
    $s = $conn->prepare('SELECT id FROM pagos WHERE transaccion_id=? LIMIT 1');
    $s->bind_param('s', $intentId);
    $s->execute();
    $id = $s->get_result()->fetch_row()[0] ?? null;
    $s->close();
    return $id !== null ? (int) $id : null;
}

/** charge.refunded: fracción acumulada = amount_refunded / amount. */
function comisiones_stripe_reembolso(mysqli $conn, array $charge): void
{
    $pagoId = comisiones_pago_por_intent($conn, (string) ($charge['payment_intent'] ?? ''));
    $monto = (int) ($charge['amount'] ?? 0);
    if (!$pagoId || $monto <= 0) return;
    $frac = min(1.0, (int) ($charge['amount_refunded'] ?? 0) / $monto);
    comisiones_venta_reversion($conn, 'pago_id', $pagoId, $frac, null, 'reembolso:' . ($charge['id'] ?? ''), $frac >= 0.999 ? 'Reembolso total' : 'Reembolso parcial (' . round($frac * 100, 1) . '%)');
}

/** charge.dispute.*: abierto/perdido revierte todo; ganado restituye. */
function comisiones_stripe_contracargo(mysqli $conn, array $disputa, string $tipoEvento): void
{
    $pagoId = comisiones_pago_por_intent($conn, (string) ($disputa['payment_intent'] ?? ''));
    if (!$pagoId) return;
    $status = (string) ($disputa['status'] ?? '');
    $estado = $tipoEvento === 'charge.dispute.closed' ? ($status === 'won' ? 'ganado' : 'perdido') : ($status === 'won' ? 'ganado' : ($status === 'lost' ? 'perdido' : 'abierto'));
    $motivo = ['abierto' => 'Contracargo abierto', 'perdido' => 'Contracargo perdido', 'ganado' => 'Contracargo ganado'][$estado];
    comisiones_venta_reversion($conn, 'pago_id', $pagoId, null, $estado, 'contracargo:' . ($disputa['id'] ?? ''), $motivo);
}

/* ───────────── Admin: planes y configuración v1.1 ───────────── */

function planes_contenidos(mysqli $conn): array
{
    return $conn->query("SELECT 'curso' tipo,id,titulo nombre FROM cursos UNION ALL SELECT 'evento',id,titulo FROM eventos UNION ALL SELECT 'producto',id,nombre FROM productos UNION ALL SELECT 'membresia',id,nombre FROM membresias ORDER BY tipo,nombre")->fetch_all(MYSQLI_ASSOC);
}

function planes_usos(mysqli $conn, int $planId): int
{
    return (int) $conn->query("SELECT COUNT(*) FROM comision_ventas WHERE plan_id=$planId")->fetch_row()[0];
}

function planes_obtener(mysqli $conn, int $id): ?array
{
    $s = $conn->prepare('SELECT * FROM comision_planes WHERE id=?');
    $s->bind_param('i', $id);
    $s->execute();
    $p = $s->get_result()->fetch_assoc() ?: null;
    $s->close();
    return $p;
}

/** ¿Otro plan aprobado con el mismo alcance se cruza en vigencia? Devuelve su fila. */
function planes_superpuesto(mysqli $conn, array $p, array $items, ?int $ignorar = null): ?array
{
    $desde = $p['vigencia_desde'] ?: '1000-01-01 00:00:00';
    $hasta = $p['vigencia_hasta'] ?: '9999-12-31 23:59:59';
    $cruce = "o.estado='aprobado' AND o.id<>? AND o.id<>? AND COALESCE(o.vigencia_desde,'1000-01-01 00:00:00')<? AND COALESCE(o.vigencia_hasta,'9999-12-31 23:59:59')>?";
    $ign = (int) ($ignorar ?? 0);
    $pid = (int) $p['id'];
    if ($p['alcance'] === 'categoria') {
        $s = $conn->prepare("SELECT o.* FROM comision_planes o WHERE o.alcance='categoria' AND o.categoria=? AND $cruce LIMIT 1");
        $s->bind_param('siiss', $p['categoria'], $pid, $ign, $hasta, $desde);
    } else {
        if (!$items) return null;
        $cond = implode(' OR ', array_map(fn($i) => "(i.tipo='" . $conn->real_escape_string($i['tipo']) . "' AND i.item_id=" . (int) $i['item_id'] . ')', $items));
        $s = $conn->prepare("SELECT DISTINCT o.* FROM comision_planes o JOIN comision_plan_items i ON i.plan_id=o.id WHERE ($cond) AND $cruce LIMIT 1");
        $s->bind_param('iiss', $pid, $ign, $hasta, $desde);
    }
    $s->execute();
    $o = $s->get_result()->fetch_assoc() ?: null;
    $s->close();
    return $o;
}

/** Procesa las acciones plan_* y v11_* del admin. Devuelve el mensaje de éxito. */
function planes_admin_accion(mysqli $conn, string $accion, array $post, int $adminId): string
{
    comisiones_asegurar_esquema($conn);
    $cfg = comisiones_config($conn);
    $topeOrd = (float) $cfg['tope_ordinario_pct'];

    if ($accion === 'v11_config') {
        $motor = isset($post['motor_planes']) ? 1 : 0;
        $tope = min(100, max(0, (float) ($post['tope_ordinario_pct'] ?? 35)));
        $iva = min(100, max(0, (float) ($post['iva_pct'] ?? 16)));
        $ro = max(0, (int) ($post['retencion_online'] ?? 15));
        $rm = max(0, (int) ($post['retencion_membresia'] ?? 10));
        $rp = max(0, (int) ($post['retencion_presencial_post'] ?? 7));
        $rf = max(0, (int) ($post['retencion_fisico'] ?? 15));
        $motivo = trim((string) ($post['motivo'] ?? ''));
        if ($motor !== (int) $cfg['motor_planes'] && $motivo === '') throw new RuntimeException('Escribe el motivo para encender o apagar el motor v1.1 (queda en la auditoría).');
        $s = $conn->prepare('UPDATE comision_config SET motor_planes=?, tope_ordinario_pct=?, iva_pct=?, retencion_online=?, retencion_membresia=?, retencion_presencial_post=?, retencion_fisico=? WHERE id=1');
        $s->bind_param('iddiiii', $motor, $tope, $iva, $ro, $rm, $rp, $rf);
        $s->execute();
        $s->close();
        comisiones_auditar($conn, $adminId, 'config_v11', 'config', 1, $motivo ?: null, ['antes' => array_intersect_key($cfg, array_flip(['motor_planes', 'tope_ordinario_pct', 'iva_pct', 'retencion_online', 'retencion_membresia', 'retencion_presencial_post', 'retencion_fisico'])), 'despues' => compact('motor', 'tope', 'iva', 'ro', 'rm', 'rp', 'rf')]);
        if ($motor !== (int) $cfg['motor_planes']) return $motor ? 'Motor de planes v1.1 encendido: las ventas nuevas usan planes, base sin IVA y retención por tipo.' : 'Motor de planes v1.1 apagado: las ventas nuevas vuelven al cálculo anterior.';
        return 'Configuración v1.1 guardada.';
    }

    if ($accion === 'plan_guardar') {
        $id = (int) ($post['plan_id'] ?? 0);
        $previo = $id ? planes_obtener($conn, $id) : null;
        if ($id && !$previo) throw new RuntimeException('El plan ya no existe.');
        if ($previo && $previo['estado'] !== 'borrador') throw new RuntimeException('Solo se editan borradores. Para cambiar un plan aprobado crea una versión nueva.');
        $nombre = mb_substr(trim((string) ($post['nombre'] ?? '')), 0, 140);
        $clave = strtoupper(preg_replace('/[^A-Za-z0-9\-]+/', '-', trim((string) ($post['clave'] ?? ''))));
        $clave = trim(mb_substr($clave, 0, 60), '-');
        $alcance = ($post['alcance'] ?? '') === 'items' ? 'items' : 'categoria';
        $categoria = $alcance === 'categoria' ? (string) ($post['categoria'] ?? '') : null;
        if ($nombre === '' || $clave === '') throw new RuntimeException('El plan necesita nombre y clave.');
        if ($alcance === 'categoria' && !isset(PLANES_CATEGORIAS[$categoria])) throw new RuntimeException('Elige la categoría del plan.');
        $pcts = [];
        foreach (['n1_pct', 'n2_pct', 'n3_pct', 'tope_pct'] as $k) {
            $v = trim((string) ($post[$k] ?? ''));
            if ($v === '' || !is_numeric($v) || (float) $v < 0 || (float) $v > 100) throw new RuntimeException('Los porcentajes deben estar entre 0 y 100.');
            $pcts[$k] = round((float) $v, 2);
        }
        if ($pcts['n1_pct'] + $pcts['n2_pct'] + $pcts['n3_pct'] > $pcts['tope_pct'] + 0.0001) throw new RuntimeException('N1 + N2 + N3 (' . ($pcts['n1_pct'] + $pcts['n2_pct'] + $pcts['n3_pct']) . '%) no puede pasar del tope del plan (' . $pcts['tope_pct'] . '%).');
        $dias = trim((string) ($post['dias_retencion'] ?? ''));
        $dias = $dias === '' ? null : max(0, (int) $dias);
        $dmax = trim((string) ($post['descuento_max_pct'] ?? ''));
        $dmax = $dmax === '' ? null : max(0.0, min(100.0, round((float) $dmax, 2)));
        $desde = str_replace('T', ' ', trim((string) ($post['vigencia_desde'] ?? ''))) ?: null;
        $hasta = str_replace('T', ' ', trim((string) ($post['vigencia_hasta'] ?? ''))) ?: null;
        if ($desde && $hasta && $hasta <= $desde) throw new RuntimeException('La vigencia debe terminar después de empezar.');
        $motivo = trim((string) ($post['motivo'] ?? '')) ?: null;
        $excepcion = trim((string) ($post['excepcion_motivo'] ?? '')) ?: null;
        $items = [];
        if ($alcance === 'items') {
            foreach ((array) ($post['items'] ?? []) as $clv) {
                [$t, $i] = array_pad(explode(':', (string) $clv, 2), 2, 0);
                if (in_array($t, ['curso', 'evento', 'producto', 'membresia'], true) && (int) $i > 0) $items[$t . ':' . (int) $i] = ['tipo' => $t, 'item_id' => (int) $i];
            }
        }
        $conn->begin_transaction();
        if ($previo) {
            $s = $conn->prepare('UPDATE comision_planes SET nombre=?, clave=?, alcance=?, categoria=?, n1_pct=?, n2_pct=?, n3_pct=?, tope_pct=?, dias_retencion=?, vigencia_desde=?, vigencia_hasta=?, motivo=?, excepcion_motivo=?, descuento_max_pct=? WHERE id=?');
            $s->bind_param('ssssddddissssdi', $nombre, $clave, $alcance, $categoria, $pcts['n1_pct'], $pcts['n2_pct'], $pcts['n3_pct'], $pcts['tope_pct'], $dias, $desde, $hasta, $motivo, $excepcion, $dmax, $id);
        } else {
            $version = (int) ($conn->query("SELECT COALESCE(MAX(version),0)+1 FROM comision_planes WHERE clave='" . $conn->real_escape_string($clave) . "'")->fetch_row()[0]);
            $s = $conn->prepare('INSERT INTO comision_planes (clave,version,nombre,alcance,categoria,n1_pct,n2_pct,n3_pct,tope_pct,dias_retencion,vigencia_desde,vigencia_hasta,motivo,excepcion_motivo,autor_id,descuento_max_pct) VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)');
            $s->bind_param('sisssddddissssid', $clave, $version, $nombre, $alcance, $categoria, $pcts['n1_pct'], $pcts['n2_pct'], $pcts['n3_pct'], $pcts['tope_pct'], $dias, $desde, $hasta, $motivo, $excepcion, $adminId, $dmax);
        }
        if (!$s->execute()) { $err = $s->errno === 1062 ? 'Ya existe esa clave y versión.' : 'No se pudo guardar el plan.'; $s->close(); $conn->rollback(); throw new RuntimeException($err); }
        $id = $id ?: (int) $s->insert_id;
        $s->close();
        $conn->query("DELETE FROM comision_plan_items WHERE plan_id=$id");
        foreach ($items as $it) {
            $s = $conn->prepare('INSERT INTO comision_plan_items (plan_id,tipo,item_id) VALUES (?,?,?)');
            $s->bind_param('isi', $id, $it['tipo'], $it['item_id']);
            $s->execute();
            $s->close();
        }
        comisiones_auditar($conn, $adminId, $previo ? 'plan_editar' : 'plan_crear', 'plan', $id, $motivo, ['clave' => $clave, 'pcts' => $pcts, 'descuento_max_pct' => $dmax, 'alcance' => $alcance, 'categoria' => $categoria, 'items' => array_values($items), 'desde' => $desde, 'hasta' => $hasta]);
        $conn->commit();
        return 'Borrador guardado. No paga nada hasta que lo apruebes.';
    }

    $id = (int) ($post['plan_id'] ?? 0);
    $plan = planes_obtener($conn, $id);
    if (!$plan) throw new RuntimeException('El plan ya no existe.');
    $motivo = trim((string) ($post['motivo'] ?? ''));

    if ($accion === 'plan_aprobar') {
        if ($plan['estado'] !== 'borrador') throw new RuntimeException('Solo se aprueban borradores.');
        if ($motivo === '') throw new RuntimeException('Escribe quién lo autorizó y por qué (queda en la auditoría).');
        $items = planes_items($conn, $id);
        if ($plan['alcance'] === 'items' && !$items) throw new RuntimeException('Elige al menos un contenido para este plan.');
        $suma = (float) $plan['n1_pct'] + (float) $plan['n2_pct'] + (float) $plan['n3_pct'];
        if ((float) $plan['tope_pct'] > $topeOrd + 0.0001 || $suma > $topeOrd + 0.0001) {
            if (trim((string) $plan['excepcion_motivo']) === '' || empty($plan['vigencia_hasta'])) throw new RuntimeException('Pasa del tope ordinario (' . $topeOrd . '%): necesita motivo de excepción y fecha de fin (las excepciones son temporales).');
        }
        if (empty($plan['vigencia_desde'])) $plan['vigencia_desde'] = date('Y-m-d H:i:s');
        $choque = planes_superpuesto($conn, $plan, $items, $plan['sustituye_id'] ? (int) $plan['sustituye_id'] : null);
        if ($choque) throw new RuntimeException('Se cruza en vigencia con «' . $choque['nombre'] . '» (' . $choque['clave'] . ' v' . $choque['version'] . '). Ajusta las fechas o finaliza ese plan.');
        $conn->begin_transaction();
        if ($plan['sustituye_id']) {
            // La versión anterior termina justo cuando empieza esta (sin huecos ni cruces).
            $s = $conn->prepare("UPDATE comision_planes SET vigencia_hasta=? WHERE id=? AND estado='aprobado' AND (vigencia_hasta IS NULL OR vigencia_hasta>?)");
            $s->bind_param('sis', $plan['vigencia_desde'], $plan['sustituye_id'], $plan['vigencia_desde']);
            $s->execute();
            $s->close();
        }
        $s = $conn->prepare("UPDATE comision_planes SET estado='aprobado', vigencia_desde=?, aprobado_por=?, aprobado_at=NOW() WHERE id=? AND estado='borrador'");
        $s->bind_param('sii', $plan['vigencia_desde'], $adminId, $id);
        $s->execute();
        $s->close();
        comisiones_auditar($conn, $adminId, 'plan_aprobar', 'plan', $id, $motivo, ['desde' => $plan['vigencia_desde'], 'hasta' => $plan['vigencia_hasta'], 'sustituye' => $plan['sustituye_id']]);
        $conn->commit();
        return 'Plan «' . $plan['nombre'] . '» aprobado (' . planes_estado_efectivo(planes_obtener($conn, $id)) . ').';
    }

    if ($accion === 'plan_version') {
        if ($plan['estado'] === 'borrador') throw new RuntimeException('Este plan aún es borrador: edítalo directamente.');
        $version = (int) ($conn->query("SELECT COALESCE(MAX(version),0)+1 FROM comision_planes WHERE clave='" . $conn->real_escape_string($plan['clave']) . "'")->fetch_row()[0]);
        $conn->begin_transaction();
        $s = $conn->prepare('INSERT INTO comision_planes (clave,version,nombre,alcance,categoria,n1_pct,n2_pct,n3_pct,tope_pct,dias_retencion,vigencia_hasta,excepcion_motivo,autor_id,sustituye_id,descuento_max_pct) SELECT clave,?,nombre,alcance,categoria,n1_pct,n2_pct,n3_pct,tope_pct,dias_retencion,vigencia_hasta,excepcion_motivo,?,id,descuento_max_pct FROM comision_planes WHERE id=?');
        $s->bind_param('iii', $version, $adminId, $id);
        $s->execute();
        $nuevo = (int) $s->insert_id;
        $s->close();
        $conn->query("INSERT INTO comision_plan_items (plan_id,tipo,item_id) SELECT $nuevo,tipo,item_id FROM comision_plan_items WHERE plan_id=$id");
        comisiones_auditar($conn, $adminId, 'plan_version', 'plan', $nuevo, null, ['de' => $id]);
        $conn->commit();
        return 'Versión ' . $version . ' creada como borrador. Al aprobarla, la versión anterior termina en su fecha de inicio; las ventas ya hechas conservan sus tasas.';
    }

    if ($accion === 'plan_finalizar') {
        if (planes_estado_efectivo($plan) !== 'vigente' && planes_estado_efectivo($plan) !== 'programado') throw new RuntimeException('Solo se finaliza un plan vigente o programado.');
        if ($motivo === '') throw new RuntimeException('Escribe el motivo para finalizarlo.');
        $conn->query("UPDATE comision_planes SET vigencia_hasta=NOW() WHERE id=$id");
        comisiones_auditar($conn, $adminId, 'plan_finalizar', 'plan', $id, $motivo);
        return 'Plan finalizado: ya no aplica a ventas nuevas.';
    }

    if ($accion === 'plan_archivar') {
        $ef = planes_estado_efectivo($plan);
        if (!in_array($ef, ['finalizado', 'borrador'], true)) throw new RuntimeException('Solo se archivan borradores o planes finalizados.');
        $conn->query("UPDATE comision_planes SET estado='archivado' WHERE id=$id");
        comisiones_auditar($conn, $adminId, 'plan_archivar', 'plan', $id, $motivo ?: null);
        return 'Plan archivado (queda para consulta).';
    }

    if ($accion === 'plan_eliminar') {
        if ($plan['estado'] !== 'borrador' || planes_usos($conn, $id) > 0) throw new RuntimeException('Solo se eliminan borradores sin ventas.');
        $conn->query("DELETE FROM comision_planes WHERE id=$id");
        comisiones_auditar($conn, $adminId, 'plan_eliminar', 'plan', $id, null, ['clave' => $plan['clave'], 'version' => $plan['version']]);
        return 'Borrador eliminado.';
    }

    throw new RuntimeException('Acción no válida.');
}

/** Admin: registra a mano un reembolso (total o parcial) de una venta. */
function planes_admin_reembolso(mysqli $conn, array $post, int $adminId): string
{
    $ventaId = (int) ($post['venta_id'] ?? 0);
    $s = $conn->prepare('SELECT * FROM comision_ventas WHERE id=?');
    $s->bind_param('i', $ventaId);
    $s->execute();
    $v = $s->get_result()->fetch_assoc();
    $s->close();
    if (!$v) throw new RuntimeException('La venta ya no existe.');
    $reembolsado = (float) ($post['monto_reembolsado'] ?? 0);
    $motivo = trim((string) ($post['motivo'] ?? ''));
    if ($motivo === '') throw new RuntimeException('Escribe el motivo del reembolso.');
    if ($reembolsado <= 0 || $reembolsado > (float) $v['monto_cobrado'] + 0.001) throw new RuntimeException('El monto reembolsado (acumulado) debe estar entre $0.01 y lo cobrado ($' . number_format((float) $v['monto_cobrado'], 2) . ').');
    $frac = $reembolsado / (float) $v['monto_cobrado'];
    $campo = $v['pago_id'] !== null ? 'pago_id' : 'membresia_suscripcion_id';
    $movido = comisiones_venta_reversion($conn, $campo, (int) ($v['pago_id'] ?? $v['membresia_suscripcion_id']), $frac, null, 'reembolso-admin:' . $ventaId . ':' . round($frac, 4), $motivo, $adminId);
    return $movido === null ? 'Reembolso registrado.' : 'Reembolso registrado: se ajustaron $' . number_format(abs($movido), 2) . ' en comisiones.';
}
