# ⭐ ReseñasGO

![PHP](https://img.shields.io/badge/PHP-8.1%2B-777BB4?logo=php&logoColor=white) ![MySQL](https://img.shields.io/badge/MySQL-5.7%2B-4479A1?logo=mysql&logoColor=white) ![Licencia MIT](https://img.shields.io/badge/licencia-MIT-green) ![Hostinger](https://img.shields.io/badge/hosting-compartido-673DE6)

> **ES:** Sistema en PHP para que agencias y negocios locales consigan más reseñas reales en Google, las respondan con IA y vigilen su ficha de Google Maps.
> **EN:** Self-hosted PHP app for agencies and local businesses: collect genuine Google reviews, reply with AI, monitor the Google Business Profile and schedule posts.

Sistema para gestionar las reseñas de Google de tus clientes: más reseñas reales, respuestas con IA, monitor de la ficha, publicaciones automáticas y widget para las webs.

Desarrollado por: Explosión Creativa — https://explosion-creativa.com

## Qué incluye

| Módulo | Qué hace | Necesita API de Google Business Profile |
|---|---|---|
| QR y enlace | Página con la marca del negocio que lleva al formulario de reseña de Google. Cartel A5 para imprimir y mensaje listo para WhatsApp. | No (solo el Place ID) |
| Invitaciones por correo | Correo automático X horas después de la visita, con botón para dejar la reseña. Carga uno por uno, en lote o desde otro sistema por `api.php`. No repite el mismo correo en 90 días. | No |
| Widget web | Calificación, total y carrusel de reseñas para pegar en WordPress o en las páginas a código. | No, si pones la API key de Places |
| Bot de respuestas con IA | Lee las reseñas nuevas, redacta la respuesta con OpenAI y publica sola las positivas sin quejas. Las negativas quedan para aprobar y te llega un correo. | Sí |
| Panel de reseñas | Promedio, distribución, últimos 6 meses, tasa de respuesta, clics e invitaciones por cliente. | Sí (para las reseñas) |
| Monitor de ficha | Revisa cada 6 horas nombre, teléfono, web, dirección, horario, categorías y descripción, y avisa por correo si algo cambia. | Sí |
| Publicaciones | Programa publicaciones con foto y botón, con repetición semanal y borradores con IA. | Sí |

## Instalación en Hostinger

1. **Base de datos:** en hPanel > Bases de datos MySQL crea una base, un usuario y una contraseña.
2. **Subir archivos:** sube la carpeta `resenasgo` a `public_html` (o a un subdominio).
3. **Configuración:** copia `config.sample.php` como `config.php` y llena:
   - `app_url` con la URL exacta de la carpeta, sin `/` al final
   - los datos de la base de datos
   - `cron_key` con una clave larga
   - `openai_key` y `openai_model`
   - el correo SMTP. Crea en Hostinger un buzón tipo `resenas@tudominio.com` y usa `smtp.hostinger.com`, puerto `465`, `ssl`.
4. **Instalar:** abre `https://TU-DOMINIO/resenasgo/install.php`, crea tu usuario y **borra `install.php`** del servidor.
5. **Tarea programada:** en hPanel > Avanzado > Cron Jobs crea una tarea **cada 15 minutos**:
   ```
   /usr/bin/php /home/uXXXXXXX/domains/TU-DOMINIO/public_html/resenasgo/cron.php
   ```
   Si prefieres URL: `wget -q -O /dev/null "https://TU-DOMINIO/resenasgo/cron.php?key=TU_CRON_KEY"`
6. **Primer cliente:** en el panel escribe el nombre del negocio > Ajustes > pega el Place ID, el logo, el color y el correo de alertas.

Con eso ya funcionan el QR, el enlace, las invitaciones y el widget (este último con la API key de Places).

## Activar la parte de Google (bot, monitor, publicaciones)

Los pasos están dentro del sistema, en **Conexión Google**. En resumen:

1. Crea un proyecto en Google Cloud y pide el acceso a las APIs de Business Profile. Google tarda unos días en aprobarlo.
2. Cuando te aprueben, habilita las APIs, configura la pantalla de consentimiento y crea el ID de cliente OAuth con el redireccionamiento `https://TU-DOMINIO/resenasgo/google_callback.php`.
3. Pon el ID y el secreto en `config.php` y toca **Conectar con Google**.
4. Pide a cada negocio que agregue tu cuenta como **administrador** de su Perfil de Empresa. Luego, en cada cliente: Ajustes > Cargar mis fichas > Vincular.

Al vincular se importan las reseñas. Las reseñas viejas sin respuesta **no** se responden solas, para no publicar decenas de respuestas de golpe. Respóndelas desde la pestaña Reseñas con el botón «Generar con IA».

## Widget mientras llega la aprobación

En Google Cloud habilita **Places API (New)**, crea una API key restringida a esa API y ponla en `google_places_key`. Google solo entrega 5 reseñas por esta vía y el sistema las guarda en caché 12 horas. Cuando vincules la ficha, el widget pasa solo a usar todas las reseñas sincronizadas.

## Conectar otros sistemas

Cualquier sistema puede crear invitaciones:

```
POST https://TU-DOMINIO/resenasgo/api.php
cliente=SLUG_DEL_CLIENTE
key=CLAVE_API_DEL_CLIENTE   (está en Ajustes)
email=correo@cliente.com
nombre=Laura                (opcional)
horas=3                     (opcional; si no se envía, usa el retraso del cliente)
```

Responde `{"ok":true}`, `{"ok":false,"omitida":"..."}` si el correo ya fue invitado, o 401 si la clave no es válida.

## Reglas de Google que el sistema respeta

- Se le pide la reseña a todos los clientes por igual. No hay filtro que mande solo a los contentos a Google, porque Google lo prohíbe («review gating»).
- No se ofrecen regalos ni descuentos a cambio de reseñas.
- La IA no inventa datos y no pide cambiar o borrar reseñas.
- Las respuestas automáticas solo salen para reseñas positivas sin quejas. Todo lo demás lo aprueba una persona.

## Archivos

```
resenasgo/
├── config.sample.php   → copiar como config.php
├── install.php         → borrar después de instalar
├── cron.php            → tarea programada
├── index.php           → lista de clientes
├── cliente.php         → pestañas del cliente (views/)
├── conexion.php        → conexión con Google
├── r.php               → página pública del QR y del enlace
├── widget.php          → widget para las webs
├── cartel.php          → cartel A5 para imprimir
├── api.php             → API de invitaciones
├── inc/                → lógica (Google, OpenAI, correo)
├── views/              → pestañas
└── uploads/posts/      → imágenes de publicaciones
```

## Requisitos

- PHP 8.1 o superior con `pdo_mysql`, `curl` y `mbstring`
- MySQL 5.7+ o MariaDB 10.3+
- Funciona en hosting compartido (Hostinger, cPanel). No necesita Composer ni Node.

## Licencia

[MIT](LICENSE) © Explosión Creativa. Puedes usarlo, modificarlo y venderlo como servicio. Se agradece conservar el crédito «Desarrollado por: Explosión Creativa».
