# WhatsApp Link Generator

Plugin de WordPress que genera botones y enlaces rastreables de WhatsApp, registra cada clic por página y por origen de tráfico, y envía la conversión a Google Analytics 4, al Pixel de Meta y al dataLayer.

## Características

- **Botón listo para usar** con el shortcode `[whatsapp_boton]`, con texto y color configurables
- **Conversiones en Analytics y Meta**: el clic dispara el evento en GA4 (con transporte beacon, así sobrevive al redirect), en el Pixel de Meta y en el dataLayer para Google Tag Manager
- **Origen del tráfico por clic**: distingue SEO orgánico, Google Ads, Meta Ads, redes, email, referral y directo
- **Seguimiento por ID de página**: cambiar el título de una página ya no parte el histórico
- **Endpoint propio `/wlg-go/{id}/`** excluido de buscadores y de caché, en lugar de una URL duplicada por cada página
- **Filtro de bots**: descarta crawlers, previsualizaciones de redes sociales y prefetch del navegador
- **Integración con WooCommerce**: botón automático en la ficha de producto, con SKU y precio en el mensaje
- **Botón flotante** opcional en todo el sitio
- **Normalización del número**: acepta cualquier formato y lo deja como lo exige wa.me
- **Estadísticas** con desglose por origen, filtro de fechas, exportación a CSV y borrado por página

## Requisitos

- WordPress 5.8+
- PHP 7.4+
- WooCommerce (opcional, solo para el botón automático en productos)

## Instalación

1. Sube la carpeta `whatsapp-link-generator` a `/wp-content/plugins/`
2. Actívalo desde **Plugins → Plugins instalados**
3. Ve a **WhatsApp Link → Configuración** y pon el número con código de país

## Uso

### Botón (recomendado)

```
[whatsapp_boton]
[whatsapp_boton texto="Pedir cotización" color="#128C7E" ancho="completo"]
```

### Solo la URL

```
[enlace_whatsapp]
```

Devuelve una dirección del tipo `https://tusitio.com/wlg-go/123/` para pegarla en el botón de Elementor.

> El número final es el ID de la página. Si copias esa URL a otra página, los clics se seguirán contando a nombre de la original. Usa el shortcode del botón en cada página, o su propio enlace.

### Enlaces de versiones anteriores

Los botones con `?wlg_click=1` siguen funcionando y contando. No hace falta cambiarlos, aunque el formato nuevo evita que Google rastree una URL duplicada por cada página.

## Conversiones

En cada clic se envían:

| Destino | Evento | Condición |
|---------|--------|-----------|
| Google Analytics 4 | `generate_lead` (configurable) | si `gtag` está en la página |
| Pixel de Meta | `Contact` (configurable) | si `fbq` está en la página |
| dataLayer (GTM) | `wlg_whatsapp_click` | siempre |

Los eventos incluyen el origen del tráfico, así puedes separar en Analytics los contactos que trae el SEO de los que traen los anuncios.

## Eventos detallados y API (4.2)

Ademas del contador diario, cada clic genera una fila en `{prefijo}whatsapp_eventos` con: fecha y hora, pagina, origen, dispositivo, **pais**, zona horaria, idioma, **pagina de entrada**, **campana** (`utm_campaign`), **boton pulsado** y si el visitante era nuevo. El pais se deduce de la zona horaria del dispositivo; no se guarda la IP. Los eventos se borran a los 365 dias (filtro `wlg_retencion_dias`, minimo 30). El contador diario no se toca.

API REST de solo lectura, solo para administradores (Basic Auth con contrasena de aplicacion):

    GET /wp-json/wlg/v1/eventos?grupo=pais&desde=2026-10-01&hasta=2026-10-31
    GET /wp-json/wlg/v1/clicks?grupo=post_id

`grupo` en `/eventos`: pais, fuente, entrada, campana, boton, dispositivo, post_id, nuevo, dia, hora. Filtros: post_id, pais, fuente, entrada, boton, limite. En `/clicks` (historico sin pais): post_id, fuente, dispositivo, dia. Sin fechas, devuelve los ultimos 30 dias.

## Cambios en la 4.3

- Tope por visitante en el servidor: maximo 20 clics contados por hora y por visitante, aunque no guarde cookies (filtro `wlg_tope_clics_hora`, 0 lo desactiva). La IP solo se usa para una clave con hash que dura una hora; no se guarda. Detras de Cloudflare usa `CF-Connecting-IP`; nunca `X-Forwarded-For`.
- Las peticiones HEAD ya no cuentan como clic.
- Los CSV neutralizan formulas (`=`, `+`, `-`, `@` al inicio) para que Excel no ejecute lo que un visitante meta en `utm_campaign`.
- La exportacion de eventos escribe bien el BOM (antes salia `ï»¿` al inicio).
- "Borrar historial" de una pagina borra tambien sus eventos detallados.
- "Ultimos 30 dias" y "Hoy" usan el mismo reloj, el del sitio.
- `wlg_rewrite_version` pasa a autocargada: una consulta menos por visita en todo el sitio.
- El JS usa un solo escuchador de clics en el documento en vez de uno por enlace y un MutationObserver.
- El actualizador de GitHub se registra en toda peticion (antes solo en el admin, y WP-Cron borraba el aviso) y usa el `.zip` adjunto al release si existe.
- Pruebas nuevas: `tests/pruebas-43.php` (20 comprobaciones).

## Base de datos

Tabla `{prefix}_whatsapp_clicks`:

```sql
CREATE TABLE {prefix}_whatsapp_clicks (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    post_id BIGINT(20) NOT NULL DEFAULT 0,
    page_title VARCHAR(255) NOT NULL DEFAULT '',
    click_date DATE NOT NULL,
    source VARCHAR(32) NOT NULL DEFAULT 'desconocido',
    device VARCHAR(16) NOT NULL DEFAULT 'desconocido',
    click_count INT UNSIGNED NOT NULL DEFAULT 1,
    PRIMARY KEY (id),
    UNIQUE KEY unique_click (post_id, click_date, source, device),
    KEY idx_date (click_date),
    KEY idx_post (post_id)
);
```

### Migración desde la versión 3

Al actualizar, el plugin migra solo y sin perder clics:

1. Vuelca un respaldo CSV de la tabla anterior en la carpeta de subidas
2. Resuelve cada título guardado a su página real y guarda el ID
3. Los títulos que ya no corresponden a ninguna página reciben un ID negativo, conservan su histórico y aparecen marcados en el panel
4. Comprueba que el total de clics coincide antes y después; si no cuadra, no marca la migración como hecha y avisa en el admin

## Opciones de WordPress

| Opción | Contenido |
|--------|-----------|
| `whatsapp_number` | número normalizado, solo dígitos con código de país |
| `whatsapp_message` | mensaje inicial |
| `wlg_settings` | resto de la configuración |
| `wlg_db_version` | versión del esquema |
| `wlg_orphan_map` | títulos sin página y su ID sintético |

Al desinstalar el plugin desde el panel se borran la tabla y todas las opciones.

## Licencia

GPLv2 or later — ver [https://www.gnu.org/licenses/gpl-2.0.html](https://www.gnu.org/licenses/gpl-2.0.html)
