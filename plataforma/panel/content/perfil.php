<?php
$usuario = current_user();
// perfil_publico no viaja en sesión (current_user() solo trae lo que se usa
// en cada request, no un dump completo de la fila) — se consulta aparte.
$stmt = $conn->prepare('SELECT perfil_publico FROM usuarios_perfil WHERE id = ?');
$stmt->bind_param('i', $usuario['id']);
$stmt->execute();
$usuario['perfil_publico'] = (int) ($stmt->get_result()->fetch_assoc()['perfil_publico'] ?? 1);
$stmt->close();
?>
<div class="d-sm-flex align-items-center justify-content-between mb-4">
    <h1 class="h3 mb-0 text-gray-800">Mi perfil</h1>
</div>

<?php require_once __DIR__ . '/../../backend/avatar.php'; $fotoUrl = avatar_url($usuario['avatar'] ?? null); ?>
<div class="container">
    <div class="d-flex align-items-center gap-3 flex-wrap mb-4" id="perfilFoto">
        <div class="position-relative flex-shrink-0 rounded-circle overflow-hidden d-flex align-items-center justify-content-center fw-bold text-white" style="width:96px;height:96px;background:var(--pf-accent,#f7931e);font-size:2.2rem" id="fotoVista">
            <?php if ($fotoUrl): ?><img src="<?= htmlspecialchars($fotoUrl) ?>" alt="Tu foto de perfil" class="w-100 h-100" style="object-fit:cover"><?php else: ?><?= htmlspecialchars(mb_strtoupper(mb_substr((string) $usuario['username'], 0, 1))) ?><?php endif; ?>
        </div>
        <div>
            <div class="fw-semibold mb-1">Foto de perfil</div>
            <div class="d-flex gap-2 flex-wrap">
                <label class="btn btn-sm btn-dark mb-0" for="fotoArchivo"><i class="bi bi-camera"></i> <?= $fotoUrl ? 'Cambiar foto' : 'Subir foto' ?></label>
                <input type="file" id="fotoArchivo" accept="image/*" class="d-none">
                <button type="button" class="btn btn-sm btn-outline-danger<?= $fotoUrl ? '' : ' d-none' ?>" id="fotoQuitar">Quitar</button>
            </div>
            <div class="form-text" id="fotoAyuda">JPG, PNG o WEBP. Se recorta cuadrada al centro.</div>
        </div>
    </div>
    <div id="perfilMsg" class="alert d-none"></div>
    <form id="perfilForm" class="row">
        <div class="col-sm-6 mb-3">
            <label class="form-label">Usuario</label>
            <input type="text" class="form-control" id="username" name="username"
                   value="<?= htmlspecialchars((string) $usuario['username']) ?>" required>
        </div>
        <div class="col-sm-6 mb-3">
            <label class="form-label">Correo</label>
            <input type="email" class="form-control" id="email" name="email"
                   value="<?= htmlspecialchars((string) $usuario['email']) ?>" required>
        </div>
        <div class="col-sm-6 mb-3">
            <label class="form-label">WhatsApp / teléfono</label>
            <input type="tel" class="form-control" id="telefono" name="telefono"
                   value="<?= htmlspecialchars((string) ($usuario['telefono'] ?? '')) ?>">
        </div>
        <div class="col-12 form-check form-switch">
            <input type="checkbox" class="form-check-input" role="switch" id="perfil_publico" name="perfil_publico" <?= (int) ($usuario['perfil_publico'] ?? 1) === 1 ? 'checked' : '' ?>>
            <label class="form-check-label" for="perfil_publico">Mi perfil es visible para otros usuarios</label>
            <div class="form-text">Otros usuarios pueden ver tu perfil (usuario, desde cuándo estás en la comunidad, tu actividad en el foro) al hacer click en tu nombre. Desmárcalo si prefieres que tu nombre no sea un link y nadie pueda entrar a tu perfil.</div>
        </div>
        <div class="col-12">
            <button type="submit" class="btn fw-bold" style="background:#F6C500;color:#171717;">Guardar cambios</button>
        </div>
    </form>

    <hr class="my-4">
    <h2 class="h5">Cambiar contraseña</h2>
    <div id="passwordMsg" class="alert d-none"></div>
    <form id="passwordForm" class="row">
        <div class="col-sm-4 mb-3">
            <label class="form-label">Contraseña actual</label>
            <input type="password" class="form-control" id="password_actual" name="password_actual">
        </div>
        <div class="col-sm-4 mb-3">
            <label class="form-label">Contraseña nueva</label>
            <input type="password" class="form-control" id="password_nueva" name="password_nueva">
        </div>
        <div class="col-sm-4 mb-3">
            <label class="form-label">Confirma la nueva</label>
            <input type="password" class="form-control" id="password_nueva_confirm" name="password_nueva_confirm">
        </div>
        <div class="col-12">
            <button type="submit" class="btn btn-outline-dark">Cambiar contraseña</button>
        </div>
    </form>
</div>

<script>
  (function () {
    var entrada = document.getElementById('fotoArchivo'), quitar = document.getElementById('fotoQuitar'), ayuda = document.getElementById('fotoAyuda');
    var CSRF = <?= json_encode(csrf_token()) ?>;
    function aviso(texto, error) { ayuda.textContent = texto; ayuda.className = 'form-text' + (error ? ' text-danger' : ' text-success'); }
    function enviar(datos) {
      datos.append('csrf_token', CSRF);
      return fetch('../backend/perfil_avatar.php', { method: 'POST', body: datos, credentials: 'same-origin' })
        .then(function (r) { return r.json(); })
        .then(function (d) { if (!d.success) throw new Error(d.message || 'No se pudo guardar la foto.'); (window.pfNav ? pfNav.recargar() : location.reload()); })
        .catch(function (e) { aviso(e.message || 'No se pudo guardar la foto. Revisa tu conexión.', true); entrada.value = ''; });
    }
    // Recorta cuadrada al centro y reduce a 512 px en el navegador (fotos del celular pesan varios MB).
    entrada.addEventListener('change', function () {
      var archivo = entrada.files && entrada.files[0];
      if (!archivo) return;
      if (!/^image\//.test(archivo.type)) { aviso('Elige una imagen.', true); return; }
      aviso('Subiendo…', false);
      var url = URL.createObjectURL(archivo), img = new Image();
      img.onload = function () {
        var lado = Math.min(img.naturalWidth, img.naturalHeight), destino = Math.min(512, lado);
        var c = document.createElement('canvas'); c.width = c.height = destino;
        c.getContext('2d').drawImage(img, (img.naturalWidth - lado) / 2, (img.naturalHeight - lado) / 2, lado, lado, 0, 0, destino, destino);
        URL.revokeObjectURL(url);
        c.toBlob(function (blob) {
          if (!blob) { aviso('No se pudo procesar la imagen.', true); return; }
          var datos = new FormData(); datos.append('accion', 'subir'); datos.append('avatar', blob, 'avatar.jpg');
          enviar(datos);
        }, 'image/jpeg', 0.88);
      };
      img.onerror = function () { URL.revokeObjectURL(url); aviso('No se pudo leer esa imagen. Prueba con JPG o PNG.', true); };
      img.src = url;
    });
    quitar.addEventListener('click', function () {
      if (!confirm('¿Quitar tu foto de perfil?')) return;
      var datos = new FormData(); datos.append('accion', 'quitar'); enviar(datos);
    });
  })();

  document.getElementById('perfilForm').addEventListener('submit', async function (event) {
    event.preventDefault();
    const username = document.getElementById('username').value;
    const email = document.getElementById('email').value;
    const telefono = document.getElementById('telefono').value;
    const perfil_publico = document.getElementById('perfil_publico').checked ? '1' : '';
    const res = await fetch('../backend/perfil_actualizar.php', {
      method: 'POST',
      headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
      body: new URLSearchParams({ username, email, telefono, perfil_publico, csrf_token: <?= json_encode(csrf_token()) ?> }),
    });
    const data = await res.json();
    const msg = document.getElementById('perfilMsg');
    msg.textContent = data.success ? 'Datos actualizados.' : (data.message || 'No se pudo actualizar.');
    msg.className = data.success ? 'alert alert-success' : 'alert alert-danger';
  });

  document.getElementById('passwordForm').addEventListener('submit', async function (event) {
    event.preventDefault();
    const password_actual = document.getElementById('password_actual').value;
    const password_nueva = document.getElementById('password_nueva').value;
    const password_nueva_confirm = document.getElementById('password_nueva_confirm').value;
    const res = await fetch('../backend/perfil_password.php', {
      method: 'POST',
      headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
      body: new URLSearchParams({ password_actual, password_nueva, password_nueva_confirm, csrf_token: <?= json_encode(csrf_token()) ?> }),
    });
    const data = await res.json();
    const msg = document.getElementById('passwordMsg');
    msg.textContent = data.success ? 'Contraseña actualizada.' : (data.message || 'No se pudo actualizar.');
    msg.className = data.success ? 'alert alert-success' : 'alert alert-danger';
    if (data.success) {
      document.getElementById('passwordForm').reset();
    }
  });
</script>
