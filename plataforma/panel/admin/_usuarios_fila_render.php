<?php
// Renderiza una sola <tr> de la tabla de usuarios — compartido por
// _usuarios_filas.php (listado completo) y usuarios.php (respuesta Ajax de
// una sola fila tras cambiar rol/membresía/estado/etc., ver data-ajax en
// _footer.php).
//
// La fila solo MUESTRA (usuario, tipo, rol, membresía, estado) y tiene un
// botón «Opciones». Todas las acciones viven en un <template> dentro de la
// propia fila; usuarios.php copia ese contenido al modal compartido
// #usuarioOpcionesModal al abrirlo. Los forms del modal llevan la fila de
// referencia en [data-ajax-fila-id] (_footer.php la usa para reemplazarla), y
// al re-pintarse la fila el modal se vuelve a llenar con el template nuevo.
require_once __DIR__ . '/../../backend/avatar.php';
require_once __DIR__ . '/../../backend/roles_arjuna.php';

/** Rol de la cuenta: solo Usuario Arjuna o Administrador. «Instructor» se retiró (Fase 1 de cuentas y roles). */
const PF_ROLES_CUENTA = ['estudiante' => 'Usuario Arjuna', 'admin' => 'Administrador'];
function pf_rol_cuenta_etiqueta(string $rol): string
{
    return PF_ROLES_CUENTA[$rol] ?? ($rol === 'instructor' ? 'Instructor (retirado)' : ucfirst($rol));
}

/** Funciones especializadas (usuario_roles) de todas las cuentas, cargadas una sola vez por petición. */
function pf_usuario_funciones(mysqli $conn, int $usuarioId): array
{
    static $todas = null;
    if ($todas === null) {
        roles_asegurar_esquema($conn);
        $todas = [];
        foreach ($conn->query('SELECT usuario_id, rol, estado, acreditado, motivo FROM usuario_roles ORDER BY rol') as $f) {
            $todas[(int) $f['usuario_id']][] = $f;
        }
    }
    return $todas[$usuarioId] ?? [];
}

/** Datos de una fila (usuario + su membresía activa más reciente), para re-pintarla por Ajax. */
function pf_usuario_fila_datos(mysqli $conn, int $id): ?array
{
    $stmt = $conn->prepare(
        "SELECT u.*,
           ms.id AS membresia_suscripcion_id, ms.membresia_id AS membresia_activa_id,
           ms.metodo AS membresia_metodo, ms.fecha_inicio AS membresia_fecha_inicio,
           ms.periodo_actual_fin AS membresia_periodo_actual_fin,
           ms.renovacion_automatica AS membresia_renovacion_automatica,
           ms.stripe_customer_id AS membresia_stripe_customer_id,
           ms.stripe_subscription_id AS membresia_stripe_subscription_id,
           mb.nombre AS membresia_nombre
         FROM usuarios_perfil u
         LEFT JOIN (
           SELECT s1.* FROM membresia_suscripciones s1
           INNER JOIN (SELECT usuario_id, MAX(id) AS max_id FROM membresia_suscripciones WHERE estado = 'activa' GROUP BY usuario_id) s2
             ON s2.max_id = s1.id
         ) ms ON ms.usuario_id = u.id
         LEFT JOIN membresias mb ON mb.id = ms.membresia_id
         WHERE u.id = ?"
    );
    $stmt->bind_param('i', $id);
    $stmt->execute();
    $fila = $stmt->get_result()->fetch_assoc();
    $stmt->close();
    return $fila ?: null;
}

function pf_render_fila_usuario(array $u, int $miId, string $busqueda, string $tipo, array $membresiasDisponibles): string
{
    $volverQueryStr = http_build_query(array_filter([
        'q' => $busqueda !== '' ? $busqueda : null,
        'tipo' => $tipo,
    ]));
    $id = (int) $u['id'];
    $esYo = $id === $miId;
    $esPrueba = (int) $u['es_prueba'] === 1;
    $activo = (int) $u['activo'] === 1;
    $etiqueta = $u['username_cache'] . ' — ' . $u['email_cache'];
    $j = static fn($v) => htmlspecialchars(json_encode($v), ENT_QUOTES);
    $ocultos = static function (string $accion) use ($busqueda, $tipo, $id): string {
        return csrf_field()
            . '<input type="hidden" name="q" value="' . htmlspecialchars($busqueda) . '">'
            . '<input type="hidden" name="tipo" value="' . htmlspecialchars($tipo) . '">'
            . '<input type="hidden" name="id" value="' . $id . '">'
            . '<input type="hidden" name="accion" value="' . htmlspecialchars($accion) . '">';
    };
    ob_start();
    ?>
  <tr id="usuarioFila<?= $id ?>">
    <td>
      <a href="usuario_ver.php?id=<?= $id ?>" class="d-flex align-items-center gap-2 text-decoration-none">
        <span class="pf-user-avatar flex-shrink-0"><?= avatar_contenido((string) $u['username_cache'], $u['avatar_cache'] ?? null) ?></span>
        <span class="fw-semibold"><?= htmlspecialchars((string) $u['username_cache']) ?></span>
      </a>
    </td>
    <td><?= htmlspecialchars((string) $u['email_cache']) ?></td>
    <td><?= htmlspecialchars(date('d/m/Y', strtotime($u['created_at']))) ?></td>
    <td><span class="badge <?= $esPrueba ? 'bg-warning text-dark' : 'bg-light text-dark border' ?>"><?= $esPrueba ? 'Prueba' : 'Real' ?></span></td>
    <td><?= htmlspecialchars(pf_rol_cuenta_etiqueta((string) $u['rol'])) ?><?= $esYo ? ' <span class="text-muted small">(tú)</span>' : '' ?></td>
    <td>
      <?php if ($u['membresia_suscripcion_id']): ?>
        <span class="badge" style="background:#6f42c1;"><img src="<?= htmlspecialchars(BASE_URL) ?>/img/logo-membresia-camino-arjuna-icono.png" class="pf-icono-membresia" alt=""> <?= htmlspecialchars($u['membresia_nombre']) ?></span>
        <?php if ((int) $u['membresia_renovacion_automatica'] === 1): ?><span class="badge bg-info text-dark" title="Se renueva automáticamente">🔁</span><?php endif; ?>
      <?php else: ?>
        <span class="text-muted small">—</span>
      <?php endif; ?>
    </td>
    <td data-ajax-estado><span class="badge <?= $activo ? 'bg-success' : 'bg-danger' ?>"><?= $activo ? 'Activo' : 'Deshabilitado' ?></span></td>
    <td class="text-end">
      <button type="button" class="btn btn-sm btn-dark text-nowrap" data-usuario-opciones="<?= $id ?>" data-tour="opciones"><i class="bi bi-three-dots"></i> Opciones</button>
      <template class="pf-usuario-opciones">
        <div class="d-flex align-items-center gap-3 mb-3">
          <span class="pf-user-avatar flex-shrink-0" style="width:48px;height:48px;font-size:1.2rem"><?= avatar_contenido((string) $u['username_cache'], $u['avatar_cache'] ?? null) ?></span>
          <div class="flex-grow-1 text-break">
            <div class="fw-bold"><?= htmlspecialchars((string) $u['username_cache']) ?></div>
            <div class="small text-muted"><?= htmlspecialchars((string) $u['email_cache']) ?></div>
          </div>
          <a href="usuario_ver.php?id=<?= $id ?>" class="btn btn-sm btn-dark flex-shrink-0" data-tour="ver-perfil"><i class="bi bi-person-vcard"></i> Ver perfil</a>
        </div>

        <div class="border rounded-3 p-3 mb-3">
          <div class="small fw-bold text-uppercase text-muted mb-2">Cuenta</div>
          <div class="row g-3 align-items-end">
            <div class="col-sm-6">
              <label class="form-label small mb-1">Rol</label>
              <?php if ($esYo): ?>
                <div><?= htmlspecialchars(pf_rol_cuenta_etiqueta((string) $u['rol'])) ?> <span class="text-muted small">(tu propia cuenta)</span></div>
              <?php else: ?>
                <form method="post" class="d-flex gap-2" data-ajax="accion">
                  <?= $ocultos('cambiar_rol') ?>
                  <select name="rol" class="form-select form-select-sm" aria-label="Rol">
                    <?php if (!isset(PF_ROLES_CUENTA[$u['rol']])): ?>
                      <option value="" selected disabled><?= htmlspecialchars(pf_rol_cuenta_etiqueta((string) $u['rol'])) ?> — elige uno</option>
                    <?php endif; ?>
                    <?php foreach (PF_ROLES_CUENTA as $r => $etiquetaRol): ?>
                      <option value="<?= $r ?>" <?= $u['rol'] === $r ? 'selected' : '' ?>><?= $etiquetaRol ?></option>
                    <?php endforeach; ?>
                  </select>
                  <button class="btn btn-sm btn-outline-primary">Guardar</button>
                </form>
              <?php endif; ?>
            </div>
            <div class="col-sm-6">
              <label class="form-label small mb-1">Tipo de cuenta</label>
              <form method="post" data-ajax="accion" class="d-flex align-items-center gap-2">
                <?= $ocultos('toggle_prueba') ?>
                <span class="badge <?= $esPrueba ? 'bg-warning text-dark' : 'bg-light text-dark border' ?>"><?= $esPrueba ? 'Prueba' : 'Real' ?></span>
                <button class="btn btn-sm btn-outline-secondary"><?= $esPrueba ? 'Marcar como real' : 'Marcar como prueba' ?></button>
              </form>
            </div>
            <?php if (!$esYo): ?>
              <div class="col-12">
                <form method="post" data-ajax="accion" class="d-flex align-items-center gap-2">
                  <?= $ocultos('toggle_activo') ?>
                  <div class="form-check form-switch mb-0">
                    <input type="checkbox" class="form-check-input" role="switch" id="opActivo<?= $id ?>" <?= $activo ? 'checked' : '' ?>>
                    <label class="form-check-label" for="opActivo<?= $id ?>">Cuenta habilitada <span class="text-muted small">(apagado: no puede iniciar sesión)</span></label>
                  </div>
                </form>
              </div>
            <?php endif; ?>
          </div>
        </div>

        <?php $funciones = pf_usuario_funciones($GLOBALS['conn'], $id); ?>
        <div class="border rounded-3 p-3 mb-3">
          <div class="d-flex justify-content-between align-items-center mb-2">
            <div class="small fw-bold text-uppercase text-muted">Roles y acompañamiento</div>
            <a href="roles.php" class="small">Asignaciones de facilitación y mentoría →</a>
          </div>
          <?php if ($funciones): ?>
            <ul class="list-unstyled mb-3">
              <?php foreach ($funciones as $fn): ?>
                <li class="d-flex flex-wrap align-items-center gap-2 mb-1">
                  <span class="fw-semibold"><?= htmlspecialchars(ROLES_ARJUNA[$fn['rol']] ?? $fn['rol']) ?></span>
                  <span class="badge <?= ['activo' => 'bg-success', 'invitado' => 'bg-warning text-dark', 'suspendido' => 'bg-danger', 'retirado' => 'bg-secondary'][$fn['estado']] ?? 'bg-secondary' ?>"><?= htmlspecialchars(ROLES_ESTADOS[$fn['estado']] ?? $fn['estado']) ?></span>
                  <span class="badge <?= (int) $fn['acreditado'] ? 'bg-success' : 'bg-light text-dark border' ?>"><?= (int) $fn['acreditado'] ? 'Acreditación verificada' : 'Acreditación pendiente' ?></span>
                  <button type="button" class="btn btn-link btn-sm p-0" data-rol-editar="<?= $j(['rol' => $fn['rol'], 'estado' => $fn['estado'], 'acreditado' => (int) $fn['acreditado']]) ?>">Editar</button>
                </li>
              <?php endforeach; ?>
            </ul>
          <?php else: ?>
            <p class="small text-muted mb-2">Sin funciones especializadas.</p>
          <?php endif; ?>
          <form method="post" data-ajax="accion" class="row g-2 align-items-end" data-rol-form>
            <?= $ocultos('rol_funcion') ?>
            <div class="col-sm-5">
              <label class="form-label small mb-1">Función</label>
              <select name="rol" class="form-select form-select-sm"><?php foreach (ROLES_ARJUNA as $k => $t): ?><option value="<?= $k ?>"><?= htmlspecialchars($t) ?></option><?php endforeach; ?></select>
            </div>
            <div class="col-sm-3">
              <label class="form-label small mb-1">Estado</label>
              <select name="estado" class="form-select form-select-sm"><?php foreach (ROLES_ESTADOS as $k => $t): ?><option value="<?= $k ?>" <?= $k === 'activo' ? 'selected' : '' ?>><?= $t ?></option><?php endforeach; ?></select>
            </div>
            <div class="col-sm-4">
              <div class="form-check mb-1">
                <input class="form-check-input" type="checkbox" name="acreditado" value="1" id="opAcred<?= $id ?>">
                <label class="form-check-label small" for="opAcred<?= $id ?>">Formación y acreditación verificadas</label>
              </div>
            </div>
            <div class="col-sm-9">
              <input class="form-control form-control-sm" name="motivo" required maxlength="255" placeholder="Motivo (nombramiento, acreditación o cambio)" aria-label="Motivo">
            </div>
            <div class="col-sm-3 d-grid">
              <button class="btn btn-sm btn-outline-primary">Guardar función</button>
            </div>
          </form>
        </div>

        <div class="border rounded-3 p-3 mb-3">
          <div class="small fw-bold text-uppercase text-muted mb-2">Membresía y accesos</div>
          <div class="d-flex flex-wrap gap-2 align-items-center">
            <?php if ($u['membresia_suscripcion_id']): ?>
              <span class="badge me-1" style="background:#6f42c1;"><?= htmlspecialchars($u['membresia_nombre']) ?></span>
              <button type="button" class="btn btn-sm btn-outline-primary" data-abrir-modal="membresia" data-opts="<?= $j([
                'titulo' => 'Editar membresía',
                'suscripcionId' => (int) $u['membresia_suscripcion_id'],
                'usuarioId' => $id,
                'usuarioLabel' => $etiqueta,
                'membresiaId' => (int) $u['membresia_activa_id'],
                'metodo' => $u['membresia_metodo'],
                'fechaInicio' => $u['membresia_fecha_inicio'] ?? date('Y-m-d'),
                'caduca' => (bool) $u['membresia_periodo_actual_fin'],
                'renovacionAutomatica' => (int) $u['membresia_renovacion_automatica'] === 1,
                'stripeCustomerId' => $u['membresia_stripe_customer_id'] ?? '',
                'stripeSubscriptionId' => $u['membresia_stripe_subscription_id'] ?? '',
                'notificar' => false,
                'volver' => 'usuarios.php',
                'volverQuery' => $volverQueryStr,
              ]) ?>">Editar membresía</button>
              <form method="post" data-ajax="accion" data-confirm="<?= htmlspecialchars('¿Revocar la membresía «' . $u['membresia_nombre'] . '» de ' . $u['username_cache'] . '? Pierde el acceso en este momento' . (!empty($u['membresia_stripe_subscription_id']) ? ' y se cancela su cobro en Stripe (no se le vuelve a cobrar; no hace reembolsos).' : '.'), ENT_QUOTES) ?>">
                <?= $ocultos('quitar_membresia') ?>
                <input type="hidden" name="suscripcion_id" value="<?= (int) $u['membresia_suscripcion_id'] ?>">
                <button class="btn btn-sm btn-outline-danger">Revocar membresía</button>
              </form>
            <?php elseif ($membresiasDisponibles): ?>
              <button type="button" class="btn btn-sm btn-outline-primary" data-abrir-modal="membresia" data-opts="<?= $j([
                'titulo' => 'Otorgar membresía', 'pagoSugerido' => true, 'usuarioId' => $id, 'usuarioLabel' => $etiqueta,
                'volver' => 'usuarios.php', 'volverQuery' => $volverQueryStr,
              ]) ?>">Otorgar membresía</button>
            <?php endif; ?>
            <button type="button" class="btn btn-sm btn-outline-primary" data-tour="dar-acceso" data-abrir-modal="acceso" data-opts="<?= $j([
              'usuarioId' => $id, 'usuarioLabel' => $etiqueta, 'volver' => 'usuarios.php', 'volverQuery' => $volverQueryStr,
            ]) ?>">Dar acceso a curso o evento</button>
          </div>
        </div>

        <div class="border rounded-3 p-3 mb-3">
          <div class="small fw-bold text-uppercase text-muted mb-2">Contraseña y pruebas</div>
          <div class="d-flex flex-wrap gap-2">
            <form method="post" data-ajax="accion" data-confirm="¿Generar una contraseña temporal para este usuario?">
              <?= $ocultos('resetear_password') ?>
              <button class="btn btn-sm btn-outline-dark"><i class="bi bi-key"></i> Resetear contraseña</button>
            </form>
            <?php if ($esPrueba && ($u['rol'] ?? '') !== 'admin' && is_file(__DIR__ . '/../../backend/ver_como_accion.php')): ?>
              <form method="post" action="<?= htmlspecialchars(BASE_URL) ?>/backend/ver_como_accion.php" class="d-inline">
                <?= csrf_field() ?>
                <input type="hidden" name="accion" value="entrar">
                <input type="hidden" name="usuario_id" value="<?= $id ?>">
                <input type="hidden" name="volver_admin" value="<?= htmlspecialchars(BASE_URL) ?>/panel/admin/usuarios.php?tipo=prueba">
                <button class="btn btn-sm btn-warning" title="Entrar a esta cuenta de prueba sin cerrar tu sesión">🧪 Ver como</button>
              </form>
            <?php endif; ?>
            <?php if ($esPrueba && ($u['rol'] ?? '') !== 'admin'): ?>
              <a class="btn btn-sm btn-outline-dark" href="cuenta_prueba.php?id=<?= $id ?>" title="Membresía, cursos, eventos, promotor y qué datos reiniciar">⚙️ Configurar</a>
            <?php endif; ?>
            <?php if ($esPrueba): ?>
              <form method="post" data-ajax="accion" data-confirm="¿Reiniciar a <?= htmlspecialchars($u['username_cache'], ENT_QUOTES) ?> como si fuera nuevo? Se borrarán sus inscripciones, compras, membresía, progreso, certificados e intentos de quiz — para poder volver a probar esos flujos desde cero. El usuario y su contraseña no se tocan.">
                <?= $ocultos('reiniciar_prueba') ?>
                <button class="btn btn-sm btn-outline-warning">Reiniciar cuenta de prueba</button>
              </form>
            <?php endif; ?>
          </div>
        </div>

        <?php if (!$esYo): ?>
          <div class="border rounded-3 p-3 mb-3">
            <div class="small fw-bold text-uppercase text-muted mb-2">Cuentas duplicadas</div>
            <div class="d-flex flex-wrap align-items-center gap-2">
              <button type="button" class="btn btn-sm btn-outline-primary" data-abrir-modal="fusion" data-opts="<?= $j([
                'usuarioId' => $id, 'usuario' => (string) $u['username_cache'], 'correo' => (string) $u['email_cache'],
                'registrado' => date('d/m/Y', strtotime($u['created_at'])),
              ]) ?>"><i class="bi bi-intersect"></i> Fusionar con otra cuenta</button>
              <span class="small text-muted">Si esta persona tiene otra cuenta, junta todo en una sola.</span>
            </div>
          </div>
          <div class="border border-danger-subtle rounded-3 p-3">
            <div class="small fw-bold text-uppercase text-danger mb-2">Zona de peligro</div>
            <form method="post" data-ajax="eliminar" data-confirm="¿Eliminar a <?= htmlspecialchars($u['username_cache'], ENT_QUOTES) ?> permanentemente? Se borrarán también sus pagos, progreso, certificados y publicaciones del foro. Esto no se puede deshacer.">
              <?= $ocultos('eliminar_usuario') ?>
              <button class="btn btn-sm btn-outline-danger"><i class="bi bi-trash"></i> Eliminar usuario</button>
            </form>
          </div>
        <?php endif; ?>
      </template>
    </td>
  </tr>
    <?php
    return ob_get_clean();
}
