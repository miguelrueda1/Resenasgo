<?php
$SIN_SESION = true;
require __DIR__ . '/inc/bootstrap.php';

header('Content-Type: application/javascript; charset=utf-8');
header('Cache-Control: public, max-age=1800');
header('Access-Control-Allow-Origin: *');

$c = cliente_por_slug((string)($_GET['c'] ?? ''));
if (!$c) {
    exit('/* ReseñasGO: cliente no encontrado */');
}

$datos = null;
$total = (int)q('SELECT COUNT(*) FROM resenas WHERE cliente_id = ?', [$c['id']])->fetchColumn();
if ($total > 0) {
    $prom = (float)q('SELECT AVG(estrellas) FROM resenas WHERE cliente_id = ?', [$c['id']])->fetchColumn();
    $lista = q(
        "SELECT autor, foto, estrellas, comentario, fecha FROM resenas
         WHERE cliente_id = ? AND estrellas >= ? AND comentario IS NOT NULL AND comentario <> ''
         ORDER BY fecha DESC LIMIT 12",
        [$c['id'], (int)$c['widget_min_estrellas']]
    )->fetchAll();
    $datos = ['promedio' => round($prom, 1), 'total' => $total, 'resenas' => $lista, 'maps' => null];
} else {
    $datos = places_resumen($c);
    if ($datos) {
        $min = (int)$c['widget_min_estrellas'];
        $datos['resenas'] = array_values(array_filter($datos['resenas'], fn($r) => $r['estrellas'] >= $min && trim((string)$r['comentario']) !== ''));
    }
}
if (!$datos) {
    exit('/* ReseñasGO: sin datos todavía */');
}
$datos['resenas'] = array_map(fn($r) => [
    'a' => (string)$r['autor'],
    'f' => $r['foto'] ? (string)$r['foto'] : null,
    'e' => (int)$r['estrellas'],
    't' => mb_strimwidth((string)$r['comentario'], 0, 320, '…'),
    'd' => $r['fecha'] ? date('d/m/Y', strtotime($r['fecha'])) : '',
], $datos['resenas']);

$color = preg_match('/^#[0-9a-f]{3,8}$/i', (string)$c['color']) ? $c['color'] : '#1a73e8';
$cfgJs = [
    'id'       => 'resenasgo-' . $c['slug'],
    'nombre'   => $c['nombre'],
    'color'    => $color,
    'promedio' => $datos['promedio'],
    'total'    => $datos['total'],
    'resenas'  => $datos['resenas'],
    'maps'     => $datos['maps'] ?: ($c['place_id'] ? 'https://www.google.com/maps/place/?q=place_id:' . rawurlencode($c['place_id']) : null),
    'escribir' => url_publica($c, 'web'),
];
?>
(function(){
  var D = <?= json_encode($cfgJs, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP) ?>;
  var host = document.getElementById(D.id);
  if (!host) {
    host = document.createElement('div');
    var s = document.currentScript;
    if (s && s.parentNode) s.parentNode.insertBefore(host, s); else document.body.appendChild(host);
  }
  if (host.getAttribute('data-listo')) return;
  host.setAttribute('data-listo', '1');
  function esc(t){ var d = document.createElement('div'); d.textContent = t == null ? '' : String(t); return d.innerHTML; }
  function est(n){ var s=''; for (var i=1;i<=5;i++) s += '<span class="' + (i<=Math.round(n) ? 'on' : 'off') + '">★</span>'; return s; }
  var root = host.attachShadow ? host.attachShadow({mode:'open'}) : host;
  var css = ':host{all:initial;display:block}*{box-sizing:border-box}'
    + '.rg{font-family:system-ui,-apple-system,"Segoe UI",Roboto,Arial,sans-serif;color:#1f2937;max-width:1100px;margin:0 auto}'
    + '.cab{display:flex;align-items:center;justify-content:space-between;gap:12px;flex-wrap:wrap;margin-bottom:14px}'
    + '.res{display:flex;align-items:center;gap:10px}.num{font-size:34px;font-weight:800}'
    + '.on{color:#fbbc04}.off{color:#dadce0}.est{font-size:18px;letter-spacing:1px}'
    + '.sub{font-size:13px;color:#6b7280}.g{font-weight:700;font-size:14px}'
    + '.g b:nth-child(1){color:#4285f4}.g b:nth-child(2){color:#ea4335}.g b:nth-child(3){color:#fbbc04}.g b:nth-child(4){color:#4285f4}.g b:nth-child(5){color:#34a853}.g b:nth-child(6){color:#ea4335}'
    + '.btn{background:' + D.color + ';color:#fff;text-decoration:none;padding:10px 16px;border-radius:10px;font-weight:700;font-size:14px}'
    + '.pista{display:flex;gap:12px;overflow-x:auto;scroll-snap-type:x mandatory;padding-bottom:8px}'
    + '.tar{flex:0 0 280px;scroll-snap-align:start;background:#fff;border:1px solid #e5e7eb;border-radius:14px;padding:14px;box-shadow:0 1px 3px rgba(0,0,0,.05)}'
    + '.au{display:flex;align-items:center;gap:8px;margin-bottom:6px}.au img,.au i{width:32px;height:32px;border-radius:50%;object-fit:cover;background:' + D.color + ';color:#fff;display:flex;align-items:center;justify-content:center;font-style:normal;font-weight:700}'
    + '.au b{font-size:14px}.tx{font-size:14px;line-height:1.5;margin-top:6px;white-space:pre-line}'
    + '.pie{text-align:right;font-size:11px;color:#9ca3af;margin-top:6px}.pie a{color:#9ca3af}';
  var h = '<style>' + css + '</style><div class="rg"><div class="cab"><div class="res">'
    + '<div class="num">' + Number(D.promedio).toFixed(1) + '</div><div><div class="est">' + est(D.promedio) + '</div>'
    + '<div class="sub">' + D.total + ' reseñas en <span class="g"><b>G</b><b>o</b><b>o</b><b>g</b><b>l</b><b>e</b></span></div></div></div>'
    + '<a class="btn" href="' + esc(D.escribir) + '" target="_blank" rel="noopener">Escribir una reseña</a></div><div class="pista">';
  D.resenas.forEach(function(r){
    h += '<div class="tar"><div class="au">' + (r.f ? '<img src="' + esc(r.f) + '" alt="" referrerpolicy="no-referrer" loading="lazy">' : '<i>' + esc((r.a || '?').charAt(0)) + '</i>')
      + '<div><b>' + esc(r.a) + '</b><div class="sub">' + esc(r.d) + '</div></div></div>'
      + '<div class="est">' + est(r.e) + '</div><div class="tx">' + esc(r.t) + '</div></div>';
  });
  h += '</div><div class="pie">' + (D.maps ? '<a href="' + esc(D.maps) + '" target="_blank" rel="noopener">Ver todas en Google Maps</a> · ' : '')
    + 'Desarrollado por: <a href="https://explosion-creativa.com" target="_blank" rel="noopener">Explosión Creativa</a></div></div>';
  root.innerHTML = h;
})();
