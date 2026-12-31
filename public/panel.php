<?php
require_once __DIR__ . '/../src/bootstrap.php';
require_auth();

$u = current_user();
$titulo = 'Panel';
$es_panel = true;

$campos = campos_panel_listar($pdo, true);
$por_clave = [];
foreach ($campos as $c) $por_clave[(string)$c['clave']] = $c;

$vista = (($_GET['vista'] ?? '') === 'calendario') ? 'calendario' : 'tabla';
$filtros = panel_filtros_leer($_GET, $campos);
$filtros_qs = panel_filtros_query($filtros);

if (empty($_SESSION['csrf'])) $_SESSION['csrf'] = bin2hex(random_bytes(32));

// ---------------------------------------------------------------------------
// POST: columnas visibles / fijas y filtros guardados
// ---------------------------------------------------------------------------
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!csrf_valido()) {
        flash_set('Sesión inválida. Recargá la página.', 'error');
        header('Location: /panel.php');
        exit;
    }
    $accion = (string)($_POST['accion'] ?? '');
    $volver_qs = panel_query_sanitizar((string)($_POST['volver_qs'] ?? ''));
    parse_str($volver_qs, $volver_arr);
    $vista_post = (($volver_arr['vista'] ?? '') === 'calendario') ? 'calendario' : 'tabla';
    $query_redirect = $volver_qs;

    if ($accion === 'guardar_columnas') {
        $validas = array_map(fn($c) => (string)$c['clave'], $campos);
        $sel = array_values(array_intersect(array_map('strval', (array)($_POST['columnas'] ?? [])), $validas));
        // Las columnas fijadas se manejan desde el encabezado de la tabla:
        // acá solo se conservan las que siguen visibles.
        $fij_izq = array_values(array_intersect(panel_columnas_fijas($pdo, (int)$u['id']), $sel));
        $fij_der = array_values(array_intersect(panel_columnas_fijas_derecha($pdo, (int)$u['id']), $sel));
        set_pref($pdo, (int)$u['id'], 'columnas_panel', json_encode($sel, JSON_UNESCAPED_UNICODE));
        set_pref($pdo, (int)$u['id'], 'columnas_fijas', json_encode($fij_izq, JSON_UNESCAPED_UNICODE));
        set_pref($pdo, (int)$u['id'], 'columnas_fijas_derecha', json_encode($fij_der, JSON_UNESCAPED_UNICODE));
        flash_set('Columnas guardadas.');
    } elseif ($accion === 'fijar_columna') {
        $clave = (string)($_POST['clave'] ?? '');
        $lado = (string)($_POST['lado'] ?? '');
        $activas = panel_columnas_activas($pdo, (int)$u['id'], $campos);
        if (in_array($clave, $activas, true) && in_array($lado, ['izq', 'der', 'ninguno'], true)) {
            $izq = panel_columnas_fijas($pdo, (int)$u['id']);
            $der = panel_columnas_fijas_derecha($pdo, (int)$u['id']);
            if ($lado === 'izq') {
                $izq = array_values(array_diff($izq, [$clave]));
                $izq[] = $clave;
                $der = array_values(array_diff($der, [$clave]));
            } elseif ($lado === 'der') {
                $der = array_values(array_diff($der, [$clave]));
                $der[] = $clave;
                $izq = array_values(array_diff($izq, [$clave]));
            } else {
                $izq = array_values(array_diff($izq, [$clave]));
                $der = array_values(array_diff($der, [$clave]));
            }
            $izq = array_values(array_intersect($activas, $izq));
            $der = array_values(array_intersect($activas, $der));
            set_pref($pdo, (int)$u['id'], 'columnas_fijas', json_encode($izq, JSON_UNESCAPED_UNICODE));
            set_pref($pdo, (int)$u['id'], 'columnas_fijas_derecha', json_encode($der, JSON_UNESCAPED_UNICODE));
            if (in_array($clave, $izq, true)) flash_set('Columna fijada a la izquierda.');
            elseif (in_array($clave, $der, true)) flash_set('Columna fijada a la derecha.');
            else flash_set('Columna desfijada.');
        }
    } elseif ($accion === 'guardar_filtro') {
        $nombre = trim((string)($_POST['nombre'] ?? ''));
        $qs = panel_query_sanitizar((string)($_POST['filtro_qs'] ?? ''));
        parse_str($qs, $arr);
        unset($arr['vista'], $arr['cal_campo'], $arr['mes']);
        $f = panel_filtros_leer($arr, $campos);
        if ($nombre === '' || mb_strlen($nombre) > 60) {
            flash_set('Poné un nombre al filtro (máximo 60 caracteres).', 'error');
        } elseif (!panel_filtros_activos($f)) {
            flash_set('Activá al menos un filtro antes de guardarlo.', 'error');
        } else {
            $guardados = json_decode((string)(get_pref($pdo, (int)$u['id'], 'filtros_guardados') ?? ''), true);
            if (!is_array($guardados)) $guardados = [];
            $query_nueva = http_build_query(panel_filtros_query($f));
            $encontrado = false;
            foreach ($guardados as &$g) {
                if (mb_strtolower((string)($g['nombre'] ?? '')) === mb_strtolower($nombre)) {
                    $g = ['nombre' => $nombre, 'query' => $query_nueva];
                    $encontrado = true;
                    break;
                }
            }
            unset($g);
            if (!$encontrado) $guardados[] = ['nombre' => $nombre, 'query' => $query_nueva];
            set_pref($pdo, (int)$u['id'], 'filtros_guardados', json_encode(array_values($guardados), JSON_UNESCAPED_UNICODE));
            flash_set('Filtro guardado.');
        }
    } elseif ($accion === 'eliminar_filtro') {
        $idx = (int)($_POST['indice'] ?? -1);
        $guardados = json_decode((string)(get_pref($pdo, (int)$u['id'], 'filtros_guardados') ?? ''), true);
        if (is_array($guardados) && isset($guardados[$idx])) {
            array_splice($guardados, $idx, 1);
            set_pref($pdo, (int)$u['id'], 'filtros_guardados', json_encode(array_values($guardados), JSON_UNESCAPED_UNICODE));
            flash_set('Filtro eliminado.');
        }
    }

    $destino = '/panel.php' . ($query_redirect !== '' ? '?' . $query_redirect : '');
    header('Location: ' . $destino);
    exit;
}

// ---------------------------------------------------------------------------
// Datos para la vista
// ---------------------------------------------------------------------------
$columnas_activas = panel_columnas_activas($pdo, (int)$u['id'], $campos);
$columnas_fijas = panel_columnas_fijas($pdo, (int)$u['id']);
$columnas_fijas_der = panel_columnas_fijas_derecha($pdo, (int)$u['id']);
$cols_izq = [];
$cols_mid = [];
$cols_der = [];
foreach ($columnas_activas as $cl) {
    if (!isset($por_clave[$cl])) continue;
    if (in_array($cl, $columnas_fijas, true)) $cols_izq[] = $por_clave[$cl];
    elseif (in_array($cl, $columnas_fijas_der, true)) $cols_der[] = $por_clave[$cl];
    else $cols_mid[] = $por_clave[$cl];
}
$cols_tabla = array_merge($cols_izq, $cols_mid, $cols_der);

$filtros_guardados = json_decode((string)(get_pref($pdo, (int)$u['id'], 'filtros_guardados') ?? ''), true);
if (!is_array($filtros_guardados)) $filtros_guardados = [];

$registros = [];
$eventos_cal = [];
$cal_campo = 'fecha_registro';
$mes = date('Y-m');
$campos_fecha = panel_campos_fecha($campos);
$campos_lista = panel_campos_lista($campos);

if ($vista === 'tabla') {
    $registros = panel_registros_listar($pdo, $campos, $filtros);
} else {
    $claves_fecha = array_map(fn($c) => (string)$c['clave'], $campos_fecha);
    $cal_get = (string)($_GET['cal_campo'] ?? 'fecha_registro');
    if (in_array($cal_get, $claves_fecha, true)) $cal_campo = $cal_get;
    elseif ($claves_fecha) $cal_campo = $claves_fecha[0];
    $mes_get = (string)($_GET['mes'] ?? '');
    if (!preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $mes_get)) $mes_get = date('Y-m');
    $mes = $mes_get;
    $ts_mes = strtotime($mes . '-01');
    $primer_dow = (int)date('N', $ts_mes);
    $fin_mes = date('Y-m-t', $ts_mes);
    $ultimo_dow = (int)date('N', strtotime($fin_mes));
    $cal_desde = date('Y-m-d', strtotime($mes . '-01 -' . ($primer_dow - 1) . ' days'));
    $cal_hasta = date('Y-m-d', strtotime($fin_mes . ' +' . (7 - $ultimo_dow) . ' days'));
    $eventos_cal = panel_calendario_eventos($pdo, $campos, $filtros, $cal_campo, $cal_desde, $cal_hasta);
}

$valores_nuevos = [];
if ($vista === 'tabla' && $registros) {
    $valores_nuevos = registros_campos_cargar($pdo, array_map(fn($r) => (int)$r['id'], $registros));
}

/** Query actual del panel (sin abrir). */
$query_base = array_merge(['vista' => $vista === 'calendario' ? 'calendario' : ''], $filtros_qs);
if ($vista === 'calendario') { $query_base['cal_campo'] = $cal_campo; $query_base['mes'] = $mes; }
$query_base = array_filter($query_base, fn($v) => $v !== '' && $v !== null);
$volver_qs = http_build_query($query_base);

$hoy = date('Y-m-d');
$meses_es = ['01' => 'Enero', '02' => 'Febrero', '03' => 'Marzo', '04' => 'Abril', '05' => 'Mayo', '06' => 'Junio',
    '07' => 'Julio', '08' => 'Agosto', '09' => 'Septiembre', '10' => 'Octubre', '11' => 'Noviembre', '12' => 'Diciembre'];

require __DIR__ . '/../views/header.php';
?>
<div class="relative flex min-h-0 flex-1 flex-col">
  <!-- Barra superior del panel -->
  <div class="shrink-0 border-b border-white/5 bg-carbon/40 px-6 py-4">
    <div class="flex flex-wrap items-center justify-between gap-3">
      <div class="flex flex-wrap items-center gap-2">
        <a href="/panel.php?<?= e(http_build_query(array_merge($filtros_qs, ['vista' => 'tabla']))) ?>" class="vista-btn<?= $vista === 'tabla' ? ' vista-activa' : '' ?>">Tabla</a>
        <a href="/panel.php?<?= e(http_build_query(array_merge($filtros_qs, ['vista' => 'calendario', 'cal_campo' => $cal_campo, 'mes' => $mes]))) ?>" class="vista-btn<?= $vista === 'calendario' ? ' vista-activa' : '' ?>">Calendario</a>
        <?php if ($vista === 'tabla' && es_admin($u)): ?>
        <div id="sel-barra" class="hidden flex-wrap items-center gap-2 pl-1" role="status">
          <span id="sel-cuenta" class="text-[13px] text-white/70"></span>
          <button type="button" id="btn-eliminar-sel" class="cta-sec h-10 border-rose-500/30 px-4 text-[13px] text-rose-300 hover:border-rose-400/60 hover:bg-rose-500/10 hover:text-rose-200">Eliminar</button>
          <button type="button" id="btn-quitar-sel" class="text-xs text-white/55 underline-offset-2 hover:text-white hover:underline">Quitar selección</button>
        </div>
        <?php endif; ?>
      </div>
      <div class="flex flex-wrap items-center gap-2">
        <?php if (puede_editar_algo($u)): ?>
        <button type="button" id="btn-importar" class="cta-sec h-10 gap-1.5 px-4 text-[13px]">
          <svg viewBox="0 0 24 24" class="h-4 w-4" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M12 16V4m0 0L8 8m4-4l4 4"/><path d="M4 17v2a1 1 0 001 1h14a1 1 0 001-1v-2"/></svg>
          Importar
        </button>
        <?php endif; ?>
        <a href="/exportar.php?<?= e(http_build_query(array_merge(['tipo' => 'csv'], $filtros_qs))) ?>" class="cta-sec h-10 px-4 text-[13px]">Exportar CSV</a>
        <?php if (es_admin($u)): ?>
        <a href="/exportar.php?<?= e(http_build_query(array_merge(['tipo' => 'sql'], $filtros_qs))) ?>" class="cta-sec h-10 px-4 text-[13px]">Exportar MySQL</a>
        <?php endif; ?>
        <?php if ($vista === 'tabla'): ?>
        <button id="btn-columnas" type="button" class="cta-sec h-10 px-4 text-[13px]">Columnas</button>
        <?php endif; ?>
        <?php if (puede_editar_algo($u)): ?>
        <button type="button" id="btn-nuevo-registro" class="cta h-10 px-4 text-[13px]">
          <svg viewBox="0 0 24 24" class="h-4 w-4" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round"><path d="M12 5v14M5 12h14"/></svg>
          Nuevo registro
        </button>
        <?php endif; ?>
      </div>
    </div>

    <?php if ($filtros_guardados || panel_filtros_activos($filtros)): ?>
    <div class="mt-3 flex flex-wrap items-center gap-2">
      <?php if (panel_filtros_activos($filtros)): ?>
        <span class="rounded-full border border-acento/40 bg-acento/10 px-3 py-1 text-xs text-acentoClaro">Filtros activos</span>
        <a href="/panel.php?vista=<?= e($vista) ?>" class="text-xs text-white/55 underline-offset-2 hover:text-white hover:underline">Limpiar filtros</a>
      <?php endif; ?>
      <?php foreach ($filtros_guardados as $idx => $g): ?>
        <span class="inline-flex items-center overflow-hidden rounded-full border border-white/15 bg-white/[0.04] text-xs">
          <a href="/panel.php?<?= e((string)$g['query']) ?>" class="px-3 py-1 text-white/80 transition hover:bg-acento/10 hover:text-acento"><?= e((string)$g['nombre']) ?></a>
          <form method="post" action="/panel.php" class="inline-flex">
            <?= csrf_campo() ?>
            <input type="hidden" name="accion" value="eliminar_filtro">
            <input type="hidden" name="indice" value="<?= (int)$idx ?>">
            <input type="hidden" name="volver_qs" value="<?= e($volver_qs) ?>">
            <button type="submit" class="px-2 py-1 text-white/40 transition hover:bg-rose-500/20 hover:text-rose-300" title="Eliminar filtro guardado" aria-label="Eliminar filtro guardado">&times;</button>
          </form>
        </span>
      <?php endforeach; ?>
    </div>
    <?php endif; ?>
  </div>

  <?php if ($vista === 'tabla'): ?>
  <!-- TABLA: se desplaza dentro de su propio recuadro para que los encabezados queden fijos -->
  <div class="flex min-h-0 flex-1 flex-col overflow-auto px-4 pb-4 pt-4 md:px-6">
    <?php if (!$cols_tabla): ?>
      <div class="glass p-8 text-center text-sm text-white/60">No hay columnas visibles. Abrí <strong>Columnas</strong> y elegí al menos una.</div>
    <?php else:
      // Celdas que este usuario puede editar sin abrir la tarjeta.
      $claves_editables = [];
      foreach ($cols_tabla as $c) {
          if (puede_editar_campo($u, $c) && !campo_panel_bloqueado($c)) $claves_editables[(string)$c['clave']] = true;
      }
      // El clic en una celda editable no abre la tarjeta: la abre el ID y, si esa
      // columna está oculta, un botón en la primera celda.
      $claves_tabla = array_map(fn($c) => (string)$c['clave'], array_values($cols_tabla));
      $clave_abrir = !in_array('id_registro', $claves_tabla, true) && isset($claves_editables[$claves_tabla[0]]) ? $claves_tabla[0] : '';
    ?>
    <div class="glass flex min-h-0 flex-col overflow-hidden [@media(max-height:600px)]:min-h-[16rem]">
      <div class="min-h-0 overflow-auto">
        <table id="tabla-panel" class="w-full border-separate border-spacing-0 text-left text-[13px]"
          data-pin-izq="<?= e(json_encode(array_values(array_intersect($columnas_activas, $columnas_fijas)))) ?>"
          data-pin-der="<?= e(json_encode(array_values(array_intersect($columnas_activas, $columnas_fijas_der)))) ?>">
          <thead class="sticky -top-px z-10">
            <tr>
              <?php if (es_admin($u)): ?>
              <th data-sel class="sticky -left-px z-20 w-11 border-b border-white/10 bg-grafito p-0">
                <label class="flex cursor-pointer items-center justify-center px-3 py-2"><input type="checkbox" id="sel-todas" autocomplete="off" class="h-4 w-4 accent-acento" aria-label="Seleccionar todas las filas visibles" title="Seleccionar todas las filas visibles"></label>
              </th>
              <?php endif; ?>
              <?php foreach ($cols_tabla as $c):
                $cl = (string)$c['clave'];
                $es_fija_izq = in_array($cl, $columnas_fijas, true);
                $es_fija_der = in_array($cl, $columnas_fijas_der, true);
                $es_fija = $es_fija_izq || $es_fija_der;
                $clase_pin = $es_fija ? 'col-fija sticky z-20' : '';
                $clase_pin_btn = $es_fija ? 'opacity-100 text-acento' : 'opacity-0 group-hover:opacity-100 focus-visible:opacity-100';
                $lado_pin = $es_fija_izq ? 'izq' : ($es_fija_der ? 'der' : '');
              ?>
              <th data-col="<?= e($cl) ?>" data-tipo="<?= e((string)$c['tipo']) ?>" data-fijada="<?= $lado_pin ?>"<?php if (isset($claves_editables[$cl])): ?> data-editable="1" data-etiqueta="<?= e((string)$c['etiqueta']) ?>" data-max="<?= campo_panel_max_largo($c) ?>" data-opciones="<?= e((string)json_encode(campo_panel_opciones($c), JSON_UNESCAPED_UNICODE)) ?>"<?php endif; ?> aria-sort="none" class="group <?= $clase_pin ?> whitespace-nowrap border-b border-white/10 px-3 py-2 text-left text-[12px] font-semibold text-white/80">
                <div class="flex items-center justify-between gap-[6px] whitespace-nowrap">
                  <button type="button" class="flex min-w-0 flex-1 cursor-pointer items-center justify-between gap-[6px] text-left font-semibold text-white/80 transition hover:text-white" data-sort-col="<?= e($cl) ?>" title="Ordenar por <?= e((string)$c['etiqueta']) ?>" aria-label="Ordenar por <?= e((string)$c['etiqueta']) ?>">
                    <span class="truncate"><?= e((string)$c['etiqueta']) ?></span>
                    <span class="sort-icon shrink-0 text-[10px] leading-none tracking-[-.08em] text-white/25" data-sort-icon aria-hidden="true">▲▼</span>
                  </button>
                  <button type="button" class="pin-menu-btn inline-flex h-5 w-5 shrink-0 items-center justify-center rounded text-[14px] leading-none text-white/50 transition hover:bg-white/10 hover:text-white <?= $clase_pin_btn ?>" data-pin-menu="<?= e($cl) ?>" data-fijada="<?= $es_fija ? '1' : '0' ?>" aria-haspopup="true" aria-expanded="false" aria-controls="pin-menu" aria-label="Opciones de fijado para <?= e((string)$c['etiqueta']) ?>" title="Fijar columna">⋮</button>
                </div>
              </th>
              <?php endforeach; ?>
            </tr>
            <tr class="bg-white/[0.02]">
              <?php if (es_admin($u)): ?><th data-sel class="sticky -left-px z-20 border-b border-white/5 bg-grafito"></th><?php endif; ?>
              <?php foreach ($cols_tabla as $c):
                $cl = (string)$c['clave'];
                $es_fija_izq = in_array($cl, $columnas_fijas, true);
                $es_fija_der = in_array($cl, $columnas_fijas_der, true);
                $clase_pin = ($es_fija_izq || $es_fija_der) ? 'col-fija sticky z-20' : '';
              ?>
              <th data-col="<?= e($cl) ?>" class="<?= $clase_pin ?> border-b border-white/5 px-2 py-1">
                <input type="search" data-buscar-col="<?= e($cl) ?>" placeholder="Buscar…" size="1" class="block w-full min-w-0 rounded border border-white/10 bg-carbon/60 px-2 py-0.5 text-[11px] font-normal text-white outline-none placeholder:text-white/25 focus:border-acento/70" aria-label="Buscar en <?= e((string)$c['etiqueta']) ?>">
              </th>
              <?php endforeach; ?>
            </tr>
          </thead>
          <tbody>
            <?php if (!$registros): ?>
              <tr><td colspan="<?= count($cols_tabla) + (es_admin($u) ? 1 : 0) ?>" class="px-4 py-10 text-center text-sm text-white/50">No hay registros para mostrar.</td></tr>
            <?php endif; ?>
            <?php foreach ($registros as $r):
              $rid = (int)$r['id'];
              $vn = $valores_nuevos[$rid] ?? [];
            ?>
            <tr data-id="<?= $rid ?>" data-codigo="<?= e((string)$r['codigo']) ?>" class="cursor-pointer transition hover:bg-acento/[0.06]">
              <?php if (es_admin($u)): ?>
              <td data-sel class="sticky -left-px z-[5] bg-grafito p-0">
                <label class="flex cursor-pointer items-center justify-center px-3 py-3"><input type="checkbox" data-sel-fila autocomplete="off" class="h-4 w-4 accent-acento" aria-label="Seleccionar <?= e((string)$r['codigo']) ?>"></label>
              </td>
              <?php endif; ?>
              <?php foreach ($cols_tabla as $c):
                $cl = (string)$c['clave'];
                $texto = campo_panel_valor($c, $r, $vn);
                $es_fija = in_array($cl, $columnas_fijas, true) || in_array($cl, $columnas_fijas_der, true);
                // Valor crudo para ordenar: las fechas visibles (dd/mm/aaaa) no se ordenan bien como texto.
                $orden = in_array((string)$c['tipo'], ['fecha', 'numero'], true) ? trim(campo_panel_valor_crudo($c, $r, $vn)) : null;
              ?>
              <td data-col="<?= e($cl) ?>"<?= $orden !== null ? ' data-orden="' . e($orden) . '"' : '' ?> class="<?= $es_fija ? 'col-fija sticky z-[5] ' : '' ?><?= isset($claves_editables[$cl]) ? 'celda-editable ' : '' ?>max-w-[340px] truncate px-4 py-3 <?= $cl === 'id_registro' && $claves_editables ? 'font-medium text-acentoClaro' : ($texto === '—' ? 'text-white/30' : 'text-white/85') ?>" title="<?= $cl === 'id_registro' && $claves_editables ? 'Abrir tarjeta' : e($texto) ?>"><?php if ($cl === $clave_abrir): ?><button type="button" data-abrir="<?= $rid ?>" class="mr-2 inline-flex h-5 w-5 items-center justify-center rounded align-middle text-acentoClaro transition hover:bg-white/10" title="Abrir tarjeta" aria-label="Abrir tarjeta de <?= e((string)$r['codigo']) ?>"><svg viewBox="0 0 24 24" class="h-3.5 w-3.5" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M14 4h6v6M20 4l-9 9M18 14v5a1 1 0 0 1-1 1H5a1 1 0 0 1-1-1V7a1 1 0 0 1 1-1h5"/></svg></button><?php endif; ?><?= e($texto) ?></td>
              <?php endforeach; ?>
            </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
      </div>
    </div>
    <p id="tabla-vacia" class="mt-3 hidden text-center text-xs text-white/40">Ningún registro coincide con la búsqueda por columna.</p>
    <?php endif; ?>
  </div>

  <?php else: ?>
  <!-- CALENDARIO -->
  <div class="min-h-0 flex-1 overflow-auto px-4 pb-10 pt-5 md:px-6">
    <?php
      $prev_mes = date('Y-m', strtotime($mes . '-01 -1 month'));
      $next_mes = date('Y-m', strtotime($mes . '-01 +1 month'));
      $qs_cal_base = array_merge($filtros_qs, ['vista' => 'calendario', 'cal_campo' => $cal_campo]);
    ?>
    <div class="glass p-4 md:p-6">
      <div class="mb-4 flex flex-wrap items-center justify-between gap-3">
        <div class="flex items-center gap-2">
          <a href="/panel.php?<?= e(http_build_query(array_merge($qs_cal_base, ['mes' => $prev_mes]))) ?>" class="icono-btn" aria-label="Mes anterior">
            <svg viewBox="0 0 24 24" class="h-4 w-4" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"><path d="M15 6l-6 6 6 6"/></svg>
          </a>
          <h2 class="min-w-[170px] text-center text-base font-semibold tracking-tight"><?= e($meses_es[substr($mes, 5, 2)] . ' ' . substr($mes, 0, 4)) ?></h2>
          <a href="/panel.php?<?= e(http_build_query(array_merge($qs_cal_base, ['mes' => $next_mes]))) ?>" class="icono-btn" aria-label="Mes siguiente">
            <svg viewBox="0 0 24 24" class="h-4 w-4" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"><path d="M9 6l6 6-6 6"/></svg>
          </a>
        </div>
        <form method="get" action="/panel.php" class="flex flex-wrap items-center gap-2">
          <input type="hidden" name="vista" value="calendario">
          <input type="hidden" name="mes" value="<?= e($mes) ?>">
          <?php foreach ($filtros_qs as $k => $v): ?><input type="hidden" name="<?= e((string)$k) ?>" value="<?= e((string)$v) ?>"><?php endforeach; ?>
          <label for="cal-campo" class="text-xs text-white/50">Ver fechas de</label>
          <select id="cal-campo" name="cal_campo" class="campo !mt-0 !w-auto !py-2 text-[13px]" onchange="this.form.submit()">
            <?php foreach ($campos_fecha as $cf): ?>
              <option value="<?= e((string)$cf['clave']) ?>"<?= (string)$cf['clave'] === $cal_campo ? ' selected' : '' ?>><?= e((string)$cf['etiqueta']) ?></option>
            <?php endforeach; ?>
          </select>
        </form>
      </div>

      <div class="grid grid-cols-7 gap-px overflow-hidden rounded-md border border-white/10 bg-white/10 text-xs">
        <?php foreach (['Lun', 'Mar', 'Mié', 'Jue', 'Vie', 'Sáb', 'Dom'] as $dw): ?>
          <div class="bg-grafito px-2 py-2 text-center text-[11px] font-semibold uppercase tracking-wide text-white/45"><?= e($dw) ?></div>
        <?php endforeach; ?>
        <?php
          $cursor = strtotime($cal_desde);
          $limite = strtotime($cal_hasta);
          while ($cursor <= $limite):
            $f = date('Y-m-d', $cursor);
            $en_mes = (substr($f, 0, 7) === $mes);
            $evs = $eventos_cal[$f] ?? [];
        ?>
          <div class="min-h-[104px] bg-carbon/80 p-1.5 <?= $en_mes ? '' : 'opacity-40' ?> <?= $f === $hoy ? 'ring-1 ring-inset ring-acento/70' : '' ?>">
            <div class="mb-1 flex items-center justify-between px-1">
              <span class="text-[11px] font-semibold <?= $f === $hoy ? 'text-acento' : 'text-white/50' ?>"><?= (int)date('j', $cursor) ?></span>
              <?php if ($evs): ?><span class="rounded-full bg-acento/15 px-1.5 text-[10px] font-semibold text-acentoClaro"><?= count($evs) ?></span><?php endif; ?>
            </div>
            <div class="space-y-1">
              <?php foreach (array_slice($evs, 0, 4) as $ev): ?>
                <button type="button" data-abrir="<?= (int)$ev['id'] ?>" class="block w-full truncate rounded border border-acento/25 bg-acento/10 px-1.5 py-1 text-left text-[11px] text-white/85 transition hover:border-acento/60 hover:bg-acento/20 hover:text-white" title="<?= e($ev['codigo'] . ' · ' . $ev['titulo']) ?>">
                  <?= e($ev['titulo']) ?>
                </button>
              <?php endforeach; ?>
              <?php if (count($evs) > 4): ?>
                <div class="px-1 text-[10px] text-white/40">+<?= count($evs) - 4 ?> más</div>
              <?php endif; ?>
            </div>
          </div>
        <?php $cursor = strtotime('+1 day', $cursor); endwhile; ?>
      </div>
      <p class="mt-3 text-xs text-white/40">Cada registro aparece en el día que corresponde al campo elegido. Clic en un registro para abrir la tarjeta.</p>
    </div>
  </div>
  <?php endif; ?>
</div>

<!-- ===================== DRAWER FILTROS ===================== -->
<div id="filtros-overlay" class="fixed inset-0 z-[60] hidden bg-black/60 backdrop-blur-[2px]"></div>
<aside id="drawer-filtros" class="drawer drawer-ancha cerrado" aria-label="Filtros">
  <div class="mb-4 flex items-center justify-between">
    <h3 class="text-lg font-semibold tracking-tight">Filtros</h3>
    <button type="button" class="icono-btn" data-cerrar-filtros aria-label="Cerrar filtros">
      <svg viewBox="0 0 24 24" class="h-4 w-4" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"><path d="M6 6l12 12M18 6L6 18"/></svg>
    </button>
  </div>
  <form method="get" action="/panel.php" class="flex min-h-0 flex-1 flex-col">
    <input type="hidden" name="vista" value="<?= e($vista) ?>">
    <?php if ($vista === 'calendario'): ?>
      <input type="hidden" name="cal_campo" value="<?= e($cal_campo) ?>">
      <input type="hidden" name="mes" value="<?= e($mes) ?>">
    <?php endif; ?>
    <div class="min-h-0 flex-1 space-y-5 overflow-y-auto pr-1">
      <div>
        <label class="etiqueta" for="fl-q">Búsqueda general</label>
        <input id="fl-q" name="q" type="search" class="campo" placeholder="Nombre, ID, asesor, CUIT…" value="<?= e($filtros['q']) ?>">
      </div>
      <div class="grid grid-cols-2 gap-3">
        <div>
          <label class="etiqueta" for="fl-desde">Fecha de registro desde</label>
          <input id="fl-desde" name="desde" type="date" class="campo" value="<?= e($filtros['desde']) ?>">
        </div>
        <div>
          <label class="etiqueta" for="fl-hasta">Fecha de registro hasta</label>
          <input id="fl-hasta" name="hasta" type="date" class="campo" value="<?= e($filtros['hasta']) ?>">
        </div>
      </div>
      <?php if ($campos_lista): ?>
      <div>
        <h4 class="mb-2 text-xs font-semibold uppercase tracking-wide text-white/45">Filtros por campo</h4>
        <div class="grid grid-cols-1 gap-3 sm:grid-cols-2">
          <?php foreach ($campos_lista as $c): $cl = (string)$c['clave']; $sel = (string)($filtros['campos'][$cl] ?? ''); ?>
          <div class="min-w-0">
            <label class="etiqueta" for="fl-<?= e($cl) ?>"><?= e((string)$c['etiqueta']) ?><?= $c['grupo'] === 'contencion' ? ' · Contención' : '' ?></label>
            <select id="fl-<?= e($cl) ?>" name="f_<?= e($cl) ?>" class="campo">
              <option value="">Todos</option>
              <?php foreach (campo_panel_opciones($c) as $op): ?>
                <option value="<?= e($op) ?>"<?= $op === $sel ? ' selected' : '' ?>><?= e($op) ?></option>
              <?php endforeach; ?>
            </select>
          </div>
          <?php endforeach; ?>
        </div>
      </div>
      <?php endif; ?>
    </div>
    <div class="mt-4 flex items-center gap-2 border-t border-white/10 pt-4">
      <a href="/panel.php?vista=<?= e($vista) ?>" class="cta-sec flex-1 justify-center py-2.5 text-[13px]">Limpiar</a>
      <button type="submit" class="cta flex-1 justify-center py-2.5 text-[13px]">Aplicar filtros</button>
    </div>
  </form>
  <form method="post" action="/panel.php" class="mt-4 border-t border-white/10 pt-4">
    <?= csrf_campo() ?>
    <input type="hidden" name="accion" value="guardar_filtro">
    <input type="hidden" name="volver_qs" value="<?= e($volver_qs) ?>">
    <input type="hidden" name="filtro_qs" id="filtro-qs-guardar" value="<?= e($volver_qs) ?>">
    <label class="etiqueta" for="fl-guardar-nombre">Guardar filtros actuales como</label>
    <div class="mt-1.5 flex gap-2">
      <input id="fl-guardar-nombre" name="nombre" type="text" maxlength="60" class="campo !mt-0 flex-1" placeholder="Ej.: Contención · sin comunicar">
      <button type="submit" class="cta-sec px-4 py-2.5 text-[13px]">Guardar</button>
    </div>
    <p class="mt-2 text-[11px] text-white/40">Se guarda la combinación de filtros que está aplicada en el panel.</p>
  </form>
</aside>

<!-- ===================== DRAWER COLUMNAS ===================== -->
<div id="columnas-overlay" class="fixed inset-0 z-[60] hidden bg-black/60 backdrop-blur-[2px]"></div>
<aside id="drawer-columnas" class="drawer cerrado" aria-label="Columnas">
  <div class="mb-4 flex items-center justify-between">
    <h3 class="text-lg font-semibold tracking-tight">Columnas de la tabla</h3>
    <button type="button" class="icono-btn" data-cerrar-columnas aria-label="Cerrar columnas">
      <svg viewBox="0 0 24 24" class="h-4 w-4" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"><path d="M6 6l12 12M18 6L6 18"/></svg>
    </button>
  </div>
  <form method="post" action="/panel.php" id="form-columnas" class="flex min-h-0 flex-1 flex-col">
    <?= csrf_campo() ?>
    <input type="hidden" name="accion" value="guardar_columnas">
    <input type="hidden" name="volver_qs" value="<?= e($volver_qs) ?>">
    <div id="cols-lista" class="min-h-0 flex-1 space-y-1.5 overflow-y-auto pr-1">
      <?php foreach ($campos as $c): $cl = (string)$c['clave']; $marcada = in_array($cl, $columnas_activas, true); ?>
      <div class="col-row flex cursor-grab items-center gap-2 rounded-md border border-white/10 bg-white/[0.03] px-3 py-2 active:cursor-grabbing" draggable="true" data-clave="<?= e($cl) ?>">
        <span class="col-asa shrink-0 text-white/30" title="Arrastrá para reordenar" aria-hidden="true">
          <svg viewBox="0 0 24 24" class="h-4 w-4" fill="currentColor"><circle cx="9" cy="6" r="1.5"/><circle cx="15" cy="6" r="1.5"/><circle cx="9" cy="12" r="1.5"/><circle cx="15" cy="12" r="1.5"/><circle cx="9" cy="18" r="1.5"/><circle cx="15" cy="18" r="1.5"/></svg>
        </span>
        <label class="flex min-w-0 flex-1 cursor-pointer items-center gap-2.5 text-sm">
          <input type="checkbox" data-col-check value="<?= e($cl) ?>" class="h-4 w-4 shrink-0 accent-acento"<?= $marcada ? ' checked' : '' ?>>
          <span class="truncate"><?= e((string)$c['etiqueta']) ?></span>
          <?php if (!empty($c['numero'])): ?><span class="ml-auto shrink-0 text-[10px] text-white/35">N.º <?= (int)$c['numero'] ?></span><?php endif; ?>
        </label>
      </div>
      <?php endforeach; ?>
    </div>
    <div class="mt-4 flex items-center gap-2 border-t border-white/10 pt-4">
      <button type="button" id="cols-restablecer" class="cta-sec flex-1 justify-center py-2.5 text-[13px]">Por defecto</button>
      <button type="submit" class="cta flex-1 justify-center py-2.5 text-[13px]">Guardar columnas</button>
    </div>
  </form>
</aside>

<!-- ===================== MENÚ CONTEXTUAL DE FIJADO ===================== -->
<div id="pin-menu" class="fixed z-[95] hidden min-w-[200px] rounded-lg border border-white/10 bg-grafito/95 p-1.5 shadow-[0_20px_50px_-10px_rgba(0,0,0,0.75)] backdrop-blur-sm" role="menu" aria-label="Opciones de fijado de columna">
  <button type="button" role="menuitem" data-pin-op="izq" class="menu-item text-[13px]" title="Fijar esta columna a la izquierda">Fijar a la izquierda</button>
  <button type="button" role="menuitem" data-pin-op="der" class="menu-item text-[13px]" title="Fijar esta columna a la derecha">Fijar a la derecha</button>
  <button type="button" role="menuitem" data-pin-op="ninguno" class="menu-item text-[13px]" title="Quitar la fijación de esta columna">Desfijar</button>
</div>

<!-- ===================== MODAL TARJETA ===================== -->
<div id="modal" class="fixed inset-0 z-[80] hidden">
  <div id="modal-fondo" class="absolute inset-0 overflow-hidden bg-black/70 backdrop-blur-sm"></div>
  <div id="modal-scroll" class="pointer-events-none absolute inset-0 flex items-center justify-center overflow-hidden p-3 md:p-6">
    <div id="modal-body" class="pointer-events-auto relative w-full max-w-5xl"></div>
  </div>
</div>

<?php if (puede_editar_algo($u)): ?>
<!-- ===================== MODAL IMPORTAR ===================== -->
<div id="imp-modal" class="fixed inset-0 z-[85] hidden" role="dialog" aria-modal="true" aria-labelledby="imp-titulo">
  <div id="imp-fondo" class="absolute inset-0 bg-black/70 backdrop-blur-sm"></div>
  <div class="pointer-events-none absolute inset-0 flex items-center justify-center p-3 md:p-6">
    <div class="pointer-events-auto flex max-h-[90vh] w-full max-w-4xl flex-col overflow-hidden rounded-lg border border-white/10 bg-grafito shadow-[0_30px_80px_-20px_rgba(0,0,0,0.85)]">
      <!-- Cabecera fija -->
      <div class="flex flex-shrink-0 items-start justify-between gap-4 border-b border-white/10 bg-grafito px-5 py-4">
        <div class="min-w-0">
          <h3 id="imp-titulo" class="text-lg font-semibold tracking-tight">Importar registros</h3>
          <p id="imp-paso-texto" class="mt-0.5 text-xs text-white/50">Paso 1 de 3 · Subí un archivo CSV o Excel</p>
        </div>
        <button type="button" id="imp-cerrar" class="icono-btn shrink-0" aria-label="Cerrar importación">
          <svg viewBox="0 0 24 24" class="h-4 w-4" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"><path d="M6 6l12 12M18 6L6 18"/></svg>
        </button>
      </div>
      <!-- Indicador de pasos -->
      <div class="flex flex-shrink-0 flex-wrap items-center gap-x-4 gap-y-1 border-b border-white/5 bg-carbon/40 px-5 py-2.5 text-[11px] font-medium">
        <span class="flex items-center gap-1.5 text-white/40" data-imp-ind="1">
          <span class="flex h-5 w-5 items-center justify-center rounded-full border border-white/15 bg-white/5 text-[10px]">1</span> Archivo
        </span>
        <span class="flex items-center gap-1.5 text-white/40" data-imp-ind="2">
          <span class="flex h-5 w-5 items-center justify-center rounded-full border border-white/15 bg-white/5 text-[10px]">2</span> Columnas
        </span>
        <span class="flex items-center gap-1.5 text-white/40" data-imp-ind="3">
          <span class="flex h-5 w-5 items-center justify-center rounded-full border border-white/15 bg-white/5 text-[10px]">3</span> Vista previa e importación
        </span>
      </div>
      <!-- Cuerpo scrolleable -->
      <div id="imp-cuerpo" class="modal-cuerpo min-h-0 flex-1 overflow-y-auto p-5">
        <section data-imp-panel="1" class="space-y-4">
          <div id="imp-drop" class="flex cursor-pointer flex-col items-center justify-center rounded-lg border-2 border-dashed border-white/15 bg-white/[0.02] px-6 py-10 text-center transition duration-200 hover:border-acento/60 hover:bg-acento/[0.04]">
            <svg viewBox="0 0 24 24" class="h-10 w-10 text-acento/80" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M12 16V4m0 0L8 8m4-4l4 4"/><path d="M4 17v2a1 1 0 001 1h14a1 1 0 001-1v-2"/></svg>
            <p class="mt-3 text-sm font-medium text-white/90">Arrastrá tu archivo acá o hacé clic para elegirlo</p>
            <p class="mt-1 text-xs text-white/45">Formatos aceptados: .csv, .xlsx y .xls · hasta 5 MB</p>
            <button type="button" id="imp-elegir" class="cta-sec mt-4 h-10 px-4 text-[13px]">Elegir archivo</button>
          </div>
          <input type="file" id="imp-file" class="hidden" accept=".csv,.xlsx,.xls,text/csv,application/vnd.ms-excel,application/vnd.openxmlformats-officedocument.spreadsheetml.sheet">
          <div id="imp-analizando" class="hidden items-center gap-3 rounded-lg border border-white/10 bg-white/[0.03] px-4 py-3 text-sm text-white/75">
            <svg class="h-4 w-4 animate-spin text-acento" viewBox="0 0 24 24" fill="none" aria-hidden="true"><circle cx="12" cy="12" r="9" stroke="currentColor" stroke-opacity=".25" stroke-width="3"/><path d="M21 12a9 9 0 00-9-9" stroke="currentColor" stroke-width="3" stroke-linecap="round"/></svg>
            <span>Leyendo el archivo…</span>
          </div>
          <div id="imp-error-1" class="hidden rounded-md border border-rose-400/40 bg-rose-500/10 px-4 py-3 text-sm text-rose-200"></div>
          <p class="text-xs text-white/45">La primera fila del archivo se toma como encabezados de columna. Si tu archivo no tiene encabezados, agregalos antes de importar.</p>
        </section>

        <section data-imp-panel="2" class="hidden space-y-4">
          <div id="imp-resumen-archivo" class="rounded-md border border-white/10 bg-white/[0.03] px-4 py-3 text-sm text-white/75"></div>
          <div id="imp-aviso-mapeo" class="hidden rounded-md border border-amber-400/40 bg-amber-500/10 px-4 py-3 text-sm text-amber-200"></div>
          <div class="overflow-hidden rounded-lg border border-white/10">
            <table class="w-full text-left text-sm">
              <thead class="bg-white/[0.04] text-[11px] uppercase tracking-wide text-white/50">
                <tr>
                  <th class="px-4 py-2.5 font-medium">Columna del archivo</th>
                  <th class="w-[45%] px-4 py-2.5 font-medium">Campo de la base de datos</th>
                </tr>
              </thead>
              <tbody id="imp-mapeo" class="divide-y divide-white/5"></tbody>
            </table>
          </div>
        </section>

        <section data-imp-panel="3" class="hidden space-y-4">
          <div id="imp-validando" class="hidden items-center gap-3 rounded-lg border border-white/10 bg-white/[0.03] px-4 py-3 text-sm text-white/75">
            <svg class="h-4 w-4 animate-spin text-acento" viewBox="0 0 24 24" fill="none" aria-hidden="true"><circle cx="12" cy="12" r="9" stroke="currentColor" stroke-opacity=".25" stroke-width="3"/><path d="M21 12a9 9 0 00-9-9" stroke="currentColor" stroke-width="3" stroke-linecap="round"/></svg>
            <span>Validando filas y armando la vista previa…</span>
          </div>
          <div id="imp-preview" class="space-y-4"></div>
          <div id="imp-progreso" class="hidden rounded-lg border border-white/10 bg-white/[0.03] p-4">
            <div class="flex items-center justify-between gap-3 text-xs">
              <span id="imp-progreso-texto" class="text-white/75">Importando registros…</span>
              <span id="imp-progreso-pct" class="font-semibold text-acentoClaro">0%</span>
            </div>
            <div class="mt-2 h-2 overflow-hidden rounded-full bg-white/10">
              <div id="imp-progreso-barra" class="h-full rounded-full bg-acento transition-[width] duration-300" style="width:0%"></div>
            </div>
            <p id="imp-progreso-nota" class="mt-2 text-[11px] text-white/45">No cierres esta ventana hasta que termine la importación.</p>
          </div>
        </section>
      </div>
      <!-- Pie fijo -->
      <div class="flex flex-shrink-0 items-center justify-between gap-2 border-t border-white/10 bg-grafito px-5 py-4">
        <button type="button" id="imp-atras" class="cta-sec hidden h-10 px-4 text-[13px]">Atrás</button>
        <div class="ml-auto flex items-center gap-2">
          <button type="button" id="imp-cancelar" class="cta-sec h-10 px-4 text-[13px]">Cancelar</button>
          <button type="button" id="imp-siguiente" class="cta hidden h-10 px-4 text-[13px]">Continuar</button>
        </div>
      </div>
    </div>
  </div>
</div>
<?php endif; ?>

<?php require __DIR__ . '/../views/tarjeta_guardia.php'; ?>
<script>
(function () {
  const csrf = <?= json_encode(csrf_token()) ?>;
  const panelBase = '/panel.php';
  const modal = document.getElementById('modal');
  const modalBody = document.getElementById('modal-body');

  // ---------- Drawers ----------
  function abrirDrawer(idDrawer, idOverlay) {
    document.getElementById(idDrawer).classList.remove('cerrado');
    document.getElementById(idOverlay).classList.remove('hidden');
  }
  function cerrarDrawer(idDrawer, idOverlay) {
    document.getElementById(idDrawer).classList.add('cerrado');
    document.getElementById(idOverlay).classList.add('hidden');
  }
  const btnFiltros = document.getElementById('btn-filtros');
  if (btnFiltros) btnFiltros.addEventListener('click', () => abrirDrawer('drawer-filtros', 'filtros-overlay'));
  document.getElementById('filtros-overlay').addEventListener('click', () => cerrarDrawer('drawer-filtros', 'filtros-overlay'));
  document.querySelectorAll('[data-cerrar-filtros]').forEach(b => b.addEventListener('click', () => cerrarDrawer('drawer-filtros', 'filtros-overlay')));
  const btnColumnas = document.getElementById('btn-columnas');
  if (btnColumnas) btnColumnas.addEventListener('click', () => abrirDrawer('drawer-columnas', 'columnas-overlay'));
  document.getElementById('columnas-overlay').addEventListener('click', () => cerrarDrawer('drawer-columnas', 'columnas-overlay'));
  document.querySelectorAll('[data-cerrar-columnas]').forEach(b => b.addEventListener('click', () => cerrarDrawer('drawer-columnas', 'columnas-overlay')));

  // ---------- Drawer filtros: guardar filtro usa la query aplicada ----------
  // (el hidden #filtro-qs-guardar ya viene con la query actual del panel)

  // ---------- Drawer columnas: mover y enviar ----------
  const colsLista = document.getElementById('cols-lista');
  if (colsLista) {
    // Reordenar arrastrando y soltando.
    let arrastrada = null;
    const filasCols = () => Array.from(colsLista.querySelectorAll('.col-row'));
    const marcarDestino = (y) => {
      colsLista.querySelectorAll('.col-row').forEach(r => r.classList.remove('border-acento', 'bg-acento/10'));
      const dest = filasCols().find(r => r !== arrastrada && y < r.getBoundingClientRect().top + r.offsetHeight / 2);
      if (dest) dest.classList.add('border-acento', 'bg-acento/10');
      else if (filasCols().length) filasCols()[filasCols().length - 1].classList.add('border-acento', 'bg-acento/10');
    };
    colsLista.addEventListener('dragstart', (e) => {
      const row = e.target.closest('.col-row');
      if (!row) return;
      arrastrada = row;
      row.classList.add('opacity-50');
      e.dataTransfer.effectAllowed = 'move';
      e.dataTransfer.setData('text/plain', row.dataset.clave || '');
    });
    colsLista.addEventListener('dragover', (e) => {
      if (!arrastrada) return;
      e.preventDefault();
      marcarDestino(e.clientY);
    });
    colsLista.addEventListener('dragleave', (e) => {
      const row = e.target.closest('.col-row');
      if (row) row.classList.remove('border-acento', 'bg-acento/10');
    });
    colsLista.addEventListener('drop', (e) => {
      if (!arrastrada) return;
      e.preventDefault();
      const dest = filasCols().find(r => r !== arrastrada && e.clientY < r.getBoundingClientRect().top + r.offsetHeight / 2);
      if (dest) colsLista.insertBefore(arrastrada, dest);
      else if (colsLista.lastElementChild !== arrastrada) colsLista.appendChild(arrastrada);
    });
    colsLista.addEventListener('dragend', () => {
      if (arrastrada) arrastrada.classList.remove('opacity-50');
      arrastrada = null;
      colsLista.querySelectorAll('.col-row').forEach(r => r.classList.remove('border-acento', 'bg-acento/10'));
    });
    const formCols = document.getElementById('form-columnas');
    formCols.addEventListener('submit', (e) => {
      // Armar inputs ocultos según el orden actual del DOM (solo columnas marcadas).
      formCols.querySelectorAll('input[type="hidden"][data-dinamico]').forEach(el => el.remove());
      colsLista.querySelectorAll('.col-row').forEach(row => {
        const chk = row.querySelector('[data-col-check]');
        if (!chk || !chk.checked) return;
        const h1 = document.createElement('input');
        h1.type = 'hidden'; h1.name = 'columnas[]'; h1.value = chk.value; h1.dataset.dinamico = '1';
        formCols.appendChild(h1);
      });
    });
    const btnReset = document.getElementById('cols-restablecer');
    if (btnReset) btnReset.addEventListener('click', () => {
      const def = <?= json_encode(panel_columnas_por_defecto()) ?>;
      colsLista.querySelectorAll('.col-row').forEach(row => {
        const chk = row.querySelector('[data-col-check]');
        if (chk) chk.checked = def.includes(chk.value);
      });
    });
  }

  // ---------- Tabla: ordenar, fijar y buscar por columna ----------
  const tabla = document.getElementById('tabla-panel');
  if (tabla) {
    const tbody = tabla.querySelector('tbody');
    const ths = Array.from(tabla.querySelectorAll('thead tr:first-child th[data-col]'));
    const filasOriginales = Array.from(tbody.querySelectorAll('tr[data-id]'));
    let sortEstado = { key: null, asc: true };
    const pintarIconosOrden = () => {
      ths.forEach(th => {
        const icono = th.querySelector('[data-sort-icon]');
        const activo = th.dataset.col === sortEstado.key;
        if (icono) {
          icono.textContent = !activo ? '▲▼' : (sortEstado.asc ? '▲' : '▼');
          icono.classList.toggle('text-acento', activo);
          icono.classList.toggle('text-white/25', !activo);
        }
        th.setAttribute('aria-sort', activo ? (sortEstado.asc ? 'ascending' : 'descending') : 'none');
      });
    };
    // Ordena según el tipo de campo; los vacíos quedan siempre al final.
    const ordenar = (key, asc, tipo) => {
      const valor = (fila) => {
        const td = fila.querySelector('td[data-col="' + key + '"]');
        if (!td) return '';
        const v = (td.dataset.orden !== undefined ? td.dataset.orden : td.textContent).trim();
        return v === '—' ? '' : v;
      };
      const filas = Array.from(tbody.querySelectorAll('tr[data-id]'));
      filas.sort((a, b) => {
        const va = valor(a);
        const vb = valor(b);
        if (va === '' || vb === '') return (va === '' ? 1 : 0) - (vb === '' ? 1 : 0);
        let cmp;
        if (tipo === 'fecha') {
          cmp = va < vb ? -1 : (va > vb ? 1 : 0); // aaaa-mm-dd
        } else if (tipo === 'numero') {
          cmp = Number(va.replace(',', '.')) - Number(vb.replace(',', '.'));
        } else {
          cmp = va.localeCompare(vb, 'es', { numeric: true, sensitivity: 'base' });
        }
        return asc ? cmp : -cmp;
      });
      filas.forEach(f => tbody.appendChild(f));
    };
    ths.forEach(th => {
      const btn = th.querySelector('[data-sort-col]');
      if (!btn) return;
      btn.addEventListener('click', () => {
        const key = th.dataset.col;
        if (sortEstado.key !== key) {
          sortEstado = { key: key, asc: true };
        } else if (sortEstado.asc) {
          sortEstado.asc = false;
        } else {
          sortEstado = { key: null, asc: true };
        }
        pintarIconosOrden();
        if (sortEstado.key === null) {
          filasOriginales.forEach(f => tbody.appendChild(f));
        } else {
          ordenar(key, sortEstado.asc, th.dataset.tipo);
        }
      });
    });

    // Fijar / desfijar a izquierda o derecha (POST normal y recarga).
    const enviarPin = (clave, lado) => {
      const form = document.createElement('form');
      form.method = 'post';
      form.action = '/panel.php';
      const params = new URLSearchParams(window.location.search);
      params.delete('abrir');
      params.delete('nuevo');
      const campos = { csrf: csrf, accion: 'fijar_columna', clave: clave, lado: lado, volver_qs: params.toString() };
      Object.entries(campos).forEach(([name, value]) => {
        const inp = document.createElement('input');
        inp.type = 'hidden'; inp.name = name; inp.value = value;
        form.appendChild(inp);
      });
      document.body.appendChild(form);
      form.submit();
    };
    // Menú contextual de fijado (⋮).
    const pinMenu = document.getElementById('pin-menu');
    let pinClave = null;
    let pinBtn = null;
    const cerrarPinMenu = () => {
      if (!pinMenu || pinMenu.classList.contains('hidden')) return;
      pinMenu.classList.add('hidden');
      if (pinBtn) {
        pinBtn.setAttribute('aria-expanded', 'false');
        if (pinBtn.dataset.fijada !== '1') pinBtn.style.opacity = '';
      }
      pinBtn = null;
      pinClave = null;
    };
    const abrirPinMenu = (btn, clave) => {
      if (!pinMenu) return;
      cerrarPinMenu();
      pinClave = clave;
      pinBtn = btn;
      btn.setAttribute('aria-expanded', 'true');
      btn.style.opacity = '1';
      pinMenu.classList.remove('hidden');
      const r = btn.getBoundingClientRect();
      const ancho = pinMenu.offsetWidth;
      const alto = pinMenu.offsetHeight;
      let left = Math.min(Math.max(8, r.right - ancho), window.innerWidth - ancho - 8);
      let top = r.bottom + 6;
      if (top + alto > window.innerHeight - 8) top = Math.max(8, r.top - alto - 6);
      pinMenu.style.left = left + 'px';
      pinMenu.style.top = top + 'px';
      const primero = pinMenu.querySelector('button');
      if (primero) primero.focus();
    };
    ths.forEach(th => {
      const btn = th.querySelector('[data-pin-menu]');
      if (!btn) return;
      btn.addEventListener('click', (e) => {
        e.stopPropagation();
        if (pinClave === th.dataset.col && pinMenu && !pinMenu.classList.contains('hidden')) cerrarPinMenu();
        else abrirPinMenu(btn, th.dataset.col);
      });
    });
    if (pinMenu) {
      pinMenu.querySelectorAll('[data-pin-op]').forEach(op => {
        op.addEventListener('click', () => {
          const clave = pinClave;
          cerrarPinMenu();
          if (clave) enviarPin(clave, op.dataset.pinOp);
        });
      });
      pinMenu.addEventListener('keydown', (e) => {
        const items = Array.from(pinMenu.querySelectorAll('[role="menuitem"]'));
        const i = items.indexOf(document.activeElement);
        if (e.key === 'ArrowDown' || e.key === 'ArrowUp') {
          e.preventDefault();
          const next = e.key === 'ArrowDown' ? (i + 1) % items.length : (i - 1 + items.length) % items.length;
          items[next].focus();
        } else if (e.key === 'Home') {
          e.preventDefault(); items[0].focus();
        } else if (e.key === 'End') {
          e.preventDefault(); items[items.length - 1].focus();
        }
      });
      document.addEventListener('click', (e) => {
        if (!pinMenu.classList.contains('hidden') && !pinMenu.contains(e.target)) cerrarPinMenu();
      });
      document.addEventListener('keydown', (e) => {
        if (e.key === 'Escape') cerrarPinMenu();
      });
      window.addEventListener('resize', cerrarPinMenu);
      window.addEventListener('scroll', cerrarPinMenu, true);
    }

    // Posicionar columnas fijadas (sticky) con el desplazamiento correcto.
    const aplicarFijas = () => {
      let izq = [];
      let der = [];
      try { izq = JSON.parse(tabla.dataset.pinIzq || '[]'); } catch (e) {}
      try { der = JSON.parse(tabla.dataset.pinDer || '[]'); } catch (e) {}
      const primerTh = (cl) => tabla.querySelector('thead tr:first-child th[data-col="' + cl + '"]');
      const thAccion = tabla.querySelector('thead tr:first-child th[data-accion]');
      const anchoAccion = thAccion ? thAccion.getBoundingClientRect().width : 0;
      tabla.querySelectorAll('thead th[data-col], tbody td[data-col]').forEach(c => {
        c.style.left = '';
        c.style.right = '';
      });
      // La columna de selección (solo Administrador) siempre queda primera a la izquierda.
      const thSel = tabla.querySelector('thead tr:first-child th[data-sel]');
      // Se solapa 1px para que el redondeo de píxeles no deje ver lo que pasa por debajo.
      let offsetIzq = (thSel ? thSel.getBoundingClientRect().width : 0) - 1;
      izq.forEach(cl => {
        const th = primerTh(cl);
        if (!th) return;
        const ancho = th.getBoundingClientRect().width;
        tabla.querySelectorAll('thead th[data-col="' + cl + '"], tbody td[data-col="' + cl + '"]').forEach(c => {
          c.style.left = offsetIzq + 'px';
        });
        offsetIzq += ancho;
      });
      let offsetDer = anchoAccion - 1;
      [...der].reverse().forEach(cl => {
        const th = primerTh(cl);
        if (!th) return;
        const ancho = th.getBoundingClientRect().width;
        tabla.querySelectorAll('thead th[data-col="' + cl + '"], tbody td[data-col="' + cl + '"]').forEach(c => {
          c.style.right = offsetDer + 'px';
        });
        offsetDer += ancho;
      });
    };
    aplicarFijas();
    window.addEventListener('resize', aplicarFijas);
    window.addEventListener('load', aplicarFijas);
    if (document.fonts && document.fonts.ready) document.fonts.ready.then(aplicarFijas);

    // Selección de filas y eliminación en grupo (solo Administrador).
    const selTodas = document.getElementById('sel-todas');
    const checksFila = Array.from(tbody.querySelectorAll('[data-sel-fila]'));
    const actualizarSeleccion = () => {
      if (!selTodas) return;
      let visibles = 0;
      let marcadas = 0;
      checksFila.forEach(chk => {
        const tr = chk.closest('tr');
        const visible = !tr.classList.contains('hidden');
        // Una fila oculta por la búsqueda nunca queda seleccionada: no se borra lo que no se ve.
        if (!visible) chk.checked = false;
        if (visible) visibles++;
        if (chk.checked) marcadas++;
        tr.classList.toggle('bg-acento/10', chk.checked);
      });
      selTodas.checked = visibles > 0 && marcadas === visibles;
      selTodas.indeterminate = marcadas > 0 && marcadas < visibles;
      selTodas.disabled = visibles === 0;
      const barra = document.getElementById('sel-barra');
      barra.classList.toggle('hidden', marcadas === 0);
      barra.classList.toggle('flex', marcadas > 0);
      document.getElementById('sel-cuenta').textContent = marcadas + (marcadas === 1 ? ' seleccionado' : ' seleccionados');
    };
    if (selTodas) {
      const marcarVisibles = (valor) => {
        checksFila.forEach(chk => { if (!chk.closest('tr').classList.contains('hidden')) chk.checked = valor; });
        actualizarSeleccion();
      };
      selTodas.addEventListener('change', () => marcarVisibles(selTodas.checked));
      checksFila.forEach(chk => chk.addEventListener('change', actualizarSeleccion));
      document.getElementById('btn-quitar-sel').addEventListener('click', () => marcarVisibles(false));
      const btnEliminarSel = document.getElementById('btn-eliminar-sel');
      btnEliminarSel.addEventListener('click', async () => {
        const filas = checksFila.filter(chk => chk.checked).map(chk => chk.closest('tr'));
        if (!filas.length) return;
        const codigos = filas.slice(0, 10).map(tr => tr.dataset.codigo).join(', ') + (filas.length > 10 ? ' y ' + (filas.length - 10) + ' más' : '');
        const pregunta = filas.length === 1 ? '¿Eliminar definitivamente 1 registro?' : '¿Eliminar definitivamente ' + filas.length + ' registros?';
        if (!confirm(pregunta + '\n\n' + codigos + '\n\nSe borran también su historial y sus comentarios. No se puede deshacer.')) return;
        const fd = new FormData();
        fd.append('csrf', csrf);
        fd.append('ids', filas.map(tr => tr.dataset.id).join(','));
        btnEliminarSel.disabled = true;
        try {
          const resp = await fetch('/eliminar_registros.php', { method: 'POST', body: fd, headers: { 'X-Requested-With': 'fetch' } });
          const j = await resp.json();
          if (!j.ok) { alert(j.msg || 'No se pudieron eliminar los registros.'); btnEliminarSel.disabled = false; return; }
          const p = new URLSearchParams(window.location.search);
          p.delete('abrir');
          p.delete('nuevo');
          const qs = p.toString();
          window.location.href = panelBase + (qs ? '?' + qs : '');
        } catch (err) {
          alert('No se pudieron eliminar los registros. ' + err.message);
          btnEliminarSel.disabled = false;
        }
      });
    }

    // ---------- Edición directa en la celda ----------
    // Un clic abre el editor. Enter o salir de la celda guarda, Esc cancela y
    // Tab guarda y pasa a la siguiente. El permiso real lo valida el servidor.
    const infoCol = {};
    ths.forEach(th => {
      if (th.dataset.editable !== '1') return;
      infoCol[th.dataset.col] = { tipo: th.dataset.tipo, max: Number(th.dataset.max), opciones: JSON.parse(th.dataset.opciones || '[]'), etiqueta: th.dataset.etiqueta };
    });
    const avisar = (msg) => {
      document.getElementById('aviso-celda')?.remove();
      const d = document.createElement('div');
      d.id = 'aviso-celda';
      d.setAttribute('role', 'alert');
      d.className = 'fixed left-1/2 top-4 z-[100] w-[min(92vw,560px)] -translate-x-1/2 rounded-lg border border-rose-400/40 bg-[#1a0b0d]/95 px-5 py-3 text-sm font-medium text-rose-200 shadow-[0_18px_45px_-12px_rgba(0,0,0,0.85)]';
      d.textContent = msg;
      document.body.appendChild(d);
      setTimeout(() => d.remove(), 6000);
    };
    const pintarCelda = (td, celda) => {
      const abrir = td.querySelector('[data-abrir]');
      const vacia = celda.texto === '—';
      td.textContent = celda.texto;
      if (abrir) td.prepend(abrir);
      td.title = celda.texto;
      td.classList.toggle('text-white/30', vacia);
      td.classList.toggle('text-white/85', !vacia);
      if (td.dataset.orden !== undefined) td.dataset.orden = celda.crudo.trim();
    };
    const crearEditor = (info, crudo) => {
      let caja, leer;
      if (info.tipo === 'checkbox') {
        const marcadas = crudo.split(',').map(s => s.trim()).filter(Boolean);
        caja = document.createElement('div');
        // Con tabindex, un clic en una etiqueta deja el foco dentro del editor.
        caja.tabIndex = -1;
        caja.className = 'max-h-48 overflow-auto rounded-md border border-acento/70 bg-carbon p-2 outline-none';
        [...new Set([...info.opciones, ...marcadas])].forEach(op => {
          const l = document.createElement('label');
          l.className = 'flex cursor-pointer items-center gap-2 rounded px-1 py-1 text-xs text-white/85 hover:bg-white/5';
          const c = document.createElement('input');
          c.type = 'checkbox'; c.value = op; c.checked = marcadas.includes(op);
          c.className = 'h-3.5 w-3.5 shrink-0 accent-acento';
          l.append(c, op);
          caja.append(l);
        });
        leer = () => Array.from(caja.querySelectorAll('input:checked'), c => c.value).join(', ');
      } else {
        if (info.tipo === 'lista') {
          caja = document.createElement('select');
          caja.add(new Option('—', ''));
          [...new Set([...info.opciones, ...(crudo ? [crudo] : [])])].forEach(op => caja.add(new Option(op, op)));
        } else if (info.tipo === 'texto_largo') {
          caja = document.createElement('textarea');
          caja.rows = 4;
        } else {
          caja = document.createElement('input');
          // Los números van como texto: type=number descarta los que tienen coma.
          caja.type = info.tipo === 'fecha' ? 'date' : (info.tipo === 'telefono' ? 'tel' : 'text');
          if (info.tipo === 'numero') caja.inputMode = 'decimal';
        }
        if (info.max && info.tipo !== 'lista' && info.tipo !== 'fecha') caja.maxLength = info.max;
        caja.value = crudo;
        caja.className = 'campo mt-0 px-2 py-1' + (info.tipo === 'texto_largo' ? ' resize-y' : '');
        leer = () => caja.value;
      }
      caja.setAttribute('aria-label', info.etiqueta);
      return { caja, leer };
    };
    const editarCelda = (td) => {
      const info = infoCol[td.dataset.col];
      if (!info || td.classList.contains('editando')) return;
      const crudo = info.tipo === 'fecha' ? (td.dataset.orden || '') : (td.textContent === '—' ? '' : td.textContent);
      const previo = Array.from(td.childNodes);
      const { caja, leer } = crearEditor(info, crudo);
      const inicial = leer();
      let guardando = false;
      let cerrado = false;
      const cerrar = () => {
        if (cerrado) return;
        cerrado = true;
        document.getElementById('aviso-celda')?.remove();
        td.classList.remove('editando');
        td.replaceChildren(...previo);
        aplicarFijas();
      };
      const fallar = (msg) => {
        caja.classList.add('!border-rose-500');
        avisar(msg);
      };
      const guardar = async () => {
        if (guardando || cerrado) return;
        if (caja.validity && caja.validity.badInput) { fallar('La fecha de «' + info.etiqueta + '» está incompleta.'); return; }
        if (leer() === inicial) { cerrar(); return; }
        guardando = true;
        td.classList.add('opacity-50');
        const fd = new FormData();
        fd.append('csrf', csrf);
        fd.append('registro_id', td.parentElement.dataset.id);
        fd.append('clave', td.dataset.col);
        fd.append('anterior', crudo);
        fd.append('valor', leer());
        try {
          // keepalive: si se cambia de página justo al guardar, el pedido igual llega.
          const resp = await fetch('/guardar_celda.php', { method: 'POST', body: fd, headers: { 'X-Requested-With': 'fetch' }, keepalive: true });
          if (resp.redirected) { fallar('Tu sesión expiró. Recargá la página para ingresar de nuevo.'); return; }
          const j = await resp.json();
          if (!j.ok && !j.celdas) { fallar(j.msg || 'No se pudo guardar.'); return; }
          cerrar();
          Object.entries(j.celdas).forEach(([clave, celda]) => {
            const otra = td.parentElement.querySelector('td[data-col="' + clave + '"]');
            if (otra && !otra.classList.contains('editando')) pintarCelda(otra, celda);
          });
          aplicarFijas();
          if (!j.ok) { avisar(j.msg); return; }
          td.classList.add('celda-guardada');
          setTimeout(() => td.classList.remove('celda-guardada'), 1200);
        } catch (err) {
          fallar('No se pudo guardar «' + info.etiqueta + '». Revisá la conexión y volvé a intentar.');
        } finally {
          guardando = false;
          td.classList.remove('opacity-50');
        }
      };
      caja.addEventListener('focusout', (e) => {
        // Al cambiar de ventana el foco sigue acá: no se guarda a medio escribir.
        if (caja.contains(e.relatedTarget) || caja.contains(document.activeElement)) return;
        guardar();
      });
      if (info.tipo === 'lista') caja.addEventListener('change', guardar);
      caja.addEventListener('keydown', (e) => {
        if (e.isComposing) return;
        if (e.key === 'Escape') {
          e.preventDefault(); e.stopPropagation();
          if (!guardando) cerrar();
        } else if (e.key === 'Enter' && !(info.tipo === 'texto_largo' && e.shiftKey)) {
          e.preventDefault(); guardar();
        } else if (e.key === 'Tab' && info.tipo !== 'checkbox') {
          const celdas = Array.from(td.parentElement.querySelectorAll('td.celda-editable'));
          const sig = celdas[celdas.indexOf(td) + (e.shiftKey ? -1 : 1)];
          if (sig) { e.preventDefault(); editarCelda(sig); }
        }
      });
      // El editor ocupa el lugar de la celda (16px de márgenes) para que la columna
      // no cambie de ancho; solo se agranda si es muy angosta para ese tipo.
      const minimo = { texto_largo: 280, checkbox: 190, fecha: 130 }[info.tipo] || 90;
      caja.style.width = Math.max(minimo, Math.floor(td.getBoundingClientRect().width) - 16) + 'px';
      td.classList.add('editando');
      td.replaceChildren(caja);
      aplicarFijas();
      (info.tipo === 'checkbox' ? (caja.querySelector('input') || caja) : caja).focus();
      if (caja.select && info.tipo !== 'texto_largo') caja.select();
    };
    // Al cerrarse el editor anterior la tabla se reacomoda: vale la celda donde
    // se apretó, no la que quedó bajo el puntero al soltar.
    let presion = null;
    tbody.addEventListener('pointerdown', (e) => {
      presion = { td: e.target.closest('td[data-col]'), x: e.clientX, y: e.clientY };
    });
    tbody.addEventListener('click', (e) => {
      const p = presion;
      presion = null;
      if (e.target.closest('button, a, [data-sel], .editando')) return;
      if (!p || !p.td || Math.hypot(e.clientX - p.x, e.clientY - p.y) > 8) return;
      if (!infoCol[p.td.dataset.col]) return;
      e.celdaEditada = true;
      editarCelda(p.td);
    });

    const aplicarBusquedaColumnas = () => {
      const busquedas = {};
      tabla.querySelectorAll('[data-buscar-col]').forEach(inp => {
        const v = inp.value.trim().toLowerCase();
        if (v !== '') busquedas[inp.dataset.buscarCol] = v;
      });
      let visibles = 0;
      tbody.querySelectorAll('tr[data-id]').forEach(tr => {
        let ok = true;
        for (const [col, q] of Object.entries(busquedas)) {
          const td = tr.querySelector('td[data-col="' + col + '"]');
          if (!td || !td.textContent.toLowerCase().includes(q)) { ok = false; break; }
        }
        tr.classList.toggle('hidden', !ok);
        if (ok) visibles++;
      });
      const aviso = document.getElementById('tabla-vacia');
      if (aviso) aviso.classList.toggle('hidden', visibles > 0 || tbody.querySelectorAll('tr[data-id]').length === 0);
      actualizarSeleccion();
    };
    tabla.querySelectorAll('[data-buscar-col]').forEach(inp => inp.addEventListener('input', aplicarBusquedaColumnas));
  }

  // ---------- Tarjeta (modal) ----------
  // Bloquea el scroll del fondo sin perder las clases base del body del panel.
  const bloquearScrollFondo = (bloquear) => {
    if (bloquear) {
      if (document.body.dataset.modalScrollLock !== '1') {
        document.body.dataset.modalScrollLock = '1';
        document.body.dataset.modalOverflowClass = document.body.classList.contains('overflow-hidden') ? '1' : '0';
      }
      document.body.classList.add('overflow-hidden');
      document.body.style.overflow = 'hidden';
    } else {
      const teniaClase = document.body.dataset.modalOverflowClass === '1';
      if (teniaClase) document.body.classList.add('overflow-hidden');
      else document.body.classList.remove('overflow-hidden');
      document.body.style.overflow = '';
      delete document.body.dataset.modalScrollLock;
      delete document.body.dataset.modalOverflowClass;
    }
  };
  const abrirModalDesdeUrl = async (url) => {
    const resp = await fetch(url, { headers: { 'X-Requested-With': 'fetch' } });
    if (!resp.ok) throw new Error('HTTP ' + resp.status);
    modalBody.innerHTML = await resp.text();
    window.guardiaTarjeta.iniciar(modalBody);
    modal.classList.remove('hidden');
    bloquearScrollFondo(true);
    const sc = modal.querySelector('.modal-cuerpo');
    if (sc) sc.scrollTop = 0;
  };
  window.abrirTarjeta = async function (id, actualizarUrl = true) {
    try {
      const actuales = new URLSearchParams(window.location.search);
      actuales.delete('abrir');
      actuales.delete('nuevo');
      const url = '/registro.php?id=' + encodeURIComponent(id) + '&modal=1&volver=' + encodeURIComponent(actuales.toString());
      await abrirModalDesdeUrl(url);
      if (actualizarUrl) {
        const p = new URLSearchParams(window.location.search);
        p.delete('nuevo');
        p.set('abrir', id);
        history.replaceState(null, '', panelBase + '?' + p.toString());
      }
    } catch (err) {
      alert('No se pudo abrir la tarjeta. ' + err.message);
    }
  };
  window.abrirTarjetaNuevo = async function (actualizarUrl = true) {
    try {
      const actuales = new URLSearchParams(window.location.search);
      actuales.delete('abrir');
      actuales.delete('nuevo');
      const url = '/registro.php?nuevo=1&modal=1&volver=' + encodeURIComponent(actuales.toString());
      await abrirModalDesdeUrl(url);
      if (actualizarUrl) {
        const p = new URLSearchParams(window.location.search);
        p.delete('abrir');
        p.set('nuevo', '1');
        history.replaceState(null, '', panelBase + '?' + p.toString());
      }
    } catch (err) {
      alert('No se pudo abrir el nuevo registro. ' + err.message);
    }
  };
  window.cerrarTarjeta = function () {
    if (!window.guardiaTarjeta.confirmarSalida()) return;
    modal.classList.add('hidden');
    modalBody.innerHTML = '';
    bloquearScrollFondo(false);
    const p = new URLSearchParams(window.location.search);
    const teniaAbierto = p.has('abrir') || p.has('nuevo');
    p.delete('abrir');
    p.delete('nuevo');
    if (teniaAbierto) {
      const qs = p.toString();
      // Refrescar para ver cambios guardados en la tabla.
      window.location.href = panelBase + (qs ? '?' + qs : '');
    }
  };
  window.mostrarTab = function (tab) {
    if (!modalBody) return;
    modalBody.querySelectorAll('[data-tab-panel]').forEach(el => {
      el.classList.toggle('hidden', el.dataset.tabPanel !== tab);
    });
    modalBody.querySelectorAll('[data-tab-btn]').forEach(b => {
      b.classList.toggle('activo', b.dataset.tabBtn === tab);
    });
  };
  window.eliminarRegistro = async function (id) {
    if (!confirm('¿Eliminar definitivamente este registro? Se borran su historial y sus comentarios.')) return;
    const p = new URLSearchParams(window.location.search);
    p.delete('abrir');
    const fd = new FormData();
    fd.append('registro_id', id);
    fd.append('csrf', csrf);
    fd.append('volver', p.toString());
    try {
      const resp = await fetch('/eliminar_registro.php', { method: 'POST', body: fd, headers: { 'X-Requested-With': 'fetch' } });
      const j = await resp.json();
      if (!j.ok) { alert(j.msg || 'No se pudo eliminar.'); return; }
      window.guardiaTarjeta.soltar();
      const qs = p.toString();
      window.location.href = panelBase + (qs ? '?' + qs : '');
    } catch (err) {
      alert('No se pudo eliminar. ' + err.message);
    }
  };

  const btnNuevo = document.getElementById('btn-nuevo-registro');
  if (btnNuevo) btnNuevo.addEventListener('click', () => window.abrirTarjetaNuevo());

  // El clic en el fondo negro no cierra la tarjeta: solo el botón Cerrar (X).
  document.addEventListener('keydown', (e) => {
    if (e.key === 'Escape' && !modal.classList.contains('hidden')) window.cerrarTarjeta();
  });

  // Delegación: cualquier [data-abrir] o click en fila de la tabla.
  document.addEventListener('click', (e) => {
    const btn = e.target.closest('[data-abrir]');
    if (btn) { e.preventDefault(); window.abrirTarjeta(btn.dataset.abrir); return; }
    const tr = e.target.closest('#tabla-panel tbody tr[data-id]');
    // Las celdas editables no abren la tarjeta (ver «Edición directa en la celda»).
    if (tr && !e.celdaEditada && e.target !== tr && !e.target.closest('button, a, input, select, textarea, [data-sel], .celda-editable')) {
      window.abrirTarjeta(tr.dataset.id);
    }
  });

  // Auto-abrir si la URL trae ?abrir=ID (después de guardar o recargar)
  // o ?nuevo=1 (Nuevo registro / error al guardar un alta).
  const params = new URLSearchParams(window.location.search);
  const abrir = params.get('abrir');
  if (abrir && /^\d+$/.test(abrir)) {
    window.abrirTarjeta(abrir, false);
  } else if (params.get('nuevo') === '1') {
    window.abrirTarjetaNuevo(false);
  }

  // ---------- Importación CSV / XLSX / XLS ----------
  const impModal = document.getElementById('imp-modal');
  if (impModal) {
    const impFile = document.getElementById('imp-file');
    const impDrop = document.getElementById('imp-drop');
    const impCuerpo = document.getElementById('imp-cuerpo');
    const impPasoTexto = document.getElementById('imp-paso-texto');
    const impAtras = document.getElementById('imp-atras');
    const impCancelar = document.getElementById('imp-cancelar');
    const impSiguiente = document.getElementById('imp-siguiente');
    const impCerrar = document.getElementById('imp-cerrar');
    const impMapeo = document.getElementById('imp-mapeo');
    const impAvisoMapeo = document.getElementById('imp-aviso-mapeo');
    const impResumenArchivo = document.getElementById('imp-resumen-archivo');
    const impError1 = document.getElementById('imp-error-1');
    const impAnalizando = document.getElementById('imp-analizando');
    const impValidando = document.getElementById('imp-validando');
    const impPreview = document.getElementById('imp-preview');
    const impProgreso = document.getElementById('imp-progreso');
    const impProgresoTexto = document.getElementById('imp-progreso-texto');
    const impProgresoPct = document.getElementById('imp-progreso-pct');
    const impProgresoBarra = document.getElementById('imp-progreso-barra');
    const impProgresoNota = document.getElementById('imp-progreso-nota');
    const impMapaCampos = new Map();
    const impPasoTextos = {
      1: 'Paso 1 de 3 · Subí un archivo CSV o Excel',
      2: 'Paso 2 de 3 · Emparejá las columnas con los campos de la base',
      3: 'Paso 3 de 3 · Revisá la vista previa y confirmá la importación',
    };
    const impState = {
      paso: 1, token: null, archivo: '', formato: '', total: 0,
      columnas: [], campos: [], mapeo: [], avisosArchivo: [], validacion: null,
      importando: false, procesando: false, falloImport: false,
      siguiente: 0, insertados: 0, errores: 0, vacias: 0,
    };

    const impEsc = (s) => String(s ?? '').replace(/[&<>"']/g, (c) => (
      { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]
    ));

    const impMostrar = (el, visible, display = 'block') => {
      if (!el) return;
      if (visible) { el.classList.remove('hidden'); el.classList.add(display); }
      else { el.classList.add('hidden'); el.classList.remove(display); }
    };

    const impDestino = () => {
      const p = new URLSearchParams(window.location.search);
      p.delete('abrir');
      p.delete('nuevo');
      const qs = p.toString();
      return panelBase + (qs ? '?' + qs : '');
    };

    const impPost = async (fd) => {
      fd.append('csrf', csrf);
      let resp;
      try {
        resp = await fetch('/importar.php', { method: 'POST', body: fd, headers: { 'X-Requested-With': 'fetch' } });
      } catch (err) {
        throw new Error('No se pudo conectar con el servidor. Revisá tu conexión e intentá de nuevo.');
      }
      let data = null;
      try { data = await resp.json(); } catch (err) { data = null; }
      if (!data || typeof data !== 'object') {
        throw new Error('El servidor devolvió una respuesta inesperada (HTTP ' + resp.status + ').');
      }
      if (!data.ok) throw new Error(data.msg || 'No se pudo completar la operación.');
      return data;
    };

    const impMapeoInfo = () => {
      const vistos = new Map();
      let asignados = 0;
      impState.mapeo.forEach((clave) => {
        if (!clave) return;
        asignados++;
        vistos.set(clave, (vistos.get(clave) || 0) + 1);
      });
      let dup = '';
      for (const [clave, n] of vistos) {
        if (n > 1) { dup = clave; break; }
      }
      return { asignados, dup };
    };

    const impActualizarIndicadores = () => {
      impModal.querySelectorAll('[data-imp-ind]').forEach((el) => {
        const n = Number(el.dataset.impInd);
        const dot = el.querySelector('span');
        const activo = n === impState.paso;
        const hecho = n < impState.paso;
        el.classList.toggle('text-white', activo);
        el.classList.toggle('text-white/40', !activo && !hecho);
        el.classList.toggle('text-emerald-300', hecho);
        if (dot) {
          dot.className = 'flex h-5 w-5 items-center justify-center rounded-full border text-[10px] ' + (
            activo ? 'border-acento bg-acento font-semibold text-carbon'
              : hecho ? 'border-emerald-400/50 bg-emerald-500/15 text-emerald-300'
                : 'border-white/15 bg-white/5 text-white/50'
          );
        }
      });
    };

    const impActualizarPie = () => {
      if (impState.importando) {
        impAtras.classList.add('hidden');
        impSiguiente.classList.add('hidden');
        impCancelar.disabled = true;
        impCerrar.disabled = true;
        impCerrar.classList.add('opacity-40', 'cursor-not-allowed');
        return;
      }
      impCerrar.disabled = false;
      impCerrar.classList.remove('opacity-40', 'cursor-not-allowed');
      impCancelar.disabled = false;
      impCancelar.textContent = (impState.paso === 3 && impState.insertados > 0) ? 'Cerrar' : 'Cancelar';
      impAtras.classList.toggle('hidden', impState.paso === 1);
      impAtras.disabled = impState.procesando || impState.insertados > 0;
      if (impState.paso === 1) {
        impSiguiente.classList.add('hidden');
        return;
      }
      impSiguiente.classList.remove('hidden');
      if (impState.paso === 2) {
        const info = impMapeoInfo();
        impSiguiente.textContent = 'Continuar';
        impSiguiente.disabled = impState.procesando || info.asignados === 0 || info.dup !== '';
      } else {
        const hay = impState.validacion && Number(impState.validacion.validas || 0) > 0;
        impSiguiente.textContent = impState.falloImport ? 'Reintentar importación' : 'Confirmar importación';
        impSiguiente.disabled = impState.procesando || !hay;
      }
    };

    const impSetPaso = (paso) => {
      impState.paso = paso;
      impModal.querySelectorAll('[data-imp-panel]').forEach((sec) => {
        sec.classList.toggle('hidden', Number(sec.dataset.impPanel) !== paso);
      });
      impPasoTexto.textContent = impPasoTextos[paso];
      impActualizarIndicadores();
      impCuerpo.scrollTop = 0;
      impActualizarPie();
    };

    const impCancelarToken = () => {
      const tk = impState.token;
      if (!tk) return;
      const fd = new FormData();
      fd.append('accion', 'cancelar');
      fd.append('token', tk);
      impPost(fd).catch(() => {});
    };

    const impLimpiarEstado = () => {
      impState.token = null;
      impState.archivo = '';
      impState.formato = '';
      impState.total = 0;
      impState.columnas = [];
      impState.campos = [];
      impState.mapeo = [];
      impState.avisosArchivo = [];
      impState.validacion = null;
      impState.importando = false;
      impState.procesando = false;
      impState.falloImport = false;
      impState.siguiente = 0;
      impState.insertados = 0;
      impState.errores = 0;
      impState.vacias = 0;
      impFile.value = '';
      impDrop.classList.remove('hidden');
      impMostrar(impAnalizando, false, 'flex');
      impError1.classList.add('hidden');
      impError1.textContent = '';
      impAvisoMapeo.classList.add('hidden');
      impAvisoMapeo.textContent = '';
      impMapeo.innerHTML = '';
      impResumenArchivo.textContent = '';
      impPreview.innerHTML = '';
      impMostrar(impValidando, false, 'flex');
      impProgreso.classList.add('hidden');
      impProgresoBarra.style.width = '0%';
      impProgresoPct.textContent = '0%';
      impProgresoTexto.textContent = 'Importando registros…';
      impProgresoNota.className = 'mt-2 text-[11px] text-white/45';
      impProgresoNota.textContent = 'No cierres esta ventana hasta que termine la importación.';
    };

    const impCerrarModal = () => {
      if (impState.importando) return;
      const teniaParcial = impState.paso === 3 && impState.insertados > 0;
      impCancelarToken();
      impLimpiarEstado();
      impModal.classList.add('hidden');
      bloquearScrollFondo(false);
      if (teniaParcial) window.location.href = impDestino();
    };

    const impAbrirModal = () => {
      impLimpiarEstado();
      impSetPaso(1);
      impModal.classList.remove('hidden');
      bloquearScrollFondo(true);
    };

    const impValidarMapeoUI = (mostrarAvisos) => {
      const info = impMapeoInfo();
      let msg = '';
      let tipo = '';
      if (info.dup) {
        const campo = impMapaCampos.get(info.dup);
        msg = 'El campo «' + (campo ? (campo.etiqueta_ui || campo.etiqueta) : info.dup) + '» está asignado a más de una columna. Dejá una sola columna para cada campo o elegí «No importar / Ignorar» en la otra.';
        tipo = 'error';
      } else if (info.asignados === 0) {
        msg = 'Asigná al menos un campo de la base de datos a una columna del archivo para continuar.';
        tipo = 'error';
      } else if (mostrarAvisos && impState.avisosArchivo.length) {
        msg = impState.avisosArchivo.join(' ');
        tipo = 'warn';
      }
      if (!msg) {
        impAvisoMapeo.classList.add('hidden');
        impAvisoMapeo.textContent = '';
      } else {
        impAvisoMapeo.textContent = msg;
        impAvisoMapeo.className = 'rounded-md border px-4 py-3 text-sm ' + (
          tipo === 'error'
            ? 'border-rose-400/40 bg-rose-500/10 text-rose-200'
            : 'border-amber-400/40 bg-amber-500/10 text-amber-200'
        );
      }
      impActualizarPie();
    };

    const impRenderMapeo = () => {
      impMapaCampos.clear();
      impState.campos.forEach((c) => impMapaCampos.set(c.clave, c));
      impResumenArchivo.innerHTML = 'Archivo: <strong class="font-semibold text-white/90">' + impEsc(impState.archivo)
        + '</strong> · Formato: <strong class="font-semibold text-white/90">' + impEsc(impState.formato)
        + '</strong> · ' + impState.total + ' fila' + (impState.total === 1 ? '' : 's') + ' con datos · '
        + impState.columnas.length + ' columna' + (impState.columnas.length === 1 ? '' : 's') + '.';

      const grupos = [];
      const gruposMap = new Map();
      impState.campos.forEach((c) => {
        const g = c.grupo_label || 'Otros';
        if (!gruposMap.has(g)) { gruposMap.set(g, []); grupos.push(g); }
        gruposMap.get(g).push(c);
      });

      impMapeo.innerHTML = '';
      const frag = document.createDocumentFragment();
      impState.columnas.forEach((col, i) => {
        const tr = document.createElement('tr');
        tr.className = 'align-top';
        const td1 = document.createElement('td');
        td1.className = 'px-4 py-3';
        const nombre = document.createElement('div');
        nombre.className = 'break-words font-medium text-white/90';
        nombre.textContent = col.nombre;
        td1.appendChild(nombre);
        if (col.ejemplo) {
          const ej = document.createElement('div');
          ej.className = 'mt-0.5 truncate text-xs text-white/45';
          ej.title = col.ejemplo;
          ej.textContent = 'Ej.: ' + col.ejemplo;
          td1.appendChild(ej);
        }
        const td2 = document.createElement('td');
        td2.className = 'px-4 py-3';
        const sel = document.createElement('select');
        sel.className = 'campo !mt-0 w-full !py-2 text-sm';
        sel.dataset.impCol = String(i);
        const opt0 = document.createElement('option');
        opt0.value = '';
        opt0.textContent = 'No importar / Ignorar';
        sel.appendChild(opt0);
        grupos.forEach((g) => {
          const og = document.createElement('optgroup');
          og.label = g;
          gruposMap.get(g).forEach((c) => {
            const op = document.createElement('option');
            op.value = c.clave;
            op.textContent = c.etiqueta_ui || c.etiqueta;
            if (c.clave === (impState.mapeo[i] || '')) op.selected = true;
            og.appendChild(op);
          });
          sel.appendChild(og);
        });
        sel.addEventListener('change', () => {
          impState.mapeo[i] = sel.value;
          impState.validacion = null;
          impValidarMapeoUI(false);
        });
        td2.appendChild(sel);
        tr.appendChild(td1);
        tr.appendChild(td2);
        frag.appendChild(tr);
      });
      impMapeo.appendChild(frag);
      impValidarMapeoUI(true);
    };

    const impAnalizar = async (file) => {
      impError1.classList.add('hidden');
      impError1.textContent = '';
      const ext = (file.name.match(/\.[^.]+$/) || [''])[0].toLowerCase();
      if (!['.csv', '.xlsx', '.xls'].includes(ext)) {
        impError1.textContent = 'Formato no permitido. Elegí un archivo .csv, .xlsx o .xls.';
        impError1.classList.remove('hidden');
        return;
      }
      if (file.size <= 0) {
        impError1.textContent = 'El archivo está vacío.';
        impError1.classList.remove('hidden');
        return;
      }
      if (file.size > 5 * 1024 * 1024) {
        impError1.textContent = 'El archivo supera el tamaño máximo de 5 MB.';
        impError1.classList.remove('hidden');
        return;
      }
      impFile.value = '';
      impCancelarToken();
      impState.token = null;
      impDrop.classList.add('hidden');
      impMostrar(impAnalizando, true, 'flex');
      const fd = new FormData();
      fd.append('accion', 'analizar');
      fd.append('archivo', file);
      try {
        const data = await impPost(fd);
        impState.token = data.token;
        impState.archivo = data.archivo || file.name;
        impState.formato = data.formato || '';
        impState.total = Number(data.total_filas || 0);
        impState.columnas = Array.isArray(data.columnas) ? data.columnas : [];
        impState.campos = Array.isArray(data.campos) ? data.campos : [];
        impState.mapeo = (Array.isArray(data.mapeo_sugerido) ? data.mapeo_sugerido : []).map((v) => v || '');
        while (impState.mapeo.length < impState.columnas.length) impState.mapeo.push('');
        impState.avisosArchivo = Array.isArray(data.avisos) ? data.avisos : [];
        impState.validacion = null;
        impState.procesando = false;
        impState.falloImport = false;
        impState.insertados = 0;
        impState.errores = 0;
        impState.vacias = 0;
        impState.siguiente = 0;
        impMostrar(impAnalizando, false, 'flex');
        impDrop.classList.remove('hidden');
        impRenderMapeo();
        impSetPaso(2);
      } catch (err) {
        impMostrar(impAnalizando, false, 'flex');
        impDrop.classList.remove('hidden');
        impError1.textContent = err.message || 'No se pudo leer el archivo.';
        impError1.classList.remove('hidden');
      }
    };

    const impRenderPreview = () => {
      const v = impState.validacion;
      if (!v) { impPreview.innerHTML = ''; return; }
      const validas = Number(v.validas || 0);
      const total = Number(v.total || 0);
      const invalidas = Number(v.invalidas || 0);
      const vacias = Number(v.vacias || 0);
      const cards = [
        { label: 'Filas en el archivo', valor: total, clase: 'text-white' },
        { label: 'Se importarán', valor: validas, clase: 'text-emerald-300' },
        { label: 'Con errores', valor: invalidas, clase: invalidas > 0 ? 'text-rose-300' : 'text-white/50' },
        { label: 'Sin datos', valor: vacias, clase: vacias > 0 ? 'text-amber-300' : 'text-white/50' },
      ];
      let html = '<div class="grid grid-cols-2 gap-3 sm:grid-cols-4">' + cards.map((c) =>
        '<div class="rounded-lg border border-white/10 bg-white/[0.03] px-4 py-3">'
        + '<div class="text-[11px] uppercase tracking-wide text-white/45">' + impEsc(c.label) + '</div>'
        + '<div class="mt-1 text-2xl font-semibold ' + c.clase + '">' + impEsc(c.valor) + '</div></div>'
      ).join('') + '</div>';

      const faltan = Array.isArray(v.obligatorios_faltantes) ? v.obligatorios_faltantes : [];
      if (faltan.length) {
        html += '<div class="rounded-md border border-rose-400/40 bg-rose-500/10 px-4 py-3 text-sm text-rose-200"><strong>Faltan campos obligatorios:</strong> '
          + faltan.map(impEsc).join(', ') + '. Volvé atrás y asignalos antes de importar.</div>';
      }
      if (validas === 0) {
        html += '<div class="rounded-md border border-rose-400/40 bg-rose-500/10 px-4 py-3 text-sm text-rose-200">No hay filas válidas para importar con este emparejamiento. Revisá los errores y volvé atrás para ajustar los campos.</div>';
      }
      const avisos = Array.isArray(v.avisos) ? v.avisos : [];
      if (avisos.length) {
        html += '<div class="rounded-md border border-amber-400/40 bg-amber-500/10 px-4 py-3 text-sm text-amber-200"><ul class="list-inside list-disc space-y-0.5">'
          + avisos.map((a) => '<li>' + impEsc(a) + '</li>').join('') + '</ul></div>';
      }
      const errores = Array.isArray(v.errores) ? v.errores : [];
      if (errores.length) {
        html += '<div class="rounded-lg border border-white/10"><div class="border-b border-white/5 bg-white/[0.03] px-4 py-2.5 text-xs font-semibold uppercase tracking-wide text-white/50">Primeros errores detectados</div>'
          + '<div class="max-h-44 space-y-1.5 overflow-y-auto px-4 py-3 text-xs text-white/70">'
          + errores.map((e) => '<div class="flex gap-2"><span class="shrink-0 font-semibold text-rose-300">Fila ' + impEsc(e.fila) + ':</span><span>' + impEsc(e.msg) + '</span></div>').join('')
          + '</div></div>';
      }
      const muestra = Array.isArray(v.muestra) ? v.muestra : [];
      if (muestra.length) {
        const etiquetas = [];
        muestra.forEach((m) => (m.valores || []).forEach((x) => {
          if (!etiquetas.includes(x.etiqueta)) etiquetas.push(x.etiqueta);
        }));
        html += '<div class="rounded-lg border border-white/10"><div class="border-b border-white/5 bg-white/[0.03] px-4 py-2.5 text-xs font-semibold uppercase tracking-wide text-white/50">Vista previa de las primeras filas</div>'
          + '<div class="overflow-x-auto"><table class="w-full text-left text-xs"><thead class="bg-white/[0.02] text-white/50"><tr>'
          + '<th class="whitespace-nowrap px-3 py-2 font-medium">Fila</th>'
          + etiquetas.map((et) => '<th class="whitespace-nowrap px-3 py-2 font-medium">' + impEsc(et) + '</th>').join('')
          + '</tr></thead><tbody class="divide-y divide-white/5">'
          + muestra.map((m) => {
            const mapa = new Map();
            (m.valores || []).forEach((x) => mapa.set(x.etiqueta, x.valor));
            return '<tr><td class="whitespace-nowrap px-3 py-2 text-white/50">' + impEsc(m.fila) + '</td>'
              + etiquetas.map((et) => {
                const val = mapa.has(et) ? String(mapa.get(et)) : '—';
                return '<td class="max-w-[240px] truncate px-3 py-2 text-white/80" title="' + impEsc(val) + '">' + impEsc(val) + '</td>';
              }).join('') + '</tr>';
          }).join('')
          + '</tbody></table></div></div>';
      }
      impPreview.innerHTML = html;
      impPreview.classList.remove('hidden');
    };

    const impValidar = async () => {
      const info = impMapeoInfo();
      if (info.asignados === 0 || info.dup) return;
      impState.validacion = null;
      impState.procesando = true;
      impState.falloImport = false;
      impPreview.innerHTML = '';
      impPreview.classList.add('hidden');
      impProgreso.classList.add('hidden');
      impMostrar(impValidando, true, 'flex');
      impSetPaso(3);
      const fd = new FormData();
      fd.append('accion', 'validar');
      fd.append('token', impState.token);
      fd.append('mapeo', JSON.stringify(impState.mapeo));
      try {
        const data = await impPost(fd);
        impState.validacion = data;
        impState.procesando = false;
        impMostrar(impValidando, false, 'flex');
        impRenderPreview();
        impActualizarPie();
      } catch (err) {
        impState.procesando = false;
        impMostrar(impValidando, false, 'flex');
        impSetPaso(2);
        impAvisoMapeo.textContent = err.message || 'No se pudo validar la importación.';
        impAvisoMapeo.className = 'rounded-md border border-rose-400/40 bg-rose-500/10 px-4 py-3 text-sm text-rose-200';
        impActualizarPie();
      }
    };

    const impImportar = async () => {
      if (impState.importando || impState.procesando) return;
      if (!impState.validacion || Number(impState.validacion.validas || 0) <= 0) return;
      impState.importando = true;
      impState.falloImport = false;
      impState.siguiente = 0;
      impState.insertados = 0;
      impState.errores = 0;
      impState.vacias = 0;
      impPreview.classList.add('hidden');
      impProgreso.classList.remove('hidden');
      impProgresoNota.className = 'mt-2 text-[11px] text-white/45';
      impProgresoNota.textContent = 'No cierres esta ventana hasta que termine la importación.';
      impProgresoBarra.style.width = '0%';
      impProgresoPct.textContent = '0%';
      impProgresoTexto.textContent = 'Importando registros…';
      impActualizarPie();
      let fallo = '';
      try {
        while (true) {
          const fd = new FormData();
          fd.append('accion', 'importar');
          fd.append('token', impState.token);
          fd.append('mapeo', JSON.stringify(impState.mapeo));
          const data = await impPost(fd);
          const total = Math.max(1, Number(data.total || impState.total || 1));
          const sig = Number(data.siguiente || 0);
          impState.siguiente = sig;
          impState.total = total;
          impState.insertados = Number(data.insertados || 0);
          impState.errores = Number(data.errores || 0);
          impState.vacias = Number(data.vacias || 0);
          const pct = Math.max(0, Math.min(100, Math.round((sig / total) * 100)));
          impProgresoBarra.style.width = pct + '%';
          impProgresoPct.textContent = pct + '%';
          impProgresoTexto.textContent = 'Importando registros… ' + sig + ' de ' + total + ' filas procesadas (' + impState.insertados + ' creados)';
          if (data.finalizado) {
            impState.token = null;
            break;
          }
        }
        impProgresoBarra.style.width = '100%';
        impProgresoPct.textContent = '100%';
        impProgresoTexto.textContent = 'Importación finalizada. Actualizando el panel…';
        impProgresoNota.textContent = 'Se importaron ' + impState.insertados + ' registro' + (impState.insertados === 1 ? '' : 's')
          + (impState.errores > 0 ? ' · ' + impState.errores + ' fila' + (impState.errores === 1 ? '' : 's') + ' con errores' : '') + '.';
        impState.importando = false;
        await new Promise((r) => setTimeout(r, 450));
        window.location.href = impDestino();
        return;
      } catch (err) {
        fallo = err && err.message ? err.message : 'No se pudo completar la importación.';
      }
      impState.importando = false;
      impState.falloImport = true;
      impProgresoTexto.textContent = 'La importación se detuvo antes de terminar.';
      impProgresoNota.className = 'mt-2 text-[11px] text-rose-300';
      impProgresoNota.textContent = fallo + (impState.insertados > 0
        ? ' Se importaron ' + impState.insertados + ' registros hasta el momento; podés reintentar o cerrar y recargar el panel.'
        : '');
      impActualizarPie();
    };

    const btnImportar = document.getElementById('btn-importar');
    if (btnImportar) btnImportar.addEventListener('click', impAbrirModal);

    impFile.addEventListener('change', () => {
      const f = impFile.files && impFile.files[0];
      if (f) impAnalizar(f);
    });
    impDrop.addEventListener('click', () => {
      if (!impState.importando) impFile.click();
    });
    ['dragenter', 'dragover'].forEach((ev) => impDrop.addEventListener(ev, (e) => {
      e.preventDefault();
      e.stopPropagation();
      impDrop.classList.add('border-acento', 'bg-acento/10');
    }));
    ['dragleave', 'drop'].forEach((ev) => impDrop.addEventListener(ev, (e) => {
      e.preventDefault();
      e.stopPropagation();
      impDrop.classList.remove('border-acento', 'bg-acento/10');
    }));
    impDrop.addEventListener('drop', (e) => {
      const files = e.dataTransfer && e.dataTransfer.files;
      if (files && files.length) impAnalizar(files[0]);
    });
    window.addEventListener('dragover', (e) => {
      if (!impModal.classList.contains('hidden')) e.preventDefault();
    });
    window.addEventListener('drop', (e) => {
      if (!impModal.classList.contains('hidden')) e.preventDefault();
    });

    impAtras.addEventListener('click', () => {
      if (impState.importando || impState.procesando) return;
      if (impState.paso === 3) {
        if (impState.insertados > 0) return;
        impState.validacion = null;
        impState.falloImport = false;
        impState.errores = 0;
        impState.vacias = 0;
        impPreview.innerHTML = '';
        impProgreso.classList.add('hidden');
        impSetPaso(2);
      } else if (impState.paso === 2) {
        impCancelarToken();
        impLimpiarEstado();
        impSetPaso(1);
      }
    });
    impSiguiente.addEventListener('click', () => {
      if (impState.importando || impState.procesando) return;
      if (impState.paso === 2) impValidar();
      else if (impState.paso === 3) impImportar();
    });
    impCancelar.addEventListener('click', impCerrarModal);
    impCerrar.addEventListener('click', impCerrarModal);
    document.addEventListener('keydown', (e) => {
      if (e.key === 'Escape' && !impModal.classList.contains('hidden')) {
        if (impState.importando) return;
        impCerrarModal();
      }
    });
    window.addEventListener('beforeunload', (e) => {
      if (impState.importando) {
        e.preventDefault();
        e.returnValue = '';
      }
    });
  }
})();
</script>
<?php require __DIR__ . '/../views/footer.php'; ?>
