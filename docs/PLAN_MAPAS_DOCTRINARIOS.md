# Plan de implementación de Mapas Doctrinarios

## Alcance y estado observado

La orientación requerida es **tipos en filas y categorías/subcategorías en columnas**. La pantalla actual y el servicio parcial usan la orientación contraria. Los archivos del árbol de trabajo contienen cambios previos sin confirmar. Revisarlos antes de editar y conservarlos.

No se encontraron los dos Excel ni docs/mockup-mapa-doctrinario.html en este checkout. Solicitar los archivos para validar nombres, jerarquía y orden exactos. El plan existente menciona diferencias de catálogo entre los libros y el seeder. Confirmarlas con los originales antes de cambiar datos.

Se observaron DoctrinalMapReport, DoctrinalMapController, la vista show, CSS, pruebas y una migración de posiciones. No existen DoctrinalMapWorkbook, la vista PDF ni el JS dedicado. Las rutas de consulta ya existen. No modificar rutas, permisos, sidebar, barra superior ni migraciones existentes.

## 1. Orden y datos

1. Revisar OrdersDoctrineCatalog y las relaciones de DoctrinalMap y DoctrineCategory. Mantener ORDER BY COALESCE(position, id), id con columnas calificadas para tipos, categorías y subcategorías. Verificar por separado el orden de lectura y el de adquisición de bloqueos.
2. En DoctrinalMapReport::build mantener la transacción breve, recargar el mapa y sus relaciones, consultar Manual con is_active=true y el alcance SoftDeletes, filtrando por el mapa del tipo. Precargar manualPhase y seleccionar solo id, manual_name, code, manual_types_id, doctrine_subcategory_id, manual_phases_id e is_published.
3. Conservar tipos ordinarios en una lista ordenada de filas. Añadir al final el tipo reservado solo si tiene manuales activos. Construir grupos de columnas con id y nombre de categoría y lista de subcategorías ordenadas. Excluir categorías y subcategorías reservadas de los grupos ordinarios. Una categoría sin subcategorías ordinarias tiene una columna sintética «Sin subcategorías».
4. Construir un índice subcategory_id → grupo y columna del mapa. Guardar las tarjetas en cells[type_id][column_key]. Si la subcategoría es nula, reservada o de otro mapa, usar la columna final «Por clasificar». Para un tipo reservado, usar también esa columna, aunque tenga subcategoría válida. Crear la columna solo si se usa. No duplicar manuales. Documentar que un tipo sin mapa queda fuera del reporte.
5. Contrato sugerido: map {id,code,name}, columns/groups [{id,name,columns:[{key,name}]}], types [{id,code,name}], cells[type_id][column_key] = lista de manuales, counts {total,published,planning,in_progress,unknown,unclassified}, legend y generatedAt. Inicializar o usar ?? [] al leer celdas vacías. Claves sintéticas como category-{id} y pending evitan colisiones.
6. is_published tiene precedencia. planning → planning; research, experimentation, edition, cgft → in_progress con Inv, Exp, Ed, CGFT. Fase desconocida → unknown, fondo blanco y «Fase sin registrar». Mantener conteos de la misma colección y contar cada manual una vez. Dentro de cada cruce ordenar por código natural, vacíos al final, nombre e ID. Mantener códigos duplicados como manuales distintos.

## 2. Vista HTML

1. Cambiar únicamente contenido de resources/views/doctrinal-maps/show.blade.php. Encapsular todo CSS de public/css/doctrinal-map.css bajo .doctrinal-map-workspace. No editar layouts/artemis.blade.php. Usar @push para CSS y JS siguiendo el layout existente.
2. Barra superior con nombre vigente y botones PDF/Excel. Las rutas de exportación no existen y la solicitud prohíbe modificar rutas. Propuesta sin cambiar rutas: ampliar DoctrinalMapController::show para aceptar ?format=pdf o ?format=xlsx en doctrinal-maps.show. Validar format con lista cerrada, autorizar viewAny antes de construir el reporte y devolver la descarga correspondiente. Generar los enlaces con route('doctrinal-maps.show', ['map' => $code, 'format' => 'pdf']) y su equivalente xlsx. Mantener ManualPolicy::viewAny en cada petición.
3. Leyenda con botones aria-pressed para Publicado #E7F3EA, Planificación #EEF0F3 y En proceso #FFF2C2. Mostrar contadores del servidor y explicación de Inv, Exp, Ed, CGFT. Si hay fases desconocidas, mostrar su contador y permitir verlas sin asignarles otro color.
4. Crear public/js/doctrinal-map.js con búsqueda por nombre/código, normalización de mayúsculas y tildes, filtros combinables y botón Estándar/Compacta con aria-pressed. Definir sin filtros como estado inicial, permitir desactivar cada filtro y mostrar resultado vacío accesible. Ocultar tarjetas mediante hidden y mantener estructura y encabezados de tabla. Los contadores de leyenda representan el mapa completo; mostrar coincidencias por separado.
5. Tabla con th izquierdo «Tipo de manual» rowspan=2. Primer nivel de thead: categoría con colspan=count(columns). Segundo nivel: subcategorías. tbody: una fila por tipo, th scope=row con código y nombre, luego td en el mismo orden de columnas. Usar scope y associations headers/id cuando corresponda. Tarjetas apiladas verticalmente en cada celda.
6. Contenedor overflow:auto, tabindex=0 y nombre accesible, altura limitada por viewport. Encabezados sticky top:0 y top:altura del primer nivel; fijar altura estable del primer nivel o medirla con ResizeObserver. Primera columna sticky left:0. Fondo opaco y z-index esquina > encabezados > primera columna > celdas. No aplicar estilos globales. Comprobar navegación por teclado y móvil.
7. Tarjeta: nombre completo oscuro como elemento principal, código separado monoespaciado con «Sin código» para nulo/vacío y fase discreta con title/aria-label completo. Escapar con {{ }}. Preparar @if(!empty($manual['coverUrl'])) solo para publicados, sin contenedor vacío. coverUrl=null por ahora. No añadir almacenamiento de imágenes ni migración de portadas.

## 3. Exportaciones

PDF y Excel específicos están ausentes. Confirmar mecanismo de acceso sin cambiar rutas antes de implementarlos. Aplicar autorización viewAny y validar mapa en toda descarga. Compartir DoctrinalMapReport con HTML.

- PDF: crear resources/views/report/doctrinal-map.blade.php con DomPDF, A3 horizontal, márgenes iniciales de 12 mm. Mantener tipos como filas y categorías/subcategorías como columnas. Dividir columnas en bloques que quepan y repetir los tipos en cada bloque. Dividir manuales de cruces grandes en páginas adicionales sin perder ni duplicar IDs. Repetir encabezados, leyenda, mapa y numeración. Verificar límites con títulos largos y 10–11 pt. DomPDF no divide filas de tabla entre páginas de forma fiable, por lo que se deben generar filas de continuación.
- Excel: crear DoctrinalMapWorkbook sobre ExcelBook. Hoja Mapa con dos niveles de encabezados combinados horizontalmente por categoría. Por cada subcategoría generar tantas filas como el máximo de manuales de cualquier tipo, mínimo una. Primera columna tipo, luego por subcategoría tres columnas Nombre, Código, Fase. Combinar verticalmente el tipo. Hoja Leyenda con estados y abreviaturas. Código nulo como celda vacía. Escribir todo texto como inlineStr, sin fórmulas para datos. Extender ExcelBook con panel congelado opcional manteniendo su valor predeterminado para otras exportaciones. Agregar estilos al final de styles.xml sin cambiar índices existentes. Usar mergeCells después de sheetData. Descargar con MIME XLSX, no-store y eliminación de temporales también ante error.
- Si se decide una distribución distinta para PDF/Excel por legibilidad, documentarla y validar con el usuario. Comparar IDs, conteos y orden con HTML.

## 4. Migraciones y producción

La migración 2026_12_17_000001_add_catalog_positions.php ya existe en el árbol de trabajo. Añade position nullable a manual_types, doctrine_categories y doctrine_subcategories. Es necesaria si producción aún no tiene esas columnas y se desea guardar orden configurable. La transposición, CSS, JS y exportaciones no requieren migraciones adicionales. No modificar ni ejecutar migraciones existentes durante la planificación.

1. En destino autorizado ejecutar php artisan migrate:status y verificar las tres columnas mediante inspección de esquema de solo lectura. Confirmar también el catálogo previo. Si la migración figura ejecutada pero faltan columnas, detener el despliegue y diagnosticar la discrepancia.
2. En copia representativa de MySQL probar la migración y la versión nueva. Registrar conteos por mapa, casos sin subcategoría, incompatibles y manuales sin mapa. Las posiciones nulas conservan el orden por id. Revisar diferencias con los Excel y obtener aprobación antes de mover datos.
3. Con respaldo consistente y restauración verificada, desplegar la imagen candidata y ejecutar en el entorno autorizado php artisan migrate --force --path=database/migrations/2026_12_17_000001_add_catalog_positions.php si está pendiente. Confirmar configuración de conexión y migrate:status antes de habilitar tráfico. Revisar otras migraciones pendientes por separado.
4. No ejecutar seeders generales, migrate:fresh ni rollback de columnas con posiciones guardadas. La versión anterior puede volver a desplegarse conservando columnas aditivas. Verificar conteos y accesos tras desplegar. No se ha comprobado la base productiva.

## 5. Pruebas y cierre

- Actualizar DoctrinalMapReportTest y DoctrinalMapPageTest para el contrato transpuesto. Cubrir orden por posición nula/definida y empates, categoría vacía, reservas, tipo reservado con sub válida, subcategoría ajena, códigos duplicados/nulos, todas las fases, publicado con fase intermedia, inactivos y papelera.
- Verificar autorización viewAny para HTML y descargas, sesión ausente, inactivo y none. Comprobar que cada ID aparece una vez y los conteos coinciden entre salidas.
- Verificar visualmente escritorio/móvil, scroll diagonal, encabezados sin superposición, búsqueda, filtros, densidad, foco y consola. Abrir PDF y XLSX reales, comprobar saltos, texto largo, acentos, códigos con ceros y prefijos de fórmula. Probar exportaciones de fases si se modifica ExcelBook.
- Ejecutar php vendor/bin/phpunit -c phpunit.ci.xml en SQLite aislado y comunicar resultado real. La migración en MySQL requiere una copia representativa.
- Conservar el mockup hasta terminar la comparación visual. El archivo no está presente en este checkout. Eliminarlo únicamente si existe, se confirma que ya no se necesita y se ha validado la pantalla.

## Decisiones pendientes

Obtener los dos Excel y el mockup. Confirmar si se prefiere la propuesta de descarga mediante el parámetro format de la ruta existente. Confirmar si los cambios de orden del catálogo ya presentes deben formar parte de la entrega o si se mantienen como trabajo separado. Verificar estado real de producción durante la ventana autorizada.