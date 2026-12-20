<?php
/*
 * ReseñasGO — configuración
 * 1) Copia este archivo como config.php
 * 2) Llena tus datos
 * 3) Abre https://TU-DOMINIO/resenasgo/install.php
 */
return [
    // URL pública donde quedó instalado (sin / al final)
    'app_url'  => 'https://explosion-creativa.com/resenasgo',
    'timezone' => 'America/Bogota',

    // Base de datos MySQL (Hostinger > Bases de datos)
    'db_host' => 'localhost',
    'db_name' => 'u000000000_resenasgo',
    'db_user' => 'u000000000_resenasgo',
    'db_pass' => 'CAMBIA_ESTA_CLAVE',

    // Clave secreta para ejecutar cron.php por URL (pon algo largo y aleatorio)
    'cron_key' => 'CAMBIA_POR_UNA_CLAVE_LARGA',

    // OpenAI (https://platform.openai.com/api-keys)
    'openai_key'   => 'sk-...',
    'openai_model' => 'gpt-4o-mini', // cámbialo por el modelo que tengas disponible

    // Google Cloud > APIs y servicios > Credenciales > ID de cliente OAuth (Aplicación web)
    // URI de redirección autorizado: https://TU-DOMINIO/resenasgo/google_callback.php
    'google_client_id'     => '',
    'google_client_secret' => '',

    // Opcional: API key de Places API (New) para el widget mientras no tengas la API de Business Profile
    'google_places_key' => '',

    // Correo saliente (Hostinger: smtp.hostinger.com, 465, ssl)
    // Si dejas smtp_host vacío se usa mail() de PHP.
    'smtp_host'   => 'smtp.hostinger.com',
    'smtp_port'   => 465,
    'smtp_secure' => 'ssl', // ssl o tls
    'smtp_user'   => 'resenas@explosion-creativa.com',
    'smtp_pass'   => '',
    'mail_from'      => 'resenas@explosion-creativa.com',
    'mail_from_name' => 'ReseñasGO',

    // Límites del cron
    'cron_max_respuestas_cliente' => 10, // respuestas IA por cliente en cada ejecución
    'cron_max_correos'            => 80, // correos de invitación por ejecución
    'monitor_cada_horas'          => 6,  // cada cuánto revisar cambios en la ficha
    'invitacion_no_repetir_dias'  => 90, // no invitar dos veces al mismo correo en este plazo
];
