<?php
/**
 * Plugin Name:       Crawlbright – SEO & AI Search Self-Check
 * Plugin URI:        https://wordpress.org/plugins/crawlbright/
 * Description:       Audits your site for classic SEO and AI-search readiness (robots.txt, sitemaps, meta tags, structured data, llms.txt, AI crawler access) and lets you switch on safe, optional fixes one by one.
 * Version:           0.1.1
 * Requires at least: 6.2
 * Requires PHP:      7.4
 * Author:            tjrtm
 * License:           GPLv2 or later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       crawlbright
 *
 * @package Crawlbright
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'CRAWLBRIGHT_VERSION', '0.1.1' );
define( 'CRAWLBRIGHT_FILE', __FILE__ );
define( 'CRAWLBRIGHT_DIR', plugin_dir_path( __FILE__ ) );
define( 'CRAWLBRIGHT_URL', plugin_dir_url( __FILE__ ) );

require_once CRAWLBRIGHT_DIR . 'includes/class-crawlbright-plugin.php';
require_once CRAWLBRIGHT_DIR . 'includes/class-crawlbright-scanner.php';
require_once CRAWLBRIGHT_DIR . 'includes/class-crawlbright-markdown.php';
require_once CRAWLBRIGHT_DIR . 'includes/class-crawlbright-modules.php';

Crawlbright_Plugin::instance();
Crawlbright_Modules::init();

if ( is_admin() ) {
	require_once CRAWLBRIGHT_DIR . 'includes/class-crawlbright-admin.php';
	Crawlbright_Admin::init();
}

if ( defined( 'WP_CLI' ) && WP_CLI ) {
	require_once CRAWLBRIGHT_DIR . 'includes/class-crawlbright-cli.php';
	WP_CLI::add_command( 'crawlbright', 'Crawlbright_CLI' );
}
