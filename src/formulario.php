<?php
// Render de los campos de la tarjeta (inputs editables o solo lectura).

/**
 * HTML de un campo del catálogo para la tarjeta del registro.
 *
 * @param array $campo     Fila de campos_panel
 * @param string $valor    Valor crudo del registro (tal como se guarda)
 * @param bool $editable   true si el usuario puede editar ese campo
 * @param array $duplicadas Mapa etiqueta => cantidad (para el badge N.º)
 */
function campo_panel_input_html(array $campo, string $valor, bool $editable, array $duplicadas = []): string
{
    $clave = (string)$campo['clave'];
    $tipo = (string)$campo['tipo'];
    $etiqueta = (string)$campo['etiqueta'];
    $badge = campo_panel_badge_numero($campo, $duplicadas);
    $es_bloqueado = campo_panel_bloqueado($campo);
    if ($es_bloqueado) $editable = false;
    $id = 'campo-' . preg_replace('/[^A-Za-z0-9_\-]/', '_', $clave);
    $name = 'c[' . $clave . ']';
    $ancho = in_array($tipo, ['texto_largo', 'checkbox'], true) ? ' md:col-span-2' : '';
    $max = campo_panel_max_largo($campo);

    $h = '<div class="campo-wrap' . $ancho . '" data-campo-clave="' . e($clave) . '">';
    $h .= '<label class="etiqueta flex items-center gap-2" for="' . e($id) . '">' . e($etiqueta);
    if ($badge !== '') {
        $h .= '<span class="rounded bg-acento/10 px-1.5 py-0.5 text-[10px] font-semibold normal-case tracking-normal text-acento/90">' . e($badge) . '</span>';
    }
    if ($es_bloqueado) {
        $h .= '<span class="rounded bg-sky-500/15 px-1.5 py-0.5 text-[10px] font-semibold normal-case tracking-normal text-sky-300">Automático</span>';
    }
    $h .= '</label>';

    if (!$editable) {
        if (trim($valor) === '') {
            $mostrar = $es_bloqueado
                ? ($clave === 'id_registro' ? 'Se genera automáticamente al guardar.' : 'Se calcula automáticamente.')
                : '—';
        } else {
            $mostrar = $tipo === 'fecha' ? fmt_date($valor) : $valor;
        }
        $titulo = $es_bloqueado ? 'Campo automático' : 'Solo lectura';
        $h .= '<div id="' . e($id) . '" class="campo min-h-[46px] cursor-default whitespace-pre-wrap break-words border-white/5 bg-white/[0.02] text-white/70" title="' . e($titulo) . '">' . e($mostrar) . '</div>';
        $h .= '</div>';
        return $h;
    }

    switch ($tipo) {
        case 'texto_largo':
            $h .= '<textarea id="' . e($id) . '" name="' . e($name) . '" maxlength="' . $max . '" class="campo min-h-[96px] resize-y">' . e($valor) . '</textarea>';
            break;

        case 'fecha':
            $v = normalizar_fecha($valor) ?? '';
            $h .= '<input id="' . e($id) . '" name="' . e($name) . '" type="date" value="' . e($v) . '" class="campo">';
            break;

        case 'numero':
            $h .= '<input id="' . e($id) . '" name="' . e($name) . '" type="number" step="any" inputmode="decimal" maxlength="' . $max . '" value="' . e($valor) . '" class="campo">';
            break;

        case 'telefono':
            $h .= '<input id="' . e($id) . '" name="' . e($name) . '" type="tel" maxlength="' . $max . '" value="' . e($valor) . '" class="campo">';
            break;

        case 'lista':
            $ops = campo_panel_opciones($campo);
            $h .= '<select id="' . e($id) . '" name="' . e($name) . '" class="campo">';
            $h .= '<option value="">—</option>';
            if ($valor !== '' && !in_array($valor, $ops, true)) {
                $h .= '<option value="' . e($valor) . '" selected>' . e($valor) . '</option>';
            }
            foreach ($ops as $op) {
                $h .= '<option value="' . e($op) . '"' . ($op === $valor ? ' selected' : '') . '>' . e($op) . '</option>';
            }
            $h .= '</select>';
            break;

        case 'checkbox':
            $ops = campo_panel_opciones($campo);
            $marcadas = $valor === '' ? [] : array_values(array_filter(array_map('trim', explode(',', $valor)), fn($x) => $x !== ''));
            // Opciones guardadas que ya no existen en el catálogo: se muestran para no perderlas.
            foreach ($marcadas as $m) {
                if (!in_array($m, $ops, true)) $ops[] = $m;
            }
            $h .= '<input type="hidden" name="' . e($name) . '[]" value="">';
            $h .= '<div class="mt-2 grid gap-1.5 sm:grid-cols-2">';
            foreach ($ops as $op) {
                $h .= '<label class="flex items-center gap-2 text-sm text-white/85">'
                    . '<input type="checkbox" name="' . e($name) . '[]" value="' . e($op) . '" class="h-4 w-4 shrink-0 accent-acento"' . (in_array($op, $marcadas, true) ? ' checked' : '') . '>'
                    . '<span>' . e($op) . '</span></label>';
            }
            $h .= '</div>';
            break;

        case 'texto':
        default:
            $h .= '<input id="' . e($id) . '" name="' . e($name) . '" type="text" maxlength="' . $max . '" value="' . e($valor) . '" class="campo">';
            break;
    }

    $h .= '</div>';
    return $h;
}
