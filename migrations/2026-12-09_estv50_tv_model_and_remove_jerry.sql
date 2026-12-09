-- esTV 50" panel as a TV model, and user "jerry" removed (APPSTV CRM 1.0.54)
--
-- 1. Product 0324266314 "esTV 50\" inch" (SKU 104050) is marked as a product with serial numbers (has_sn = 1), like its
--    55" twin 104055. The 104xxx products are TV panels that carry their own serial numbers. has_sn = 1 puts the model in
--    the "Open a service case" TV list and under "TV models" in Record Sale; Manage Products shows its serial count.
--    Record Sale already sets has_sn = 1 by itself when a model is first sold with serial numbers.
--
-- 2. User "jerry" (Jerry Jerry, APPSTV Admin) is deleted at the owner's request (2026-12-09), so he no longer appears in
--    the service case "Assign to" list. On live (2026-12-09) no case, visit, note, sale, order or log row points to him;
--    only 2 user_meta rows, which are removed too. The user row and his user_meta rows are kept in backup tables for
--    the undo (the server also takes a full database backup before each migrate).
--
-- Safe to re-run; written for MySQL 8. Undo: migrations/undo/2026-12-09_estv50_tv_model_and_remove_jerry_undo.sql

-- 1. esTV 50" (SKU 104050): TV model with serial numbers
UPDATE products SET has_sn = 1 WHERE product_id = '0324266314' AND sku = '104050' AND has_sn = 0;

-- 2. User "jerry": back up, then delete
CREATE TABLE IF NOT EXISTS _bak_20261209_user_jerry AS
SELECT u.* FROM users u WHERE 1 = 0;

INSERT INTO _bak_20261209_user_jerry
SELECT u.* FROM users u
WHERE u.user_id = 'jerry'
  AND NOT EXISTS ( SELECT 1 FROM ( SELECT * FROM _bak_20261209_user_jerry ) b WHERE b.user_id = u.user_id );

CREATE TABLE IF NOT EXISTS _bak_20261209_user_meta_jerry AS
SELECT m.* FROM user_meta m WHERE 1 = 0;

INSERT INTO _bak_20261209_user_meta_jerry
SELECT m.* FROM user_meta m
WHERE m.user_id = 'jerry'
  AND NOT EXISTS ( SELECT 1 FROM ( SELECT * FROM _bak_20261209_user_meta_jerry ) b
                   WHERE b.user_id = m.user_id AND b.umeta_key = m.umeta_key );

DELETE FROM user_tokens WHERE user_id = 'jerry';
DELETE FROM user_meta WHERE user_id = 'jerry';
DELETE FROM users WHERE user_id = 'jerry';
