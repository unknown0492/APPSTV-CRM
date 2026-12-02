<?php

//include PLU_PATH . FILE_SEPARATOR . "appstv_crm_apps" . FILE_SEPARATOR . "includes" . FILE_SEPARATOR . "shopify-keys.php";
//include PLU_PATH . FILE_SEPARATOR . "appstv_crm_apps" . FILE_SEPARATOR . "includes" . FILE_SEPARATOR . "shopify-constants.php";

require LIB_PATH . FILE_SEPARATOR . 'ShopifySDK' . FILE_SEPARATOR . "vendor/autoload.php";

/*
 * ---------------------------------------------------------------------------------------------------------------------
 * Safe Shopify install (1.0.48)
 *
 * 1. A signed-in user with the install_shopify_app permission opens
 *    webservice.php?what_do_you_want=install_shopify_app. A one-time "state" value is made (only its hash is saved, in
 *    user_meta, for 10 minutes) and the browser goes to Shopify to approve the app for the store in the settings.
 * 2. Shopify sends the browser back to shopify-callback.php: a fixed address, with no query string and no token of ours.
 *    That page runs generate_shopify_app_token through webservice.php, so the same signed-in user (sign-in cookie) is
 *    needed again, with the generate_shopify_app_token permission.
 * 3. Before the client secret is ever sent: the state is used up (once only), and Shopify's signature (HMAC), the exact
 *    store and the timestamp are checked. Shopify's answer is checked too, and only a valid token with every scope we
 *    asked for is saved. If anything fails, the working token is kept.
 * App tokens can't do either step. Tokens, codes and full addresses are never shown or logged.
 * ---------------------------------------------------------------------------------------------------------------------
 */
define( 'SHOPIFY_INSTALL_CALLBACK_URL', 'https://myappstv.com/shopify-callback.php' );     // Must be the only allowed redirect URL in the Shopify app settings
define( 'SHOPIFY_INSTALL_STATE_KEY', '_shopify_install_state' );                           // user_meta key: "<sha256 of state>|<expiry in ms>"
define( 'SHOPIFY_INSTALL_STATE_LIFETIME', 10 * 60 * 1000 );                                 // 10 minutes
define( 'SHOPIFY_INSTALL_MAX_AGE', 10 * 60 );                                               // Shopify's timestamp: at most 10 minutes old (seconds)
define( 'SHOPIFY_INSTALL_SCOPES', 'read_orders,write_orders,read_products,read_customers,write_inventory,read_locations,read_assigned_fulfillment_orders,write_assigned_fulfillment_orders,read_fulfillments,write_fulfillments,read_merchant_managed_fulfillment_orders,write_merchant_managed_fulfillment_orders,read_third_party_fulfillment_orders,write_third_party_fulfillment_orders' );

/**
 * Step 1: send the signed-in user to Shopify to approve the app (1.0.48)
 */
function install_shopify_app(){
    global $store_url, $client_id;
    shopifyInstallNoCacheHeaders();
    checkAuthorizationForFunction( __FUNCTION__ );

    $user_id = shopifyInstallSignedInUserId();
    if( $user_id === NULL ){
        shopifyInstallRefuse( __FUNCTION__, 403, "Please sign in as a user to install the Shopify app" );
        return;
    }
    $shop = strtolower( trim( (string) $store_url ) );
    if( !shopifyInstallShopIsValid( $shop, $shop ) || !is_string( $client_id ) || $client_id === '' ){
        shopifyInstallRefuse( __FUNCTION__, 500, "The Shopify store settings are missing" );
        return;
    }

    $state = shopifyInstallCreateState( $user_id );
    if( $state === NULL ){
        shopifyInstallRefuse( __FUNCTION__, 500, "The install could not be started. Please try again" );
        return;
    }

    $install_url = "https://" . $shop . "/admin/oauth/authorize?" . http_build_query( array(
        'client_id'    => $client_id,
        'scope'        => SHOPIFY_INSTALL_SCOPES,
        'redirect_uri' => SHOPIFY_INSTALL_CALLBACK_URL,
        'state'        => $state
    ), '', '&', PHP_QUERY_RFC3986 );

    header( "Location: " . $install_url, true, 302 );
}

/**
 * Step 2: Shopify sent the browser back to shopify-callback.php. Checks everything, then gets and saves the token (1.0.48)
 */
function generate_shopify_app_token(){
    global $store_name, $store_url, $client_id, $client_secret;
    shopifyInstallNoCacheHeaders();
    checkAuthorizationForFunction( __FUNCTION__ );

    $user_id = shopifyInstallSignedInUserId();
    if( $user_id === NULL ){
        shopifyInstallRefuse( __FUNCTION__, 403, "Please sign in as a user to install the Shopify app" );
        return;
    }
    if( ( $_SERVER[ 'REQUEST_METHOD' ] ?? '' ) !== 'GET' ){
        shopifyInstallRefuse( __FUNCTION__, 405, "This request is NOT from Shopify!" );
        return;
    }

    $result = shopifyInstallComplete( $_GET, $user_id, array(
        'shop'          => strtolower( trim( (string) $store_url ) ),
        'store_name'    => (string) $store_name,
        'client_id'     => (string) $client_id,
        'client_secret' => (string) $client_secret
    ) );

    if( $result !== 'ok' ){
        shopifyInstallRefuse( __FUNCTION__, $result === 'exchange' || $result === 'save' ? 502 : 403, shopifyInstallMessage( $result ) );
        return;
    }
    send_json_mime_type_header();
    echo createJSONMessage( GENERAL_SUCCESS_MESSAGE, __FUNCTION__, shopifyInstallMessage( $result ) );
}

/**
 * The whole return step, without the HTTP parts, so it can be tested with a made-up Shopify answer.
 * Returns 'ok' or the reason it stopped: state, params, hmac, shop, timestamp, exchange, scope, save
 *
 * @param array $get         The query parameters Shopify sent
 * @param string $user_id    The signed-in user
 * @param array $settings    shop, store_name, client_id, client_secret
 * @param callable|null $http Only for tests: replaces the request to Shopify. Gets (url, fields), returns array( status, body )
 */
function shopifyInstallComplete( $get, $user_id, $settings, $http = NULL ){
    // 1. The one-time state is used up first, whatever happens next
    $state = ( isset( $get[ 'state' ] ) && is_string( $get[ 'state' ] ) ) ? $get[ 'state' ] : '';
    if( !shopifyInstallUseState( $user_id, $state ) ){
        return 'state';
    }

    // 2. Plain strings only, and the parameters Shopify always sends
    foreach( $get as $k => $v ){
        if( !is_string( $k ) || !is_string( $v ) ){
            return 'params';
        }
    }
    foreach( array( 'code', 'hmac', 'shop', 'timestamp' ) as $k ){
        if( !isset( $get[ $k ] ) || $get[ $k ] === '' ){
            return 'params';
        }
    }

    // 3. Shopify's signature, then the exact store, then the time
    if( $settings[ 'client_secret' ] === '' || !shopifyInstallHmacIsValid( $get, $settings[ 'client_secret' ] ) ){
        return 'hmac';
    }
    if( !shopifyInstallShopIsValid( $get[ 'shop' ], $settings[ 'shop' ] ) ){
        return 'shop';
    }
    if( !preg_match( '/^[0-9]{1,12}$/D', $get[ 'timestamp' ] ) ){
        return 'timestamp';
    }
    $age = time() - intval( $get[ 'timestamp' ] );
    if( $age > SHOPIFY_INSTALL_MAX_AGE || $age < -60 ){
        return 'timestamp';
    }
    if( !preg_match( '/^[A-Za-z0-9_\-]{1,255}$/D', $get[ 'code' ] ) ){
        return 'params';
    }

    // 4. Only now is the client secret sent, to the checked store
    $answer = shopifyInstallExchangeCode( $settings[ 'shop' ], $get[ 'code' ], $settings[ 'client_id' ], $settings[ 'client_secret' ], $http );
    if( $answer === NULL ){
        return 'exchange';
    }
    if( !shopifyInstallScopesAreEnough( $answer[ 'scope' ], SHOPIFY_INSTALL_SCOPES ) ){
        return 'scope';
    }

    // 5. Save, then read it back. The old token stays if anything fails
    $key   = "_shopify_store_" . $settings[ 'store_name' ] . "_access_token";
    $token = $answer[ 'access_token' ];
    setConfigurationValue( escape_string( $key ), escape_string( $token ) );
    if( getConfigurationValue( escape_string( $key ) ) !== $token ){
        return 'save';
    }
    return 'ok';
}

/** The answer shown to the user for each result. Never contains a token, code or address */
function shopifyInstallMessage( $result ){
    $messages = array(
        'ok'        => "Shopify is connected. The new access token has been saved.",
        'state'     => "This install link has expired or was already used. Please start the install again.",
        'params'    => "This request is NOT from Shopify!",
        'hmac'      => "This request is NOT from Shopify!",
        'shop'      => "This request is NOT from Shopify!",
        'timestamp' => "This install link has expired. Please start the install again.",
        'exchange'  => "Shopify did not give a valid access token. The saved connection was not changed.",
        'scope'     => "Shopify did not grant every permission the app needs. The saved connection was not changed.",
        'save'      => "The new access token could not be saved. The saved connection was not changed."
    );
    return $messages[ $result ] ?? "The install failed. The saved connection was not changed.";
}

/** Headers for both steps: never cached, never sent as a referrer */
function shopifyInstallNoCacheHeaders(){
    if( !headers_sent() ){
        header( 'Cache-Control: no-store' );
        header( 'Referrer-Policy: no-referrer' );
    }
}

function shopifyInstallRefuse( $function_name, $status, $message ){
    http_response_code( $status );
    send_json_mime_type_header();
    echo createJSONMessage( GENERAL_ERROR_MESSAGE, $function_name, $message );
}

/** The signed-in user's ID from the (already checked) access token. NULL for app tokens or anything else */
function shopifyInstallSignedInUserId(){
    global $globalAccessToken;
    $payload = getJWTPayload( (string) $globalAccessToken );
    if( !is_array( $payload ) || isset( $payload[ 'app_id' ] ) ){
        return NULL;
    }
    $user_id = $payload[ SESSION_USER_ID ] ?? NULL;
    return ( is_string( $user_id ) && $user_id !== '' ) ? $user_id : NULL;
}

/** Store name format from Shopify's documentation, and exactly the store in the settings */
function shopifyInstallShopIsValid( $shop, $expected_shop ){
    return is_string( $shop ) && $shop !== ''
        && preg_match( '/^[a-zA-Z0-9][a-zA-Z0-9\-]*\.myshopify\.com$/D', $shop ) === 1
        && hash_equals( strtolower( (string) $expected_shop ), $shop );
}

/**
 * Shopify's OAuth signature: every parameter except hmac (and the old "signature"), sorted, joined as key=value with &,
 * using the decoded values, then HMAC-SHA256 in hex with the client secret
 */
function shopifyInstallHmacIsValid( $get, $client_secret ){
    if( !isset( $get[ 'hmac' ] ) || !is_string( $get[ 'hmac' ] ) || !preg_match( '/^[a-f0-9]{64}$/D', $get[ 'hmac' ] ) ){
        return false;
    }
    $params = $get;
    unset( $params[ 'hmac' ], $params[ 'signature' ] );
    ksort( $params, SORT_STRING );
    $pairs = array();
    foreach( $params as $k => $v ){
        $k = str_replace( array( '%', '&', '=' ), array( '%25', '%26', '%3D' ), (string) $k );
        $v = str_replace( array( '%', '&' ), array( '%25', '%26' ), (string) $v );
        $pairs[] = $k . '=' . $v;
    }
    $computed = hash_hmac( 'sha256', implode( '&', $pairs ), $client_secret );
    return hash_equals( $computed, $get[ 'hmac' ] );
}

/** Makes the one-time state for this user. Only its hash is saved. Returns the state, or NULL */
function shopifyInstallCreateState( $user_id ){
    $state = bin2hex( random_bytes( 32 ) );
    $value = hash( 'sha256', $state ) . '|' . ( currentTimeMilliseconds() + SHOPIFY_INSTALL_STATE_LIFETIME );
    $e_user_id = escape_string( $user_id );
    deleteQuery( "DELETE FROM user_meta WHERE (user_id='$e_user_id') AND (umeta_key='" . SHOPIFY_INSTALL_STATE_KEY . "')" );
    insertQuery( "INSERT INTO user_meta( `user_id`, `umeta_key`, `umeta_value` ) VALUES( '$e_user_id', '" . SHOPIFY_INSTALL_STATE_KEY . "', '$value' )" );
    return getUserMetaValue( $user_id, SHOPIFY_INSTALL_STATE_KEY ) === $value ? $state : NULL;
}

/**
 * Uses up this user's state: it is deleted in one step, so two requests can't both use it. Then it must match and not
 * be expired. Returns true only if it was valid
 */
function shopifyInstallUseState( $user_id, $state ){
    global $con;
    connect();
    $e_user_id = escape_string( $user_id );
    $rs = selectQuery( "SELECT umeta_value FROM user_meta WHERE (user_id='$e_user_id') AND (umeta_key='" . SHOPIFY_INSTALL_STATE_KEY . "')" );
    if( $rs === NULL || mysqli_num_rows( $rs ) !== 1 ){
        deleteQuery( "DELETE FROM user_meta WHERE (user_id='$e_user_id') AND (umeta_key='" . SHOPIFY_INSTALL_STATE_KEY . "')" );
        return false;
    }
    $saved = (string) mysqli_fetch_object( $rs )->umeta_value;
    mysqli_query( $con, "DELETE FROM user_meta WHERE (user_id='$e_user_id') AND (umeta_key='" . SHOPIFY_INSTALL_STATE_KEY . "') AND (umeta_value='" . escape_string( $saved ) . "')" );
    if( mysqli_affected_rows( $con ) !== 1 ){
        return false;           // Another request used it first
    }
    $parts = explode( '|', $saved );
    if( count( $parts ) !== 2 || !is_string( $state ) || !preg_match( '/^[a-f0-9]{64}$/D', $state ) ){
        return false;
    }
    return hash_equals( $parts[ 0 ], hash( 'sha256', $state ) ) && currentTimeMilliseconds() <= intval( $parts[ 1 ] );
}

/**
 * Exchanges the code for the store's access token. HTTPS only, certificate checked, no redirects, timeouts.
 * Returns array( access_token, scope ) or NULL
 */
function shopifyInstallExchangeCode( $shop, $code, $client_id, $client_secret, $http = NULL ){
    $url    = "https://" . $shop . "/admin/oauth/access_token";
    $fields = array( 'client_id' => $client_id, 'client_secret' => $client_secret, 'code' => $code );
    if( $http !== NULL ){
        list( $status, $body ) = $http( $url, $fields );
    }
    else{
        $ch = curl_init( $url );
        curl_setopt_array( $ch, array(
            CURLOPT_POST            => true,
            CURLOPT_POSTFIELDS      => http_build_query( $fields ),
            CURLOPT_RETURNTRANSFER  => true,
            CURLOPT_FOLLOWLOCATION  => false,
            CURLOPT_SSL_VERIFYPEER  => true,
            CURLOPT_SSL_VERIFYHOST  => 2,
            CURLOPT_CONNECTTIMEOUT  => 10,
            CURLOPT_TIMEOUT         => 20,
            CURLOPT_PROTOCOLS       => CURLPROTO_HTTPS,
            CURLOPT_HTTPHEADER      => array( 'Accept: application/json' )
        ) );
        $body   = curl_exec( $ch );
        $status = curl_getinfo( $ch, CURLINFO_RESPONSE_CODE );
    }
    if( intval( $status ) !== 200 || !is_string( $body ) ){
        return NULL;
    }
    $json = json_decode( $body, true );
    if( !is_array( $json ) || !isset( $json[ 'access_token' ], $json[ 'scope' ] ) || !is_string( $json[ 'access_token' ] ) || !is_string( $json[ 'scope' ] ) ){
        return NULL;
    }
    if( !preg_match( '/^[A-Za-z0-9_\-]{20,255}$/D', $json[ 'access_token' ] ) ){
        return NULL;
    }
    return array( 'access_token' => $json[ 'access_token' ], 'scope' => $json[ 'scope' ] );
}

/** Every scope we asked for was granted. A write_ scope includes the matching read_ scope */
function shopifyInstallScopesAreEnough( $granted, $requested ){
    $have = array_filter( array_map( 'trim', explode( ',', (string) $granted ) ) );
    foreach( explode( ',', $requested ) as $scope ){
        if( in_array( $scope, $have, true ) ){
            continue;
        }
        if( strpos( $scope, 'read_' ) === 0 && in_array( 'write_' . substr( $scope, 5 ), $have, true ) ){
            continue;
        }
        return false;
    }
    return true;
}

/**
 * Perform a cURL POST request to Shopify REST API
 * 
 * @global type $store_name
 * @param type $params Array containing 'headers', 'api_url' and 'url_params' as the keys to be used as parameters in the function
 * @return mixed The script exists after echoing JSONMessage during errors. Returns output from Shopify REST API when the cURL Request is successful
 */
function shopifyPerformCurlRequest( $params ){
    global $store_name;
    
    if( !isset( $params[ 'headers' ] )){
        
        // Retrieve the shopify_access_token from the DB
        $shopify_access_token = getConfigurationValue( "_shopify_store_{$store_name}_access_token" );
        if( $shopify_access_token === NULL ){
            echo createJSONMessage( GENERAL_ERROR_MESSAGE, __FUNCTION__, "Please generate the shopify access token using the shopify install url from the shopif app development settings" );
            exit();
        }
        
        $params[ 'headers' ] = array(
            "Accept: application/json",
            "Content-Type: application/json",
            "Connection: keep-alive",
            "X-Shopify-Access-Token: $shopify_access_token"
        );
    }
    
    if( !isset( $params[ 'api_url' ] ) ){
        echo createJSONMessage( GENERAL_ERROR_MESSAGE, __FUNCTION__, "Shoppify API URL is missing" );
        exit();
    }
    
    $ch = curl_init();
    curl_setopt( $ch, CURLOPT_HTTPHEADER, $params[ 'headers' ] );
    curl_setopt( $ch, CURLOPT_URL, $params[ 'api_url' ] );
    
    if( isset( $params[ 'method' ] ) ){
        curl_setopt( $ch, CURLOPT_POST, true );
    }
    
    if( isset( $params[ 'custom_request' ] ) ){
        curl_setopt( $ch, CURLOPT_CUSTOMREQUEST, $params[ 'custom_request' ] );
    }
    
    if( isset( $params[ 'url_params' ] ) ){
        curl_setopt( $ch, CURLOPT_POSTFIELDS, $params[ 'url_params' ] );
    }
    //curl_setopt( $ch, CURLOPT_CUSTOMREQUEST, "POST" );
    curl_setopt( $ch, CURLOPT_RETURNTRANSFER, true);
    
    $output = curl_exec( $ch );
    
    
    /*
    $output_arr = json_decode( $output, true );
    if( $output_arr === NULL ){
        //echo createJSONMessage( GENERAL_ERROR_MESSAGE, __FUNCTION__, "Failed to receive content from the Shopify REST API " );
        //exit();
        return ""; 
    }*/
    
    return $output;
}

?>