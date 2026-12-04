<?php
/**
 * Removes Crawlbright data on uninstall.
 *
 * @package Crawlbright
 */

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

delete_option( 'crawlbright_settings' );
delete_option( 'crawlbright_last_scan' );
delete_post_meta_by_key( '_crawlbright_description' );
