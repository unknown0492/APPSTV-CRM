<?php
/**
 * Shopify sends the browser back here after the owner approves the app (1.0.48). This exact address must be the only
 * allowed redirect URL in the Shopify app settings. It has no query string or token of ours.
 *
 * It only runs generate_shopify_app_token through webservice.php, so the usual sign-in cookie check and the permission
 * check both apply. Shopify's own parameters stay in $_GET for the signature check.
 */
header( 'Cache-Control: no-store' );
header( 'Referrer-Policy: no-referrer' );

// Only this action, and the sign-in token only from the cookie: nothing from the address can choose the action or the user
$_REQUEST = array( 'what_do_you_want' => 'generate_shopify_app_token' );
$_POST = array();

require __DIR__ . '/webservice.php';
