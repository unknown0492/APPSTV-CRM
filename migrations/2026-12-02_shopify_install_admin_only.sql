-- Shopify install: only Administrator may start or finish it (APPSTV CRM 1.0.48)
--
-- The safe install (1.0.48) checks the install_shopify_app and generate_shopify_app_token permissions. They are removed
-- from every role except Administrator (role_id 1). On live (2026-12-02) only Administrator had them, so nothing changes
-- there. Some local and test databases also gave them to other roles.
--
-- The removed rows are kept in _bak_20261202_shopify_install_perms for the undo.
-- Safe to re-run; written for MySQL 8. Undo: migrations/undo/2026-12-02_shopify_install_admin_only_undo.sql

CREATE TABLE IF NOT EXISTS _bak_20261202_shopify_install_perms AS
SELECT rf.* FROM roles_functionalities rf WHERE 1 = 0;

INSERT INTO _bak_20261202_shopify_install_perms
SELECT rf.* FROM roles_functionalities rf
JOIN functionalities f ON f.functionality_id = rf.functionality_id
WHERE f.functionality_name IN ( 'install_shopify_app', 'generate_shopify_app_token' )
  AND rf.role_id <> 1
  AND NOT EXISTS ( SELECT 1 FROM ( SELECT * FROM _bak_20261202_shopify_install_perms ) b
                   WHERE b.role_id = rf.role_id AND b.functionality_id = rf.functionality_id );

DELETE rf FROM roles_functionalities rf
JOIN functionalities f ON f.functionality_id = rf.functionality_id
WHERE f.functionality_name IN ( 'install_shopify_app', 'generate_shopify_app_token' )
  AND rf.role_id <> 1;
