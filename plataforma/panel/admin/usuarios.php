<?php
// Gestiona identidad (usuario/correo/rol/contraseña) de usuarios_perfil, ahora la
// única fuente de verdad de credenciales de toda la plataforma.
require_once __DIR__ . '/../../backend/auth.php';
require_role('admin');
requerir_csrf_form();

$miId = (int) $_SESSION['usuario_perfil_id'];
$passwordGenerada = null;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $esAjax = es_peticion_ajax();
    $accion = $_POST['accion'] ?? '';
    $id = (int) ($_POST['id'] ?? 0);
    $eliminado = false;
    $mensajeAjax = null;
    $toastOpciones = null;

    if ($id !== $miId) {
        if ($accion === 'cambiar_rol') {
            $rol = $_POST['rol'] ?? 'estudiante';
            if (in_array($rol, ['estudiante', 'instructor', 'admin'], true)) {
                $stmt = $conn->prepare('UPDATE usuarios_perfil SET rol = ? WHERE id = ?');
                $stmt->bind_param('si', $rol, $id);
                $stmt->execute();
                $stmt->close();
                $mensajeAjax = 'Rol actualizado.';
            }
        } elseif ($accion === 'toggle_activo') {
            $stmt = $conn->prepare('UPDATE usuarios_perfil SET activo = 1 - activo WHERE id = ?');
            $stmt->bind_param('i', $id);
            $stmt->execute();
            $stmt->close();
            $mensajeAjax = 'Estado actualizado.';
        } elseif ($accion === 'eliminar_usuario') {
            $stmt = $conn->prepare('DELETE FROM usuarios_perfil WHERE id = ?');
            $stmt->bind_param('i', $id);
            $stmt->execute();
            $stmt->close();
            $eliminado = true;
            $mensajeAjax = 'Usuario eliminado.';
        }
    }
    if ($accion === 'resetear_password' && $id > 0) {
        // Se permite resetear la propia contraseña también, por eso esta va fuera del bloque de arriba.
        $temporal = bin2hex(random_bytes(5));
        $hash = password_hash($temporal, PASSWORD_DEFAULT);
        $stmt = $conn->prepare('UPDATE usuarios_perfil SET password_hash = ? WHERE id = ?');
        $stmt->bind_param('si', $hash, $id);
        $stmt->execute();
        $stmt->close();
        // Por Ajax la contraseña ya sale en el aviso flotante de abajo; la
        // sesión solo se usa en el respaldo sin Ajax (recarga completa), para
        // que no quede guardada ni vuelva a mostrarse en la siguiente visita.
        if (!$esAjax) {
            $_SESSION['usuarios_admin_password_temporal'] = ['id' => $id, 'password' => $temporal];
        }
        $mensajeAjax = 'Contraseña temporal: ' . $temporal . ' — cópiala ahora, no se volverá a mostrar.';
        $toastOpciones = ['autoHide' => false];
    } elseif ($accion === 'toggle_prueba' && $id > 0) {
        // Marca/desmarca una cuenta como de prueba — solo etiqueta, no afecta acceso.
        $stmt = $conn->prepare('UPDATE usuarios_perfil SET es_prueba = 1 - es_prueba WHERE id = ?');
        $stmt->bind_param('i', $id);
        $stmt->execute();
        $stmt->close();
        $mensajeAjax = 'Cuenta actualizada.';
    } elseif ($accion === 'quitar_membresia' && $id > 0) {
        // Si es de Stripe la cancela también allá (si no, el siguiente cobro la reactivaba).
        require_once __DIR__ . '/../../backend/membresia_revocar.php';
        $revocacion = membresia_revocar($conn, (int) ($_POST['suscripcion_id'] ?? 0), $id);
        $mensajeAjax = $revocacion['mensaje'];
        if (!$revocacion['ok']) $toastOpciones = ['className' => 'error', 'autoHide' => false];
    } elseif ($accion === 'reiniciar_prueba' && $id > 0) {
        // Borra inscripciones/compras/progreso/certificados de una cuenta de
        // prueba para poder re-testear esos flujos desde cero con el mismo
        // usuario, sin crear uno nuevo cada vez. Se re-confirma es_prueba=1
        // aquí (no solo se confía en el botón oculto en la UI) para que esto
        // nunca pueda borrar el historial de un usuario real.
        $stmt = $conn->prepare('SELECT es_prueba FROM usuarios_perfil WHERE id = ?');
        $stmt->bind_param('i', $id);
        $stmt->execute();
        $fila = $stmt->get_result()->fetch_assoc();
        $stmt->close();
        if ($fila && (int) $fila['es_prueba'] === 1) {
            foreach (['pagos', 'curso_inscripciones', 'evento_inscripciones', 'membresia_suscripciones', 'progreso', 'certificados', 'quiz_intentos'] as $tabla) {
                $stmt = $conn->prepare("DELETE FROM `$tabla` WHERE usuario_id = ?");
                $stmt->bind_param('i', $id);
                $stmt->execute();
                $stmt->close();
            }
            $mensajeAjax = 'Cuenta reiniciada.';
        } else {
            $mensajeAjax = null;
        }
    }

    if ($esAjax) {
        if ($eliminado) {
            echo json_encode(['success' => true, 'eliminado' => true, 'mensaje' => $mensajeAjax]);
            exit;
        }
        if ($mensajeAjax !== null && $id > 0) {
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
            $filaUsuario = $stmt->get_result()->fetch_assoc();
            $stmt->close();
            if ($filaUsuario) {
                require_once __DIR__ . '/_usuarios_fila_render.php';
                $membresiasDisponiblesAjax = $conn->query('SELECT id, nombre FROM membresias WHERE activo = 1 ORDER BY orden ASC')->fetch_all(MYSQLI_ASSOC);
                $busquedaAjax = trim($_POST['q'] ?? '');
                $tipoAjax = $_POST['tipo'] ?? 'todos';
                if (!in_array($tipoAjax, ['todos', 'reales', 'prueba'], true)) {
                    $tipoAjax = 'todos';
                }
                $respuesta = [
                    'success' => true,
                    'mensaje' => $mensajeAjax,
                    'fila_html' => pf_render_fila_usuario($filaUsuario, $miId, $busquedaAjax, $tipoAjax, $membresiasDisponiblesAjax),
                ];
                if ($toastOpciones !== null) {
                    $respuesta['toast_opciones'] = $toastOpciones;
                }
                echo json_encode($respuesta);
                exit;
            }
        }
        echo json_encode(['success' => false, 'mensaje' => 'No se pudo completar la acción.']);
        exit;
    }

    $qRedirect = trim($_POST['q'] ?? '');
    $tipoRedirect = trim($_POST['tipo'] ?? '');
    $params = [];
    if ($qRedirect !== '') {
        $params[] = 'q=' . urlencode($qRedirect);
    }
    if ($tipoRedirect !== '') {
        $params[] = 'tipo=' . urlencode($tipoRedirect);
    }
    header('Location: usuarios.php' . ($params ? '?' . implode('&', $params) : ''));
    exit;
}

if (!empty($_SESSION['usuarios_admin_password_temporal'])) {
    $passwordGenerada = $_SESSION['usuarios_admin_password_temporal'];
    unset($_SESSION['usuarios_admin_password_temporal']);
}

require __DIR__ . '/_usuarios_query.php';
$listaMembresiasModal = $membresiasDisponibles;
$listaCursosModal = $conn->query('SELECT id, titulo FROM cursos WHERE activo = 1 ORDER BY titulo ASC')->fetch_all(MYSQLI_ASSOC);
$listaEventosModal = $conn->query('SELECT id, titulo FROM eventos WHERE activo = 1 ORDER BY titulo ASC')->fetch_all(MYSQLI_ASSOC);

// El aviso de contraseña temporal necesita poder buscar por id sin importar
// el filtro de búsqueda actual, por eso se resuelve aparte de $usuarios.
$usuariosPorId = [];
if (!empty($passwordGenerada)) {
    foreach ($conn->query('SELECT id, username_cache FROM usuarios_perfil')->fetch_all(MYSQLI_ASSOC) as $u) {
        $usuariosPorId[(int) $u['id']] = $u;
    }
}

$pageTitle = 'Usuarios';
include __DIR__ . '/_header.php';
?>
<div class="d-flex justify-content-between align-items-start mb-3 flex-wrap gap-2">
  <h1 class="h4">Usuarios</h1>
  <a href="usuario_form.php" class="btn btn-success btn-sm">+ Nuevo usuario</a>
</div>
<form method="get" class="mb-3 d-flex gap-2 flex-wrap" style="max-width:560px;" id="usuariosBuscar">
  <input type="search" name="q" class="form-control" placeholder="Buscar por usuario o correo" value="<?= htmlspecialchars($busqueda) ?>" style="max-width:280px;" autocomplete="off">
  <input type="hidden" name="tipo" value="<?= htmlspecialchars($tipo) ?>">
  <button class="btn btn-outline-secondary">Buscar</button>
  <?php if ($busqueda !== ''): ?><a href="usuarios.php?tipo=<?= urlencode($tipo) ?>" class="btn btn-outline-secondary">Limpiar</a><?php endif; ?>
</form>
<div data-filtro-region>
<div class="btn-group mb-3" role="group">
  <a href="?tipo=todos<?= $busqueda !== '' ? '&q=' . urlencode($busqueda) : '' ?>" class="btn btn-sm <?= $tipo === 'todos' ? 'btn-dark' : 'btn-outline-dark' ?>">Todos</a>
  <a href="?tipo=reales<?= $busqueda !== '' ? '&q=' . urlencode($busqueda) : '' ?>" class="btn btn-sm <?= $tipo === 'reales' ? 'btn-dark' : 'btn-outline-dark' ?>">Reales</a>
  <a href="?tipo=prueba<?= $busqueda !== '' ? '&q=' . urlencode($busqueda) : '' ?>" class="btn btn-sm <?= $tipo === 'prueba' ? 'btn-dark' : 'btn-outline-dark' ?>">Prueba</a>
</div>
</div>
<p class="text-muted small">Pulsa <b>Opciones</b> en una persona para cambiar su rol, tipo de cuenta, membresía, accesos o contraseña, o <b>Ver perfil</b> para ver todo de ella (grupos, cursos, pagos).</p>

<?php if ($passwordGenerada && isset($usuariosPorId[$passwordGenerada['id']])): ?>
  <div class="alert alert-warning">
    Contraseña temporal para <strong><?= htmlspecialchars($usuariosPorId[$passwordGenerada['id']]['username_cache']) ?></strong>:
    <code><?= htmlspecialchars($passwordGenerada['password']) ?></code>
    — cópiala ahora, no se volverá a mostrar. Pídele a la persona que la cambie desde su perfil.
  </div>
<?php endif; ?>

<div data-filtro-region>
<div class="table-responsive">
<table class="table table-bordered bg-white align-middle">
  <thead><tr><th>Usuario</th><th>Correo</th><th>Registrado</th><th>Tipo</th><th>Rol</th><th>Membresía</th><th>Estado</th><th class="text-end">Opciones</th></tr></thead>
  <tbody>
    <?php include __DIR__ . '/_usuarios_filas.php'; ?>
  </tbody>
</table>
</div>
</div>
<?php include __DIR__ . '/_membresia_modal.php'; ?>
<?php include __DIR__ . '/_acceso_modal.php'; ?>
<!-- «Opciones» de cada usuario: se llena con el <template> de su fila (ver _usuarios_fila_render.php). -->
<div class="modal fade" id="usuarioOpcionesModal" tabindex="-1" aria-labelledby="usuarioOpcionesTitulo" aria-hidden="true">
  <div class="modal-dialog modal-lg modal-dialog-scrollable">
    <div class="modal-content">
      <div class="modal-header">
        <h5 class="modal-title" id="usuarioOpcionesTitulo">Opciones del usuario</h5>
        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button>
      </div>
      <div class="modal-body" id="usuarioOpcionesCuerpo"></div>
    </div>
  </div>
</div>
<script>
// jQuery y Bootstrap se cargan en _footer.php (después de este bloque).
document.addEventListener('DOMContentLoaded', function () {
  var modalEl = document.getElementById('usuarioOpcionesModal'), cuerpo = document.getElementById('usuarioOpcionesCuerpo');
  var abiertoId = null;
  function modal() { return bootstrap.Modal.getOrCreateInstance(modalEl); }
  function llenar(fila) {
    var t = fila && fila.querySelector('template.pf-usuario-opciones');
    if (!t) return false;
    cuerpo.innerHTML = '';
    cuerpo.appendChild(t.content.cloneNode(true));
    cuerpo.setAttribute('data-ajax-fila-id', fila.id);
    abiertoId = fila.id;
    return true;
  }
  document.addEventListener('click', function (e) {
    var b = e.target.closest('[data-usuario-opciones]');
    if (b && llenar(b.closest('tr'))) modal().show();
    // Editar/otorgar membresía y Dar acceso abren su propio modal: primero se cierra este
    // (Bootstrap no apila modales) y al terminar de cerrarse se abre el otro.
    var a = e.target.closest('#usuarioOpcionesCuerpo [data-abrir-modal]');
    if (a) {
      var tipo = a.getAttribute('data-abrir-modal'), opts = JSON.parse(a.getAttribute('data-opts') || '{}');
      modalEl.addEventListener('hidden.bs.modal', function () {
        if (tipo === 'membresia') abrirMembresiaModal(opts); else abrirAccesoModal(opts);
      }, { once: true });
      modal().hide();
    }
  });
  modalEl.addEventListener('hidden.bs.modal', function () { abiertoId = null; cuerpo.innerHTML = ''; });
  // Tras una acción por Ajax la fila se re-pinta: el modal se vuelve a llenar con sus datos nuevos.
  $(document).on('pf:fila-actualizada', function (e, $nueva) {
    if (abiertoId && $nueva && $nueva.attr('id') === abiertoId) llenar($nueva[0]);
  });
  $(document).on('pf:fila-eliminada', function (e, id) { if (id && id === abiertoId) modal().hide(); });
});
</script>
<?php
// Llega aquí después de crear un usuario en usuario_form.php con "asignar
// membresía" marcado — abre el mismo modal compartido ya con ese usuario
// elegido, en vez de duplicar los campos de membresía en ese formulario.
$otorgarMembresiaId = (int) ($_GET['otorgar_membresia_id'] ?? 0);
if ($otorgarMembresiaId > 0):
    $volverQueryStr = http_build_query(array_filter([
        'q' => $busqueda !== '' ? $busqueda : null,
        'tipo' => $tipo,
    ]));
    ?>
  <script>
  document.addEventListener('DOMContentLoaded', function () {
    abrirMembresiaModal({
      titulo: 'Otorgar membresía',
      pagoSugerido: true,
      usuarioId: <?= $otorgarMembresiaId ?>,
      usuarioLabel: <?= json_encode($_GET['otorgar_membresia_label'] ?? '') ?>,
      volver: 'usuarios.php',
      volverQuery: <?= json_encode($volverQueryStr) ?>
    });
    if (window.history.replaceState) {
      window.history.replaceState(null, '', 'usuarios.php<?= $volverQueryStr !== '' ? '?' . $volverQueryStr : '' ?>');
    }
  });
  </script>
<?php endif; ?>
<?php include __DIR__ . '/_footer.php'; ?>
