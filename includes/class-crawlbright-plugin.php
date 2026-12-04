<?php
/**
 * Core: settings, module registry and SEO plugin detection.
 *
 * @package Crawlbright
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Central settings and registry.
 */
class Crawlbright_Plugin {

	const OPTION = 'crawlbright_settings';
	const SCAN   = 'crawlbright_last_scan';

	/**
	 * Singleton.
	 *
	 * @var Crawlbright_Plugin|null
	 */
	private static $instance = null;

	/**
	 * Get instance.
	 *
	 * @return Crawlbright_Plugin
	 */
	public static function instance() {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	/**
	 * Default settings. Every module is off until the admin enables it.
	 *
	 * @return array
	 */
	public static function defaults() {
		$modules = array();
		foreach ( array_keys( self::modules() ) as $id ) {
			$modules[ $id ] = 0;
		}
		return array(
			'modules'          => $modules,
			'home_description' => '',
			'default_image'    => '',
			'twitter_site'     => '',
			'org_type'         => 'Organization',
			'org_name'         => '',
			'same_as'          => '',
			'ai_policy'        => 'allow',
			'signal_search'    => 'yes',
			'signal_ai_input'  => 'yes',
			'signal_ai_train'  => 'yes',
			'llms_intro'       => '',
			'llms_max_items'   => 20,
			'verify_google'    => '',
			'verify_bing'      => '',
			'verify_yandex'    => '',
			'verify_pinterest' => '',
		);
	}

	/**
	 * Current settings merged with defaults.
	 *
	 * @return array
	 */
	public static function settings() {
		$saved = get_option( self::OPTION, array() );
		if ( ! is_array( $saved ) ) {
			$saved = array();
		}
		$defaults = self::defaults();
		$settings = array_merge( $defaults, $saved );
		$settings['modules'] = array_merge( $defaults['modules'], isset( $saved['modules'] ) && is_array( $saved['modules'] ) ? $saved['modules'] : array() );
		return $settings;
	}

	/**
	 * Get one setting.
	 *
	 * @param string $key Key.
	 * @return mixed
	 */
	public static function get( $key ) {
		$s = self::settings();
		return isset( $s[ $key ] ) ? $s[ $key ] : null;
	}

	/**
	 * Known AI crawler user agents (public documentation of each vendor).
	 * type: search = fetches pages to answer/cite; user = on-demand fetch for a person; training = model training.
	 *
	 * @return array
	 */
	public static function ai_bots() {
		return array(
			'OAI-SearchBot'      => array( 'vendor' => 'OpenAI (ChatGPT search)', 'type' => 'search' ),
			'ChatGPT-User'       => array( 'vendor' => 'OpenAI (ChatGPT on-demand)', 'type' => 'user' ),
			'GPTBot'             => array( 'vendor' => 'OpenAI (training)', 'type' => 'training' ),
			'Claude-SearchBot'   => array( 'vendor' => 'Anthropic (Claude search)', 'type' => 'search' ),
			'Claude-User'        => array( 'vendor' => 'Anthropic (Claude on-demand)', 'type' => 'user' ),
			'ClaudeBot'          => array( 'vendor' => 'Anthropic (training)', 'type' => 'training' ),
			'PerplexityBot'      => array( 'vendor' => 'Perplexity (search)', 'type' => 'search' ),
			'Perplexity-User'    => array( 'vendor' => 'Perplexity (on-demand)', 'type' => 'user' ),
			'Google-Extended'    => array( 'vendor' => 'Google (Gemini training control)', 'type' => 'training' ),
			'Applebot-Extended'  => array( 'vendor' => 'Apple (AI training control)', 'type' => 'training' ),
			'CCBot'              => array( 'vendor' => 'Common Crawl (dataset)', 'type' => 'training' ),
			'meta-externalagent' => array( 'vendor' => 'Meta (AI)', 'type' => 'training' ),
			'Bytespider'         => array( 'vendor' => 'ByteDance (AI)', 'type' => 'training' ),
			'Googlebot'          => array( 'vendor' => 'Google Search (also feeds AI Overviews)', 'type' => 'search' ),
			'Bingbot'            => array( 'vendor' => 'Bing (also feeds Copilot)', 'type' => 'search' ),
		);
	}

	/**
	 * Fix modules. "overlap" = an active SEO plugin already provides this output.
	 *
	 * @return array
	 */
	public static function modules() {
		return array(
			'meta_description' => array(
				'label'   => __( 'Meta descriptions', 'crawlbright' ),
				'desc'    => __( 'Adds a meta description to every page (custom per post, else excerpt or first sentences; homepage uses your tagline or custom text).', 'crawlbright' ),
				'overlap' => true,
			),
			'canonical'        => array(
				'label'   => __( 'Canonical links for archives', 'crawlbright' ),
				'desc'    => __( 'WordPress adds canonical links to posts and pages only. This adds them to the homepage, categories, tags, authors and other archives.', 'crawlbright' ),
				'overlap' => true,
			),
			'open_graph'       => array(
				'label'   => __( 'Open Graph and Twitter cards', 'crawlbright' ),
				'desc'    => __( 'Adds og:* and twitter:* tags so links shared on social networks and chat apps show a title, description and image.', 'crawlbright' ),
				'overlap' => true,
			),
			'schema'           => array(
				'label'   => __( 'Structured data (JSON-LD)', 'crawlbright' ),
				'desc'    => __( 'Adds schema.org WebSite, Organization or Person, BlogPosting/WebPage and BreadcrumbList data.', 'crawlbright' ),
				'overlap' => true,
			),
			'sitemap'          => array(
				'label'   => __( 'XML sitemap', 'crawlbright' ),
				'desc'    => __( 'Makes sure the built-in WordPress XML sitemap is on, and leaves out the user list (which would expose login names).', 'crawlbright' ),
				'overlap' => true,
			),
			'robots_txt'       => array(
				'label'   => __( 'robots.txt rules for AI crawlers', 'crawlbright' ),
				'desc'    => __( 'Adds your chosen AI crawler policy, a Content-Signal line and a Sitemap line to the virtual robots.txt.', 'crawlbright' ),
				'overlap' => false,
			),
			'llms_txt'         => array(
				'label'   => __( 'llms.txt', 'crawlbright' ),
				'desc'    => __( 'Serves /llms.txt: a short Markdown summary of your site and links to its key pages for AI assistants.', 'crawlbright' ),
				'overlap' => false,
			),
			'markdown'         => array(
				'label'   => __( 'Markdown versions of posts and pages', 'crawlbright' ),
				'desc'    => __( 'Offers a clean Markdown copy of each post and page (linked with rel="alternate"), so AI agents can read content without menus and scripts.', 'crawlbright' ),
				'overlap' => false,
			),
			'verification'     => array(
				'label'   => __( 'Search engine verification tags', 'crawlbright' ),
				'desc'    => __( 'Prints the verification meta tags for Google Search Console, Bing Webmaster Tools, Yandex and Pinterest.', 'crawlbright' ),
				'overlap' => true,
			),
			'thin_pages'       => array(
				'label'   => __( 'Thin page clean-up', 'crawlbright' ),
				'desc'    => __( 'Sends attachment pages to the file itself and adds noindex to date archives (and author archives on single-author sites).', 'crawlbright' ),
				'overlap' => true,
			),
			'image_alt'        => array(
				'label'   => __( 'Fallback image alt text', 'crawlbright' ),
				'desc'    => __( 'When an image has no alt text, uses the image title from the Media Library instead. Writing real alt text is still better.', 'crawlbright' ),
				'overlap' => false,
			),
			'feed_links'       => array(
				'label'   => __( 'Feed discovery links', 'crawlbright' ),
				'desc'    => __( 'Adds RSS feed links to the page head when the theme does not.', 'crawlbright' ),
				'overlap' => false,
			),
		);
	}

	/**
	 * Is a module switched on.
	 *
	 * @param string $id Module ID.
	 * @return bool
	 */
	public static function module_enabled( $id ) {
		$s = self::settings();
		return ! empty( $s['modules'][ $id ] );
	}

	/**
	 * Should module output run (enabled and not covered by another SEO plugin).
	 *
	 * @param string $id Module ID.
	 * @return bool
	 */
	public static function module_active( $id ) {
		if ( ! self::module_enabled( $id ) ) {
			return false;
		}
		$modules = self::modules();
		if ( ! empty( $modules[ $id ]['overlap'] ) && self::seo_plugin() ) {
			return false;
		}
		/**
		 * Filter whether a Crawlbright module outputs anything.
		 *
		 * @param bool   $active Active.
		 * @param string $id     Module ID.
		 */
		return (bool) apply_filters( 'crawlbright_module_active', true, $id );
	}

	/**
	 * Detect a full SEO plugin that already handles meta, social, schema and sitemaps.
	 *
	 * @return string Plugin name or empty string.
	 */
	public static function seo_plugin() {
		$known = array(
			'Yoast SEO'          => defined( 'WPSEO_VERSION' ),
			'Rank Math'          => defined( 'RANK_MATH_VERSION' ) || class_exists( 'RankMath' ),
			'All in One SEO'     => defined( 'AIOSEO_VERSION' ) || function_exists( 'aioseo' ),
			'SEOPress'           => defined( 'SEOPRESS_VERSION' ),
			'The SEO Framework'  => defined( 'THE_SEO_FRAMEWORK_VERSION' ),
			'Slim SEO'           => defined( 'SLIM_SEO_VER' ),
			'Squirrly SEO'       => defined( 'SQ_VERSION' ),
		);
		foreach ( $known as $name => $active ) {
			if ( $active ) {
				return $name;
			}
		}
		return '';
	}

	/**
	 * Enable or disable a module.
	 *
	 * @param string $id Module ID.
	 * @param bool   $on On.
	 * @return bool Whether the module exists.
	 */
	public static function set_module( $id, $on ) {
		if ( ! array_key_exists( $id, self::modules() ) ) {
			return false;
		}
		$s                   = self::settings();
		$s['modules'][ $id ] = $on ? 1 : 0;
		update_option( self::OPTION, $s );
		return true;
	}

	/**
	 * Core XML sitemap index URL, or empty if sitemaps are off or unavailable.
	 *
	 * Uses WordPress's own URL so the path is correct with or without pretty permalinks.
	 *
	 * @return string
	 */
	public static function sitemap_index_url() {
		if ( ! function_exists( 'wp_sitemaps_get_server' ) ) {
			return '';
		}
		$server = wp_sitemaps_get_server();
		if ( ! $server || empty( $server->index ) || ! is_object( $server->index ) || ! method_exists( $server->index, 'get_index_url' ) ) {
			return '';
		}
		if ( ! $server->sitemaps_enabled() ) {
			return '';
		}
		$url = $server->index->get_index_url();
		return ( is_string( $url ) && '' !== $url ) ? $url : '';
	}
}
