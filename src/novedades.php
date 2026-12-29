<?php
// Render mínimo de Markdown para NOVEDADES.md (sin dependencias externas).

function novedades_markdown(string $md): string
{
    $md = str_replace(["\r\n", "\r"], "\n", $md);
    $lineas = explode("\n", $md);
    $html = '';
    $en_lista = false;
    $parrafo = [];

    $inline = function (string $t): string {
        $t = e($t);
        // Enlaces [texto](https://...)
        $t = preg_replace_callback(
            '/\[([^\]]+)\]\((https?:\/\/[^\s)]+)\)/',
            fn($m) => '<a href="' . $m[2] . '" class="text-acento underline underline-offset-2 hover:text-acentoClaro" target="_blank" rel="noopener">' . $m[1] . '</a>',
            $t
        );
        $t = preg_replace('/\*\*([^*]+)\*\*/', '<strong class="font-semibold text-white">$1</strong>', $t);
        $t = preg_replace('/`([^`]+)`/', '<code class="rounded bg-black/40 px-1.5 py-0.5 font-mono text-[12px] text-acentoClaro">$1</code>', $t);
        return (string)$t;
    };
    $cerrarParrafo = function () use (&$html, &$parrafo, $inline) {
        if ($parrafo) {
            $html .= '<p class="leading-relaxed text-white/75">' . $inline(implode(' ', $parrafo)) . '</p>';
            $parrafo = [];
        }
    };

    foreach ($lineas as $linea) {
        $trim = trim($linea);
        if ($trim === '') {
            $cerrarParrafo();
            if ($en_lista) { $html .= '</ul>'; $en_lista = false; }
            continue;
        }
        if (preg_match('/^(#{1,3})\s+(.*)$/', $trim, $m)) {
            $cerrarParrafo();
            if ($en_lista) { $html .= '</ul>'; $en_lista = false; }
            $nivel = strlen($m[1]);
            $txt = $inline(trim($m[2]));
            if ($nivel === 1) {
                $html .= '<h1 class="text-2xl font-semibold tracking-tight text-white">' . $txt . '</h1>';
            } elseif ($nivel === 2) {
                $html .= '<h2 class="mt-8 border-b border-white/10 pb-2 text-lg font-semibold text-white">' . $txt . '</h2>';
            } else {
                $html .= '<h3 class="mt-5 text-base font-semibold text-acentoClaro">' . $txt . '</h3>';
            }
            continue;
        }
        if (preg_match('/^[-*]\s+(.*)$/', $trim, $m)) {
            $cerrarParrafo();
            if (!$en_lista) {
                $html .= '<ul class="ml-5 list-disc space-y-1.5 text-white/75">';
                $en_lista = true;
            }
            $html .= '<li class="leading-relaxed">' . $inline(trim($m[1])) . '</li>';
            continue;
        }
        if ($en_lista) { $html .= '</ul>'; $en_lista = false; }
        $parrafo[] = $trim;
    }
    $cerrarParrafo();
    if ($en_lista) $html .= '</ul>';

    return $html;
}

function novedades_contenido(): string
{
    $path = __DIR__ . '/../NOVEDADES.md';
    if (!is_file($path)) return '';
    return (string)file_get_contents($path);
}
