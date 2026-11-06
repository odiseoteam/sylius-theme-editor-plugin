# Sylius Theme Editor (POC)

Prueba de un editor visual para Sylius 2: el merchant reordena, oculta, configura y agrega secciones de las páginas del shop, ve el cambio en vivo y lo publica. Sin tocar templates ni limpiar cache.

![Editor](docs/editor-desktop.jpg)

## Cómo funciona

**Shop**

- `LayoutAwareHookablesRegistry` reemplaza al `HookablesRegistry` de Twig Hooks (compiler pass) y, en cada hook `sylius_shop.*`, aplica el layout guardado.
- `DbalLayoutProvider` lee el layout en **una** consulta por request. Si la tabla falla, el shop se renderiza como viene en código.
- `LayoutApplier` cambia prioridad, oculta, mezcla `configuration` y `props`, y agrega secciones de tipos registrados.
- En preview, el borrador de un hook reemplaza al publicado. Hace falta un token firmado y con vencimiento (`_te_preview`, 2 h).
- `GET /{locale}/_theme-editor/hook/{hook}` devuelve solo el HTML de un hook. En producto requiere `?product={slug}`.
- El header `X-Theme-Editor` informa hooks procesados, consultas y milisegundos del plugin.

**Editor (Admin → Diseño de la tienda → Editor visual)**

- Panel con las secciones de la página: arrastrar u ordenar con flechas, ocultar, eliminar las agregadas y agregar nuevas.
- Formulario generado desde el schema de cada sección (`config/config.yaml`). En las secciones de Sylius, un campo vacío usa el valor original.
- Iframe con la tienda real en modo preview. Click en una sección la selecciona; cada cambio se guarda como borrador y reemplaza solo ese hook en el iframe.
- Vista escritorio y celular, Publicar y Descartar borrador.
- Endpoints JSON del admin con CSRF. El borrador se valida del lado servidor: solo secciones conocidas, campos declarados, números acotados y colores hex.

## Levantarlo

Usa el vendor copiado de `sylius-brevo-plugin` (Sylius 2.3.0). Shop en http://localhost:8095/en_US/, admin en http://localhost:8095/admin (usuario de los fixtures de Sylius).

```bash
export DOCKER_USER="$(id -u):$(id -g)" ENV=dev
docker compose up -d
docker compose exec php sh -c 'vendor/bin/console doctrine:database:create -n --if-not-exists && vendor/bin/console doctrine:migrations:migrate -n && vendor/bin/console sylius:fixtures:load -n && vendor/bin/console odiseo:theme-editor:create-schema'
```

`docs/layout.sql` tiene filas de ejemplo para probar sin el editor.

## Resultados (2026-11-03)

| Prueba | Resultado |
| --- | --- |
| Reordenar (arrastrar y flechas), ocultar, agregar y eliminar secciones | OK |
| Cambiar título (`configuration`) y cantidad (props) de una sección de Sylius | OK |
| Actualización del preview sin recargar, en home y en producto | OK |
| Click en el preview selecciona la sección en el panel | OK |
| Borrador invisible en la tienda pública hasta publicar | OK |
| Publicar y descartar | OK |
| Token de preview falso, admin sin sesión, requests sin CSRF | Rechazados |
| Payload adulterado (ids, tipos y colores inválidos) | Filtrado |
| Costo en la tienda (30 requests, dev) | ~0,7 ms y 1 consulta por página |
| phpunit (9 tests), phpstan nivel máximo, ecs, lint del contenedor | OK |

## Pendiente para el plugin real

- Entidad Doctrine + migración en vez de la tabla creada por comando.
- Layout por canal y locale; elegir el producto de ejemplo del preview.
- Textos del admin en traducciones; JS del editor como controllers de Stimulus compilados con Encore (hoy va inline).
- El render parcial reconstruye el contexto de cada tipo de página (hoy, home y producto). Alternativa más robusta: renderizar la página entera y recortar el hook.
- Revisar que los componentes interactivos (Live Components del carrito, galería) sigan funcionando después de un reemplazo parcial.
- Historial de versiones, programar publicación, estilos globales, header y footer.
- La test-application no arranca en `prod` (`Doctrine\Common\Cache\Psr6\CacheAdapter` no existe), así que no hay medición en `prod`.
