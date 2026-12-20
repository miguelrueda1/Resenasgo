<?php
/** Llamada genérica: devuelve el texto de la respuesta. */
function ia_texto(string $sistema, string $usuario): string
{
    $key = cfg('openai_key');
    if (!$key || str_starts_with((string)$key, 'sk-...')) {
        throw new RuntimeException('Falta la API key de OpenAI en config.php.');
    }
    [$code, $j, $raw] = http_json(
        'POST',
        'https://api.openai.com/v1/chat/completions',
        ['Authorization: Bearer ' . $key, 'Content-Type: application/json'],
        json_encode([
            'model'    => cfg('openai_model', 'gpt-4o-mini'),
            'messages' => [['role' => 'system', 'content' => $sistema], ['role' => 'user', 'content' => $usuario]],
            'temperature' => 0.8,
        ], JSON_UNESCAPED_UNICODE),
        60
    );
    if ($code !== 200) {
        throw new RuntimeException('OpenAI ' . $code . ': ' . ($j['error']['message'] ?? mb_substr($raw, 0, 300)));
    }
    return trim((string)($j['choices'][0]['message']['content'] ?? ''));
}

/** Borrador de publicación para la ficha de Google. */
function ia_publicacion(array $c, string $tema): string
{
    return ia_texto(
        "Escribes publicaciones para el Perfil de Empresa en Google del negocio «{$c['nombre']}». "
        . "Español de Colombia, 60 a 120 palabras, tono: " . ($c['tono'] ?: tono_defecto()) . ". "
        . "Sin hashtags, sin números de teléfono, máximo dos emojis. No inventes precios, fechas ni promociones que no estén en el tema. "
        . "Termina invitando a reservar o visitar. Devuelve solo el texto.",
        'Tema: ' . $tema
    );
}

/*
 * Redacción de respuestas a reseñas con OpenAI.
 * Devuelve ['respuesta' => string, 'tiene_queja' => bool].
 */
function ia_respuesta(array $c, array $r): array
{
    $key = cfg('openai_key');
    if (!$key || str_starts_with((string)$key, 'sk-...')) {
        throw new RuntimeException('Falta la API key de OpenAI en config.php.');
    }

    $tono = trim((string)($c['tono'] ?: tono_defecto()));
    $firma = trim((string)$c['firma']);

    $sistema = "Escribes la respuesta pública del dueño a reseñas de Google del negocio «{$c['nombre']}».\n"
        . "Reglas:\n"
        . "- Español natural de Colombia. Entre 2 y 4 frases. Máximo un emoji.\n"
        . "- Usa el primer nombre de la persona si aparece; si es «Usuario de Google», no uses nombre.\n"
        . "- Menciona algo concreto de lo que dijo la persona, sin copiarlo textual.\n"
        . "- No inventes datos: nada de precios, promociones, nombres de empleados, horarios ni servicios que la persona no mencionó.\n"
        . "- No ofrezcas regalos ni descuentos, ni pidas que cambie o borre la reseña.\n"
        . "- No pidas datos personales en público.\n"
        . "- Si hay una queja o algo negativo: agradece, lamenta sin discutir, y ofrece resolverlo por un canal privado del negocio, sin inventar un número o correo.\n"
        . "- Si solo dejó estrellas sin comentario: agradece de forma breve.\n"
        . "Tono del negocio: {$tono}\n"
        . ($firma !== '' ? "Termina con esta firma: {$firma}\n" : '')
        . "Responde SOLO con JSON: {\"respuesta\": \"...\", \"tiene_queja\": true o false}. "
        . "tiene_queja es true si la reseña tiene cualquier crítica, reclamo o calificación de 3 estrellas o menos.";

    $usuario = "Calificación: {$r['estrellas']} de 5 estrellas\n"
        . "Autor: " . ($r['autor'] ?: 'Usuario de Google') . "\n"
        . "Comentario: " . (trim((string)$r['comentario']) !== '' ? $r['comentario'] : '(sin comentario, solo estrellas)');

    [$code, $j, $raw] = http_json(
        'POST',
        'https://api.openai.com/v1/chat/completions',
        ['Authorization: Bearer ' . $key, 'Content-Type: application/json'],
        json_encode([
            'model'           => cfg('openai_model', 'gpt-4o-mini'),
            'messages'        => [
                ['role' => 'system', 'content' => $sistema],
                ['role' => 'user', 'content' => $usuario],
            ],
            'response_format' => ['type' => 'json_object'],
            'temperature'     => 0.7,
        ], JSON_UNESCAPED_UNICODE),
        60
    );
    if ($code !== 200) {
        throw new RuntimeException('OpenAI ' . $code . ': ' . ($j['error']['message'] ?? mb_substr($raw, 0, 300)));
    }
    $out = json_decode((string)($j['choices'][0]['message']['content'] ?? ''), true);
    $txt = trim((string)($out['respuesta'] ?? ''));
    if ($txt === '') {
        throw new RuntimeException('OpenAI no devolvió una respuesta válida.');
    }
    $queja = (bool)($out['tiene_queja'] ?? false) || (int)$r['estrellas'] <= 3;
    return ['respuesta' => $txt, 'tiene_queja' => $queja];
}
