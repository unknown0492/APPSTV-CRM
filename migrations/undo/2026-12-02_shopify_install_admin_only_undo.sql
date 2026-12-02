-- UNDO of migrations/2026-12-02_shopify_install_admin_only.sql (APPSTV CRM 1.0.48). Safe to re-run; MySQL 8.
--
-- Gives the Shopify install permissions back to the roles that had them, from the backup table. Only do this if the
-- old install is back too: in 1.0.48 these permissions decide who may connect the Shopify store.

INSERT INTO roles_functionalities
SELECT b.* FROM _bak_20261202_shopify_install_perms b
WHERE NOT EXISTS ( SELECT 1 FROM roles_functionalities rf
                   WHERE rf.role_id = b.role_id AND rf.functionality_id = b.functionality_id );
