-- دسته‌بندی‌های پیش‌فرض نهاده‌های کشاورزی (داده‌ی مرجع، نه داده‌ی کسب‌وکار)
-- idempotent: تکرار اجرا چیزی را دوباره اضافه نمی‌کند.

INSERT INTO product_categories (name, slug, is_active) VALUES
  ('کود شیمیایی', 'chemical-fertilizer', true),
  ('کود آلی و زیستی', 'organic-fertilizer', true),
  ('سم و آفت‌کش', 'pesticide', true),
  ('بذر و نهال', 'seed-and-seedling', true),
  ('ابزار و تجهیزات باغی', 'orchard-tools', true),
  ('خاک و بستر کشت', 'soil-and-grow-media', true),
  ('سایر نهاده‌ها', 'other-agri-inputs', true)
ON CONFLICT (slug) DO NOTHING;
