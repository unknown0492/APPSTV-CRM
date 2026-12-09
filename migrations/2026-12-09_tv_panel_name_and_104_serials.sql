-- 104050 takes its QuickBooks name; the other 104xxx models carry serial numbers (APPSTV CRM 1.0.55)
--
-- The owner (2026-12-09): SKU 104050 is not a full-set TV but a TV panel (no motherboard; one is fitted before sale) and
-- has serial numbers. Its title and name become its QuickBooks name (quickbooks_product_name, on live
-- 'esTV 50" 4K Qled TV Panel'); it was 'esTV 50" inch'. Copied from the column, so it is exactly the QuickBooks name;
-- nothing changes if that column is empty. It stays in the "esTV" group of the service case TV list.
--
-- 104043 'esTV 43" inch' and 104065 'esTV 65" inch' are marked as products with serial numbers (has_sn = 1), as the owner
-- asked; 104055 already has it. Their names stay. They then show in the service case TV list and under "TV models" in
-- Record Sale.
--
-- Safe to re-run; written for MySQL 8. Undo: migrations/undo/2026-12-09_tv_panel_name_and_104_serials_undo.sql

UPDATE products SET title = quickbooks_product_name, name = quickbooks_product_name
WHERE product_id = '0324266314' AND sku = '104050' AND TRIM( quickbooks_product_name ) <> '';

UPDATE products SET has_sn = 1
WHERE product_id IN ( '0324268014', '0324265289' ) AND sku IN ( '104043', '104065' ) AND has_sn = 0;
