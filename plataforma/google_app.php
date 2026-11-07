<?php
require_once __DIR__ . '/backend/auth.php';

if ((string) ($_GET['google_app'] ?? '') !== '1') {
    header('Location: ' . BASE_URL . '/index.php?action=ingreso');
    exit;
}

$volverActual = (string) ($_GET['volver'] ?? '');
$cuponActual = (string) ($_GET['cupon'] ?? ($_SESSION['cupon_pendiente'] ?? ''));
$googleDisponible = config_esta_lista(GOOGLE_CLIENT_ID);
?>
<!doctype html>
<html lang="es">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
  <meta name="robots" content="noindex,nofollow">
  <title>Acceder con Google · Academia Arjuna</title>
  <link rel="icon" href="digital-creative/img/favicon.ico">
  <link rel="preconnect" href="https://accounts.google.com">
  <style>
    :root { color-scheme: light; --ink:#25221e; --muted:#716b63; --line:#e4dbcf; --accent:#f7931e; --surface:#fffdfa; }
    * { box-sizing:border-box; }
    html,body { min-height:100%; }
    body {
      margin:0;
      display:grid;
      place-items:center;
      padding:24px;
      background:radial-gradient(circle at 50% 0,rgba(247,147,30,.14),transparent 34rem),#f7f2ea;
      color:var(--ink);
      font-family:Manrope,-apple-system,BlinkMacSystemFont,"Segoe UI",sans-serif;
    }
    .google-app-card {
      width:min(100%,430px);
      overflow:hidden;
      border:1px solid var(--line);
      border-radius:24px;
      background:var(--surface);
      box-shadow:0 24px 70px rgba(47,37,25,.14);
    }
    .google-app-accent { height:6px; background:linear-gradient(90deg,#f6c500,var(--accent)); }
    .google-app-body { padding:34px 30px 30px; text-align:center; }
    .google-app-logo { width:auto; height:42px; margin-bottom:28px; }
    h1 { margin:0 0 10px; font-size:clamp(1.65rem,7vw,2.1rem); line-height:1.12; letter-spacing:-.035em; }
    p { margin:0; color:var(--muted); line-height:1.55; }
    .google-app-note { margin-bottom:28px; }
    .google-app-button { min-height:44px; display:flex; justify-content:center; }
    .google-app-error { display:none; margin:0 0 18px; padding:12px 14px; border:1px solid #efb4b4; border-radius:12px; background:#fff0f0; color:#8b2525; font-size:.9rem; text-align:left; }
    .google-app-error.visible { display:block; }
    .google-app-security { display:flex; align-items:center; justify-content:center; gap:7px; margin-top:22px; color:#8a847c; font-size:.78rem; }
    .google-app-security::before { content:"✓"; width:20px; height:20px; display:grid; place-items:center; border-radius:50%; background:#e8f6ec; color:#277442; font-weight:800; }
    .google-app-unavailable { padding:14px; border:1px solid #eed69e; border-radius:12px; background:#fff8df; color:#765c1a; }
    @media (max-width:480px) { body { padding:16px; } .google-app-body { padding:30px 20px 25px; } }
  </style>
</head>
<body>
  <main class="google-app-card">
    <div class="google-app-accent"></div>
    <div class="google-app-body">
      <img class="google-app-logo" src="digital-creative/img/logo.png" alt="Academia Arjuna">
      <h1>Accede a Academia Arjuna</h1>
      <p class="google-app-note">Elige tu cuenta de Google. Al terminar volverás automáticamente a la app.</p>

      <div id="googleAppError" class="google-app-error" role="alert"></div>

      <?php if ($googleDisponible): ?>
        <div id="g_id_onload"
             data-client_id="<?= htmlspecialchars(GOOGLE_CLIENT_ID) ?>"
             data-callback="handleGoogleAppLogin"
             data-auto_prompt="false">
        </div>
        <div class="google-app-button">
          <div class="g_id_signin" data-type="standard" data-shape="rectangular" data-theme="outline" data-text="continue_with" data-size="large" data-width="320"></div>
        </div>
        <p class="google-app-security">Acceso seguro mediante Google</p>
      <?php else: ?>
        <p class="google-app-unavailable">El acceso con Google no está disponible en este momento.</p>
      <?php endif; ?>
    </div>
  </main>

  <?php if ($googleDisponible): ?>
    <script src="https://accounts.google.com/gsi/client" async defer></script>
    <script>
      (function () {
        const errorBox = document.getElementById('googleAppError');
        const csrfToken = <?= json_encode(csrf_token()) ?>;
        const volver = <?= json_encode($volverActual) ?>;
        const cupon = <?= json_encode($cuponActual) ?>;

        function mostrarError(mensaje) {
          errorBox.textContent = mensaje;
          errorBox.classList.add('visible');
        }

        async function enviar(url, datos) {
          const respuesta = await fetch(url, {
            method: 'POST',
            credentials: 'same-origin',
            headers: {'Content-Type': 'application/x-www-form-urlencoded;charset=UTF-8'},
            body: new URLSearchParams(datos)
          });
          const texto = await respuesta.text();
          try { return JSON.parse(texto); }
          catch (_) { throw new Error('El servidor devolvió una respuesta inesperada.'); }
        }

        window.handleGoogleAppLogin = async function (response) {
          errorBox.classList.remove('visible');
          try {
            const login = await enviar('backend/google_auth.php', {
              id_token: response.credential,
              csrf_token: csrfToken,
              volver: volver,
              cupon: cupon
            });
            if (!login.success) {
              mostrarError(login.message || 'No se pudo iniciar sesión con Google.');
              return;
            }

            const handoff = await enviar('backend/app_handoff_generar.php', {csrf_token: csrfToken});
            if (!handoff.success || !handoff.redirect) {
              mostrarError(handoff.message || 'No se pudo regresar a Academia Arjuna.');
              return;
            }
            window.location.href = handoff.redirect;
          } catch (error) {
            mostrarError(error.message || 'No se pudo completar el acceso. Inténtalo nuevamente.');
          }
        };
      })();
    </script>
  <?php endif; ?>
</body>
</html>
