# Plan de implementación de portadas de manuales en Artemis OnPrem

## 1. Alcance y arquitectura

- Carga y reemplazo de una imagen desde la ficha de un manual **publicado y activo**. Pueden cargarla `admin` y `publicados`, de acuerdo con `ManualPolicy::updateMetadata` para publicados. Quien puede consultar el mapa puede ver la portada.
- El mapa HTML y su PDF muestran la miniatura sin desplazar al nombre ni al código. El Excel sigue exportando sus datos tabulares. Incrustar imágenes en XLSX queda fuera de esta entrega.
- Usar la columna existente `manuals.cover_path` y el disco privado `local`, cuya raíz es `storage/app`. Ejemplo de valor en MySQL: `manual-covers/123/9cd3cb53-2457-404c-b8ef-2b8d0106aa56.jpg`. Guardar una miniatura normalizada por manual. Mantener separados el PDF del manual, si existe, y su imagen de portada.
- La migración `2026_12_22_000001_add_cover_path_to_manuals` ya se aplicó en OnPrem según el operador. No agregar ni ejecutar migraciones para esta entrega. `compose.onprem.yml` monta `laravel_storage` en `/app/storage` y el Dockerfile ya instala GD para JPEG y PNG.
- Baseline revisado en `onprem` (`55dde5f`). El campo existe en la migración y `DoctrinalMapReport` sigue devolviendo `coverUrl = null`. Durante la revisión se observaron cambios de trabajo ajenos a este plan que retiran el botón de fase 2 y el control de densidad. Conservar esos cambios.

## 2. Ruta de carga y servicio de almacenamiento

1. Crear `app/Http/Controllers/ManualCoverController.php`. En el grupo autenticado de `routes/web.php` registrar `POST /manuals/{id}/cover` (`manuals.cover.store`) y `GET /manuals/{id}/cover` (`manuals.cover.show`). Reusar el patrón numérico de `id` y `Manual::findOrFail` con el alcance normal de `SoftDeletes`. Mantener esta carga separada de la edición de datos y de la publicación para que cada formulario envíe solamente sus campos.
2. Para el POST, autorizar primero `updateMetadata` sobre el manual y comprobar `is_active && is_published`. Aceptar formulario multipart con `cover` y `version`. Validar `version` como entero no negativo, y `cover` con reglas de archivo imagen, tipos reales JPEG/PNG, máximo 4 MiB, ancho y alto máximos de 3000 px. Comprobar que GD decodifica el archivo. Devolver errores de validación en la ficha. Cuenta sin permiso recibe 403, manual en papelera recibe 404 y estado ya incompatible o versión obsoleta recibe 409. Elegir límites de PHP superiores a los de la aplicación. El contenedor declara actualmente 8 MiB por carga y 10 MiB por petición.
3. Crear `app/Services/ManualCoverStorage.php` para concentrar la normalización y resolución de portadas. Usar GD para conservar proporción dentro de 360 × 480 px, sin ampliar originales pequeños. Rellenar con blanco las transparencias y codificar a JPEG, calidad inicial 80. Usar solo los bytes decodificados y reescritos. Generar un UUID del lado del servidor, mantener el ID del manual en el directorio y guardar mediante `Storage::disk('local')`. Verificar que la escritura tuvo éxito antes de cambiar la base. Comprobar la orientación visual al probar un JPEG de cámara.
4. Escribir el archivo nuevo con una clave distinta antes de abrir la transacción. En la transacción, reutilizar `ManualWorkflow::lock($id, $version, 'updateMetadata')`, volver a validar activo/publicado y guardar `$manual->cover_path` por asignación explícita. Incrementar `lock_version`. Registrar `cover_uploaded` o `cover_replaced` en el historial de manual usando el patrón existente. Agregar etiquetas a `ManualDossier::EVENT_LABELS` para mostrar autor y fecha. Evitar mostrar rutas de almacenamiento en la ficha. Si falla la transacción, borrar el archivo nuevo y conservar la imagen anterior. Después de confirmar, limpiar el archivo anterior solo si coincide con el formato y directorio administrados por el servicio para ese ID. Si la limpieza falla, registrarla y mantener el éxito de la carga. Evitar borrar archivos históricos registrados con otra convención.
5. La ruta de lectura aplica `ManualPolicy::view` y requiere manual activo y publicado. Resuelve exclusivamente la clave persistida que coincida con `manual-covers/{id}/{uuid}.jpg` para ese manual. Si la clave está vacía, no corresponde o el archivo falta, responder 404. Servir la imagen inline con `Content-Type: image/jpeg` y `Cache-Control: private, no-store`. Resolver el archivo mediante el servicio compartido y mantener todo bajo la raíz privada del disco. La URL contiene el ID del manual, sin exponer la ruta interna. Usar el enlace relativo a la aplicación para que funcione con el dominio real de OnPrem.
6. En `resources/views/manuals/show.blade.php`, incluir el bloque «Portada» en la ficha de publicados activos. Mostrar la miniatura si está disponible. Dentro de `@can('updateMetadata', $manual)`, incluir el formulario con `@csrf`, `enctype="multipart/form-data"`, archivo `cover`, versión actual y botón «Cargar portada» o «Reemplazar portada». Al completar, volver a `manuals.show` con mensaje de éxito. Mostrar los errores de `cover` en el bloque. Un error debe conservar la imagen previa.

## 3. Conectar la portada con los mapas

1. En `app/Services/DoctrinalMapReport.php`, incluir `manuals.cover_path` en el SELECT explícito. Agregar a cada manual la referencia privada solo para publicados. Resolver las miniaturas al preparar HTML o PDF fuera de la transacción de lectura del reporte, sin leer bytes para generar el Excel. El HTML recibe una URL de `manuals.cover.show` únicamente cuando hay un archivo válido, nunca la clave privada. Mantener filtros, orden, fases y conteos vigentes.
2. En `resources/views/doctrinal-maps/show.blade.php` y `public/css/doctrinal-map.css`, mantener retirada la acción deshabilitada «Portadas (Fase 2)». La carga se accede por el enlace existente del nombre hacia la ficha. Renderizar la miniatura como parte de la tarjeta publicada, con `loading="lazy"`, tamaño reservado y ajuste `object-fit: contain`. Usar un ancho aproximado de 40–52 px y altura máxima de 70 px. Mantener títulos completos, códigos separados y buen contraste. Un archivo ausente deja la tarjeta de texto, sin hueco reservado. Comprobar legibilidad y ajuste en escritorio y móvil con los controles de vista que tenga la revisión de destino.
3. Para el PDF, resolver las imágenes del reporte con el mismo servicio justo antes de llamar a `DoctrinalMapPdfPages::render()`. Pasar al renderizador solo rutas locales validadas bajo la raíz privada permitida por DomPDF. No llamar al endpoint HTTP de la imagen desde DomPDF. En `resources/views/report/doctrinal-map.blade.php`, añadir la miniatura con dimensión acotada dentro de la tarjeta. En `DoctrinalMapPdfPages::build()`, sumar la altura y el espacio real de la miniatura al cálculo de cada tarjeta que tiene imagen. Validar el resultado con ambas matrices y con muchas portadas en el mismo cruce. El contrato actual del PDF es una sola lámina y debe seguir cumpliéndose.
4. Dejar `app/Services/DoctrinalMapWorkbook.php` y `ExcelBook` con su formato actual. El archivo XLSX no debe incluir rutas privadas ni descargar imágenes del servidor. La inserción futura de imágenes requeriría soporte de dibujos OOXML y una decisión sobre tamaño y legibilidad.

## 4. Validación de la implementación

- Cubrir en una prueba de integración la carga JPEG y PNG, escritura de JPEG normalizado, cambio de `cover_path`, incremento de versión y evento de historial. Probar reemplazo válido, versión vencida, fallo de escritura y fallo al guardar MySQL. Confirmar que el manual conserva su portada anterior en los fallos.
- Probar un archivo que no sea una imagen, uno que supere peso o dimensiones y un archivo faltante en disco. Probar usuario sin sesión, rol de solo lectura, admin, publicados, manual no publicado, inactivo y en papelera. Confirmar que la ruta de imágenes requiere permiso aunque se abra directamente.
- Ampliar las verificaciones del mapa y su PDF con manuales publicados con y sin portada. En el PDF comprobar la presencia de una imagen, medir que sigue en una sola lámina y verificar que aparecen todos los nombres y códigos. Comprobar que Excel conserva su estructura y sus datos. Ejecutar la suite con `php vendor/bin/phpunit -c phpunit.ci.xml` en el entorno desechable del repositorio.
- Probar en un entorno equivalente a OnPrem con `memory_limit=256M` y `max_execution_time=120`. Usar el mapa de mayor tamaño representativo. Dejar verificados peso del PDF, legibilidad y tiempos de carga antes de desplegar.

## 5. OnPrem. Preparar y desplegar

Desde el directorio de despliegue del proyecto, usar el mismo archivo de entorno, nombre de proyecto y archivos Compose que usa la instancia en servicio. Los comandos siguientes toman como base `compose.onprem.yml` y muestran `/ruta/real/artemis-onprem.env` como marcador. Si la instalación carga el entorno de otra forma, conservar su invocación habitual. Verificar que `ps` muestra los servicios esperados antes de seguir.

### 5.1 Confirmar el entorno y preparar la carpeta privada

```bash
docker compose --env-file "/ruta/real/artemis-onprem.env" -f compose.onprem.yml ps
docker compose --env-file "/ruta/real/artemis-onprem.env" -f compose.onprem.yml exec -T app php artisan migrate:status
docker compose --env-file "/ruta/real/artemis-onprem.env" -f compose.onprem.yml exec -T app php --ri gd
docker compose --env-file "/ruta/real/artemis-onprem.env" -f compose.onprem.yml exec -T -u root app install -d -o www-data -g www-data -m 0750 /app/storage/app/manual-covers
docker compose --env-file "/ruta/real/artemis-onprem.env" -f compose.onprem.yml exec -T -u www-data app test -w /app/storage/app/manual-covers
```

`migrate:status` es una verificación de lectura. Confirmar que aparece `2026_12_22_000001_add_cover_path_to_manuals` como ejecutada. Si la instancia la registró por otro mecanismo, confirmar que tiene `manuals.cover_path` antes de iniciar la imagen nueva. No correr `migrate`. El último comando termina sin salida cuando el directorio es escribible. La preparación actúa solo sobre la carpeta de portadas. Asegurar que la copia habitual de MySQL y el respaldo de `manual-covers/` correspondan al mismo estado de la aplicación una vez que haya imágenes.

### 5.2 Desplegar la revisión aprobada

Con la revisión que contiene la carga ya disponible en el directorio de despliegue, construir y recrear el servicio de aplicación. Conservar el volumen existente. Esta operación recrea `app` y puede interrumpir brevemente la atención web.

```bash
docker compose --env-file "/ruta/real/artemis-onprem.env" -f compose.onprem.yml build app
docker compose --env-file "/ruta/real/artemis-onprem.env" -f compose.onprem.yml up -d --no-deps app
docker compose --env-file "/ruta/real/artemis-onprem.env" -f compose.onprem.yml exec -T -u www-data app php artisan route:list --name=manuals.cover
docker compose --env-file "/ruta/real/artemis-onprem.env" -f compose.onprem.yml exec -T -u www-data app test -w /app/storage/app/manual-covers
docker compose --env-file "/ruta/real/artemis-onprem.env" -f compose.onprem.yml logs --tail=50 app
```

El arranque del contenedor regenera las cachés de Laravel. No se requiere configurar Caddy, cambiar los límites de PHP, crear un segundo volumen ni usar `storage:link` para estas portadas.

### 5.3 Validar el despliegue

1. Entrar con `admin` o `publicados`, abrir un manual publicado autorizado para la prueba y cargar una imagen JPG o PNG.
2. Confirmar vista previa en la ficha, miniatura en el mapa, PDF de una lámina con la imagen y descarga Excel funcional. Verificar la consulta con un rol operativo de solo lectura.
3. Durante una ventana de prueba, comprobar persistencia recreando únicamente `app` con `up -d --no-deps --force-recreate app` y volver a abrir la misma portada. Si la prueba se hace en producción, aprovechar un siguiente despliegue planificado para evitar otra interrupción.
4. Si hay que revertir la aplicación, usar la imagen anterior y mantener el volumen y `cover_path`. Con ello se preservan los archivos y las referencias para el siguiente despliegue.
