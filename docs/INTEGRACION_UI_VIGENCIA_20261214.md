# Integración de matriz y vigencia — 14/12/2026

La aplicación del puerto 8000 utiliza el checkout `C:/Users/Bryan/.codex/worktrees/artemis-onprem/doctrina_Proyect`, rama `onprem`. Los cambios iniciales de matriz se hicieron en `D:/Respaldo/PROYECTOS/CEDE - DOCTRINA/doctrina_Proyect`; se integraron en el checkout activo sin reemplazar sus ajustes de formulario, nombres de manuales, dashboard, cronograma ni paginación.

## Cambios reunidos
- Matriz compacta para las seis selecciones, columnas dinámicas, Manual fijo, encabezados fijos, scroll interno, filtros e indicadores adaptables y acciones compactas con texto accesible.
- Parcial nuevo `resources/views/partials/matrix-activity.blade.php`: casilla y fecha en línea, estado debajo y campos de Edición conservados.
- Publicación desde CGFT con fecha de Legalizado; alta directa de publicados conserva fecha declarada.
- Cronograma y PDF con vigencia de cinco años, franja verde durante los primeros 45 meses y cinco fases de tres meses para el nuevo manual durante los últimos 15. Filtro Publicados y período de 60 meses.
- Consolidado: mensaje de vigencia únicamente en la última columna, Tiempo en fase, para los publicados. Actividad pendiente conserva únicamente Publicado.
- Servicio compartido `app/Services/PublishedManualValidity.php` y pruebas `tests/Feature/PublishedManualValidityTest.php`.

## Comprobaciones de integración
- 79 pruebas dirigidas correctas, 988 aserciones: DoctrineWorkflowTest, EditionWorkflowTest, VariableActivityCatalogTest, AdvancedManualEntryTest, ManualPhaseNotesTest, PhaseDurationProjectionTest y PublishedManualValidityTest.
- Compilación Blade, sintaxis de matrix.js y git diff --check correctos.
- Navegador con el código del checkout activo y una base SQLite sintética aislada: seis selecciones a 1440×900 y 390×844, sin desbordamiento horizontal de documento ni errores JavaScript observados.
- Captura local de Investigación: `storage/app/qa/matriz-integrada-20261214.jpg`. Los archivos QA están fuera del commit.
- No se modificaron datos de la base habitual ni se crearon commits. La revisión visual usa una cuenta sintética; la sesión del usuario en el puerto 8000 no se utilizó.

## Archivos nuevos que deben acompañar el commit
- app/Services/PublishedManualValidity.php
- resources/views/partials/matrix-activity.blade.php
- tests/Feature/PublishedManualValidityTest.php
- docs/INTEGRACION_UI_VIGENCIA_20261214.md

Los cambios previos de ManualRequest, formulario y AdvancedManualEntryTest se conservaron y la suite correspondiente pasó. El conjunto permanece sin staging para que el usuario prepare su commit.
