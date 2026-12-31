<?php
$u = $u ?? current_user();
$es_panel = $es_panel ?? false;
$ocultar_cta_header = $ocultar_cta_header ?? false;
$ruta_actual = (string)parse_url((string)($_SERVER['REQUEST_URI'] ?? ''), PHP_URL_PATH);
$actual = (string)preg_replace('/\.php$/', '', basename($ruta_actual));
$flash = flash_get();
if (!headers_sent()) {
    // Aplicación interna: no indexar en buscadores.
    header('X-Robots-Tag: noindex, nofollow, noarchive');
}
?>
<!DOCTYPE html>
<html lang="es">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <meta name="robots" content="noindex, nofollow, noarchive">
  <title><?= e((!empty($titulo) ? $titulo . ' · ' : '') . 'FADUA S.A. · Registos de Adjudicados y Contención - Plan de Ahorro Salta') ?></title>
  <style>
    /* Estilos críticos: evitan el destello sin CSS mientras carga Tailwind. */
    html { background: #09090B; }
    body { margin: 0; background: #09090B; color: #fff; }
    html:not(.listo) body { opacity: 0; }
    html.listo body { opacity: 1; transition: opacity .18s ease; }
  </style>
  <noscript><style>html body { opacity: 1 !important; }</style></noscript>
  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
  <link rel="preconnect" href="https://cdn.tailwindcss.com">
  <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&display=swap" rel="stylesheet">
  <script src="https://cdn.tailwindcss.com"></script>
  <script>
    tailwind.config = {
      theme: { extend: { colors: { acento: '#EF4444', acentoClaro: '#F87171', carbon: '#09090B', grafito: '#111113' }, fontFamily: { sans: ['Inter', 'system-ui', 'sans-serif'] } } }
    };
  </script>
  <style type="text/tailwindcss">
    @layer components {
      .glass { @apply rounded-lg border border-white/10 bg-white/[0.04] backdrop-blur-sm shadow-[0_1px_0_rgba(255,255,255,0.04)_inset,0_12px_32px_-16px_rgba(0,0,0,0.7)]; }
      .campo { @apply mt-1.5 w-full rounded-md border border-white/10 bg-carbon/70 px-4 py-3 text-sm text-white placeholder:text-white/30 outline-none transition duration-300 hover:border-white/25 focus:border-acento focus:shadow-[0_0_0_4px_rgba(239,68,68,0.12),0_0_24px_rgba(239,68,68,0.15)]; }
      .etiqueta { @apply block text-xs font-medium uppercase tracking-wide text-white/55; }
      .cta { @apply inline-flex items-center justify-center gap-2 rounded-md bg-acento px-6 py-3 text-sm font-semibold text-carbon shadow-[0_0_24px_rgba(239,68,68,0.35)] transition duration-300 hover:-translate-y-0.5 hover:shadow-[0_0_40px_rgba(239,68,68,0.55)] active:translate-y-0; }
      .cta-verde { @apply inline-flex items-center justify-center gap-2 rounded-md bg-emerald-500 px-6 py-3 text-sm font-semibold text-carbon shadow-[0_0_24px_rgba(34,197,94,0.35)] transition duration-300 hover:-translate-y-0.5 hover:bg-emerald-400 hover:shadow-[0_0_40px_rgba(34,197,94,0.55)] active:translate-y-0; }
      .cta-sec { @apply inline-flex items-center justify-center rounded-md border border-white/15 bg-white/5 px-5 py-2.5 text-sm font-medium text-white backdrop-blur transition duration-300 hover:-translate-y-0.5 hover:border-acento/60 hover:bg-acento/10 hover:shadow-[0_0_20px_rgba(239,68,68,0.2)]; }
      .nav-link { @apply rounded-md px-3 py-1.5 text-[13px] font-medium text-white/70 transition duration-300 hover:bg-white/5 hover:text-white; }
      .nav-link.activo { @apply bg-acento text-carbon shadow-[0_0_20px_rgba(239,68,68,0.4)] hover:bg-acento hover:text-carbon; }
      .vista-btn { @apply inline-flex h-10 items-center justify-center rounded-md border border-white/10 bg-white/[0.03] px-4 text-sm leading-none text-white/70 transition duration-300 hover:-translate-y-0.5 hover:border-acento/50 hover:text-white; }
      .vista-btn.vista-activa { @apply border-acento bg-acento/10 text-acento shadow-[0_0_20px_rgba(239,68,68,0.2)]; }
      .ayuda { @apply rounded-md border border-acento/20 bg-acento/5 p-4 text-sm text-white/70; }
      .ayuda code { @apply rounded bg-carbon px-1.5 py-0.5 font-mono text-xs text-acento; }
      .orbe { @apply pointer-events-none absolute rounded-full blur-3xl; animation: flotar 10s ease-in-out infinite; }
      .icono-btn { @apply inline-flex h-8 w-8 items-center justify-center rounded-md border border-white/10 bg-white/[0.04] text-white/80 transition duration-300 hover:-translate-y-0.5 hover:border-acento/50 hover:text-acento hover:shadow-[0_0_20px_rgba(239,68,68,0.25)]; }
      .menu-flotante { @apply absolute right-0 z-[70] mt-3 rounded-lg border border-white/10 bg-grafito/95 p-2 shadow-[0_20px_50px_-10px_rgba(0,0,0,0.7)] backdrop-blur-sm; }
      .menu-item { @apply block w-full rounded-md px-3 py-2.5 text-left text-sm text-white/80 transition duration-300 hover:bg-acento/10 hover:text-acento; }
      .drawer { @apply fixed inset-y-0 right-0 z-[65] flex w-[min(500px,100vw)] flex-col border-l border-white/10 bg-grafito/95 p-6 shadow-[0_0_60px_rgba(0,0,0,0.6)] backdrop-blur-sm transition-transform duration-500 ease-out; }
      .drawer-ancha { width: min(780px, 100vw); }
      .drawer.cerrado { @apply translate-x-full; }
      .mini-btn { @apply rounded-md border border-white/10 px-2.5 py-1 text-xs transition duration-300 hover:-translate-y-0.5 hover:border-acento/50 hover:text-acento disabled:cursor-not-allowed disabled:opacity-30 disabled:hover:translate-y-0 disabled:hover:border-white/10 disabled:hover:text-white; }
      .tab-horiz { @apply inline-flex items-center justify-center gap-2 rounded-md border border-white/10 bg-white/[0.03] px-6 py-2.5 text-sm font-medium text-white/70 transition duration-300 hover:border-acento/40 hover:text-white; }
      .tab-horiz.activo { @apply border-acento bg-acento/10 text-white shadow-[0_0_20px_rgba(239,68,68,0.2)]; }
      .th-btn { @apply inline-flex h-6 w-6 items-center justify-center rounded border border-white/10 bg-white/[0.03] text-[10px] leading-none text-white/45 transition hover:border-acento/60 hover:text-acento; }
      .th-btn.activo { @apply border-acento/60 bg-acento/15 text-acento; }
    }
  </style>
  <style>
    html { scroll-behavior: smooth; scrollbar-width: thin; scrollbar-color: #EF4444 #09090B; }
    body { background: #09090B; color: #fff; font-family: 'Inter', system-ui, sans-serif; }
    ::-webkit-scrollbar { width: 10px; height: 10px; }
    ::-webkit-scrollbar-track { background: #09090B; }
    ::-webkit-scrollbar-thumb { background: #EF4444; border-radius: 999px; border: 2px solid #09090B; }
    ::-webkit-scrollbar-thumb:hover { background: #F87171; }
    input, select, textarea { color-scheme: dark; }
    /* Scroll interno del modal/tarjeta con el acento rojo. */
    .modal-cuerpo { scrollbar-width: thin; scrollbar-color: #EF4444 #09090B; overscroll-behavior: contain; }
    .modal-cuerpo::-webkit-scrollbar { width: 10px; }
    .modal-cuerpo::-webkit-scrollbar-track { background: #09090B; }
    .modal-cuerpo::-webkit-scrollbar-thumb { background: #EF4444; border-radius: 999px; border: 2px solid #09090B; }
    .modal-cuerpo::-webkit-scrollbar-thumb:hover { background: #F87171; }
    /* Columnas fijadas de la tabla: gris apenas más claro que la tabla, opaco porque tapan a las que se desplazan. */
    #tabla-panel td.col-fija { background-color: #1B1B1D; box-shadow: inset 1px 0 0 #2C2C2F, inset -1px 0 0 #2C2C2F; }
    /* Bordes separados: con border-collapse asoma contenido por el borde de las celdas fijas. */
    #tabla-panel tbody td { border-bottom: 1px solid rgba(255,255,255,.05); }
    #tabla-panel thead th { background-color: #1F1F21; box-shadow: 0 -2px 0 #1F1F21; }
    /* Las sombras extienden el fondo 2px para tapar lo que asoma por el redondeo de píxeles. */
    #tabla-panel th[data-sel] { box-shadow: 0 -2px 0 #1F1F21, -2px 0 0 #1F1F21, 2px 0 0 #1F1F21; }
    #tabla-panel td[data-sel] { box-shadow: -2px 0 0 #111113, 2px 0 0 #111113; }
    #tabla-panel th.col-fija { background-color: #1F1F21; box-shadow: 0 -2px 0 #1F1F21, inset 1px 0 0 #2C2C2F, inset -1px 0 0 #2C2C2F; }
    #tabla-panel tbody tr:hover td.col-fija,
    #tabla-panel tbody tr:has([data-sel-fila]:checked) td.col-fija { background-color: #2E1D1F; }
    /* Edición directa en la tabla. */
    /* El recuadro va por dentro, con la misma forma que el campo al editar. */
    #tabla-panel td.celda-editable { cursor: text; }
    #tabla-panel td.celda-editable:not(.col-fija) { position: relative; }
    #tabla-panel td.celda-editable:not(.editando)::after { content: ''; position: absolute; inset: 7px 8px; border: 1px solid transparent; border-radius: 6px; pointer-events: none; transition: border-color .15s; }
    #tabla-panel td.celda-editable:not(.editando):hover::after { border-color: rgba(239,68,68,.55); }
    #tabla-panel td.editando { max-width: none; overflow: visible; white-space: normal; padding: 6px 8px; }
    #tabla-panel td.celda-editable.celda-guardada:not(.editando)::after { border-color: rgba(52,211,153,.8); }
    [hidden] { display: none !important; }
    .pantalla { animation: subir .7s cubic-bezier(.2,.7,.2,1) both; }
    @keyframes subir { from { opacity: 0; transform: translateY(14px); } to { opacity: 1; transform: none; } }
    @keyframes flotar { 0%, 100% { transform: translateY(0); } 50% { transform: translateY(-16px); } }
    @media (prefers-reduced-motion: reduce) { html { scroll-behavior: auto; } .pantalla, .orbe { animation: none; } }
    summary::-webkit-details-marker { display: none; }
    summary { list-style: none; }
  </style>
  <script>
    (function () {
      var listo = function () { document.documentElement.classList.add('listo'); };
      if (document.readyState === 'complete') {
        requestAnimationFrame(listo);
      } else {
        window.addEventListener('load', function () { requestAnimationFrame(listo); });
      }
      setTimeout(listo, 1500);
    })();
  </script>
</head>
<body class="antialiased<?= $es_panel ? ' flex h-screen flex-col overflow-hidden' : '' ?>">

<?php if ($flash): ?>
<div id="flash-msg" class="fixed left-1/2 top-4 z-[100] w-[min(92vw,560px)] -translate-x-1/2 rounded-lg border px-5 py-3 text-sm font-medium shadow-[0_18px_45px_-12px_rgba(0,0,0,0.85)] backdrop-blur <?= $flash['tipo'] === 'error' ? 'border-rose-400/40 bg-[#1a0b0d]/95 text-rose-200' : 'border-emerald-400/40 bg-[#0b1712]/95 text-emerald-200' ?>">
  <?= e($flash['msg']) ?>
</div>
<script>
  setTimeout(() => {
    const f = document.getElementById('flash-msg');
    if (!f) return;
    f.style.transition = 'opacity .4s ease';
    f.style.opacity = '0';
    setTimeout(() => f.remove(), 450);
  }, 4500);
</script>
<?php endif; ?>

<?php if ($u): ?>
<header class="sticky top-0 z-50 shrink-0 border-b border-white/10 bg-carbon/70 backdrop-blur-sm">
  <div class="mx-auto flex w-full flex-wrap items-center justify-between gap-4 px-6 py-4">
    <a href="/panel.php" class="flex items-center gap-3">
      <span class="h-2.5 w-2.5 rounded-full bg-acento shadow-[0_0_12px_#EF4444]"></span>
      <span class="font-semibold leading-tight tracking-tight">FADUA S.A.
        <span class="block max-w-[min(58vw,560px)] text-[9px] font-medium uppercase leading-relaxed tracking-[.08em] text-white/40 sm:text-[10px]">Registos de Adjudicados y Contención - Plan de Ahorro Salta</span>
      </span>
    </a>
    <div class="ml-auto flex flex-wrap items-center gap-4">
      <nav class="flex flex-wrap items-center gap-1.5">
        <a href="/panel.php" class="nav-link<?= in_array($actual, ['panel', 'registro'], true) ? ' activo' : '' ?>">Panel</a>
        <a href="/novedades.php" class="nav-link<?= $actual === 'novedades' ? ' activo' : '' ?>">Novedades</a>
        <?php if (es_admin($u)): ?>
        <details class="relative">
          <summary class="nav-link flex cursor-pointer items-center gap-1.5">
            Administración
            <svg viewBox="0 0 24 24" class="h-3.5 w-3.5" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"><path d="M6 9l6 6 6-6"/></svg>
          </summary>
          <div class="menu-flotante top-full w-64">
            <a href="/administracion/campos.php" class="menu-item">Campos del panel</a>
            <a href="/administracion/usuarios/nuevo.php" class="menu-item">Crear usuario</a>
            <a href="/administracion/usuarios/" class="menu-item">Ver usuarios</a>
            <a href="/administracion/correo.php" class="menu-item">Correo · diagnóstico</a>
            <a href="/administracion/copias.php" class="menu-item">Copia de seguridad</a>
          </div>
        </details>
        <?php endif; ?>
        <?php if ($es_panel): ?>
        <button id="btn-filtros" type="button" class="icono-btn" aria-label="Filtros" title="Filtros">
          <svg viewBox="0 0 24 24" class="h-5 w-5" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round"><path d="M4 6h16M7 12h10M10 18h4"/></svg>
        </button>
        <?php endif; ?>
      </nav>
      <div class="flex items-center gap-2.5 pl-1">
        <svg viewBox="0 0 24 24" class="h-8 w-8 text-acento" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round"><circle cx="12" cy="8" r="4"/><path d="M4 21c1.5-4 4.5-6 8-6s6.5 2 8 6"/></svg>
        <div class="flex flex-col leading-tight">
          <span class="text-sm font-semibold"><?= e($u['nombre']) ?></span>
          <span class="text-[10px] uppercase tracking-wide text-white/40"><?= e(rol_label($u['rol'] ?? '')) ?></span>
          <details class="relative">
            <summary class="w-fit cursor-pointer text-left text-[11px] text-acento/80 transition duration-300 hover:text-acento">Editar mi cuenta</summary>
            <div class="menu-flotante right-0 top-full w-56">
              <a href="/mi-cuenta.php" class="menu-item">Modificar mis datos</a>
              <a href="/salir.php" class="menu-item text-rose-300 hover:text-rose-200">Salir</a>
            </div>
          </details>
        </div>
      </div>
    </div>
  </div>
</header>
<?php elseif (!$ocultar_cta_header): ?>
<a href="/ingresar.php" class="cta fixed right-4 top-4 z-[70] px-5 py-2.5 text-sm">Iniciar sesión</a>
<?php else: ?>
<a href="/ingresar.php" class="fixed left-4 top-4 z-[70] flex max-w-[calc(100vw-9rem)] items-start gap-2.5 text-sm font-semibold tracking-tight text-white/90 transition hover:text-white">
  <span class="mt-1.5 h-2.5 w-2.5 shrink-0 rounded-full bg-acento shadow-[0_0_12px_#EF4444]"></span>
  <span class="leading-tight">FADUA S.A.
    <span class="block text-[9px] font-medium uppercase leading-relaxed tracking-[.08em] text-white/40 sm:text-[10px]">Registos de Adjudicados y Contención - Plan de Ahorro Salta</span>
  </span>
</a>
<?php endif; ?>
