# Sylius Theme Editor

Prueba de un editor visual para Sylius 2 al estilo del theme editor de Shopify: el merchant reordena, oculta, configura y agrega secciones y bloques en las páginas del shop, cambia los ajustes globales del tema, ve cada cambio en vivo y lo publica. Sin tocar templates ni limpiar cache.

![Editor](docs/editor-three-columns.jpg)

La versión anterior (dos columnas, sin bloques) quedó en el tag `v0.1-vanilla-editor`.

## Qué hace el editor

Admin → Diseño de la tienda → Editor visual.

- **Tres columnas.** Árbol de secciones a la izquierda, la tienda real en el centro y los ajustes del elemento seleccionado a la derecha.
- **Ocho páginas.** Inicio, ficha de producto, categoría, carrito, página de contenido, inicio de sesión, registro y contacto. Las que muestran un recurso se previsualizan con el producto, la categoría o la página que se elija arriba del árbol.
- **Grupos.** Encabezado y pie (compartidos por todas las páginas) más la plantilla de la página.
- **Secciones de Sylius editables hasta tres niveles.** En la ficha de producto, nombre, precio, botón de compra y descripción se ordenan y se ocultan.
- **Bloques anidados.** Título, texto, botón, imagen, ícono, video, grupo, acordeón, divisor y espaciador. El grupo es un contenedor (dirección, columnas, separación, fondo, borde) y admite bloques adentro, hasta cuatro niveles.
- **Secciones nuevas.** Hero, texto enriquecido, imagen con texto, sección personalizada (vacía, para armar con bloques), columnas, preguntas frecuentes, lista de productos y espaciador.
- **Campos de contenido.** Texto enriquecido (negrita, cursiva, subrayado, links, listas, títulos), imagen con biblioteca y subida de archivos, y link con buscador de productos, categorías y páginas. Los links se guardan como referencia y se resuelven en el idioma de quien visita.
- **Fuentes dinámicas.** En la plantilla de producto, categoría o página, un texto se conecta a un dato del recurso (nombre, descripción, contenido) en lugar de un valor fijo.
- **Acciones sobre bloques y secciones.** Duplicar, renombrar, copiar, pegar, ocultar y eliminar, desde el menú ⋯ o con atajos. Arrastrar ordena entre hermanos y mete un bloque dentro de otro contenedor.
- **Preview.** Resaltado al pasar el mouse, selección con etiqueta, barra flotante y click para seleccionar. En escritorio nunca baja de 1200 px: se escala.
- **Ajustes del tema.** Colores, tipografía, radio de los botones y ancho de página.
- **Deshacer y rehacer, atajos de teclado, vista celular, selector de páginas.**
- **Guardar** publica el borrador de todo el tema; **Descartar cambios** lo borra.

## Páginas de contenido

Admin → Diseño de la tienda → Páginas. Cada página tiene código, título, slug y cuerpo por idioma, y se publica en `/{locale}/pages/{slug}`. Como en Shopify, el texto se escribe en el admin y el diseño (secciones alrededor del título y el cuerpo) se arma en el editor, con una plantilla compartida por todas las páginas.

## Cómo funciona

- `LayoutAwareHookablesRegistry` reemplaza al `HookablesRegistry` de Twig Hooks y aplica el layout guardado a cada hook `sylius_shop.*`.
- `DbalLayoutProvider` lee todo en **una** consulta por request. Los ajustes del tema son una fila más (hook `@theme`).
- `LayoutApplier` cambia prioridad, oculta, mezcla `configuration` y `props`, y crea las secciones agregadas con su árbol de bloques (`Block`).
- Los bloques reciben sus ajustes con `odiseo_theme_editor_block_settings()`, que completa los campos conectados a una fuente dinámica (`SourceResolver`). Los links pasan por `odiseo_theme_editor_link()` y el texto enriquecido por `RichTextSanitizer`, que solo deja unas pocas etiquetas.
- `EditorHookRenderer` agrega el CSS del tema al shop. En preview marca hooks y secciones con **comentarios HTML** (`<!--te-node:…-->`), así el DOM no cambia y la página se ve igual que publicada.
- `assets/preview/bridge.js` dibuja los overlays sobre esos rangos y, tras cada guardado, vuelve a pedir la misma página y reemplaza solo los hooks que cambiaron.
- El preview exige un token firmado con vencimiento. Los endpoints del admin validan CSRF y el borrador se normaliza del lado servidor (`DraftNormalizer`, `FieldCleaner`).
- Todo es configuración (`config/config.yaml`): páginas, grupos, fuentes dinámicas, tipos de sección y de bloque (con `blocks: ['*']` un contenedor acepta cualquier bloque), campos, etiquetas de las secciones de Sylius y ajustes del tema.
- Las imágenes subidas quedan en `public/media/theme-editor`.
- Los textos salen de `translations/messages.{en,es}.yaml`. El editor usa el idioma del usuario del admin; las etiquetas de la configuración son claves de traducción (un texto sin traducción se muestra tal cual).

## Levantarlo

Usa el vendor copiado de `sylius-brevo-plugin` (Sylius 2.3.0). Shop en http://localhost:8095/en_US/, admin en http://localhost:8095/admin (usuario de los fixtures de Sylius).

```bash
export DOCKER_USER="$(id -u):$(id -g)" ENV=dev
docker compose up -d
docker compose exec php sh -c 'vendor/bin/console doctrine:database:create -n --if-not-exists && vendor/bin/console doctrine:migrations:migrate -n && vendor/bin/console sylius:fixtures:load -n'
```

## Probado (2026-11-17)

| Prueba | Resultado |
| --- | --- |
| Las ocho páginas cargan en el editor con preview y marcadores | OK |
| Elegir el producto de preview y conectar un título al nombre del producto | OK |
| Fuente dinámica de categoría; una fuente de otra página se rechaza | OK |
| Sección personalizada con grupo horizontal, imagen y texto adentro | OK |
| Arrastrar un bloque dentro de un grupo | OK |
| Duplicar, renombrar, copiar y pegar un bloque | OK |
| Texto enriquecido: negrita y párrafos; `<script>` y `javascript:` filtrados | OK |
| Subir una imagen, elegirla de la biblioteca; archivo falso y subida sin CSRF rechazados | OK |
| Link a producto guardado como referencia y resuelto a su URL | OK |
| Crear una página de contenido en el admin y verla en la tienda | OK |
| La tienda pública sin bloques del borrador, marcadores ni script del editor | OK |
| Editor en inglés y en español (todas las claves traducidas) | OK |
| phpunit (44 tests), phpstan nivel máximo, ecs, lint del contenedor, de Twig y de YAML | OK |

## Pendiente

- Layout por canal y locale; el contenido de los bloques todavía no es por locale.
- JS como controllers de Stimulus compilados con Encore (hoy va inline).
- Varias plantillas por tipo de recurso (asignar una plantilla distinta a cierto producto o página).
- Imágenes con recorte y variantes de Liip Imagine; borrar imágenes de la biblioteca.
- Bloques propios de producto (precio, variantes, botones de compra) como bloques sueltos.
- Los Live Components (carrito, resumen del producto) se re-renderizan sin el token: dentro del preview muestran el layout publicado hasta el próximo refresco.
- Historial de versiones y programar publicación.
- Agregar secciones dentro de una sección de Sylius solo donde se habilita (`accepts_sections`), porque depende del markup del padre.
- La test-application no arranca en `prod`, así que no hay medición en `prod`.
