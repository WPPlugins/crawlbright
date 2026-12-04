<?php
/**
 * Front-end output of the optional fix modules.
 *
 * @package Crawlbright
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Module output.
 */
class Crawlbright_Modules {

	/**
	 * Hook everything. Each callback checks its own module switch.
	 */
	public static function init() {
		add_action( 'wp_head', array( __CLASS__, 'head' ), 2 );
		add_filter( 'robots_txt', array( __CLASS__, 'robots_txt' ), 20, 2 );
		add_action( 'parse_request', array( __CLASS__, 'maybe_robots_request' ), 0 );
		add_action( 'parse_request', array( __CLASS__, 'maybe_llms_txt' ), 0 );
		add_filter( 'query_vars', array( __CLASS__, 'query_vars' ) );
		add_action( 'template_redirect', array( __CLASS__, 'template_redirect' ), 1 );
		add_filter( 'wp_robots', array( __CLASS__, 'wp_robots' ) );
		add_filter( 'wp_sitemaps_enabled', array( __CLASS__, 'sitemaps_enabled' ), 99 );
		add_filter( 'wp_sitemaps_add_provider', array( __CLASS__, 'sitemaps_provider' ), 10, 2 );
		add_filter( 'wp_get_attachment_image_attributes', array( __CLASS__, 'image_attributes' ), 20, 2 );
		add_filter( 'wp_content_img_tag', array( __CLASS__, 'content_img_tag' ), 20, 3 );
		add_action( 'after_setup_theme', array( __CLASS__, 'feed_support' ), 99 );
	}

	/**
	 * Register the Markdown query var.
	 *
	 * @param array $vars Vars.
	 * @return array
	 */
	public static function query_vars( $vars ) {
		$vars[] = 'crawlbright_md';
		return $vars;
	}

	/**
	 * Meta description for the current request.
	 *
	 * @return string
	 */
	public static function current_description() {
		$desc = '';
		if ( is_front_page() || is_home() ) {
			$desc = (string) Crawlbright_Plugin::get( 'home_description' );
			if ( '' === $desc && is_front_page() && is_page() ) {
				$desc = self::post_description( get_queried_object_id() );
			}
			if ( '' === $desc ) {
				$desc = get_bloginfo( 'description' );
			}
		} elseif ( is_singular() ) {
			$desc = self::post_description( get_queried_object_id() );
		} elseif ( is_category() || is_tag() || is_tax() ) {
			$desc = term_description();
		} elseif ( is_author() ) {
			$desc = get_the_author_meta( 'description', (int) get_query_var( 'author' ) );
		}
		return self::clean_text( $desc, 160 );
	}

	/**
	 * Description for one post.
	 *
	 * @param int $post_id Post ID.
	 * @return string
	 */
	public static function post_description( $post_id ) {
		$custom = get_post_meta( $post_id, '_crawlbright_description', true );
		if ( is_string( $custom ) && '' !== trim( $custom ) ) {
			return $custom;
		}
		$post = get_post( $post_id );
		if ( ! $post ) {
			return '';
		}
		if ( '' !== trim( $post->post_excerpt ) ) {
			return $post->post_excerpt;
		}
		return excerpt_remove_blocks( strip_shortcodes( $post->post_content ) );
	}

	/**
	 * Strip tags and shorten at a word boundary.
	 *
	 * @param string $text Text.
	 * @param int    $max  Max chars.
	 * @return string
	 */
	public static function clean_text( $text, $max ) {
		$text = preg_replace( '#<(/?)(p|h[1-6]|li|div|br|ul|ol|tr|td|th|blockquote|figcaption)\b[^>]*>#i', ' ', (string) $text );
		$text = trim( preg_replace( '/\s+/u', ' ', wp_strip_all_tags( $text ) ) );
		if ( function_exists( 'mb_strlen' ) && mb_strlen( $text ) > $max ) {
			$cut  = mb_substr( $text, 0, $max - 1 );
			$pos  = mb_strrpos( $cut, ' ' );
			$text = ( false !== $pos && $pos > $max * 0.6 ? mb_substr( $cut, 0, $pos ) : $cut ) . '…';
		}
		return $text;
	}

	/**
	 * Canonical URL for the current request.
	 *
	 * @return string
	 */
	public static function current_url() {
		if ( is_singular() ) {
			return (string) wp_get_canonical_url( get_queried_object_id() );
		}
		$url = '';
		if ( is_front_page() ) {
			$url = home_url( '/' );
		} elseif ( is_home() ) {
			$url = get_permalink( (int) get_option( 'page_for_posts' ) );
		} elseif ( is_category() || is_tag() || is_tax() ) {
			$term = get_queried_object();
			$url  = $term instanceof WP_Term ? get_term_link( $term ) : '';
		} elseif ( is_author() ) {
			$url = get_author_posts_url( (int) get_query_var( 'author' ) );
		} elseif ( is_post_type_archive() ) {
			$url = get_post_type_archive_link( get_query_var( 'post_type' ) );
		}
		if ( ! is_string( $url ) || '' === $url ) {
			return '';
		}
		$paged = (int) get_query_var( 'paged' );
		if ( $paged > 1 ) {
			$url = get_pagenum_link( $paged );
		}
		return $url;
	}

	/**
	 * Image for social cards.
	 *
	 * @return string
	 */
	public static function current_image() {
		if ( is_singular() && has_post_thumbnail( get_queried_object_id() ) ) {
			$img = wp_get_attachment_image_url( get_post_thumbnail_id( get_queried_object_id() ), 'large' );
			if ( $img ) {
				return $img;
			}
		}
		$default = (string) Crawlbright_Plugin::get( 'default_image' );
		if ( '' !== $default ) {
			return $default;
		}
		$logo = get_theme_mod( 'custom_logo' );
		if ( $logo ) {
			$img = wp_get_attachment_image_url( $logo, 'full' );
			if ( $img ) {
				return $img;
			}
		}
		$icon = get_site_icon_url( 512 );
		return $icon ? $icon : '';
	}

	/**
	 * Title for social cards.
	 *
	 * @return string
	 */
	public static function current_title() {
		if ( is_front_page() ) {
			return get_bloginfo( 'name' );
		}
		if ( is_singular() ) {
			return wp_strip_all_tags( get_the_title( get_queried_object_id() ) );
		}
		return wp_strip_all_tags( wp_get_document_title() );
	}

	/**
	 * Output head tags.
	 */
	public static function head() {
		if ( is_404() ) {
			return;
		}
		echo "\n<!-- Crawlbright -->\n";
		if ( Crawlbright_Plugin::module_active( 'meta_description' ) ) {
			$desc = self::current_description();
			if ( '' !== $desc ) {
				printf( '<meta name="description" content="%s" />' . "\n", esc_attr( $desc ) );
			}
		}
		if ( Crawlbright_Plugin::module_active( 'canonical' ) && ! is_singular() && ! is_search() ) {
			$url = self::current_url();
			if ( '' !== $url ) {
				printf( '<link rel="canonical" href="%s" />' . "\n", esc_url( $url ) );
			}
		}
		if ( Crawlbright_Plugin::module_active( 'verification' ) ) {
			self::verification_tags();
		}
		if ( Crawlbright_Plugin::module_active( 'open_graph' ) && ! is_search() ) {
			self::open_graph();
		}
		if ( Crawlbright_Plugin::module_active( 'markdown' ) && is_singular() && ! post_password_required() ) {
			printf(
				'<link rel="alternate" type="text/markdown" title="%1$s" href="%2$s" />' . "\n",
				esc_attr__( 'Markdown version', 'crawlbright' ),
				esc_url( add_query_arg( 'crawlbright_md', '1', get_permalink( get_queried_object_id() ) ) )
			);
		}
		if ( Crawlbright_Plugin::module_active( 'schema' ) && ! is_search() ) {
			self::schema();
		}
		echo "<!-- /Crawlbright -->\n";
	}

	/**
	 * Verification meta tags.
	 */
	private static function verification_tags() {
		$map = array(
			'verify_google'    => 'google-site-verification',
			'verify_bing'      => 'msvalidate.01',
			'verify_yandex'    => 'yandex-verification',
			'verify_pinterest' => 'p:domain_verify',
		);
		foreach ( $map as $key => $name ) {
			$val = (string) Crawlbright_Plugin::get( $key );
			if ( '' !== $val ) {
				printf( '<meta name="%1$s" content="%2$s" />' . "\n", esc_attr( $name ), esc_attr( $val ) );
			}
		}
	}

	/**
	 * Open Graph + Twitter.
	 */
	private static function open_graph() {
		$tags = array(
			'og:locale'    => get_locale(),
			'og:site_name' => get_bloginfo( 'name' ),
			'og:type'      => ( is_singular( 'post' ) ? 'article' : 'website' ),
			'og:title'     => self::current_title(),
			'og:url'       => self::current_url(),
		);
		$desc = self::current_description();
		if ( '' !== $desc ) {
			$tags['og:description'] = $desc;
		}
		$image = self::current_image();
		if ( '' !== $image ) {
			$tags['og:image'] = $image;
		}
		if ( is_singular( 'post' ) ) {
			$tags['article:published_time'] = get_post_time( 'c', true, get_queried_object_id() );
			$tags['article:modified_time']  = get_post_modified_time( 'c', true, get_queried_object_id() );
		}
		foreach ( $tags as $prop => $val ) {
			if ( '' === (string) $val ) {
				continue;
			}
			$val = ( 'og:url' === $prop || 'og:image' === $prop ) ? esc_url( $val ) : esc_attr( $val );
			printf( '<meta property="%1$s" content="%2$s" />' . "\n", esc_attr( $prop ), $val ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped above.
		}
		printf( '<meta name="twitter:card" content="%s" />' . "\n", esc_attr( '' !== $image ? 'summary_large_image' : 'summary' ) );
		$site = ltrim( (string) Crawlbright_Plugin::get( 'twitter_site' ), '@' );
		if ( '' !== $site ) {
			printf( '<meta name="twitter:site" content="@%s" />' . "\n", esc_attr( $site ) );
		}
	}

	/**
	 * JSON-LD graph.
	 */
	private static function schema() {
		$home   = home_url( '/' );
		$org_id = $home . '#publisher';
		$type   = 'Person' === Crawlbright_Plugin::get( 'org_type' ) ? 'Person' : 'Organization';
		$name   = (string) Crawlbright_Plugin::get( 'org_name' );
		$org    = array(
			'@type' => $type,
			'@id'   => $org_id,
			'name'  => '' !== $name ? $name : get_bloginfo( 'name' ),
			'url'   => $home,
		);
		$logo   = get_theme_mod( 'custom_logo' );
		$logo   = $logo ? wp_get_attachment_image_url( $logo, 'full' ) : get_site_icon_url( 512 );
		if ( $logo ) {
			$org[ 'Person' === $type ? 'image' : 'logo' ] = $logo;
		}
		$same = array_values( array_filter( array_map( 'esc_url_raw', array_map( 'trim', explode( "\n", (string) Crawlbright_Plugin::get( 'same_as' ) ) ) ) ) );
		if ( $same ) {
			$org['sameAs'] = $same;
		}
		$graph   = array();
		$graph[] = array(
			'@type'           => 'WebSite',
			'@id'             => $home . '#website',
			'url'             => $home,
			'name'            => get_bloginfo( 'name' ),
			'description'     => get_bloginfo( 'description' ),
			'inLanguage'      => get_bloginfo( 'language' ),
			'publisher'       => array( '@id' => $org_id ),
			'potentialAction' => array(
				'@type'       => 'SearchAction',
				'target'      => array(
					'@type'       => 'EntryPoint',
					'urlTemplate' => $home . '?s={search_term_string}',
				),
				'query-input' => 'required name=search_term_string',
			),
		);
		$graph[] = $org;

		if ( is_singular() ) {
			$id    = get_queried_object_id();
			$url   = (string) wp_get_canonical_url( $id );
			$title = wp_strip_all_tags( get_the_title( $id ) );
			$page  = array(
				'@type'      => is_singular( 'post' ) ? 'BlogPosting' : 'WebPage',
				'@id'        => $url . '#main',
				'url'        => $url,
				'name'       => $title,
				'isPartOf'   => array( '@id' => $home . '#website' ),
				'inLanguage' => get_bloginfo( 'language' ),
			);
			$desc  = self::current_description();
			if ( '' !== $desc ) {
				$page['description'] = $desc;
			}
			if ( has_post_thumbnail( $id ) ) {
				$page['image'] = wp_get_attachment_image_url( get_post_thumbnail_id( $id ), 'large' );
			}
			if ( is_singular( 'post' ) ) {
				$author_id                = (int) get_post_field( 'post_author', $id );
				$page['headline']         = self::clean_text( $title, 110 );
				$page['datePublished']    = get_post_time( 'c', true, $id );
				$page['dateModified']     = get_post_modified_time( 'c', true, $id );
				$page['mainEntityOfPage'] = $url;
				$page['publisher']        = array( '@id' => $org_id );
				$author_name              = $author_id ? get_the_author_meta( 'display_name', $author_id ) : '';
				if ( '' !== $author_name ) {
					$page['author'] = array(
						'@type' => 'Person',
						'name'  => $author_name,
						'url'   => get_author_posts_url( $author_id ),
					);
				}
			}
			$graph[] = $page;
			$crumbs  = self::breadcrumbs( $id );
			if ( count( $crumbs ) > 1 ) {
				$items = array();
				foreach ( $crumbs as $i => $crumb ) {
					$items[] = array(
						'@type'    => 'ListItem',
						'position' => $i + 1,
						'name'     => $crumb[0],
						'item'     => $crumb[1],
					);
				}
				$graph[] = array(
					'@type'           => 'BreadcrumbList',
					'@id'             => $url . '#breadcrumb',
					'itemListElement' => $items,
				);
			}
		}

		$data = array(
			'@context' => 'https://schema.org',
			'@graph'   => $graph,
		);
		wp_print_inline_script_tag( wp_json_encode( $data, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_HEX_TAG ), array( 'type' => 'application/ld+json' ) );
	}

	/**
	 * Breadcrumb trail for a post: home, category or parent pages, post.
	 *
	 * @param int $id Post ID.
	 * @return array List of [name, url].
	 */
	private static function breadcrumbs( $id ) {
		$trail = array( array( get_bloginfo( 'name' ), home_url( '/' ) ) );
		if ( (int) get_option( 'page_on_front' ) === $id ) {
			return $trail;
		}
		if ( 'post' === get_post_type( $id ) ) {
			$cats = get_the_category( $id );
			if ( $cats ) {
				$trail[] = array( $cats[0]->name, get_category_link( $cats[0] ) );
			}
		} else {
			foreach ( array_reverse( get_post_ancestors( $id ) ) as $parent ) {
				$trail[] = array( wp_strip_all_tags( get_the_title( $parent ) ), get_permalink( $parent ) );
			}
		}
		$trail[] = array( wp_strip_all_tags( get_the_title( $id ) ), get_permalink( $id ) );
		return $trail;
	}

	/**
	 * Add AI rules, content signals and sitemap to the virtual robots.txt.
	 *
	 * @param string $output Output.
	 * @param bool   $public Site is public.
	 * @return string
	 */
	public static function robots_txt( $output, $public ) {
		if ( ! Crawlbright_Plugin::module_active( 'robots_txt' ) || ! $public ) {
			return $output;
		}
		$s = Crawlbright_Plugin::settings();
		// Keep the signal consistent with the crawler policy.
		if ( 'allow' !== $s['ai_policy'] ) {
			$s['signal_ai_train'] = 'no';
		}
		if ( 'block_all' === $s['ai_policy'] ) {
			$s['signal_ai_input'] = 'no';
		}
		$signal = sprintf(
			'Content-Signal: search=%1$s, ai-input=%2$s, ai-train=%3$s',
			'no' === $s['signal_search'] ? 'no' : 'yes',
			'no' === $s['signal_ai_input'] ? 'no' : 'yes',
			'no' === $s['signal_ai_train'] ? 'no' : 'yes'
		);
		$signal = "# Content use preferences (contentsignals.org)\n" . $signal;
		$extra  = '';
		// Content-Signal belongs inside the "User-agent: *" group.
		if ( preg_match( '/^User-agent:\s*\*\s*$/mi', $output ) ) {
			$output = preg_replace( '/^(User-agent:\s*\*\s*)$/mi', "$1\n" . $signal, $output, 1 );
		} else {
			$output .= "\nUser-agent: *\n" . $signal . "\nAllow: /\n";
		}
		$block = array();
		foreach ( Crawlbright_Plugin::ai_bots() as $ua => $info ) {
			if ( in_array( $ua, array( 'Googlebot', 'Bingbot' ), true ) ) {
				continue;
			}
			if ( 'block_all' === $s['ai_policy'] || ( 'block_training' === $s['ai_policy'] && 'training' === $info['type'] ) ) {
				$block[] = $ua;
			}
		}
		if ( $block ) {
			$extra .= "\n# Crawlbright: AI crawler policy\n";
			foreach ( $block as $ua ) {
				$extra .= 'User-agent: ' . $ua . "\nDisallow: /\n\n";
			}
		} else {
			$allow = array();
			foreach ( Crawlbright_Plugin::ai_bots() as $ua => $info ) {
				if ( 'training' !== $info['type'] && ! in_array( $ua, array( 'Googlebot', 'Bingbot' ), true ) ) {
					$allow[] = 'User-agent: ' . $ua;
				}
			}
			$extra .= "\n# Crawlbright: AI search and assistant crawlers are welcome\n" . implode( "\n", $allow ) . "\nAllow: /\n";
		}
		$output .= $extra;
		$sitemap = Crawlbright_Plugin::sitemap_index_url();
		if ( '' !== $sitemap && false === stripos( $output, 'Sitemap:' ) ) {
			$output .= "\nSitemap: " . esc_url_raw( $sitemap ) . "\n";
		}
		return $output;
	}

	/**
	 * Map /robots.txt to the core robots query so it works without pretty permalinks.
	 *
	 * @param WP $wp WP object.
	 */
	public static function maybe_robots_request( $wp ) {
		if ( self::request_is_well_known( $wp, 'robots.txt' ) ) {
			$wp->query_vars['robots'] = '1';
			unset( $wp->query_vars['error'] );
		}
	}

	/**
	 * Whether this request is for a well-known root file (robots.txt or llms.txt).
	 *
	 * @param WP     $wp   WP object.
	 * @param string $file File name.
	 * @return bool
	 */
	private static function request_is_well_known( $wp, $file ) {
		$home_path = (string) wp_parse_url( home_url( '/' ), PHP_URL_PATH );
		$req       = isset( $_SERVER['REQUEST_URI'] ) ? (string) wp_parse_url( esc_url_raw( wp_unslash( $_SERVER['REQUEST_URI'] ) ), PHP_URL_PATH ) : '';
		$expected  = untrailingslashit( $home_path ) . '/' . $file;
		return untrailingslashit( $req ) === $expected || $file === $wp->request;
	}

	/**
	 * Serve /llms.txt.
	 *
	 * @param WP $wp WP object.
	 */
	public static function maybe_llms_txt( $wp ) {
		if ( ! Crawlbright_Plugin::module_active( 'llms_txt' ) ) {
			return;
		}
		if ( ! self::request_is_well_known( $wp, 'llms.txt' ) ) {
			return;
		}
		if ( ! headers_sent() ) {
			status_header( 200 );
			header( 'Content-Type: text/markdown; charset=utf-8' );
			header( 'X-Robots-Tag: noindex' );
		}
		echo self::llms_txt(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- plain-text Markdown document, built from sanitized text.
		exit;
	}

	/**
	 * Build llms.txt content (llmstxt.org format).
	 *
	 * @return string
	 */
	public static function llms_txt() {
		$s     = Crawlbright_Plugin::settings();
		$max   = max( 1, min( 100, (int) $s['llms_max_items'] ) );
		$lines = array( '# ' . self::md_text( get_bloginfo( 'name' ) ), '' );
		$tag   = self::md_text( get_bloginfo( 'description' ) );
		if ( '' !== $tag ) {
			$lines[] = '> ' . $tag;
			$lines[] = '';
		}
		$intro = trim( wp_strip_all_tags( (string) $s['llms_intro'] ) );
		if ( '' !== $intro ) {
			$lines[] = $intro;
			$lines[] = '';
		}
		$pages = get_posts(
			array(
				'post_type'      => 'page',
				'post_status'    => 'publish',
				'posts_per_page' => $max,
				'orderby'        => 'menu_order title',
				'order'          => 'ASC',
				'has_password'   => false,
			)
		);
		if ( $pages ) {
			$lines[] = '## ' . __( 'Pages', 'crawlbright' );
			foreach ( $pages as $p ) {
				$lines[] = self::llms_item( $p );
			}
			$lines[] = '';
		}
		$posts = get_posts(
			array(
				'post_type'      => 'post',
				'post_status'    => 'publish',
				'posts_per_page' => $max,
				'has_password'   => false,
			)
		);
		if ( $posts ) {
			$lines[] = '## ' . __( 'Recent posts', 'crawlbright' );
			foreach ( $posts as $p ) {
				$lines[] = self::llms_item( $p );
			}
			$lines[] = '';
		}
		$lines[] = '## ' . __( 'Optional', 'crawlbright' );
		$sitemap = Crawlbright_Plugin::sitemap_index_url();
		if ( '' !== $sitemap ) {
			$lines[] = '- [' . __( 'XML sitemap', 'crawlbright' ) . '](' . esc_url_raw( $sitemap ) . ')';
		}
		$lines[] = '- [' . __( 'RSS feed', 'crawlbright' ) . '](' . esc_url_raw( get_feed_link() ) . ')';
		/**
		 * Filter llms.txt content.
		 *
		 * @param string $content Content.
		 */
		return (string) apply_filters( 'crawlbright_llms_txt', implode( "\n", $lines ) . "\n" );
	}

	/**
	 * One llms.txt list item.
	 *
	 * @param WP_Post $p Post.
	 * @return string
	 */
	private static function llms_item( $p ) {
		$url = get_permalink( $p );
		if ( Crawlbright_Plugin::module_active( 'markdown' ) ) {
			$url = add_query_arg( 'crawlbright_md', '1', $url );
		}
		$line = '- [' . self::md_text( get_the_title( $p ) ) . '](' . esc_url_raw( $url ) . ')';
		$desc = self::clean_text( self::post_description( $p->ID ), 140 );
		if ( '' !== $desc ) {
			$line .= ': ' . self::md_text( $desc );
		}
		return $line;
	}

	/**
	 * Plain one-line text for Markdown.
	 *
	 * @param string $text Text.
	 * @return string
	 */
	private static function md_text( $text ) {
		$text = html_entity_decode( wp_strip_all_tags( (string) $text ), ENT_QUOTES, 'UTF-8' );
		return trim( str_replace( array( '[', ']', "\n", "\r" ), array( '(', ')', ' ', ' ' ), $text ) );
	}

	/**
	 * Markdown output and attachment redirects.
	 */
	public static function template_redirect() {
		if ( Crawlbright_Plugin::module_active( 'thin_pages' ) && is_attachment() ) {
			$file = wp_get_attachment_url( get_queried_object_id() );
			if ( $file ) {
				wp_safe_redirect( $file, 301 );
				exit;
			}
		}
		if ( Crawlbright_Plugin::module_active( 'markdown' ) && get_query_var( 'crawlbright_md' ) && is_singular() ) {
			$post = get_queried_object();
			if ( ! $post instanceof WP_Post || post_password_required( $post ) || 'publish' !== $post->post_status ) {
				return;
			}
			if ( ! headers_sent() ) {
				header( 'Content-Type: text/markdown; charset=utf-8' );
				header( 'X-Robots-Tag: noindex' );
				header( 'Link: <' . esc_url_raw( get_permalink( $post ) ) . '>; rel="canonical"' );
			}
			echo Crawlbright_Markdown::post( $post ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- plain-text Markdown document.
			exit;
		}
	}

	/**
	 * Robots meta adjustments.
	 *
	 * @param array $robots Robots directives.
	 * @return array
	 */
	public static function wp_robots( $robots ) {
		if ( ! Crawlbright_Plugin::module_active( 'thin_pages' ) ) {
			return $robots;
		}
		$single_author = count( get_users( array( 'has_published_posts' => true, 'fields' => 'ID', 'number' => 2 ) ) ) < 2;
		if ( is_date() || ( is_author() && $single_author ) ) {
			$robots['noindex'] = true;
			$robots['follow']  = true;
		}
		return $robots;
	}

	/**
	 * Force the core sitemap on.
	 *
	 * @param bool $enabled Enabled.
	 * @return bool
	 */
	public static function sitemaps_enabled( $enabled ) {
		if ( Crawlbright_Plugin::module_active( 'sitemap' ) && get_option( 'blog_public' ) ) {
			return true;
		}
		return $enabled;
	}

	/**
	 * Drop the users sitemap.
	 *
	 * @param WP_Sitemaps_Provider|false $provider Provider.
	 * @param string                     $name     Name.
	 * @return WP_Sitemaps_Provider|false
	 */
	public static function sitemaps_provider( $provider, $name ) {
		if ( 'users' === $name && Crawlbright_Plugin::module_active( 'sitemap' ) ) {
			return false;
		}
		return $provider;
	}

	/**
	 * Fallback alt for attachment images.
	 *
	 * @param array   $attr Attributes.
	 * @param WP_Post $attachment Attachment.
	 * @return array
	 */
	public static function image_attributes( $attr, $attachment ) {
		if ( Crawlbright_Plugin::module_active( 'image_alt' ) && ( ! isset( $attr['alt'] ) || '' === trim( $attr['alt'] ) ) && $attachment instanceof WP_Post ) {
			$attr['alt'] = self::fallback_alt( $attachment->ID );
		}
		return $attr;
	}

	/**
	 * Fallback alt for images in content.
	 *
	 * @param string $tag     Tag.
	 * @param string $context Context.
	 * @param int    $id      Attachment ID.
	 * @return string
	 */
	public static function content_img_tag( $tag, $context, $id ) {
		if ( ! Crawlbright_Plugin::module_active( 'image_alt' ) || ! $id ) {
			return $tag;
		}
		$alt = self::fallback_alt( $id );
		if ( '' === $alt ) {
			return $tag;
		}
		if ( preg_match( '/\salt=(["\'])\s*\1/', $tag ) ) {
			return preg_replace( '/\salt=(["\'])\s*\1/', ' alt="' . esc_attr( $alt ) . '"', $tag, 1 );
		}
		if ( ! preg_match( '/\salt=/', $tag ) ) {
			return preg_replace( '/^<img\s/', '<img alt="' . esc_attr( $alt ) . '" ', $tag, 1 );
		}
		return $tag;
	}

	/**
	 * Alt from attachment title (skips camera-style file names).
	 *
	 * @param int $id Attachment ID.
	 * @return string
	 */
	private static function fallback_alt( $id ) {
		$title = trim( wp_strip_all_tags( get_the_title( $id ) ) );
		if ( '' === $title || preg_match( '/^(img|dsc|image|photo|screenshot)[\s_\-]*\d/i', $title ) ) {
			return '';
		}
		return $title;
	}

	/**
	 * Feed links support.
	 */
	public static function feed_support() {
		if ( Crawlbright_Plugin::module_active( 'feed_links' ) && ! current_theme_supports( 'automatic-feed-links' ) ) {
			add_theme_support( 'automatic-feed-links' );
		}
	}
}
