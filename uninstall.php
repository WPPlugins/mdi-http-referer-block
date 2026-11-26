<?php
/**
 * Uninstall handler for MDI HTTP Referer Block
 */

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
    exit;
}

// Remove options
delete_option( 'mdihtreb_settings' );

// Clear cookie
$cookie_path = defined( 'COOKIEPATH' ) ? COOKIEPATH : '/';
$cookie_domain = defined( 'COOKIE_DOMAIN' ) ? COOKIE_DOMAIN : '';
setcookie( 'mdihtreb_syndicated_ref', '', time() - 3600, $cookie_path, $cookie_domain );
setcookie( 'mdihtreb_syndicated_ref', '', time() - 3600, '/' );
