DELETE FROM odiseo_theme_editor_section;

-- Home (live): reorder, hide, reconfigure a core component and add a new section.
INSERT INTO odiseo_theme_editor_section (stage, hook_name, name, type, priority, disabled, settings, props) VALUES
('live', 'sylius_shop.homepage.index', 'latest_products', NULL, 400, 0, NULL, NULL),
('live', 'sylius_shop.homepage.index', 'new_collection', NULL, NULL, 1, NULL, NULL),
('live', 'sylius_shop.homepage.index', 'latest_deals', NULL, NULL, 0, '{"title": "Ofertas de la semana"}', '{"limit": 2}'),
('live', 'sylius_shop.homepage.index', 'promo_hero', 'hero', 350, 0, '{"title": "Envio gratis en noviembre", "text": "En compras desde 50 USD", "button_label": "Ver productos", "button_url": "/en_US/taxons/category", "background": "#ffe8cc"}', NULL),
-- Product page (live): a text section between the header (200) and the info block (100).
('live', 'sylius_shop.product.show.content', 'warranty', 'text', 150, 0, '{"title": "Garantia de 2 anios", "body": "Todos los productos tienen garantia oficial."}', NULL),
-- Home (draft): only visible in preview.
('draft', 'sylius_shop.homepage.index', 'promo_hero', 'hero', 500, 0, '{"title": "BORRADOR: Black Friday", "text": "Solo visible en el preview", "background": "#d3f9d8"}', NULL);
