DELETE FROM odiseo_theme_editor_section;

-- Home (live): reorder, hide, reconfigure a core component and add a new section.
INSERT INTO odiseo_theme_editor_section (stage, hook_name, name, type, priority, disabled, settings, props) VALUES
('live', 'sylius_shop.homepage.index', 'latest_products', NULL, 400, 0, NULL, NULL),
('live', 'sylius_shop.homepage.index', 'new_collection', NULL, NULL, 1, NULL, NULL),
('live', 'sylius_shop.homepage.index', 'latest_deals', NULL, NULL, 0, '{"title": "Deals of the week"}', '{"limit": 2}'),
('live', 'sylius_shop.homepage.index', 'promo_hero', 'hero', 350, 0, '{"title": "Free shipping in November", "text": "On orders over 50 USD", "button_label": "Shop products", "button_url": "/en_US/taxons/category", "background": "#ffe8cc"}', NULL),
-- Product page (live): a text section between the header (200) and the info block (100).
('live', 'sylius_shop.product.show.content', 'warranty', 'text', 150, 0, '{"title": "2-year warranty", "body": "Every product has an official warranty."}', NULL),
-- Home (draft): only visible in preview.
('draft', 'sylius_shop.homepage.index', 'promo_hero', 'hero', 500, 0, '{"title": "DRAFT: Black Friday", "text": "Only visible in the preview", "background": "#d3f9d8"}', NULL);
