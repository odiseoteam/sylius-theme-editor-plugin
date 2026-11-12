# Sylius Theme Editor (POC)

Prueba de un editor visual para Sylius 2 al estilo del theme editor de Shopify: el merchant reordena, oculta, configura y agrega secciones y bloques en las páginas del shop, cambia los ajustes globales del tema, ve cada cambio en vivo y lo publica. Sin tocar templates ni limpiar cache.

![Editor](docs/editor-three-columns.jpg)

La versión anterior (dos columnas, sin bloques) quedó en el tag `v0.1-vanilla-editor`.

## Qué hace el editor

Admin → Diseño de la tienda → Editor visual.

- **Tres columnas.** Árbol de secciones a la izquierda, la tienda real en el centro y los ajustes del elemento seleccionado a la derecha.
- **Grupos.** Encabezado y pie (compartidos por todas las páginas) más la plantilla de la página.
- **Secciones de Sylius editables hasta tres niveles.** En la ficha de producto, nombre, precio, botón de compra y descripción son bloques que se ordenan y se ocultan.
- **Secciones nuevas con bloques.** Hero, texto enriquecido, imagen con texto, lista de productos y espaciador; los bloques son título, texto y botón.
- **Selector de secciones** con buscador, categorías y miniatura renderizada con el tema real.
- **Preview.** Resaltado al pasar el mouse, selección con etiqueta, barra flotante (subir, bajar, duplicar, ocultar, eliminar) y click para seleccionar. En escritorio nunca baja de 1200 px: se escala.
- **Ajustes del tema.** Colores, tipografía, radio de los botones y ancho de página.
- **Deshacer y rehacer, atajos de teclado, vista celular, selector de páginas.**
- **Guardar** publica el borrador de todo el tema; **Descartar cambios** lo borra.

## Cómo funciona

- `LayoutAwareHookablesRegistry` reemplaza al `HookablesRegistry` de Twig Hooks y aplica el layout guardado a cada hook `sylius_shop.*`.
- `DbalLayoutProvider` lee todo en **una** consulta por request. Los ajustes del tema son una fila más (hook `@theme`).
- `LayoutApplier` cambia prioridad, oculta, mezcla `configuration` y `props`, y crea las secciones agregadas con sus bloques.
- `EditorHookRenderer` agrega el CSS del tema al shop. En preview marca hooks y secciones con **comentarios HTML** (`<!--te-node:…-->`), así el DOM no cambia y la página se ve igual que publicada.
- `assets/preview/bridge.js` dibuja los overlays sobre esos rangos y, tras cada guardado, vuelve a pedir la misma página y reemplaza solo los hooks que cambiaron.
- El preview exige un token firmado con vencimiento. Los endpoints del admin validan CSRF y el borrador se normaliza del lado servidor (`DraftNormalizer`, `FieldCleaner`).
- Todo es configuración (`config/config.yaml`): páginas, grupos, tipos de sección y de bloque, campos, etiquetas de las secciones de Sylius y ajustes del tema.
- Los textos salen de `translations/messages.{en,es}.yaml`. El editor usa el idioma del usuario del admin; las etiquetas de la configuración son claves de traducción (un texto sin traducción se muestra tal cual).

## Levantarlo

Usa el vendor copiado de `sylius-brevo-plugin` (Sylius 2.3.0). Shop en http://localhost:8095/en_US/, admin en http://localhost:8095/admin (usuario de los fixtures de Sylius).

```bash
export DOCKER_USER="$(id -u):$(id -g)" ENV=dev
docker compose up -d
docker compose exec php sh -c 'vendor/bin/console doctrine:database:create -n --if-not-exists && vendor/bin/console doctrine:migrations:migrate -n && vendor/bin/console sylius:fixtures:load -n && vendor/bin/console odiseo:theme-editor:create-schema'
```

## Probado (2026-11-12)

| Prueba | Resultado |
| --- | --- |
| Agregar, duplicar, mover (arrastrar y barra flotante), ocultar y eliminar | OK |
| Editar un bloque desde un click en el preview, con actualización en vivo | OK |
| Bloques de Sylius en la ficha de producto (tercer nivel) y texto agregado entre ellos | OK |
| Ocultar un elemento del encabezado, con refresco parcial | OK |
| Ajustes del tema aplicados en vivo y publicados | OK |
| Deshacer y rehacer | OK |
| Publicar todo el tema; la tienda pública sin marcadores ni script del editor | OK |
| Token falso, miniaturas sin token y admin sin sesión | Rechazados |
| Costo en la tienda (dev) | ~1 ms y 1 consulta por página |
| Editor en inglés y en español, según el idioma del usuario del admin | OK |
| phpunit (19 tests), phpstan nivel máximo, ecs, lint del contenedor, de Twig y de YAML | OK |

## Pendiente

- Entidad Doctrine + migración; layout por canal y locale; elegir el producto de ejemplo.
- JS como controllers de Stimulus compilados con Encore (hoy va inline).
- Los textos de ejemplo de una sección nueva se guardan en el idioma de quien la agrega; el contenido todavía no es por locale.
- Campos de imagen con subida de archivos, links con buscador de páginas y texto enriquecido.
- Los Live Components (carrito, resumen del producto) se re-renderizan sin el token: dentro del preview muestran el layout publicado hasta el próximo refresco.
- Más páginas (categoría, carrito), más tipos de sección, historial de versiones y programar publicación.
- Agregar secciones dentro de una sección de Sylius solo donde se habilita (`accepts_sections`), porque depende del markup del padre.
- La test-application no arranca en `prod`, así que no hay medición en `prod`.
