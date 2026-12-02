<?php
/*
 * Prepared but undelivered orders (appstv_crm 1.0.50)
 *
 * An order prepared for delivery stays in prepare_delivery_order for the day it was prepared. After that day
 * (Singapore time) the nightly job takes it out of the list, writes "prepared_undelivered" to its status history
 * and sets that status on the order if it is still "prepared".
 *
 * Run by: php cron/appstv_orders.php release-prepared   (command line only, no token)
 * Before 1.0.50 the job called the web service with a saved app token in the web address; that token expired in
 * February 2025, so the job had not run since.
 */

define( 'APPSTV_ORDERS_TIMEZONE', 'Asia/Singapore' );         // Business day boundary

/**
 * @description Singapore calendar date (Y-m-d) of an ISO 8601 date-time, or of now
 * @param {string|null} $iso - ISO 8601 date-time; null = now
 * @returns {string|null} Y-m-d, null when the value can't be read
 */
function appstv_orders_local_date( $iso = null ){
    try{
        $dt = ( $iso === null ) ? new DateTime( 'now' ) : new DateTime( (string) $iso );
    }
    catch( Exception $e ){
        return null;
    }
    $dt->setTimezone( new DateTimeZone( APPSTV_ORDERS_TIMEZONE ) );
    return $dt->format( 'Y-m-d' );
}

/**
 * @description Releases the orders prepared before today (Singapore time) and logs the run in cron_logs
 * @param {string|null} $now_iso - "Now" as ISO 8601 (tests); null = the real time
 * @returns {array} [ 'status' => success|error, 'released' => int, 'result' => text ]
 */
function appstv_release_prepared_undelivered_orders( $now_iso = null ){
    $executed_at = ( $now_iso === null ) ? create_iso_8601_datetime() : (string) $now_iso;
    $today       = appstv_orders_local_date( $executed_at );
    $log         = array(
        'functionality_name' => 'delete_prepared_but_undelivered_orders',     // Same name as before, so the history continues
        'executed_at'        => $executed_at
    );

    $result_set = selectQuery( "SELECT order_id, created_at FROM prepare_delivery_order" );
    if( $today === null || $result_set === false ){
        $log[ 'status' ] = GENERAL_ERROR_MESSAGE;
        $log[ 'result' ] = 'Could not read the prepared orders';
        CRON::log( $log );
        return array( 'status' => GENERAL_ERROR_MESSAGE, 'released' => 0, 'result' => $log[ 'result' ] );
    }

    $lines    = array();
    $released = 0;
    while( ( $row = mysqli_fetch_assoc( $result_set ) ) !== NULL ){
        $created = appstv_orders_local_date( $row[ 'created_at' ] );
        if( $created !== null && $created >= $today ){
            continue;                                              // Prepared today: still due for delivery
        }
        $order_id   = $row[ 'order_id' ];
        $e_order_id = escape_string( $order_id );

        if( deleteQuery( "DELETE FROM prepare_delivery_order WHERE order_id='$e_order_id'" ) > 0 ){
            $lines[] = "Order ID $order_id has been deleted from prepare_delivery_order table !";
        }
        else{
            $lines[] = "Order ID $order_id has not been deleted from prepare_delivery_order table !";
            continue;                                              // Another run took it; don't write its history twice
        }
        $released++;

        OrderStatusHistory::addToOrderStatusHistory( $order_id, 'CRON', Order::ORDER_STATUS_PREPARED_UNDELIVERED );

        $sql = "UPDATE orders SET order_status='" . Order::ORDER_STATUS_PREPARED_UNDELIVERED . "' "
             . "WHERE (order_id='$e_order_id') AND (order_status='" . Order::ORDER_STATUS_PREPARED . "')";
        if( updateQuery( $sql ) > 0 ){
            $lines[] = "Order ID $order_id status has been changed to 'prepared_undelivered' in orders table !";
        }
        else{
            $lines[] = "Order ID $order_id status has not been changed to 'prepared_undelivered' in orders table !";
        }
    }

    $log[ 'status' ] = GENERAL_SUCCESS_MESSAGE;
    $log[ 'result' ] = ( $released === 0 && count( $lines ) === 0 )
        ? 'No orders have been left undelivered after being prepared !'
        : implode( " \n", $lines ) . " \nCRON executed successfully !";
    CRON::log( $log );
    return array( 'status' => GENERAL_SUCCESS_MESSAGE, 'released' => $released, 'result' => $log[ 'result' ] );
}
