# Auditoría funcional y de usabilidad de ARTEMIS

12 de diciembre de 2026 · Rama local `produccion` · Base de revisión `9770f68`

## Alcance y método

Se contrastaron 55 rutas de la aplicación con sus controladores, solicitudes, vistas Blade y scripts propios. Se buscaron métodos sin llamadas visibles, vistas sin referencias y bloques repetidos de ocho líneas con más de 220 caracteres. Los candidatos se revisaron antes de retirarlos. Se conservaron los métodos invocados por Laravel, los ámbitos de Eloquent, el comando de reconstrucción de historial y las rutas de compatibilidad activas. El resultado conserva 36 vistas.

El análisis estático cubre el código del proyecto. Los paquetes de terceros, las migraciones históricas, las dependencias declaradas y los archivos generados quedaron fuera de la eliminación. No se puede garantizar que todo camino dinámico se use en producción sin telemetría de uso. No se modificaron datos reales, credenciales, versiones de dependencias ni configuración del servidor.

## Plan ejecutado

| Prioridad | Hallazgo | Corrección y criterio de comprobación |
| --- | --- | --- |
| Alta | La entrada nativa depende del orden regional del navegador. El guardado reaccionaba a cambios parciales. | Entrada DD/MM/AAAA con teclado numérico, pegado, calendario nativo y mensajes junto al campo. El servidor recibe AAAA-MM-DD. Se evita guardar años incompletos y fechas imposibles. Se mantienen las reglas de plazo, publicación e inicio de fase. |
| Alta | Una respuesta anterior podía sustituir una edición posterior en la matriz. | El guardado conserva la revisión y los valores de cada petición en la cola. Se bloquea el cambio de fase mientras hay datos pendientes. La versión de la acción de papelera se actualiza tras guardar. |
| Alta | El conteo de unidades duplicaba manuales con más de un comité. Faltaba validar los campos de la unidad en el servidor. | Conteo por manual distinto. Validación de nombre y abreviatura, escritura transaccional y respuesta 404 para unidades inexistentes. |
| Media | Filtros repetidos y una consulta duplicada de versión del catálogo. | Ámbito común para matriz, panel y transferidos. Una sola consulta de versión y un cálculo de porcentaje por fila en la vista. Limpiar filtros conserva Publicados. |
| Media | Crear y editar integrantes y unidades usaba cuatro formularios casi idénticos, con cierres de modal sin efecto y etiquetas sin asociar. | Un formulario por catálogo, acciones explícitas, etiquetas y campos adaptables. Se admite recargar la edición con GET y se conserva POST para compatibilidad. |
| Media | Había implementaciones antiguas de autenticación, perfil, pantalla inicial y manuales sin rutas activas. | Retirada de las implementaciones inactivas y sus componentes exclusivos. Se conserva el acceso actual, el cambio obligatorio de clave, la recuperación administrativa y los permisos. |
| Media | Se cargaban bibliotecas de JavaScript sin consumidores en las páginas de ARTEMIS. | Vite compila los estilos. Se retiró la entrada de scripts sin uso y se conservan los scripts locales específicos y los recursos de AdminLTE. |
| Media | Acciones y filtros separados en pantallas estrechas. | Grupos adaptables, contraste de foco y selección, calendario accesible por teclado e indicación del módulo actual. |

## Comprobaciones

- PHP 8.3 y SQLite en memoria. La primera ejecución alcanzó el límite local de 128 MB. Con 512 MB solo en el proceso de prueba y `RUN_MEMBER_VOLUME_BENCHMARK=1`, pasaron 175 pruebas con 1.599 aserciones y ninguna omisión. El uso máximo informado por PHPUnit fue de 154 MB.
- El ensayo de directorio con 30.000 integrantes cargó 25 registros para una página y 10 para la búsqueda por prefijo. Son mediciones de SQLite local.
- Dos pruebas de Node verifican escritura, pegado, fechas bisiestas, límites y entradas incompletas. Se comprobó la sintaxis de 173 archivos PHP y ocho scripts propios. Las 36 plantillas Blade compilaron y se analizaron como PHP.
- La compilación de Vite en un directorio temporal terminó correctamente. Persisten advertencias de obsolescencia de Sass y de antigüedad de los datos de Browserslist.
- En una aplicación local con SQLite independiente y registros ficticios se revisaron acceso, registro, panel, cronograma, productividad, matriz, alta de manuales y catálogos. Se probó la vista móvil a 390 px. El calendario nativo se abrió y la escritura de 23062026 se guardó como 23/06/2026. El 50 % persistió al recargar. También se comprobó la edición de maquetación y el intervalo de fechas enviado al informe histórico.
- No se detectaron errores de consola en los recorridos comprobados. Las pruebas de navegador fueron selectivas. El análisis de duplicados no encontró nuevos bloques iguales con el umbral indicado tras la limpieza.

## Seguimiento recomendado

1. Antes de publicar, ejecutar la verificación habitual de integración en el entorno de despliegue con MySQL y una copia de datos de prueba. No se hizo despliegue ni envío al remoto.
2. Incluir la revisión de obsolescencias de Sass y Browserslist en el siguiente mantenimiento de dependencias. Revisar el presupuesto de memoria de la suite de integración.
3. Conservar respaldos periódicos por fase. El libro de Excel conserva identificadores para una importación futura. La sincronización automática queda fuera de esta entrega.
