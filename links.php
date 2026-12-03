<?php
/*
 * links.php - opens a private link: links.php?code=<code> (made by generatePrivateLink(), e.g. the export downloads on the
 * Functionalities, Pages and Plugins pages).
 *
 * 1.0.23 (security): the code was put into the SQL query as it came, so anyone could change the query and make this page read
 * any file the web server can read (readfile() of the stored "real link") or fetch any address from the server. Now:
 *   - the code must look like a code and is escaped;
 *   - a file link is read only from data/exports/ on this server's disk (never over HTTP, never another folder);
 *   - a page link only sends the browser to an address on this website;
 *   - a single-use link works once;
 *   - every failure gets the same plain "not found" answer (404), so nothing is revealed.
 */
define( 'SCODEZY_NO_SESSION', true );                           // No PHP session needed here
require './load-all.php';

/**
 * @description Ends with a plain 404 (or another status) and a short message
 * @param {int} $status - HTTP status
 * @param {string} $message
 * @returns {void} never returns
 */
function scodezyPrivateLinkStop( $status = 404, $message = 'This link is not valid or has expired.' ){
    http_response_code( $status );
    header( 'Content-Type: text/plain; charset=utf-8' );
    header( 'Cache-Control: no-store' );
    header( 'X-Content-Type-Options: nosniff' );
    exit( $message );
}

// Codes are 48 hex characters (1.0.23) or the older base64 ones; a "+" may arrive as a space
$code = str_replace( ' ', '+', isset( $_GET[ 'code' ] ) ? (string) $_GET[ 'code' ] : '' );
if( !preg_match( '#^[A-Za-z0-9+/=]{16,100}$#', $code ) ){
    scodezyPrivateLinkStop();
}

$result_set = selectQuery( "SELECT * FROM private_links WHERE code = '" . escape_string( $code ) . "' LIMIT 1" );
$val = $result_set ? mysqli_fetch_object( $result_set ) : null;
if( !$val ){
    scodezyPrivateLinkStop();
}
if( (string) $val->single_use === '1' && (string) $val->is_used === '1' ){
    scodezyPrivateLinkStop( 410, 'This link has already been used.' );
}

if( $val->type === 'file' ){
    $path = scodezyPrivateLinkLocalFile( (string) $val->real_link );
    if( $path === '' ){
        scodezyPrivateLinkStop();
    }
    $mime = ( $val->mime_type === 'auto' || $val->mime_type === '' ) ? (string) @mime_content_type( $path ) : (string) $val->mime_type;
    if( !preg_match( '#^[a-z]+/[a-z0-9.+\-]+$#i', $mime ) ){ $mime = 'application/octet-stream'; }
    $name = trim( preg_replace( '/[^A-Za-z0-9._\-]+/', '_', basename( (string) $val->name ) ), '._' );
    if( $name === '' ){ $name = 'download'; }

    setPrivateLinkAsUsed( $code );
    header( 'Content-Type: ' . $mime );
    header( 'Content-Disposition: attachment; filename="' . $name . '"' );
    header( 'Content-Length: ' . filesize( $path ) );
    header( 'Cache-Control: no-store' );
    header( 'X-Content-Type-Options: nosniff' );
    readfile( $path );
    exit;
}

// A page: only an address on this website
$target = scodezyPrivateLinkSiteUrl( (string) $val->real_link );
if( $target === '' ){
    scodezyPrivateLinkStop();
}
setPrivateLinkAsUsed( $code );
header( 'Cache-Control: no-store' );
header( 'Location: ' . $target, true, 302 );
exit;
