// Muestra en la hora local de quien visita los <time class="pf-hora-local">
// que imprime backend/hora_local.php (fechas guardadas en hora de CDMX).
(function () {
  const ORIGEN = 'America/Mexico_City';
  let zona;
  try { zona = Intl.DateTimeFormat().resolvedOptions().timeZone; } catch (e) { return; }
  if (!zona) return;

  // "America/Argentina/Buenos_Aires" → "Buenos Aires"
  const ciudad = (z) => z.split('/').pop().replace(/_/g, ' ');
  const fmt = (fecha, opciones, tz) => new Intl.DateTimeFormat('es', Object.assign({ timeZone: tz }, opciones)).format(fecha);
  const FECHA = { weekday: 'long', day: 'numeric', month: 'long', year: 'numeric' };
  const HORA = { hour: '2-digit', minute: '2-digit', hourCycle: 'h23' };
  // Mismo instante, misma hora de reloj → no hace falta convertir.
  const mismaHora = (fecha) => fmt(fecha, Object.assign({}, FECHA, HORA), zona) === fmt(fecha, Object.assign({}, FECHA, HORA), ORIGEN);

  function convertir(el) {
    const inicio = new Date(el.getAttribute('datetime'));
    if (isNaN(inicio)) return;
    const fin = el.dataset.fin ? new Date(el.dataset.fin) : null;
    const formato = el.dataset.formato || 'fecha_hora';
    if (formato === 'fecha' || mismaHora(inicio)) {
      if (formato !== 'fecha') el.title = 'Hora del centro de México';
      return; // el texto del servidor ya es correcto
    }
    if (formato === 'encuentro') {
      // «12 de diciembre de 2026 · 6:00 h (tu hora local)»
      el.textContent = fmt(inicio, { day: 'numeric', month: 'long', year: 'numeric' }, zona) + ' · '
        + fmt(inicio, { hour: 'numeric', minute: '2-digit', hourCycle: 'h23' }, zona) + ' h (tu hora local)';
      el.title = 'Convertido a tu zona horaria (' + ciudad(zona) + '). En Ciudad de México: '
        + fmt(inicio, { day: 'numeric', month: 'long' }, ORIGEN) + ', ' + fmt(inicio, HORA, ORIGEN) + ' h';
      return;
    }
    let hora = fmt(inicio, HORA, zona);
    let horaOrigen = fmt(inicio, HORA, ORIGEN);
    if (fin && !isNaN(fin)) {
      hora += ' – ' + fmt(fin, HORA, zona);
      horaOrigen += ' – ' + fmt(fin, HORA, ORIGEN);
    }
    const fecha = fmt(inicio, FECHA, zona);
    // Si en CDMX cae en otro día, se dice explícitamente (también en «solo hora»).
    const diaOrigen = fmt(inicio, { weekday: 'long', day: 'numeric' }, ORIGEN);
    const diaLocal = fmt(inicio, { weekday: 'long', day: 'numeric' }, zona);
    el.textContent = (formato === 'hora' ? (diaOrigen !== diaLocal ? diaLocal + ', ' : '') + hora : fecha + ', ' + hora) + ' (tu hora · ' + ciudad(zona) + ')';
    const nota = document.createElement('small');
    nota.className = 'pf-hora-local-origen text-muted';
    nota.textContent = ' · ' + (diaOrigen !== diaLocal ? diaOrigen + ', ' : '') + horaOrigen + ' en Ciudad de México';
    el.title = 'Convertido automáticamente a tu zona horaria (' + zona + ')';
    el.after(nota);
  }

  function iniciar() { document.querySelectorAll('time.pf-hora-local:not([data-convertida])').forEach(function (el) { el.dataset.convertida = '1'; convertir(el); }); }
  if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', iniciar); else iniciar();
  document.addEventListener('pf:pagina', iniciar); // navegación sin recargar (pf_nav.js)
})();
