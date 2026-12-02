<?php
/*
 * Order scheduled jobs (appstv_crm 1.0.50) - command line only, no token, prints nothing when all is well.
 *
 *   php cron/appstv_orders.php release-prepared    daily, just after midnight Singapore time: orders prepared before
 *                                                  today and not delivered go back to "prepared_undelivered"
 *
 * Every run is logged in cron_logs (functionality_name delete_prepared_but_undelivered_orders).
 * Exit code: 0 done, 1 failed (message on stderr), 2 wrong usage.
 */

if( php_sapi_name() !== 'cli' ){
    http_response_code( 404 );
    exit;
}

$root = dirname( __DIR__ );
chdir( $root );
require_once $root . '/load-all.php';

$task = isset( $argv[ 1 ] ) ? $argv[ 1 ] : '';
if( $task === 'release-prepared' ){
    connect();
    $run = appstv_release_prepared_undelivered_orders();
    if( $run[ 'status' ] !== GENERAL_SUCCESS_MESSAGE ){
        fwrite( STDERR, 'release-prepared failed: ' . $run[ 'result' ] . "\n" );
        exit( 1 );
    }
    exit( 0 );
}
fwrite( STDERR, "Usage: php cron/appstv_orders.php release-prepared\n" );
exit( 2 );
