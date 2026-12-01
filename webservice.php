<?php
    // A PHP session only when it can be used (1.0.12, from gen3 1.0.54): a signed-in browser sends the session cookie,
    // and signing in (login / scodezy_login) creates it. Apps and devices call without the cookie.
    if( !defined( 'SCODEZY_NO_SESSION' ) && !isset( $_COOKIE[ session_name() ] )
            && !in_array( @$_REQUEST[ 'what_do_you_want' ], array( 'login', 'scodezy_login' ), true ) ){
        define( 'SCODEZY_NO_SESSION', true );
    }
    require './load-all.php';
    //print_r( $_REQUEST );
    //display_php_errors();
    
    @$what_do_you_want = $_REQUEST[ 'what_do_you_want' ];
    // print_r( $_SESSION );
    // For command Line Input for webservice
    if( ( $what_do_you_want == "" ) || ( $what_do_you_want == NULL ) ){
        $what_do_you_want = @$argv[ 1 ];
    }
    // Do the Logging function here

    /*
     * Funcitons Performed By Webservice
     *
     */
    $webservice_fns = array();
    $special_fns = array();
    $sql = "SELECT functionality_name FROM functionalities";
    $result_set = selectQuery( $sql );
    while( ( $val = mysqli_fetch_object( $result_set ) ) != NULL ){
        array_push( $webservice_fns, $val->functionality_name );
    }
    array_push( $webservice_fns, "login" );
    array_push( $webservice_fns, "scodezy_login" );
    array_push( $webservice_fns, "logout" );
    array_push( $webservice_fns, "get_all_validation_constants" );
    array_push( $webservice_fns, "scodezy_validate_user_session" );
    array_push( $webservice_fns, "scodezy_extend_session" );
    array_push( $webservice_fns, "scodezy_sign_out" );
    array_push( $webservice_fns, "scodezy_get_new_access_token" );
    array_push( $webservice_fns, "scodezy_verify_self_email_update" );
    array_push( $webservice_fns, "scodezy_forgot_password" );                  // Public: Forgot Password page (1.0.8)
    array_push( $webservice_fns, "scodezy_update_password_on_reset_page" );    // Public: Password Reset page (1.0.8)
    array_push( $webservice_fns, "scodezy_authenticate_app" );
    array_push( $webservice_fns, "install_shopify_app" );
    array_push( $webservice_fns, "shopify_webhook_response" );
    array_push( $webservice_fns, "refresh_tokens_before_they_expire_quickbooks" );
    //array_push( $webservice_fns, "generate_shopify_app_token" );
    
    array_push( $special_fns, "login" );
    array_push( $special_fns, "scodezy_login" );
    array_push( $special_fns, "logout" );
    array_push( $special_fns, "get_all_validation_constants" );
    array_push( $special_fns, "scodezy_validate_user_session" );
    array_push( $special_fns, "scodezy_extend_session" );
    array_push( $special_fns, "scodezy_sign_out" );
    array_push( $special_fns, "scodezy_get_new_access_token" );
    array_push( $special_fns, "scodezy_verify_self_email_update" );
    array_push( $special_fns, "scodezy_forgot_password" );                     // No sign-in needed (1.0.8)
    array_push( $special_fns, "scodezy_update_password_on_reset_page" );       // No sign-in needed (1.0.8)
    array_push( $special_fns, "scodezy_authenticate_app" );
    array_push( $special_fns, "install_shopify_app" );
    array_push( $special_fns, "shopify_webhook_response" );
    array_push( $special_fns, "refresh_tokens_before_they_expire_quickbooks" );
    //array_push( $special_fns, "generate_shopify_app_token" );

    $pluginsDirPath = PLU_PATH . "/";
    $pluginsDirectory = scandir( $pluginsDirPath );
    $includedDirectories = array( "webservice" );
    for( $i = 0 ; $i < count( $pluginsDirectory ) ; $i++ ){
        if( ($pluginsDirectory[ $i ] == "..") || ($pluginsDirectory[ $i ] == ".") ){
            continue;
        }

        if( is_dir( $pluginsDirPath . $pluginsDirectory[ $i ] ) ){
            $pluginsDirContent = scandir( $pluginsDirPath . $pluginsDirectory[ $i ] );        
            foreach ( $includedDirectories as $dirToInclude ) {
                if( in_array( $dirToInclude, $pluginsDirContent ) ){
                    $dirPath = $pluginsDirPath . $pluginsDirectory[ $i ] . FILE_SEPARATOR . $dirToInclude . FILE_SEPARATOR;
                    //echo $dirPath . "\n<br />";
                    if( is_dir( $dirPath ) ){
                        $phpFiles = scandir( $dirPath );
                        for( $j = 0 ; $j < count( $phpFiles ) ; $j++ ){
                            $path = $dirPath . $phpFiles[ $j ];
                            if( is_dir( $path ) || str_ends_with( $path, "backup" ) ){
                                continue;
                            }
                            include_once $dirPath . $phpFiles[ $j ];
                        }
                    }
                }
            }
        }
    }
    
    // Fetch Tokens into 2 global unique variables to be used across the entire webservice.php files
    $globalAccessToken  = NULL;
    $globalRefreshToken = NULL;
    if( isset( $_COOKIE[ TOKEN_NAME ] ) ){
        $globalAccessToken = $_COOKIE[ TOKEN_NAME ];
    }
    // Not from the URL or form data (1.0.12): addresses end up in server logs and browser history
    else if( isset( $_SERVER[ "HTTP_" . strtoupper( TOKEN_NAME ) ] ) ){
        // Apps send the token as a request header (as in gen3 / eslink)
        $globalAccessToken = $_SERVER[ "HTTP_" . strtoupper( TOKEN_NAME ) ];
    }
    if( isset( $_COOKIE[ REFRESH_TOKEN_NAME ] ) ){
        $globalRefreshToken = $_COOKIE[ REFRESH_TOKEN_NAME ];
    }

    else if( isset( $_SERVER[ "HTTP_" . strtoupper( REFRESH_TOKEN_NAME ) ] ) ){
        $globalRefreshToken = $_SERVER[ "HTTP_" . strtoupper( REFRESH_TOKEN_NAME ) ];
    }
    

    // Skip Token checking for the following API calls
    //print_r( $special_fns );
    if( !in_array( $what_do_you_want, $special_fns ) ){
        // Check Tokens Here
        //if( !isset( $_COOKIE[ TOKEN_NAME ] ) ){
        if( $globalAccessToken === NULL ){
            echo createJSONMessage( GENERAL_ERROR_MESSAGE, "webservice", "You are not allowed to use the API !!" );
            return;
        }
        //$jwt = $_COOKIE[ TOKEN_NAME ];
        if( !isValidJWT( $globalAccessToken ) ){
            echo createJSONMessage( GENERAL_ERROR_MESSAGE, "webservice", "Your access token is either expired or invalid !" );
            return;
        }
        if( isAccessTokenExpired( $globalAccessToken ) ){
            echo createJSONMessage( GENERAL_TOKEN_MESSAGE, "webservice", "Your access token has been expired !" );
            return;
        }
    }

    //print_r( $_REQUEST );
    if( ( $what_do_you_want == '' ) || ( $what_do_you_want == NULL ) ){
        echo createJSONMessage( GENERAL_ERROR_MESSAGE, "webservice", "Webservice does not perform such an action, Sorry !!" );
    }
    else if( in_array( $what_do_you_want, $webservice_fns ) && isWebserviceFunction( $what_do_you_want ) ){
        // Optional check (1.0.12): a project can define scodezyBeforeAction( $action, $is_public ) in a plugin's includes
        // folder, e.g. to check property access. It returns true to allow the action, or a message to refuse it.
        // Anything else is refused too. Without this function nothing changes.
        $before_action = function_exists( 'scodezyBeforeAction' )
                       ? scodezyBeforeAction( $what_do_you_want, in_array( $what_do_you_want, $special_fns ) ) : true;
        if( $before_action === true ){
            $what_do_you_want();
        }
        else{
            echo createJSONMessage( GENERAL_ERROR_MESSAGE, $what_do_you_want,
                                    is_string( $before_action ) && $before_action !== '' ? $before_action : "You don't have access to this action" );
        }
    }
    else{
        echo createJSONMessage( GENERAL_ERROR_MESSAGE, "webservice", "Webservice does not perform such an action, Sorry !!" );
    }
	
    
    /**
     * @description Whether a requested name may be run as a webservice action: it must be a PHP function written
     *              in this file or in a plugin's webservice folder. Stops a name added to the functionalities table
     *              (e.g. phpinfo) from running a built-in or library function (1.0.1).
     * @param string $function_name - The requested what_do_you_want
     * @returns bool true if it is a webservice function
     */
    function isWebserviceFunction( $function_name ){
        if( !function_exists( $function_name ) ){
            return false;
        }

        $reflection = new ReflectionFunction( $function_name );
        if( !$reflection->isUserDefined() ){
            return false;
        }

        $file           = str_replace( '\\', '/', realpath( $reflection->getFileName() ) );    // File the function is written in
        $this_file      = str_replace( '\\', '/', realpath( __FILE__ ) );                     // webservice.php itself
        $plugins_path   = rtrim( str_replace( '\\', '/', realpath( PLU_PATH ) ), '/' ) . '/';   // Plugins folder

        if( $file === $this_file ){
            return true;
        }
        // Only plugins/<plugin>/webservice/<file>.php - the files loaded at the top of this script
        return ( strpos( $file, $plugins_path ) === 0 )
            && ( preg_match( '#^[^/]+/webservice/[^/]+\.php$#', substr( $file, strlen( $plugins_path ) ) ) === 1 );
    }

    /* 1 */
    function login(){
        $user_id        = $_REQUEST[ 'user_id' ];
        $password       = $_REQUEST[ 'password' ];

        validateEmptyString( $user_id, __FUNCTION__, "User ID is required to sign in !" );
        validateEmptyString( $password, __FUNCTION__, "Password is required to sign in !" );
        
        validate( $user_id, __FUNCTION__, getValidationRegex( "VLDTN_USER_ID" ), "User ID entered is invalid !" );
        validate( $password, __FUNCTION__, getValidationRegex( "VLDTN_PASSWORD" ), "Password entered is invalid !" );
        
        $e_user_id      = escape_string( $user_id );
        $e_password     = escape_string( $password );
        
        $hash_password  = hashPassword( $e_password ); //password_hash( $e_password, PASSWORD_BCRYPT );    // Blowfish

        
        if( mysqli_num_rows( $result_set ) == 0 ){
            echo createJSONMessage( GENERAL_ERROR_MESSAGE, "login", "Invalid username/password" );
            return;
        }
        
        $value = mysqli_fetch_assoc( $result_set );
        if( ( $value[ 'user_id' ] == $e_user_id ) && ( password_verify( $value[ 'password' ], $hash_password ) ) ){
            
            $_SESSION[ SESSION_AUTHORIZATION ] = $value[ "role_id" ];
            $_SESSION[ SESSION_USER_ID ] = $user_id;
            $_SESSION[ 'fname' ] = $value[ 'fname' ];
            $_SESSION[ 'lname' ] = $value[ 'lname' ];
            $_SESSION[ 'nickname' ] = $value[ 'nickname' ];
            $_SESSION[ 'email' ] = $value[ 'email' ];

            // Generate a session token

            //$_SESSION[ SESSION_ROLE_ID ] = $value[ 'role_id' ];
            
            $data = array(
                "adminpanel_url" => WEBSITE_ADMINPANEL_URL,
                "info" => "You have been logged in successfully !"
            );

            echo createJSONMessage( GENERAL_SUCCESS_MESSAGE, __FUNCTION__, $data );
            return;
        }
        else{
            echo createJSONMessage( GENERAL_ERROR_MESSAGE, "login", "Invalid username/password" );
            return;
        }
        
    }
    
    function scodezy_login(){
        $user_id        = @$_REQUEST[ 'user_id' ];
        $password       = @$_REQUEST[ 'password' ];

        validateEmptyString( $user_id, __FUNCTION__, "User ID is required to sign in !" );
        validateEmptyString( $password, __FUNCTION__, "Password is required to sign in !" );
        
        validate( $user_id, __FUNCTION__, getValidationRegex( "VLDTN_USER_ID" ), "User ID entered is invalid !" );
        validate( $password, __FUNCTION__, getValidationRegex( "VLDTN_PASSWORD" ), "Password entered is invalid !" );
        
        $e_user_id      = escape_string( $user_id );
        $e_password     = escape_string( $password );
        
        // Check if the user_id is activated in user_meta table
        $activation_status = getUserMetaValue( $e_user_id, _NEW_ACCOUNT_ACTIVATION_STATUS );
        if( $activation_status !== NULL ){
            if( $activation_status == _NEW_ACCOUNT_ACTIVATION_STATUS_PENDING_ACTIVATION ){
                echo createJSONMessage( GENERAL_ERROR_MESSAGE, __FUNCTION__, "Your account is pending activation. Kindly verify and activate your account by using the verification link sent to your registered Email ID" );
                return;
            }
        }
        
        
        $sql = "Select * from users where user_id='$e_user_id'";
        $result_set = selectQuery( $sql );
        if( mysqli_num_rows( $result_set ) == 0 ){
            echo createJSONMessage( GENERAL_ERROR_MESSAGE, __FUNCTION__, "Invalid username/password !" );
            return;
        }
        
        $value = mysqli_fetch_assoc( $result_set );
        
        if( ( $value[ 'user_id' ] == $e_user_id ) && ( password_verify( $e_password, $value[ 'password' ] ) ) ){
            // Maintenance mode: only roles that may open Website Configuration sign in (1.0.58)
            if( siteMaintenanceOn() && !siteRoleBypassesMaintenance( $value[ 'role_id' ] ) ){
                echo createJSONMessage( GENERAL_ERROR_MESSAGE, __FUNCTION__, "The website is down for maintenance. " . siteMaintenanceMessage() );
                return;
            }
            //sessionRevalidate( true );
            /*
            @session_regenerate_id();
            
            $_SESSION[ SESSION_AUTHORIZATION ] = $value[ "role_id" ];
            $_SESSION[ SESSION_USER_ID ] = $user_id;
            $_SESSION[ SESSION_FIRST_NAME ] = $value[ 'fname' ];
            $_SESSION[ SESSION_LAST_NAME ] = $value[ 'lname' ];
            $_SESSION[ SESSION_ID_GENERATE_TIMESTAMP ] = currentTimeMilliseconds();
            $_SESSION[ 'HTTP_USER_AGENT' ] = $_SERVER[ 'HTTP_USER_AGENT' ];
            $_SESSION[ SESSION_NICK_NAME ] = $value[ 'nickname' ];
            $_SESSION[ SESSION_EMAIL ] = $value[ 'email' ];
             * 
             */
            
            // Generate a session token
            $payload = array(
                SESSION_AUTHORIZATION => $value[ "role_id" ],
                SESSION_USER_ID => $user_id,
                SESSION_FIRST_NAME => $value[ 'fname' ],
                SESSION_LAST_NAME => $value[ 'lname' ],
                SESSION_NICK_NAME => $value[ 'nickname' ],
                SESSION_EMAIL => $value[ 'email' ],
                'HTTP_USER_AGENT' => $_SERVER[ 'HTTP_USER_AGENT' ],
                'iat' => currentTimeMilliseconds(),
                'exp' => TOKEN_EXPIRY_DURATION
            );
            $refresh_payload = array(
                "type" => "user",
                'id' => $user_id,
                'iat' => currentTimeMilliseconds(),
                'exp' => REFRESH_TOKEN_EXPIRY
            );
            $jwt = createStandardJWT( $payload );
            //echo $value[ 'public_key' ];
            $rjwt = createStandardRefreshToken( $value[ 'public_key' ], $refresh_payload );
            scodezySetTokenCookie( $jwt );
            
            // Create a DB entry for app_tokens and refresh_tokens
            $tokenID = storeTokenInDB( $rjwt, REFRESH_TOKEN_EXPIRY, $jwt, 0 );
            if( $tokenID !== FALSE ){
                storeUserIDTokenIDPair( $e_user_id, $tokenID );
            }

            //$_SESSION[ SESSION_ROLE_ID ] = $value[ 'role_id' ];
            
            $data = array(
                "adminpanel_url" => WEBSITE_ADMINPANEL_URL,
                "token_name" => TOKEN_NAME,
                "refresh_token_name" => REFRESH_TOKEN_NAME,
                TOKEN_NAME => $jwt,
                REFRESH_TOKEN_NAME => $rjwt,
                "info" => "You have been signed in successfully !"
            );

            echo createJSONMessage( GENERAL_SUCCESS_MESSAGE, __FUNCTION__, $data );
            return;
        }
        else{
            echo createJSONMessage( GENERAL_ERROR_MESSAGE, __FUNCTION__, "Invalid username/password" );
            return;
        }
        
    }
    
    /**
     * @description Renews a sign-in. Needs the access token cookie (it may have expired) and the refresh token (cookie
     *              or header). Since 1.0.12 both must belong to the same user, an unreadable refresh token is refused,
     *              and the role and names come from the database, not from the old token.
     * @returns {array|null} Data for the answer with the new refresh token. null if refused: the answer is already printed
     */
    function scodezy_get_new_access_token(){
        global $globalRefreshToken;
        $jwt  = isset( $_COOKIE[ TOKEN_NAME ] ) ? (string) $_COOKIE[ TOKEN_NAME ] : '';      // Old access token
        $rjwt = is_string( $globalRefreshToken ) ? trim( $globalRefreshToken ) : '';         // Refresh token

        if( $rjwt === '' ){
            echo createJSONMessage( GENERAL_ERROR_MESSAGE, __FUNCTION__, "Refresh token is required !" );
            return null;
        }

        // Validate the Access Token for its genuineness/checksum
        if( !isValidJWT( $jwt ) ){
            echo createJSONMessage( GENERAL_ERROR_MESSAGE, "webservice", "Access token is invalid !" );
            return null;
        }

        // Only people renew here: app tokens have no user
        $payload = getJWTPayload( $jwt );
        if( !is_array( $payload ) || isset( $payload[ 'app_id' ] ) || empty( $payload[ SESSION_USER_ID ] ) ){
            scodezy_sign_out();
            return null;
        }
        $user_id   = (string) $payload[ SESSION_USER_ID ];
        $e_user_id = escape_string( $user_id );
        $e_rjwt    = escape_string( $rjwt );

        // The refresh token must be stored and belong to this user
        $result_set = selectQuery( "SELECT rt.token_id, rt.is_expired FROM refresh_tokens rt JOIN user_tokens ut ON ut.token_id=rt.token_id "
                                 . "WHERE rt.token='$e_rjwt' AND ut.user_id='$e_user_id' LIMIT 1" );
        $stored     = $result_set ? mysqli_fetch_assoc( $result_set ) : null;
        if( !$stored ){
            scodezy_sign_out();
            return null;
        }

        // A used refresh token was sent again: it may have been stolen, so all of this user's refresh tokens stop working
        if( (string) $stored[ 'is_expired' ] === "1" ){
            updateQuery( "UPDATE refresh_tokens SET is_expired='1' WHERE token_id IN ( SELECT token_id FROM user_tokens WHERE user_id='$e_user_id' )" );
            scodezy_sign_out();
            return null;
        }

        // The user must still exist, and this sign-in must not have been ended by "sign out other devices"
        $result_set = selectQuery( "SELECT user_id, role_id, fname, lname, nickname, email, public_key, private_key FROM users WHERE user_id='$e_user_id' LIMIT 1" );
        $user       = $result_set ? mysqli_fetch_assoc( $result_set ) : null;
        if( !$user || !siteUserTokenStillAllowed( $payload ) ){
            scodezy_sign_out();
            return null;
        }

        // Decrypt the refresh token: signed by this site, made for this user, and not expired
        $decrypted = decryptData( $user[ 'private_key' ], $rjwt );
        $refresh   = ( is_string( $decrypted ) && isValidJWT( $decrypted ) ) ? getJWTPayload( $decrypted ) : null;
        if( !is_array( $refresh ) || ( $refresh[ 'type' ] ?? '' ) !== 'user' || (string) ( $refresh[ 'id' ] ?? '' ) !== (string) $user[ 'user_id' ]
                || isAccessTokenExpired( $decrypted ) ){
            updateQuery( "UPDATE refresh_tokens SET is_expired='1' WHERE token_id='" . intval( $stored[ 'token_id' ] ) . "'" );
            scodezy_sign_out();
            return null;
        }

        // Create new access token and new refresh token
        $now         = currentTimeMilliseconds();
        $new_payload = array(
            SESSION_AUTHORIZATION => $user[ 'role_id' ],
            SESSION_USER_ID => $user[ 'user_id' ],
            SESSION_FIRST_NAME => $user[ 'fname' ],
            SESSION_LAST_NAME => $user[ 'lname' ],
            SESSION_NICK_NAME => $user[ 'nickname' ],
            SESSION_EMAIL => $user[ 'email' ],
            'HTTP_USER_AGENT' => $_SERVER[ 'HTTP_USER_AGENT' ] ?? '',
            'iat' => $now,
            'exp' => TOKEN_EXPIRY_DURATION
        );
        $new_refresh_payload = array(
            "type" => "user",
            'id' => $user[ 'user_id' ],
            'iat' => $now,
            'exp' => REFRESH_TOKEN_EXPIRY
        );
        $new_jwt  = createStandardJWT( $new_payload );
        $new_rjwt = createStandardRefreshToken( $user[ 'public_key' ], $new_refresh_payload );

        // Create a DB entry for app_tokens and refresh_tokens
        $tokenID = storeTokenInDB( $new_rjwt, REFRESH_TOKEN_EXPIRY, $new_jwt, 0 );
        if( $tokenID !== FALSE ){
            storeUserIDTokenIDPair( $e_user_id, $tokenID );
        }

        scodezySetTokenCookie( $new_jwt );

        // The old refresh token can't be used again
        updateQuery( "UPDATE refresh_tokens SET is_expired='1' WHERE token_id='" . intval( $stored[ 'token_id' ] ) . "'" );

        // The access token is only in the cookie, where page scripts can't read it (1.0.12)
        return array(
            "adminpanel_url" => WEBSITE_ADMINPANEL_URL,
            "token_name" => TOKEN_NAME,
            "refresh_token_name" => REFRESH_TOKEN_NAME,
            REFRESH_TOKEN_NAME => $new_rjwt,
            "info" => "Your token has been refreshed !"
        );
    }

    /* 2 */
    function logout(){
        //sessionRevalidate( true );
        @session_destroy();
        @session_start();
        session_regenerate_id();
        //echo "here:";
        //print_r( $_SESSION );
        redirect( PAGE_LOGIN );
    }

    /* 3 */
    function get_all_validation_constants(){
        getAllValidationConstants();
    }
    
    function scodezy_validate_user_session(){
        $data = array(
            "login_url" => "login.php",
            "session_status" => "1",
            "info" => "Session is active"
        );
        
        // If the user has been signed out in another tab, then no choice, we have to forcefully sign them out
        if( !isLoggedIn() ){
            $data[ 'session_status' ] = "0";
            $data[ 'info' ] = "Your session has been timed out. Kindly sign in again to continue using the system";
            echo createJSONMessage( GENERAL_SUCCESS_MESSAGE, __FUNCTION__, $data );
            return;
        }
        
        // Check if less than 180 seconds are remaining for logout
        $jwt = $_COOKIE[ TOKEN_NAME ];
        $jwtData = getJWTPayload( $jwt );
        $iat = $jwtData[ 'iat' ];
        $exp = $jwtData[ 'exp' ];
        $currentMillis = currentTimeMilliseconds();
        $expires_at = $iat + $exp;
        
        $difference = $expires_at - $currentMillis;
        if( $difference <= 180000 ){
            $data[ 'session_status' ] = "1";
            //$data[ 'info' ] = "Your session is going to expire soon. Do you want to continue to use the system ? " . ($check_millis/1000) . " - " . ($difference/1000);
            $data[ 'info' ] = "Your session is going to expire in <b></b>. Do you want to continue to use the system ? ";
            $data[ 'remaining_time' ] = $difference;
            echo createJSONMessage( GENERAL_SUCCESS_MESSAGE, __FUNCTION__, $data );
            return;
        }
        
        $data[ 'session_status' ] = "2";
        $data[ 'info' ] = "Your session is active $difference";

        echo createJSONMessage( GENERAL_SUCCESS_MESSAGE, __FUNCTION__, $data );
    }
    
    
    function scodezy_validate_user_session1(){
        $data = array(
            "login_url" => "login.php",
            "session_status" => "1",
            "info" => "Session is active"
        );
        
        // If the user has been signed out in another tab, then no choice, we have to forcefully sign them out
        if( !isLoggedIn() ){
            $data[ 'session_status' ] = "0";
            $data[ 'info' ] = "Your session has been timed out. Kindly sign in again to continue using the system";
            echo createJSONMessage( GENERAL_SUCCESS_MESSAGE, __FUNCTION__, $data );
            return;
        }
        
        // Check if Auto-Logout timeout is coming near to its expiry
        $session_timestamp = $_SESSION[ SESSION_ID_GENERATE_TIMESTAMP ];
        $currentMillis = currentTimeMilliseconds();
        $difference = $currentMillis - $session_timestamp; 
        
        $check_millis = intval( SESSION_EXPIRY_DURATION ) - 180000;     // Show warning to user 3 minutes prior to actual expiry of the session, so the user can take action
        if( ($difference > 0) && ($difference >= $check_millis) ){
            $data[ 'session_status' ] = "1";
            //$data[ 'info' ] = "Your session is going to expire soon. Do you want to continue to use the system ? " . ($check_millis/1000) . " - " . ($difference/1000);
            $data[ 'info' ] = "Your session is going to expire in <b></b>. Do you want to continue to use the system ? ";
            $data[ 'remaining_time' ] = $check_millis;
            echo createJSONMessage( GENERAL_SUCCESS_MESSAGE, __FUNCTION__, $data );
            return;
        }
            
        $data[ 'session_status' ] = "2";
        $data[ 'info' ] = "Your session is active $difference";

        echo createJSONMessage( GENERAL_SUCCESS_MESSAGE, __FUNCTION__, $data );
    }
    
    // Token based time extension
    function scodezy_extend_session(){
        $data = scodezy_get_new_access_token();
        if( $data === null ){ return; }     // Refused, and already answered: a second answer would break the page (1.0.12)
        $data[ 'info' ] = "Session has been extended ";
        
        echo createJSONMessage( GENERAL_SUCCESS_MESSAGE, __FUNCTION__, $data );
    }
    
    // Session based time extension
    function scodezy_extend_session1(){
        @session_start();
        
        @session_regenerate_id();
        $_SESSION[ SESSION_ID_GENERATE_TIMESTAMP ]  = currentTimeMilliseconds();
        
        echo createJSONMessage( GENERAL_SUCCESS_MESSAGE, __FUNCTION__, "Session has been extended " );
    }
    
    
    
    // API Call for sign out
    function scodezy_sign_out(){
        //sessionRevalidate( true );
        //@session_destroy();
        //@session_start();
        //session_regenerate_id();
        sign_out();
        
        
        //echo "here:";
        //print_r( $_SESSION );
        $data = array(
            "login_url" => "login.php",
            "info" => "Signed out successfully"
        );
        echo createJSONMessage( GENERAL_SUCCESS_MESSAGE, __FUNCTION__, $data );
    }
?>