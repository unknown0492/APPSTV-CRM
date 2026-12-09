-- UNDO of migrations/2026-12-09_tv_panel_name_and_104_serials.sql (APPSTV CRM 1.0.55). Safe to re-run; MySQL 8.
--
-- 104050 gets its old name back; 104043 and 104065 go back to "no serial numbers", but only while they have no serial
-- numbers in stock (Record Sale would set it back to 1 anyway when one is sold with serial numbers).

UPDATE products SET title = 'esTV 50" inch', name = 'esTV 50" inch'
WHERE product_id = '0324266314' AND sku = '104050' AND title = '50" TV Panel' AND name = '50" TV Panel';

UPDATE products p SET p.has_sn = 0
WHERE p.product_id IN ( '0324268014', '0324265289' ) AND p.sku IN ( '104043', '104065' )
  AND NOT EXISTS ( SELECT 1 FROM product_sn s WHERE s.product_id = p.product_id );
