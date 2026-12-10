/*
 * Solo dentro de la app Android 1.0–1.2 (content/navbar.php decide cuándo cargarlo).
 * Esas versiones no saben abrir otras apps: un enlace a WhatsApp (wa.me,
 * api.whatsapp.com → whatsapp://send), tel:, mailto: o intent: termina en
 * «Página web no disponible · ERR_UNKNOWN_URL_SCHEME». Aquí se intercepta el
 * toque: se copia el mensaje (o el número) y se explica cómo pegarlo.
 * Desde la app 1.3, MainActivity.kt abre esos enlaces con la app que corresponde.
 */
(function () {
  if (window.__pfAppEnlaces) return;
  window.__pfAppEnlaces = true;

  function esWhatsapp(u) {
    return u.protocol === 'whatsapp:' || /(^|\.)wa\.me$/i.test(u.hostname) || /(^|\.)whatsapp\.com$/i.test(u.hostname);
  }

  function copiar(texto) {
    if (navigator.clipboard && window.isSecureContext) {
      return navigator.clipboard.writeText(texto).then(function () { return true; }, function () { return copiarViejo(texto); });
    }
    return Promise.resolve(copiarViejo(texto));
  }
  function copiarViejo(texto) {
    var ta = document.createElement('textarea');
    ta.value = texto; ta.setAttribute('readonly', ''); ta.style.position = 'fixed'; ta.style.opacity = '0';
    document.body.appendChild(ta); ta.select();
    var ok = false;
    try { ok = document.execCommand('copy'); } catch (e) { ok = false; }
    ta.remove();
    return ok;
  }

  function aviso(titulo, cuerpo, textoManual) {
    var viejo = document.getElementById('pfAppEnlaceAviso');
    if (viejo) viejo.remove();
    var caja = document.createElement('div');
    caja.id = 'pfAppEnlaceAviso';
    caja.setAttribute('role', 'dialog');
    caja.style.cssText = 'position:fixed;inset:0;z-index:2000;background:rgba(0,0,0,.45);display:flex;align-items:flex-end;justify-content:center;padding:16px';
    var tarjeta = document.createElement('div');
    tarjeta.className = 'bg-white rounded-4 shadow p-3 w-100';
    tarjeta.style.maxWidth = '480px';
    var h = document.createElement('div'); h.className = 'fw-bold mb-2'; h.textContent = titulo;
    var p = document.createElement('div'); p.className = 'small mb-3'; p.textContent = cuerpo;
    tarjeta.appendChild(h); tarjeta.appendChild(p);
    if (textoManual) {
      var t = document.createElement('textarea');
      t.className = 'form-control form-control-sm mb-3'; t.rows = 4; t.readOnly = true; t.value = textoManual;
      tarjeta.appendChild(t);
    }
    var b = document.createElement('button');
    b.type = 'button'; b.className = 'btn btn-success w-100'; b.textContent = 'Entendido';
    b.addEventListener('click', function () { caja.remove(); });
    tarjeta.appendChild(b);
    caja.appendChild(tarjeta);
    caja.addEventListener('click', function (e) { if (e.target === caja) caja.remove(); });
    document.body.appendChild(caja);
  }

  document.addEventListener('click', function (e) {
    var a = e.target.closest && e.target.closest('a[href]');
    if (!a) return;
    var u;
    try { u = new URL(a.getAttribute('href'), location.href); } catch (err) { return; }
    var wa = esWhatsapp(u);
    var otro = /^(tel|mailto|sms|intent|market|geo):$/i.test(u.protocol);
    if (!wa && !otro) return;
    e.preventDefault();
    e.stopImmediatePropagation();

    if (wa) {
      var texto = u.searchParams.get('text') || '';
      var numero = (u.searchParams.get('phone') || (/wa\.me$/i.test(u.hostname) ? u.pathname.replace(/\D/g, '') : '')).replace(/\D/g, '');
      var paraCopiar = texto || (numero ? '+' + numero : '');
      if (!paraCopiar) { aviso('Abre WhatsApp', 'Esta versión de la app no puede abrir WhatsApp directamente. Abre WhatsApp desde tu celular.'); return; }
      copiar(paraCopiar).then(function (ok) {
        var destino = numero ? ' y busca el chat con +' + numero : ', elige el chat (o tu estado)';
        aviso(ok ? (texto ? 'Mensaje copiado ✅' : 'Número copiado ✅') : 'Copia el mensaje',
          (ok ? 'Abre WhatsApp' + destino + ' y pégalo.' : 'Mantén presionado el texto de abajo para copiarlo, luego ábrelo en WhatsApp' + destino + '.')
            + ' Si actualizas la app Academia Arjuna, este botón abrirá WhatsApp directamente.',
          ok ? '' : paraCopiar);
      });
      return;
    }
    var valor = decodeURIComponent((u.href.split(':')[1] || '').split('?')[0]);
    copiar(valor).then(function (ok) {
      aviso(ok ? 'Copiado ✅' : 'Copia este dato', 'Esta versión de la app no puede abrir ese enlace. ' + (ok ? 'Ya lo copiamos: pégalo donde lo necesites.' : 'Mantén presionado el texto para copiarlo.'), ok ? '' : valor);
    });
  }, true);
})();
