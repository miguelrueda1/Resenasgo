<?php
/*
 * Conexión con Google Business Profile (API oficial).
 * Requiere que Google apruebe el acceso a las APIs de Business Profile en tu proyecto.
 */

const G_SCOPE = 'https://www.googleapis.com/auth/business.manage';
const G_MASK_MONITOR = 'title,phoneNumbers,websiteUri,storefrontAddress,regularHours,categories,openInfo,profile';

function g_configurado(): bool
{
    return cfg('google_client_id') !== '' && cfg('google_client_id') !== null && cfg('google_client_secret');
}

function g_conectado(): bool
{
    return (bool)ajuste_get('g_refresh');
}

function g_auth_url(): string
{
    $_SESSION['g_state'] = bin2hex(random_bytes(12));
    return 'https://accounts.google.com/o/oauth2/v2/auth?' . http_build_query([
        'client_id'     => cfg('google_client_id'),
        'redirect_uri'  => url('google_callback.php'),
        'response_type' => 'code',
        'scope'         => G_SCOPE,
        'access_type'   => 'offline',
        'prompt'        => 'consent',
        'state'         => $_SESSION['g_state'],
    ]);
}

function g_token_request(array $params): array
{
    [$code, $j, $raw] = http_json(
        'POST',
        'https://oauth2.googleapis.com/token',
        ['Content-Type: application/x-www-form-urlencoded'],
        http_build_query($params + [
            'client_id'     => cfg('google_client_id'),
            'client_secret' => cfg('google_client_secret'),
        ])
    );
    if ($code !== 200 || empty($j['access_token'])) {
        throw new RuntimeException('Google rechazó el token: ' . ($j['error_description'] ?? $j['error'] ?? $raw));
    }
    ajuste_set('g_access', $j['access_token']);
    ajuste_set('g_expira', (string)(time() + (int)($j['expires_in'] ?? 3600) - 120));
    if (!empty($j['refresh_token'])) {
        ajuste_set('g_refresh', $j['refresh_token']);
    }
    return $j;
}

function g_intercambiar_codigo(string $code): void
{
    g_token_request([
        'code'         => $code,
        'grant_type'   => 'authorization_code',
        'redirect_uri' => url('google_callback.php'),
    ]);
}

function g_token(): string
{
    $acc = ajuste_get('g_access');
    if ($acc && (int)ajuste_get('g_expira', '0') > time()) {
        return $acc;
    }
    $ref = ajuste_get('g_refresh');
    if (!$ref) {
        throw new RuntimeException('Google no está conectado.');
    }
    $j = g_token_request(['refresh_token' => $ref, 'grant_type' => 'refresh_token']);
    return $j['access_token'];
}

function g_desconectar(): void
{
    q("DELETE FROM ajustes WHERE clave IN ('g_access','g_expira','g_refresh')");
}

function g_api(string $method, string $url, ?array $body = null): array
{
    [$code, $j, $raw] = http_json(
        $method,
        $url,
        ['Authorization: Bearer ' . g_token(), 'Content-Type: application/json'],
        $body !== null ? json_encode($body, JSON_UNESCAPED_UNICODE) : null
    );
    if ($code >= 400) {
        $msg = $j['error']['message'] ?? mb_substr($raw, 0, 300);
        if ($code === 429 || str_contains((string)$msg, 'quota')) {
            $msg .= ' (Si la cuota es 0, Google aún no ha aprobado el acceso a la API de Business Profile.)';
        }
        throw new RuntimeException("Google $code: $msg");
    }
    return $j ?? [];
}

/** Lista las cuentas de Business Profile a las que tiene acceso el usuario conectado. */
function g_cuentas(): array
{
    $out = [];
    $tok = null;
    do {
        $j = g_api('GET', 'https://mybusinessaccountmanagement.googleapis.com/v1/accounts?pageSize=20' . ($tok ? '&pageToken=' . urlencode($tok) : ''));
        $out = array_merge($out, $j['accounts'] ?? []);
        $tok = $j['nextPageToken'] ?? null;
    } while ($tok);
    return $out;
}

/** Lista las fichas (locations) de una cuenta. */
function g_fichas(string $account): array
{
    $out = [];
    $tok = null;
    do {
        $u = 'https://mybusinessbusinessinformation.googleapis.com/v1/' . $account
            . '/locations?pageSize=100&readMask=name,title,storefrontAddress,metadata'
            . ($tok ? '&pageToken=' . urlencode($tok) : '');
        $j = g_api('GET', $u);
        $out = array_merge($out, $j['locations'] ?? []);
        $tok = $j['nextPageToken'] ?? null;
    } while ($tok);
    return $out;
}

function g_ficha(string $location): array
{
    return g_api('GET', 'https://mybusinessbusinessinformation.googleapis.com/v1/' . $location . '?readMask=' . G_MASK_MONITOR);
}

function g_v4_base(array $c): string
{
    $loc = preg_replace('~^locations/~', '', (string)$c['gbp_location']);
    return 'https://mybusiness.googleapis.com/v4/' . $c['gbp_account'] . '/locations/' . $loc;
}

function g_vinculado(array $c): bool
{
    return !empty($c['gbp_account']) && !empty($c['gbp_location']);
}

function g_estrellas(string $enum): int
{
    return ['ONE' => 1, 'TWO' => 2, 'THREE' => 3, 'FOUR' => 4, 'FIVE' => 5][$enum] ?? 0;
}

function g_fecha(?string $iso): ?string
{
    if (!$iso) {
        return null;
    }
    $t = strtotime($iso);
    return $t ? date('Y-m-d H:i:s', $t) : null;
}

/** Descarga las reseñas de la ficha y las guarda. Devuelve cuántas procesó. */
function g_sync_resenas(array $c, int $maxPaginas = 4): int
{
    $tok = null;
    $n = 0;
    $pag = 0;
    do {
        $j = g_api('GET', g_v4_base($c) . '/reviews?pageSize=50&orderBy=updateTime%20desc' . ($tok ? '&pageToken=' . urlencode($tok) : ''));
        foreach ($j['reviews'] ?? [] as $r) {
            $resp = $r['reviewReply']['comment'] ?? null;
            q(
                "INSERT INTO resenas (cliente_id, review_id, google_name, autor, foto, estrellas, comentario, fecha, respuesta, respuesta_fecha, estado)
                 VALUES (?,?,?,?,?,?,?,?,?,?,?)
                 ON DUPLICATE KEY UPDATE
                   google_name = VALUES(google_name), autor = VALUES(autor), foto = VALUES(foto),
                   estrellas = VALUES(estrellas), comentario = VALUES(comentario), fecha = VALUES(fecha),
                   respuesta = VALUES(respuesta), respuesta_fecha = VALUES(respuesta_fecha),
                   estado = IF(VALUES(respuesta) IS NOT NULL, 'respondida', IF(estado = 'respondida', 'sin_respuesta', estado))",
                [
                    $c['id'],
                    $r['reviewId'],
                    $r['name'],
                    ($r['reviewer']['isAnonymous'] ?? false) ? 'Usuario de Google' : ($r['reviewer']['displayName'] ?? 'Usuario de Google'),
                    $r['reviewer']['profilePhotoUrl'] ?? null,
                    g_estrellas($r['starRating'] ?? ''),
                    $r['comment'] ?? null,
                    g_fecha($r['createTime'] ?? null),
                    $resp,
                    g_fecha($r['reviewReply']['updateTime'] ?? null),
                    $resp !== null ? 'respondida' : 'sin_respuesta',
                ]
            );
            $n++;
        }
        $tok = $j['nextPageToken'] ?? null;
        $pag++;
    } while ($tok && $pag < $maxPaginas);
    ajuste_set('sync_' . $c['id'], date('Y-m-d H:i:s'));
    return $n;
}

/** Publica (o reemplaza) la respuesta del dueño a una reseña. */
function g_responder(array $resena, string $texto): void
{
    $texto = trim($texto);
    if ($texto === '') {
        throw new RuntimeException('La respuesta está vacía.');
    }
    g_api('PUT', 'https://mybusiness.googleapis.com/v4/' . $resena['google_name'] . '/reply', ['comment' => mb_substr($texto, 0, 4000)]);
    q(
        "UPDATE resenas SET respuesta = ?, respuesta_fecha = NOW(), estado = 'respondida', borrador = NULL, error = NULL WHERE id = ?",
        [$texto, $resena['id']]
    );
}

/** Crea una publicación en la ficha. Devuelve el nombre del post en Google. */
function g_publicar(array $c, array $p): string
{
    $body = [
        'languageCode' => 'es',
        'summary'      => mb_substr($p['texto'], 0, 1500),
        'topicType'    => 'STANDARD',
    ];
    if (!empty($p['imagen_url'])) {
        $body['media'] = [['mediaFormat' => 'PHOTO', 'sourceUrl' => $p['imagen_url']]];
    }
    if (!empty($p['cta_tipo'])) {
        $body['callToAction'] = ['actionType' => $p['cta_tipo']];
        if ($p['cta_tipo'] !== 'CALL' && !empty($p['cta_url'])) {
            $body['callToAction']['url'] = $p['cta_url'];
        }
    }
    $j = g_api('POST', g_v4_base($c) . '/localPosts', $body);
    return (string)($j['name'] ?? '');
}

/** Datos de la ficha reducidos a campos comparables para el monitor. */
function g_ficha_normalizada(array $f): array
{
    $dir = $f['storefrontAddress'] ?? [];
    $direccion = trim(implode(', ', array_filter(array_merge($dir['addressLines'] ?? [], [$dir['locality'] ?? '', $dir['administrativeArea'] ?? '']))));
    $horario = [];
    foreach ($f['regularHours']['periods'] ?? [] as $p) {
        $ab = sprintf('%02d:%02d', $p['openTime']['hours'] ?? 0, $p['openTime']['minutes'] ?? 0);
        $ci = sprintf('%02d:%02d', $p['closeTime']['hours'] ?? 0, $p['closeTime']['minutes'] ?? 0);
        $horario[] = ($p['openDay'] ?? '') . ' ' . $ab . '-' . $ci;
    }
    $cats = [$f['categories']['primaryCategory']['displayName'] ?? ''];
    foreach ($f['categories']['additionalCategories'] ?? [] as $ac) {
        $cats[] = $ac['displayName'] ?? '';
    }
    $tels = array_merge([$f['phoneNumbers']['primaryPhone'] ?? ''], $f['phoneNumbers']['additionalPhones'] ?? []);
    return [
        'Nombre'      => $f['title'] ?? '',
        'Teléfono'    => implode(' / ', array_filter($tels)),
        'Sitio web'   => $f['websiteUri'] ?? '',
        'Dirección'   => $direccion,
        'Horario'     => implode('; ', $horario),
        'Categorías'  => implode(', ', array_filter($cats)),
        'Estado'      => $f['openInfo']['status'] ?? '',
        'Descripción' => $f['profile']['description'] ?? '',
    ];
}

/** Revisa la ficha y registra cambios respecto a la última revisión. Devuelve los cambios detectados. */
function g_monitor(array $c): array
{
    $datos = g_ficha_normalizada(g_ficha($c['gbp_location']));
    $json = json_encode($datos, JSON_UNESCAPED_UNICODE);
    $hash = sha1($json);
    $ult = q('SELECT * FROM fichas_snapshot WHERE cliente_id = ? ORDER BY id DESC LIMIT 1', [$c['id']])->fetch();
    $cambios = [];
    if ($ult && $ult['hash'] !== $hash) {
        $antes = json_decode($ult['datos'], true) ?: [];
        foreach ($datos as $campo => $valor) {
            if (($antes[$campo] ?? '') !== $valor) {
                $cambios[] = [$campo, $antes[$campo] ?? '', $valor];
                q('INSERT INTO fichas_cambios (cliente_id, campo, antes, despues) VALUES (?,?,?,?)', [$c['id'], $campo, $antes[$campo] ?? '', $valor]);
            }
        }
    }
    if (!$ult || $ult['hash'] !== $hash) {
        q('INSERT INTO fichas_snapshot (cliente_id, datos, hash) VALUES (?,?,?)', [$c['id'], $json, $hash]);
    } else {
        q('UPDATE fichas_snapshot SET fecha = NOW() WHERE id = ?', [$ult['id']]);
    }
    return $cambios;
}

/** Places API (New): calificación y hasta 5 reseñas públicas. Se guarda en caché 12 horas. */
function places_resumen(array $c): ?array
{
    $key = cfg('google_places_key');
    if (!$key || empty($c['place_id'])) {
        return null;
    }
    $ck = 'places_' . $c['id'];
    $cache = json_decode((string)ajuste_get($ck, ''), true);
    if ($cache && ($cache['t'] ?? 0) > time() - 43200) {
        return $cache['d'];
    }
    try {
        [$code, $j] = http_json('GET', 'https://places.googleapis.com/v1/places/' . rawurlencode($c['place_id']) . '?languageCode=es', [
            'X-Goog-Api-Key: ' . $key,
            'X-Goog-FieldMask: rating,userRatingCount,reviews,googleMapsUri,displayName',
        ], null, 20);
        if ($code !== 200 || !$j) {
            return $cache['d'] ?? null;
        }
        $d = [
            'promedio' => (float)($j['rating'] ?? 0),
            'total'    => (int)($j['userRatingCount'] ?? 0),
            'maps'     => $j['googleMapsUri'] ?? null,
            'resenas'  => array_map(fn($r) => [
                'autor'      => $r['authorAttribution']['displayName'] ?? 'Usuario de Google',
                'foto'       => $r['authorAttribution']['photoUri'] ?? null,
                'estrellas'  => (int)($r['rating'] ?? 0),
                'comentario' => $r['text']['text'] ?? ($r['originalText']['text'] ?? ''),
                'fecha'      => g_fecha($r['publishTime'] ?? null),
            ], $j['reviews'] ?? []),
        ];
        ajuste_set($ck, json_encode(['t' => time(), 'd' => $d], JSON_UNESCAPED_UNICODE));
        return $d;
    } catch (Throwable $t) {
        return $cache['d'] ?? null;
    }
}
