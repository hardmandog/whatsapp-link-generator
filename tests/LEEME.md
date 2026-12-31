# Pruebas

Requieren el WordPress local de pruebas.

## Logica (87 comprobaciones)

    php wp-cli.phar eval-file tests/pruebas-logica.php --path=C:/Users/Ideas/wp-local --allow-root

Escribe el resultado en `out-logica.txt`, junto al archivo de pruebas.
Cubre normalizacion del numero, deteccion de bots, origen del trafico,
consolidacion de duplicados, construccion del mensaje, shortcodes,
ventana anti repeticion, seguridad del endpoint y, desde la 4.2, pais por zona horaria,
lectura saneada de la cookie de contexto, tabla de eventos, API REST y limpieza por retencion.

## JavaScript (20 comprobaciones, en Chromium)

    node tests/run-js.mjs

Comprueba la atribucion de origen y que el clic dispara los eventos de
GA4, Pixel de Meta y dataLayer antes de que el redirect se lleve la pagina.
Si cambias `assets/wlg-tracking.js`, copialo tambien a `tests/`.
