<?php
// Motor de tutoriales guiados (driver.js) — ver backend/tutoriales.php.
// Lo incluye content/footer.php en todas las páginas. Hace tres cosas:
//  1. ?tour=SLUG → lanza ese tutorial (inactivo solo con ?tour_previa=1 y admin).
//  2. Sin ?tour: si la página es la de un tutorial «auto» que la persona no ha
//     visto, lo lanza solo; si hay un tutorial de esta página, muestra el botón
//     flotante «Ver recorrido».
//  3. ?tour_elegir=1 (admin) → modo «elegir elemento» para el editor: al hacer
//     clic en algo de la página, manda su selector CSS a la pestaña del admin.
if (!isset($conn) || !($conn instanceof mysqli)) return;
require_once __DIR__ . '/../backend/tutoriales.php';
try { tutoriales_asegurar_esquema($conn); } catch (Throwable $e) { return; }

$tutUsuario = function_exists('current_user') ? current_user() : null;
$tutEsAdmin = ($tutUsuario['rol'] ?? '') === 'admin';
$tutBase = rtrim(BASE_URL, '/');
$tutScript = (string) ($_SERVER['SCRIPT_NAME'] ?? '');
$tutRuta = ($tutBase !== '' && str_starts_with($tutScript, $tutBase . '/')) ? substr($tutScript, strlen($tutBase) + 1) : ltrim($tutScript, '/');
$tutLanzar = null;
$tutPrevia = false;

if (isset($_GET['tour']) && is_string($_GET['tour']) && $_GET['tour'] !== '') {
    $t = tutorial_por_slug($conn, $_GET['tour']);
    $tutPrevia = $tutEsAdmin && !empty($_GET['tour_previa']);
    if ($t && ((int) $t['activo'] || $tutPrevia)) $tutLanzar = $t;
} elseif (empty($_GET['tour_elegir'])) {
    $tutLanzar = tutorial_auto_pendiente($conn, $tutUsuario, $tutRuta, $_GET);
}
// Tutorial disponible en esta página (para el botón «Ver recorrido»).
$tutDePagina = null;
if (empty($_GET['tour_elegir'])) {
    foreach ($conn->query('SELECT * FROM tutoriales WHERE activo = 1 AND pagina <> ""')->fetch_all(MYSQLI_ASSOC) as $t) {
        if (tutorial_coincide_pagina((string) $t['pagina'], $tutRuta, $_GET) && tutorial_usuario_en_audiencia($conn, (string) $t['audiencia'], $tutUsuario)) { $tutDePagina = $t; break; }
    }
}
$tutElegir = $tutEsAdmin && !empty($_GET['tour_elegir']);
if (!$tutLanzar && !$tutDePagina && !$tutElegir) return;

$tutJson = static fn($v) => json_encode($v, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT);
?>
<?php if ($tutLanzar || $tutDePagina): ?>
<link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/driver.js@1.3.1/dist/driver.css">
<style>
  /* Recorrido: fondo cálido y más claro (driver.js trae negro al 70%), recuadro que se
     despega de la página (blanco puro, anillo naranja, sombra fuerte) y elemento
     resaltado con el mismo anillo. Tipografía del sitio y botones táctiles. */
  .driver-popover.pf-tutorial{background:#fff;color:#1c1c1c;font-family:inherit;max-width:min(380px,calc(100vw - 28px));min-width:min(300px,calc(100vw - 28px));padding:18px 20px 16px;border:0;border-radius:14px;box-shadow:0 0 0 3px #f7931e,0 22px 60px rgba(25,15,0,.45)}
  .driver-popover.pf-tutorial *{font-family:inherit}
  .driver-popover.pf-tutorial .driver-popover-title{font-size:1.15rem;font-weight:700;line-height:1.3;color:#171717;margin:0 26px 8px 0}
  .driver-popover.pf-tutorial .driver-popover-description{font-size:.97rem;line-height:1.55;color:#2b2b2b}
  .driver-popover.pf-tutorial .driver-popover-description a{color:#a35b00;font-weight:600}
  .driver-popover.pf-tutorial .driver-popover-close-btn{top:10px;right:10px;width:32px;height:32px;border-radius:50%;font-size:22px;line-height:1;color:#555;background:#f4efe6;transition:background .15s}
  .driver-popover.pf-tutorial .driver-popover-close-btn:hover{background:#eadfcb;color:#171717}
  .driver-popover.pf-tutorial button:focus{outline:none}
  .driver-popover.pf-tutorial .driver-popover-footer button:focus-visible{outline:3px solid #171717;outline-offset:2px}
  .driver-popover.pf-tutorial .driver-popover-close-btn:focus-visible{background:#eadfcb;color:#171717}
  .driver-popover.pf-tutorial .driver-popover-footer{margin-top:16px;padding-top:12px;border-top:1px solid #efe6d6;gap:8px;flex-wrap:wrap}
  .driver-popover.pf-tutorial .driver-popover-progress-text{font-size:.8rem;font-weight:600;color:#7a4a00;background:#fff3df;border-radius:999px;padding:4px 10px}
  .driver-popover.pf-tutorial .driver-popover-navigation-btns{gap:6px;flex-wrap:wrap;justify-content:flex-end}
  .driver-popover.pf-tutorial .driver-popover-footer button{font-size:.92rem;font-weight:600;border-radius:8px;padding:8px 16px;min-height:40px;text-shadow:none;line-height:1.2}
  .driver-popover.pf-tutorial .driver-popover-prev-btn{background:#fff;color:#333;border:1px solid #cfc6b6}
  .driver-popover.pf-tutorial .driver-popover-prev-btn:hover{background:#f7f2ea}
  .driver-popover.pf-tutorial .driver-popover-next-btn{background:#f7931e;color:#fff;border:1px solid #f7931e}
  .driver-popover.pf-tutorial .driver-popover-next-btn:hover{background:#e07f0a;border-color:#e07f0a}
  .driver-popover.pf-tutorial .driver-popover-footer .driver-popover-btn-disabled,.driver-popover.pf-tutorial .driver-popover-footer button:disabled{display:none!important}
  .pf-tutorial-ver{position:fixed;left:16px;bottom:calc(16px + env(safe-area-inset-bottom,0px));z-index:1035;border:0;border-radius:999px;padding:8px 14px;background:#171717;color:#fff;font-weight:600;font-size:.85rem;box-shadow:0 6px 18px rgba(0,0,0,.2)}
  .pf-tutorial-ver:hover{background:#333}
  .driver-popover.pf-tutorial .pf-tutorial-cta{background:#171717;color:#fff;border:1px solid #171717}
  .pf-tutorial-despues{position:fixed;left:50%;transform:translateX(-50%);bottom:calc(20px + env(safe-area-inset-bottom,0px));z-index:1060;display:flex;gap:10px;align-items:center;background:#fff;border:1px solid #f3dca8;border-left:4px solid #f7931e;border-radius:10px;padding:10px 12px;box-shadow:0 8px 24px rgba(0,0,0,.15);font-size:.9rem;max-width:calc(100% - 32px)}
  .pf-tutorial-despues a{color:#a35b00;text-decoration:none}
  .pf-tutorial-despues button{border:0;background:none;font-size:1.2rem;line-height:1;color:#777}
</style>
<script src="https://cdn.jsdelivr.net/npm/driver.js@1.3.1/dist/driver.js.iife.js"></script>
<script>
(function () {
  var TUT = <?= $tutJson($tutLanzar ? [
      'slug' => $tutLanzar['slug'], 'auto' => !isset($_GET['tour']), 'sinPasos' => (string) $tutLanzar['mensaje_sin_pasos'], 'registrar' => !$tutPrevia && $tutUsuario,
      // Botón de acción en el último paso y enlace secundario al terminar (fuera de los pasos).
      'cta' => ['texto' => (string) ($tutLanzar['cta_texto'] ?? ''), 'destino' => tutorial_destino_absoluto((string) ($tutLanzar['cta_destino'] ?? ''))],
      'despues' => ['texto' => (string) ($tutLanzar['despues_texto'] ?? ''), 'url' => tutorial_destino_absoluto((string) ($tutLanzar['despues_url'] ?? ''))],
      'pasos' => array_map(fn($p) => ['selector' => $p['selector'], 'titulo' => $p['titulo'], 'texto' => tutorial_html_paso((string) $p['descripcion']), 'lado' => $p['lado'], 'abrir' => $p['abrir']], tutorial_pasos($conn, (int) $tutLanzar['id'])),
  ] : null) ?>;
  var DE_PAGINA = <?= $tutJson($tutDePagina ? ['slug' => $tutDePagina['slug'], 'titulo' => $tutDePagina['titulo']] : null) ?>;
  var URL_VISTO = <?= $tutJson($tutBase . '/backend/tutorial_visto.php') ?>, CSRF = <?= $tutJson(function_exists('csrf_token') ? csrf_token() : '') ?>;

  function avisar(texto) { if (window.jQuery && jQuery.notify) jQuery.notify(texto, { className: 'info', position: 'top center', autoHideDelay: 6000 }); else alert(texto); }
  function buscar(sel) { if (!sel) return null; try { return document.querySelector(sel); } catch (e) { return null; } }
  function visible(el) { return !!(el && el.getClientRects().length && getComputedStyle(el).visibility !== 'hidden'); }
  function esperar(cond, cb, ms) { var t0 = Date.now(); (function ciclo() { if (cond() || Date.now() - t0 > (ms || 2500)) return cb(); setTimeout(ciclo, 100); })(); }
  function modalDe(el) { return el ? el.closest('.modal') : null; }
  // {contenido}, {comision}… con los datos que la página publica en window.PF_TUTORIAL_VARS (p. ej. el kit abierto).
  function conVars(t) {
    var v = window.PF_TUTORIAL_VARS || {};
    return String(t || '').replace(/\{([a-z_]+)\}/g, function (m, k) {
      return Object.prototype.hasOwnProperty.call(v, k) ? String(v[k]).replace(/[&<>"]/g, function (c) { return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;' }[c]; }) : m;
    });
  }
  // Destino de un botón: URL (navega) o selector (clic/navega al primer elemento que coincida).
  function irA(destino) {
    if (!destino) return;
    if (/^(https?:)?\/|\.php|^[a-z0-9_-]+\.php/i.test(destino)) { location.href = destino; return; }
    var el = buscar(destino); if (!el) return;
    if (el.tagName === 'A' && el.getAttribute('href')) location.href = el.href; else el.click();
  }
  function avisoDespues(d) {
    if (!d || !d.texto || !d.url) return;
    var caja = document.createElement('div');
    caja.className = 'pf-tutorial-despues';
    caja.innerHTML = '<span></span><a class="fw-semibold"></a><button type="button" aria-label="Cerrar">×</button>';
    caja.querySelector('a').textContent = d.texto + ' →'; caja.querySelector('a').href = d.url;
    caja.querySelector('button').onclick = function () { caja.remove(); };
    document.body.appendChild(caja); setTimeout(function () { caja.remove(); }, 15000);
  }

  function lanzar(datos) {
    if (!window.driver || !window.driver.js) { avisar('No se pudo cargar la guía. Revisa tu conexión e intenta de nuevo.'); return; }
    // Pasos cuyo elemento está en la página (aunque aún oculto, p. ej. dentro de un
    // modal) o se puede abrir con «abrir»; los centrados siempre. La visibilidad se
    // revisa al llegar a cada paso (mostrable()), y los que no se ven se saltan.
    var pasos = datos.pasos.filter(function (p) { return !p.selector || buscar(p.selector) || (p.abrir && buscar(p.abrir)); });
    var conElemento = datos.pasos.some(function (p) { return p.selector; });
    // Automático sin nada que mostrar (p. ej. aún no es promotor): no avisa; saldrá cuando aplique.
    if (!pasos.length || (conElemento && !pasos.some(function (p) { return p.selector; }))) { if (datos.auto) return; avisar(datos.sinPasos || 'Este recorrido no aplica en esta página.'); return; }
    function mostrable(p) { return p && (!p.selector || visible(buscar(p.selector)) || (p.abrir && buscar(p.abrir))); }
    function siguiente(i, d) { var j = i + d; while (j >= 0 && j < pasos.length && !mostrable(pasos[j])) j += d; return j; }

    // Deja listo el elemento de un paso: si está oculto (modal, pestaña), hace clic en «abrir» y espera.
    function preparar(p, cb) {
      if (!p || !p.selector || !p.abrir || visible(buscar(p.selector))) return cb();
      var b = buscar(p.abrir); if (b) b.click();
      esperar(function () { return visible(buscar(p.selector)); }, function () { setTimeout(cb, 150); });
    }
    var terminado = false, tour;
    tour = window.driver.js.driver({
      showProgress: true, progressText: 'Paso {{current}} de {{total}}',
      nextBtnText: 'Siguiente', prevBtnText: 'Atrás', doneBtnText: '¡Listo!',
      popoverClass: 'pf-tutorial', allowClose: true, smoothScroll: true,
      overlayColor: '#2b1d0e', overlayOpacity: 0.45, stagePadding: 8, stageRadius: 12, popoverOffset: 14,
      steps: pasos.map(function (p) {
        var paso = { popover: { title: conVars(p.titulo), description: conVars(p.texto) } };
        if (p.selector) { paso.element = p.selector; if (p.lado) paso.popover.side = p.lado; paso.popover.align = 'start'; }
        return paso;
      }),
      // Último paso visible: botón de acción (CTA) junto a «¡Listo!».
      onPopoverRender: function (popover) {
        if (!datos.cta || !datos.cta.texto || siguiente(tour.getActiveIndex(), 1) < pasos.length) return;
        var b = document.createElement('button'); b.type = 'button'; b.className = 'pf-tutorial-cta'; b.textContent = datos.cta.texto;
        b.addEventListener('click', function () { terminado = true; tour.destroy(); irA(datos.cta.destino); });
        popover.footerButtons.appendChild(b);
      },
      onNextClick: function () {
        var j = siguiente(tour.getActiveIndex(), 1);
        if (j >= pasos.length) { terminado = true; tour.destroy(); return; }
        preparar(pasos[j], function () { tour.moveTo(j); });
      },
      onPrevClick: function () {
        var i = tour.getActiveIndex(), j = siguiente(i, -1);
        if (j < 0) return;
        var m = modalDe(buscar((pasos[i] || {}).selector)), mPrev = modalDe(buscar((pasos[j] || {}).selector));
        var ir = function () { preparar(pasos[j], function () { tour.moveTo(j); }); };
        if (m && m !== mPrev && window.bootstrap) { // salir del modal al volver atrás
          m.addEventListener('hidden.bs.modal', ir, { once: true });
          bootstrap.Modal.getOrCreateInstance(m).hide();
        } else ir();
      },
      onDestroyed: function () {
        if (terminado) avisoDespues(datos.despues);
        // Para listas de tutoriales en la página (p. ej. Promueve y gana → Tutoriales): marcan ✓ sin recargar.
        try { document.dispatchEvent(new CustomEvent('pf:tutorial-fin', { detail: { slug: datos.slug, completado: terminado } })); } catch (e) {}
        if (!datos.registrar) return;
        var fd = new FormData(); fd.append('slug', datos.slug); fd.append('completado', terminado ? '1' : '0'); fd.append('csrf_token', CSRF);
        fetch(URL_VISTO, { method: 'POST', body: fd, credentials: 'same-origin' }).catch(function () {});
      }
    });
    var primero = siguiente(-1, 1);
    if (primero >= pasos.length) { avisar(datos.sinPasos || 'Este recorrido no aplica en esta página.'); return; }
    preparar(pasos[primero], function () { tour.drive(primero); });
  }

  window.addEventListener('load', function () {
    if (TUT) {
      try { var u = new URL(location.href); ['tour', 'tour_previa'].forEach(function (k) { u.searchParams.delete(k); }); history.replaceState(null, '', u.pathname + u.search + u.hash); } catch (e) {}
      // El automático no tapa la lista de tutoriales (se llega ahí tras registrarse como promotor).
      if (!(TUT.auto && location.hash === '#pyg-tutoriales')) setTimeout(function () { lanzar(TUT); }, 250);
    }
    if (DE_PAGINA) {
      var b = document.createElement('button'); b.type = 'button'; b.className = 'pf-tutorial-ver'; b.innerHTML = '<i class="bi bi-signpost-2"></i> Ver recorrido';
      b.title = DE_PAGINA.titulo;
      b.addEventListener('click', function () { var u = new URL(location.href); u.searchParams.set('tour', DE_PAGINA.slug); location.href = u.toString(); });
      document.body.appendChild(b);
    }
  });
})();
</script>
<?php endif; ?>
<?php if ($tutElegir): ?>
<style>
  .pf-tut-elegir-hover{outline:3px solid #f7931e!important;outline-offset:2px;cursor:crosshair!important}
  #pfTutElegirBarra{position:fixed;top:0;left:0;right:0;z-index:2147483000;background:#171717;color:#fff;padding:10px 16px;font:600 14px system-ui,sans-serif;display:flex;gap:12px;align-items:center;flex-wrap:wrap}
  #pfTutElegirBarra code{background:#333;color:#ffd666;padding:2px 6px;border-radius:4px;font-weight:400}
</style>
<script>
(function () {
  // Modo «elegir elemento»: el clic NO ejecuta la acción del elemento; solo lo elige.
  var barra = document.createElement('div'); barra.id = 'pfTutElegirBarra';
  barra.innerHTML = '🎯 Haz clic en el elemento que quieres resaltar en el paso. <code id="pfTutSel">—</code> <span style="opacity:.7;font-weight:400">Esc para cancelar</span>';
  var actual = null;
  function selectorDe(el) {
    var esc = window.CSS && CSS.escape ? CSS.escape : function (s) { return s; };
    if (el.id && !/^\d/.test(el.id)) return '#' + esc(el.id);
    // Atributos estables (pestañas, botones, campos) si identifican al elemento solo.
    var attrs = ['data-bs-target', 'aria-controls', 'data-pieza', 'name', 'href'];
    for (var i = 0; i < attrs.length; i++) {
      var v = el.getAttribute(attrs[i]);
      if (!v || (attrs[i] === 'href' && !/^#./.test(v))) continue;
      var cand = el.tagName.toLowerCase() + '[' + attrs[i] + '="' + v.replace(/"/g, '\\"') + '"]';
      try { if (document.querySelectorAll(cand).length === 1) return cand; } catch (e) {}
    }
    var partes = [];
    while (el && el.nodeType === 1 && el !== document.body) {
      if (el.id && !/^\d/.test(el.id)) { partes.unshift('#' + esc(el.id)); break; }
      var s = el.tagName.toLowerCase();
      var clases = [].slice.call(el.classList).filter(function (c) { return c.indexOf('pf-tut-') !== 0 && !/^(active|show|fade|collapsed|d-|col|row$|m[tbsexy]?-|p[tbsexy]?-|g-|h-|w-|shadow|border|rounded|text-|bg-|flex|align-|justify-|gap-|small$|fw-|fs-)/.test(c); }).slice(0, 2);
      if (clases.length) s += '.' + clases.map(esc).join('.');
      var padre = el.parentElement;
      if (padre) {
        var mismos = [].filter.call(padre.children, function (c) { return c.tagName === el.tagName; });
        if (mismos.length > 1 && [].filter.call(padre.children, function (c) { return c.matches(s); }).length > 1) s += ':nth-of-type(' + (mismos.indexOf(el) + 1) + ')';
      }
      partes.unshift(s);
      try { if (document.querySelectorAll(partes.join(' > ')).length === 1) break; } catch (e) {}
      el = padre;
    }
    return partes.join(' > ');
  }
  function sobre(e) {
    if (barra.contains(e.target)) return;
    if (actual) actual.classList.remove('pf-tut-elegir-hover');
    actual = e.target; actual.classList.add('pf-tut-elegir-hover');
    document.getElementById('pfTutSel').textContent = selectorDe(actual);
  }
  function elegir(e) {
    if (barra.contains(e.target)) return;
    e.preventDefault(); e.stopPropagation();
    var el = e.target; el.classList.remove('pf-tut-elegir-hover');
    var sel = selectorDe(el);
    if (window.opener) { window.opener.postMessage({ tipo: 'pf-tutorial-selector', selector: sel, paso: new URL(location.href).searchParams.get('tour_paso') }, location.origin); }
    barra.innerHTML = '✅ Elegido: <code>' + sel.replace(/</g, '&lt;') + '</code> Ya puedes cerrar esta pestaña.';
    salir(); setTimeout(function () { if (window.opener) window.close(); }, 900);
  }
  function salir() { document.removeEventListener('mouseover', sobre, true); document.removeEventListener('click', elegir, true); }
  window.addEventListener('load', function () {
    document.body.appendChild(barra);
    document.addEventListener('mouseover', sobre, true);
    document.addEventListener('click', elegir, true);
    document.addEventListener('keydown', function (e) { if (e.key === 'Escape') { salir(); barra.remove(); if (actual) actual.classList.remove('pf-tut-elegir-hover'); } });
  });
})();
</script>
<?php endif; ?>
