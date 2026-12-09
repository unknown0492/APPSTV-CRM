-- UNDO of migrations/2026-12-09_estv50_tv_model_and_remove_jerry.sql (APPSTV CRM 1.0.54). Safe to re-run; MySQL 8.
--
-- 1. esTV 50" (SKU 104050) goes back to "no serial numbers". Only do this while it has no serial numbers in stock
--    (Record Sale would set it back to 1 anyway when one is sold with serial numbers).
-- 2. User "jerry" and his user_meta rows come back from the backup tables (he can sign in again with his old password;
--    he was signed out by the delete).

UPDATE products p SET p.has_sn = 0
WHERE p.product_id = '0324266314' AND p.sku = '104050'
  AND NOT EXISTS ( SELECT 1 FROM product_sn s WHERE s.product_id = p.product_id );

INSERT INTO users
SELECT b.* FROM _bak_20261209_user_jerry b
WHERE NOT EXISTS ( SELECT 1 FROM users u WHERE u.user_id = b.user_id );

INSERT INTO user_meta
SELECT b.* FROM _bak_20261209_user_meta_jerry b
WHERE NOT EXISTS ( SELECT 1 FROM user_meta m WHERE m.user_id = b.user_id AND m.umeta_key = b.umeta_key );
