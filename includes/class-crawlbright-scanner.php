<?php
/**
 * Site self-check scanner.
 *
 * Reads the site the way a crawler would (public URLs, no login) plus a few WordPress settings.
 * Nothing is sent anywhere except requests to this site itself.
 *
 * @package Crawlbright
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Scanner.
 */
class Crawlbright_Scanner {

	/**
	 * Results.
	 *
	 * @var array
	 */
	private $results = array();

	/**
	 * Fetched documents.
	 *
	 * @var array
	 */
	private $pages = array();

	/**
	 * Robots.txt body.
	 *
	 * @var string|null
	 */
	private $robots = null;

	/**
	 * Category labels.
	 *
	 * @return array
	 */
	public static function categories() {
		return array(
			'indexing'    => __( 'Crawling and indexing', 'crawlbright' ),
			'onpage'      => __( 'On-page basics', 'crawlbright' ),
			'social'      => __( 'Social sharing', 'crawlbright' ),
			'structured'  => __( 'Structured data', 'crawlbright' ),
			'ai'          => __( 'AI search and agents', 'crawlbright' ),
			'performance' => __( 'Speed and mobile', 'crawlbright' ),
		);
	}

	/**
	 * Run the full scan and store it.
	 *
	 * @return array Scan record.
	 */
	public static function run_and_store() {
		$scanner = new self();
		$record  = $scanner->run();
		update_option( Crawlbright_Plugin::SCAN, $record, false );
		return $record;
	}

	/**
	 * Score from results: pass = 1, warn = 0.5, fail = 0; info is not counted.
	 *
	 * @param array $results Results.
	 * @return int
	 */
	public static function score( $results ) {
		$total = 0;
		$got   = 0;
		foreach ( $results as $r ) {
			if ( 'info' === $r['status'] ) {
				continue;
			}
			++$total;
			if ( 'pass' === $r['status'] ) {
				++$got;
			} elseif ( 'warn' === $r['status'] ) {
				$got += 0.5;
			}
		}
		return $total ? (int) round( 100 * $got / $total ) : 0;
	}

	/**
	 * Run all checks.
	 *
	 * @return array
	 */
	public function run() {
		$this->results = array();
		$home          = home_url( '/' );
		$this->pages['home'] = $this->fetch( $home );
		$sample              = $this->sample_post();
		if ( $sample ) {
			$this->pages['post'] = $this->fetch( get_permalink( $sample ) );
			$this->pages['post']['id'] = $sample->ID;
		}
		$robots       = $this->fetch( home_url( '/robots.txt' ) );
		$this->robots = ( 200 === $robots['code'] ) ? $robots['body'] : null;

		$this->check_indexing( $robots );
		$this->check_onpage();
		$this->check_social();
		$this->check_structured();
		$this->check_ai();
		$this->check_performance();

		return array(
			'time'       => time(),
			'score'      => self::score( $this->results ),
			'seo_plugin' => Crawlbright_Plugin::seo_plugin(),
			'sample'     => $sample ? get_permalink( $sample ) : '',
			'results'    => $this->results,
		);
	}

	/**
	 * Latest published post, else a page that is not the front page.
	 *
	 * @return WP_Post|null
	 */
	private function sample_post() {
		$posts = get_posts(
			array(
				'post_type'      => 'post',
				'post_status'    => 'publish',
				'posts_per_page' => 1,
				'has_password'   => false,
			)
		);
		if ( ! $posts ) {
			$front = (int) get_option( 'page_on_front' );
			$posts = array_values(
				array_filter(
					get_posts(
						array(
							'post_type'      => 'page',
							'post_status'    => 'publish',
							'posts_per_page' => 2,
							'has_password'   => false,
						)
					),
					function ( $p ) use ( $front ) {
						return $p->ID !== $front;
					}
				)
			);
		}
		return $posts ? $posts[0] : null;
	}

	/**
	 * Request a URL on this site only. Off-site URLs and off-site redirects are skipped.
	 *
	 * @param string $url URL.
	 * @param string $ua  User agent.
	 * @return array
	 */
	private function fetch( $url, $ua = '' ) {
		$start = microtime( true );
		$empty = array(
			'url'     => $url,
			'code'    => 0,
			'body'    => '',
			'headers' => array(),
			'time'    => 0,
			'error'   => '',
			'dom'     => null,
		);
		$left = 3;
		while ( true ) {
			if ( ! $this->is_same_site_url( $url ) ) {
				$empty['url']   = $url;
				$empty['error'] = 'offsite';
				$empty['time']  = microtime( true ) - $start;
				return $empty;
			}
			$args = array(
				'timeout'     => 15,
				'redirection' => 0,
				'sslverify'   => apply_filters( 'https_local_ssl_verify', false ), // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- core hook, same as WordPress loopback requests.
				'headers'     => array( 'Accept-Encoding' => 'gzip, deflate' ),
			);
			if ( '' !== $ua ) {
				$args['user-agent'] = $ua;
			}
			$res = wp_safe_remote_get( $url, $args );
			if ( is_wp_error( $res ) ) {
				$empty['url']   = $url;
				$empty['error'] = $res->get_error_message();
				$empty['time']  = microtime( true ) - $start;
				return $empty;
			}
			$code = (int) wp_remote_retrieve_response_code( $res );
			if ( $code >= 300 && $code < 400 ) {
				$location = wp_remote_retrieve_header( $res, 'location' );
				if ( is_array( $location ) ) {
					$location = (string) end( $location );
				}
				$location = is_string( $location ) ? trim( $location ) : '';
				if ( '' !== $location && class_exists( 'WP_Http' ) ) {
					$location = (string) WP_Http::make_absolute_url( $location, $url );
				}
				if ( '' === $location || ! $this->is_same_site_url( $location ) ) {
					$empty['url']   = $url;
					$empty['code']  = $code;
					$empty['error'] = 'offsite-redirect';
					$empty['time']  = microtime( true ) - $start;
					return $empty;
				}
				if ( $left <= 0 ) {
					$empty['url']   = $url;
					$empty['code']  = $code;
					$empty['error'] = 'too-many-redirects';
					$empty['time']  = microtime( true ) - $start;
					return $empty;
				}
				--$left;
				$url = $location;
				continue;
			}
			$headers = wp_remote_retrieve_headers( $res );
			$body    = (string) wp_remote_retrieve_body( $res );
			$ctype   = (string) wp_remote_retrieve_header( $res, 'content-type' );
			return array(
				'url'     => $url,
				'code'    => $code,
				'body'    => $body,
				'headers' => $headers,
				'ctype'   => $ctype,
				'time'    => microtime( true ) - $start,
				'error'   => '',
				'dom'     => ( false !== stripos( $ctype, 'html' ) ) ? $this->parse( $body ) : null,
			);
		}
	}

	/**
	 * Whether a URL uses the home or site host (no off-site requests).
	 *
	 * @param string $url URL.
	 * @return bool
	 */
	private function is_same_site_url( $url ) {
		if ( ! is_string( $url ) || '' === $url ) {
			return false;
		}
		$url = esc_url_raw( $url );
		if ( '' === $url || ! wp_http_validate_url( $url ) ) {
			return false;
		}
		$host = $this->normalized_host( $url );
		if ( '' === $host ) {
			return false;
		}
		$allowed = array();
		foreach ( array( home_url( '/' ), site_url( '/' ) ) as $base ) {
			$allowed_host = $this->normalized_host( $base );
			if ( '' !== $allowed_host ) {
				$allowed[] = $allowed_host;
			}
		}
		return in_array( $host, array_unique( $allowed ), true );
	}

	/**
	 * Lowercase host plus port from a URL.
	 *
	 * @param string $url URL.
	 * @return string
	 */
	private function normalized_host( $url ) {
		$parts = wp_parse_url( $url );
		if ( ! is_array( $parts ) || empty( $parts['host'] ) ) {
			return '';
		}
		$host = strtolower( $parts['host'] );
		if ( ! empty( $parts['port'] ) ) {
			$host .= ':' . (int) $parts['port'];
		}
		return $host;
	}

	/**
	 * Extract what the checks need from an HTML page.
	 *
	 * @param string $html HTML.
	 * @return array|null
	 */
	private function parse( $html ) {
		if ( '' === $html || ! class_exists( 'DOMDocument' ) ) {
			return null;
		}
		$doc  = new DOMDocument();
		$prev = libxml_use_internal_errors( true );
		$doc->loadHTML( '<?xml encoding="utf-8"?>' . $html );
		libxml_clear_errors();
		libxml_use_internal_errors( $prev );
		$xp   = new DOMXPath( $doc );
		$data = array(
			'title'       => array(),
			'meta'        => array(),
			'canonical'   => array(),
			'alternates'  => array(),
			'jsonld'      => array(),
			'jsonld_bad'  => 0,
			'h1'          => 0,
			'imgs'        => 0,
			'imgs_no_alt' => 0,
			'imgs_no_dim' => 0,
			'imgs_lazy'   => 0,
			'lang'        => '',
			'head_js'     => 0,
			'http_res'    => 0,
		);
		// phpcs:disable WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase -- DOM API.
		foreach ( $xp->query( '//title' ) as $n ) {
			$data['title'][] = trim( $n->textContent );
		}
		foreach ( $xp->query( '//meta' ) as $n ) {
			$key = strtolower( $n->getAttribute( 'name' ) ? $n->getAttribute( 'name' ) : $n->getAttribute( 'property' ) );
			if ( '' !== $key ) {
				$data['meta'][ $key ][] = $n->getAttribute( 'content' );
			}
		}
		foreach ( $xp->query( '//link' ) as $n ) {
			$rel = strtolower( $n->getAttribute( 'rel' ) );
			if ( 'canonical' === $rel ) {
				$data['canonical'][] = $n->getAttribute( 'href' );
			} elseif ( 'alternate' === $rel ) {
				$data['alternates'][] = strtolower( $n->getAttribute( 'type' ) );
			}
		}
		foreach ( $xp->query( '//script[@type="application/ld+json"]' ) as $n ) {
			$json = json_decode( trim( $n->textContent ), true );
			if ( null === $json ) {
				++$data['jsonld_bad'];
			} else {
				$data['jsonld'] = array_merge( $data['jsonld'], self::schema_types( $json ) );
			}
		}
		$data['h1'] = $xp->query( '//h1' )->length;
		foreach ( $xp->query( '//img' ) as $n ) {
			++$data['imgs'];
			if ( ! $n->hasAttribute( 'alt' ) ) {
				++$data['imgs_no_alt'];
			}
			if ( ! $n->hasAttribute( 'width' ) || ! $n->hasAttribute( 'height' ) ) {
				++$data['imgs_no_dim'];
			}
			if ( 'lazy' === strtolower( $n->getAttribute( 'loading' ) ) ) {
				++$data['imgs_lazy'];
			}
		}
		$html_el = $xp->query( '//html' );
		if ( $html_el->length ) {
			$data['lang'] = $html_el->item( 0 )->getAttribute( 'lang' );
		}
		foreach ( $xp->query( '//head/script[@src]' ) as $n ) {
			if ( ! $n->hasAttribute( 'async' ) && ! $n->hasAttribute( 'defer' ) && 'module' !== strtolower( $n->getAttribute( 'type' ) ) ) {
				++$data['head_js'];
			}
		}
		foreach ( $xp->query( '//img[@src]|//script[@src]|//link[@rel="stylesheet"][@href]|//iframe[@src]' ) as $n ) {
			$src = $n->hasAttribute( 'src' ) ? $n->getAttribute( 'src' ) : $n->getAttribute( 'href' );
			if ( 0 === stripos( $src, 'http://' ) ) {
				++$data['http_res'];
			}
		}
		// phpcs:enable
		return $data;
	}

	/**
	 * Collect @type values from JSON-LD.
	 *
	 * @param mixed $json Decoded JSON.
	 * @return array
	 */
	private static function schema_types( $json ) {
		$types = array();
		if ( ! is_array( $json ) ) {
			return $types;
		}
		if ( isset( $json['@type'] ) ) {
			foreach ( (array) $json['@type'] as $t ) {
				if ( is_string( $t ) ) {
					$types[] = $t;
				}
			}
		}
		foreach ( $json as $value ) {
			if ( is_array( $value ) ) {
				$types = array_merge( $types, self::schema_types( $value ) );
			}
		}
		return $types;
	}

	/**
	 * Add a result.
	 *
	 * @param string $id       Check ID.
	 * @param string $cat      Category.
	 * @param string $label    Label.
	 * @param string $status   pass|warn|fail|info.
	 * @param string $message  What we found.
	 * @param string $suggest  What to do.
	 * @param string $module   Module that can fix it.
	 */
	private function add( $id, $cat, $label, $status, $message, $suggest = '', $module = '' ) {
		$this->results[ $id ] = array(
			'id'       => $id,
			'category' => $cat,
			'label'    => $label,
			'status'   => $status,
			'message'  => $message,
			'suggest'  => 'pass' === $status ? '' : $suggest,
			'module'   => 'pass' === $status ? '' : $module,
		);
	}

	/**
	 * Text for "set this in your SEO plugin" or a fallback.
	 *
	 * @param string $module   Module ID.
	 * @param string $fallback Fallback text.
	 * @return string
	 */
	private function handled_by( $module, $fallback ) {
		$seo     = Crawlbright_Plugin::seo_plugin();
		$modules = Crawlbright_Plugin::modules();
		if ( $seo && ! empty( $modules[ $module ]['overlap'] ) ) {
			/* translators: %s: SEO plugin name. */
			return sprintf( __( '%s is active and handles this. Turn it on in its settings; Crawlbright will not add duplicate tags.', 'crawlbright' ), $seo );
		}
		return $fallback;
	}

	/**
	 * Meta value from a parsed page.
	 *
	 * @param string $page Page key.
	 * @param string $key  Meta key.
	 * @return string
	 */
	private function meta( $page, $key ) {
		$dom = isset( $this->pages[ $page ]['dom'] ) ? $this->pages[ $page ]['dom'] : null;
		return ( $dom && isset( $dom['meta'][ $key ][0] ) ) ? trim( $dom['meta'][ $key ][0] ) : '';
	}

	/**
	 * Robots.txt groups: user-agent (lowercase) => list of [directive, value].
	 *
	 * @return array
	 */
	private function robots_groups() {
		$groups  = array();
		$current = array();
		$in_ua   = false;
		if ( null === $this->robots ) {
			return $groups;
		}
		foreach ( preg_split( '/\r\n|\r|\n/', $this->robots ) as $line ) {
			$line = trim( preg_replace( '/#.*$/', '', $line ) );
			if ( '' === $line || false === strpos( $line, ':' ) ) {
				continue;
			}
			list( $key, $val ) = array_map( 'trim', explode( ':', $line, 2 ) );
			$key               = strtolower( $key );
			if ( 'user-agent' === $key ) {
				if ( ! $in_ua ) {
					$current = array();
				}
				$current[] = strtolower( $val );
				$in_ua     = true;
				foreach ( $current as $ua ) {
					if ( ! isset( $groups[ $ua ] ) ) {
						$groups[ $ua ] = array();
					}
				}
			} else {
				$in_ua = false;
				foreach ( $current as $ua ) {
					$groups[ $ua ][] = array( $key, $val );
				}
			}
		}
		return $groups;
	}

	/**
	 * Is the site root blocked for a user agent (most specific group wins, as in RFC 9309).
	 *
	 * @param string $ua User agent token.
	 * @return bool
	 */
	private function robots_blocks_root( $ua ) {
		$groups = $this->robots_groups();
		$ua     = strtolower( $ua );
		$rules  = isset( $groups[ $ua ] ) ? $groups[ $ua ] : ( isset( $groups['*'] ) ? $groups['*'] : array() );
		$block  = false;
		$allow  = false;
		foreach ( $rules as $rule ) {
			if ( 'disallow' === $rule[0] && '/' === $rule[1] ) {
				$block = true;
			}
			if ( 'allow' === $rule[0] && '/' === $rule[1] ) {
				$allow = true;
			}
		}
		return $block && ! $allow;
	}

	/**
	 * Crawling and indexing checks.
	 *
	 * @param array $robots Robots response.
	 */
	private function check_indexing( $robots ) {
		$cat = 'indexing';
		$home = $this->pages['home'];

		if ( $home['code'] < 200 || $home['code'] >= 400 ) {
			$this->add(
				'home_reachable',
				$cat,
				__( 'Homepage loads', 'crawlbright' ),
				'fail',
				/* translators: 1: HTTP status code, 2: error message. */
				sprintf( __( 'The homepage returned status %1$d. %2$s', 'crawlbright' ), $home['code'], $home['error'] ),
				__( 'Crawlbright checks your site from the server itself. If your host blocks such requests, many checks below cannot run. Ask your host to allow "loopback" requests.', 'crawlbright' )
			);
		} else {
			$this->add( 'home_reachable', $cat, __( 'Homepage loads', 'crawlbright' ), 'pass', __( 'The homepage loads for anonymous visitors.', 'crawlbright' ) );
		}

		if ( ! get_option( 'blog_public' ) ) {
			$this->add( 'search_visibility', $cat, __( 'Search engine visibility', 'crawlbright' ), 'fail', __( '"Discourage search engines from indexing this site" is ticked, so the whole site asks to be left out of search and AI answers.', 'crawlbright' ), __( 'Untick it in Settings → Reading once the site is ready to be found.', 'crawlbright' ) );
		} else {
			$this->add( 'search_visibility', $cat, __( 'Search engine visibility', 'crawlbright' ), 'pass', __( 'The site allows search engines (Settings → Reading).', 'crawlbright' ) );
		}

		if ( 0 === stripos( home_url(), 'https://' ) ) {
			$this->add( 'https', $cat, __( 'HTTPS', 'crawlbright' ), 'pass', __( 'The site address uses HTTPS.', 'crawlbright' ) );
		} else {
			$this->add( 'https', $cat, __( 'HTTPS', 'crawlbright' ), 'fail', __( 'The site address uses plain HTTP. Search engines prefer secure pages and browsers mark HTTP pages as "Not secure".', 'crawlbright' ), __( 'Get a free certificate from your host (most offer Let\'s Encrypt), then switch to HTTPS in Tools → Site Health.', 'crawlbright' ) );
		}

		if ( '' === (string) get_option( 'permalink_structure' ) ) {
			$this->add( 'permalinks', $cat, __( 'Readable URLs', 'crawlbright' ), 'warn', __( 'Links look like ?p=123, which say nothing about the page.', 'crawlbright' ), __( 'Choose "Post name" in Settings → Permalinks. Do this early: it changes every URL.', 'crawlbright' ) );
		} else {
			$this->add( 'permalinks', $cat, __( 'Readable URLs', 'crawlbright' ), 'pass', __( 'Pretty permalinks are on.', 'crawlbright' ) );
		}

		$physical = file_exists( ABSPATH . 'robots.txt' );
		if ( null === $this->robots ) {
			$this->add(
				'robots_txt',
				$cat,
				__( 'robots.txt', 'crawlbright' ),
				'fail',
				/* translators: %d: HTTP status. */
				sprintf( __( '/robots.txt did not load (status %d).', 'crawlbright' ), $robots['code'] ),
				__( 'WordPress normally serves a robots.txt itself. A server rule or another plugin may be blocking it.', 'crawlbright' )
			);
		} else {
			$msg = $physical ? __( 'robots.txt loads. It is a real file on the server, so plugins (including this one) cannot add to it.', 'crawlbright' ) : __( 'robots.txt loads (generated by WordPress).', 'crawlbright' );
			$this->add( 'robots_txt', $cat, __( 'robots.txt', 'crawlbright' ), 'pass', $msg );

			if ( $this->robots_blocks_root( '*' ) ) {
				$this->add( 'robots_block_all', $cat, __( 'robots.txt does not block the site', 'crawlbright' ), 'fail', __( 'robots.txt tells all crawlers to stay out of the whole site (Disallow: /).', 'crawlbright' ), $physical ? __( 'Edit the robots.txt file on your server and remove "Disallow: /" from the "User-agent: *" group.', 'crawlbright' ) : __( 'Untick "Discourage search engines" in Settings → Reading, or check other plugins that edit robots.txt.', 'crawlbright' ) );
			} else {
				$this->add( 'robots_block_all', $cat, __( 'robots.txt does not block the site', 'crawlbright' ), 'pass', __( 'General crawlers may visit the site.', 'crawlbright' ) );
			}

			if ( preg_match( '/^\s*Sitemap:\s*\S+/mi', $this->robots ) ) {
				$this->add( 'robots_sitemap', $cat, __( 'Sitemap listed in robots.txt', 'crawlbright' ), 'pass', __( 'robots.txt points crawlers to your sitemap.', 'crawlbright' ) );
			} else {
				$core_sitemap = Crawlbright_Plugin::sitemap_index_url();
				if ( $physical && '' !== $core_sitemap ) {
					/* translators: %s: sitemap URL. */
					$hint = sprintf( __( 'Add a line "Sitemap: %s" to the robots.txt file.', 'crawlbright' ), $core_sitemap );
				} elseif ( $physical ) {
					$hint = __( 'Add a Sitemap: line to the robots.txt file, pointing at your own XML sitemap.', 'crawlbright' );
				} else {
					$hint = __( 'Turn on the XML sitemap and robots.txt modules.', 'crawlbright' );
				}
				$this->add( 'robots_sitemap', $cat, __( 'Sitemap listed in robots.txt', 'crawlbright' ), 'warn', __( 'robots.txt does not mention a sitemap, so crawlers have to guess where it is.', 'crawlbright' ), $hint, $physical ? '' : 'robots_txt' );
			}
		}

		$candidates       = array();
		$offsite_sitemaps = array();
		if ( null !== $this->robots && preg_match_all( '/^\s*Sitemap:\s*(\S+)/mi', $this->robots, $matches ) ) {
			foreach ( $matches[1] as $listed ) {
				$listed = trim( $listed, " \t\"'<>" );
				if ( $this->is_same_site_url( $listed ) ) {
					$candidates[] = $listed;
				} elseif ( '' !== $listed ) {
					$offsite_sitemaps[] = $listed;
				}
			}
		}
		if ( $offsite_sitemaps ) {
			$this->add(
				'robots_sitemap_offsite',
				$cat,
				__( 'Sitemap URL stays on this site', 'crawlbright' ),
				'warn',
				/* translators: %s: list of URLs. */
				sprintf( __( 'robots.txt lists a sitemap on another site, which was not fetched: %s.', 'crawlbright' ), implode( ', ', $offsite_sitemaps ) ),
				__( 'Point the Sitemap line at your own site\'s sitemap so crawlers and this check stay on your domain.', 'crawlbright' )
			);
		}
		$core_sitemap = Crawlbright_Plugin::sitemap_index_url();
		if ( '' !== $core_sitemap ) {
			$candidates[] = $core_sitemap;
		}
		// Common paths used by other sitemap plugins; only fetched if they stay on this site.
		foreach ( array( home_url( '/sitemap_index.xml' ), home_url( '/sitemap.xml' ) ) as $fallback ) {
			$candidates[] = $fallback;
		}
		$found = '';
		foreach ( array_unique( $candidates ) as $url ) {
			if ( ! $this->is_same_site_url( $url ) ) {
				continue;
			}
			$r = $this->fetch( $url );
			if ( 200 === $r['code'] && ( false !== stripos( $r['body'], '<urlset' ) || false !== stripos( $r['body'], '<sitemapindex' ) ) ) {
				$found = $url;
				break;
			}
		}
		if ( $found ) {
			/* translators: %s: sitemap URL. */
			$this->add( 'xml_sitemap', $cat, __( 'XML sitemap', 'crawlbright' ), 'pass', sprintf( __( 'Sitemap found at %s.', 'crawlbright' ), $found ) );
		} else {
			$this->add( 'xml_sitemap', $cat, __( 'XML sitemap', 'crawlbright' ), 'fail', __( 'No working XML sitemap was found. A sitemap lists every page so crawlers do not miss any.', 'crawlbright' ), $this->handled_by( 'sitemap', __( 'Turn on the XML sitemap module (uses the sitemap built into WordPress).', 'crawlbright' ) ), 'sitemap' );
		}

		$noindex = false;
		$robots_meta = strtolower( $this->meta( 'home', 'robots' ) );
		$xrt         = isset( $home['headers']['x-robots-tag'] ) ? strtolower( implode( ',', (array) $home['headers']['x-robots-tag'] ) ) : '';
		if ( false !== strpos( $robots_meta . ' ' . $xrt, 'noindex' ) ) {
			$noindex = true;
		}
		if ( $noindex ) {
			$this->add( 'home_noindex', $cat, __( 'Homepage can be indexed', 'crawlbright' ), 'fail', __( 'The homepage carries a "noindex" instruction, so it will be dropped from search and AI results.', 'crawlbright' ), __( 'Check Settings → Reading and your SEO or maintenance plugins.', 'crawlbright' ) );
		} else {
			$this->add( 'home_noindex', $cat, __( 'Homepage can be indexed', 'crawlbright' ), 'pass', __( 'No noindex found on the homepage.', 'crawlbright' ) );
		}

		$front_is_page = 'page' === get_option( 'show_on_front' ) && get_option( 'page_on_front' );
		$canon         = isset( $home['dom']['canonical'] ) ? $home['dom']['canonical'] : array();
		if ( 1 === count( $canon ) ) {
			$this->add( 'canonical_home', $cat, __( 'Canonical link on homepage', 'crawlbright' ), 'pass', __( 'The homepage names its preferred URL.', 'crawlbright' ) );
		} elseif ( count( $canon ) > 1 ) {
			$this->add( 'canonical_home', $cat, __( 'Canonical link on homepage', 'crawlbright' ), 'fail', __( 'The homepage has more than one canonical link, which confuses crawlers.', 'crawlbright' ), __( 'Two plugins or the theme and a plugin both add one. Keep only one source.', 'crawlbright' ) );
		} else {
			$this->add( 'canonical_home', $cat, __( 'Canonical link on homepage', 'crawlbright' ), 'warn', __( 'The homepage has no canonical link, so copies such as ?utm=… may be indexed separately.', 'crawlbright' ), $front_is_page ? __( 'Your theme may have removed the WordPress canonical tag. Check with the theme author.', 'crawlbright' ) : $this->handled_by( 'canonical', __( 'Turn on the canonical links module.', 'crawlbright' ) ), $front_is_page ? '' : 'canonical' );
		}

		if ( isset( $this->pages['post'] ) ) {
			$pc = isset( $this->pages['post']['dom']['canonical'] ) ? count( $this->pages['post']['dom']['canonical'] ) : 0;
			if ( 1 === $pc ) {
				$this->add( 'canonical_post', $cat, __( 'Canonical link on posts', 'crawlbright' ), 'pass', __( 'Posts name their preferred URL.', 'crawlbright' ) );
			} else {
				$this->add(
					'canonical_post',
					$cat,
					__( 'Canonical link on posts', 'crawlbright' ),
					$pc ? 'fail' : 'warn',
					/* translators: %d: number of canonical links. */
					sprintf( __( 'The sample post has %d canonical links (expected 1).', 'crawlbright' ), $pc ),
					__( 'WordPress adds this by default; your theme or another plugin has changed it.', 'crawlbright' )
				);
			}
		}

		if ( '' === (string) get_option( 'permalink_structure' ) ) {
			$probe = $this->fetch( home_url( '/?p=2147483647' ) );
		} else {
			$probe = $this->fetch( home_url( '/crawlbright-check-' . wp_generate_password( 10, false ) . '/' ) );
		}
		if ( 404 === $probe['code'] ) {
			$this->add( 'not_found', $cat, __( 'Missing pages return 404', 'crawlbright' ), 'pass', __( 'A made-up URL correctly returns "404 Not Found".', 'crawlbright' ) );
		} else {
			$this->add(
				'not_found',
				$cat,
				__( 'Missing pages return 404', 'crawlbright' ),
				'warn',
				/* translators: %d: HTTP status. */
				sprintf( __( 'A made-up URL returned status %d instead of 404 ("soft 404"). Crawlers may index empty pages.', 'crawlbright' ), $probe['code'] ),
				__( 'Check redirect plugins that send every missing page to the homepage.', 'crawlbright' )
			);
		}

		if ( '1' === (string) get_option( 'wp_attachment_pages_enabled', '0' ) && ! Crawlbright_Plugin::module_active( 'thin_pages' ) ) {
			$this->add( 'attachment_pages', $cat, __( 'Attachment pages', 'crawlbright' ), 'warn', __( 'Every uploaded image has its own almost-empty page that search engines can index.', 'crawlbright' ), $this->handled_by( 'thin_pages', __( 'Turn on the thin page clean-up module to send those URLs to the file itself.', 'crawlbright' ) ), 'thin_pages' );
		} else {
			$this->add( 'attachment_pages', $cat, __( 'Attachment pages', 'crawlbright' ), 'pass', __( 'Attachment pages are off or redirected.', 'crawlbright' ) );
		}
	}

	/**
	 * On-page checks.
	 */
	private function check_onpage() {
		$cat  = 'onpage';
		$home = isset( $this->pages['home']['dom'] ) ? $this->pages['home']['dom'] : null;
		if ( ! $home ) {
			return;
		}

		if ( ! current_theme_supports( 'title-tag' ) && ! wp_is_block_theme() ) {
			$this->add( 'title_support', $cat, __( 'Theme lets WordPress manage titles', 'crawlbright' ), 'warn', __( 'Your theme writes its own <title> tag, so SEO tools cannot change it.', 'crawlbright' ), __( 'Consider a modern theme; ask the theme author to add support for "title-tag".', 'crawlbright' ) );
		} else {
			$this->add( 'title_support', $cat, __( 'Theme lets WordPress manage titles', 'crawlbright' ), 'pass', __( 'Page titles are managed by WordPress.', 'crawlbright' ) );
		}

		$titles = $home['title'];
		$title  = isset( $titles[0] ) ? $titles[0] : '';
		$len    = function_exists( 'mb_strlen' ) ? mb_strlen( $title ) : strlen( $title );
		if ( 1 !== count( $titles ) || '' === $title ) {
			/* translators: %d: count. */
			$this->add( 'title_home', $cat, __( 'Homepage title', 'crawlbright' ), 'fail', sprintf( __( 'Found %d <title> tags on the homepage (expected exactly one with text).', 'crawlbright' ), count( $titles ) ), __( 'Set a site title in Settings → General and check that only one plugin or theme prints the title.', 'crawlbright' ) );
		} elseif ( $len < 10 || $len > 65 ) {
			/* translators: 1: title, 2: length. */
			$this->add( 'title_home', $cat, __( 'Homepage title', 'crawlbright' ), 'warn', sprintf( __( 'Title "%1$s" is %2$d characters. About 30–60 characters works best in results.', 'crawlbright' ), $title, $len ), __( 'Describe what you do in the site title and tagline (Settings → General).', 'crawlbright' ) );
		} else {
			/* translators: %s: title. */
			$this->add( 'title_home', $cat, __( 'Homepage title', 'crawlbright' ), 'pass', sprintf( __( 'Title: "%s".', 'crawlbright' ), $title ) );
		}

		$tagline = get_bloginfo( 'description' );
		if ( '' === trim( $tagline ) || in_array( $tagline, array( 'Just another WordPress site', __( 'Just another WordPress site' ) ), true ) ) { // phpcs:ignore WordPress.WP.I18n.MissingArgDomain -- intentionally compares with the core translation.
			$this->add( 'tagline', $cat, __( 'Site tagline', 'crawlbright' ), 'warn', __( 'The tagline is empty or still the WordPress default. It is often used as the homepage description.', 'crawlbright' ), __( 'Write one sentence about what you offer in Settings → General → Tagline.', 'crawlbright' ) );
		} else {
			$this->add( 'tagline', $cat, __( 'Site tagline', 'crawlbright' ), 'pass', __( 'A custom tagline is set.', 'crawlbright' ) );
		}

		foreach ( array( 'home' => __( 'homepage', 'crawlbright' ), 'post' => __( 'sample post', 'crawlbright' ) ) as $key => $where ) {
			if ( empty( $this->pages[ $key ]['dom'] ) ) {
				continue;
			}
			$desc = $this->meta( $key, 'description' );
			$dl   = function_exists( 'mb_strlen' ) ? mb_strlen( $desc ) : strlen( $desc );
			$lab  = 'home' === $key ? __( 'Meta description on homepage', 'crawlbright' ) : __( 'Meta description on posts', 'crawlbright' );
			if ( '' === $desc ) {
				/* translators: %s: page name. */
				$this->add( 'meta_desc_' . $key, $cat, $lab, 'fail', sprintf( __( 'The %s has no meta description, so search engines and AI tools pick a random snippet.', 'crawlbright' ), $where ), $this->handled_by( 'meta_description', __( 'Turn on the meta descriptions module. You can then write a custom one per post.', 'crawlbright' ) ), 'meta_description' );
			} elseif ( $dl < 50 || $dl > 165 ) {
				/* translators: 1: page name, 2: length. */
				$this->add( 'meta_desc_' . $key, $cat, $lab, 'warn', sprintf( __( 'The %1$s description is %2$d characters. Aim for roughly 70–160.', 'crawlbright' ), $where, $dl ), __( 'Rewrite it as one or two clear sentences.', 'crawlbright' ) );
			} else {
				/* translators: %s: page name. */
				$this->add( 'meta_desc_' . $key, $cat, $lab, 'pass', sprintf( __( 'The %s has a good meta description.', 'crawlbright' ), $where ) );
			}

			$h1  = (int) $this->pages[ $key ]['dom']['h1'];
			$hid = 'h1_' . $key;
			$hl  = 'home' === $key ? __( 'One main heading on homepage', 'crawlbright' ) : __( 'One main heading on posts', 'crawlbright' );
			if ( 1 === $h1 ) {
				$this->add( $hid, $cat, $hl, 'pass', __( 'Exactly one H1 heading.', 'crawlbright' ) );
			} else {
				/* translators: 1: page name, 2: count. */
				$this->add( $hid, $cat, $hl, 'warn', sprintf( __( 'The %1$s has %2$d H1 headings. One clear main heading helps crawlers and screen readers understand the page.', 'crawlbright' ), $where, $h1 ), __( 'Use a single H1 for the page title and H2/H3 for sections. Some themes hide the homepage title; ask the theme author.', 'crawlbright' ) );
			}
		}

		global $wpdb;
		$missing = (int) $wpdb->get_var( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- one-off count during a manual scan.
			"SELECT COUNT(p.ID) FROM {$wpdb->posts} p LEFT JOIN {$wpdb->postmeta} m ON ( m.post_id = p.ID AND m.meta_key = '_wp_attachment_image_alt' ) WHERE p.post_type = 'attachment' AND p.post_mime_type LIKE 'image/%' AND ( m.meta_value IS NULL OR m.meta_value = '' )"
		);
		if ( $missing > 0 ) {
			/* translators: %d: number of images. */
			$this->add( 'img_alt_library', $cat, __( 'Image alt text in Media Library', 'crawlbright' ), 'warn', sprintf( _n( '%d image has no alt text.', '%d images have no alt text.', $missing, 'crawlbright' ), $missing ), Crawlbright_Plugin::module_active( 'image_alt' ) ? __( 'The fallback alt module already fills these in from image titles. Real descriptions in Media → Library → Alternative Text are still better.', 'crawlbright' ) : __( 'Describe each image in Media → Library → Alternative Text. As a stop-gap, the fallback alt module uses image titles.', 'crawlbright' ), Crawlbright_Plugin::module_active( 'image_alt' ) ? '' : 'image_alt' );
		} else {
			$this->add( 'img_alt_library', $cat, __( 'Image alt text in Media Library', 'crawlbright' ), 'pass', __( 'Every image in the Media Library has alt text.', 'crawlbright' ) );
		}

		$no_alt = (int) $home['imgs_no_alt'] + ( isset( $this->pages['post']['dom'] ) ? (int) $this->pages['post']['dom']['imgs_no_alt'] : 0 );
		if ( $no_alt ) {
			/* translators: %d: count. */
			$this->add( 'img_alt_page', $cat, __( 'Images on pages have alt attributes', 'crawlbright' ), 'warn', sprintf( __( '%d images on the homepage and sample post have no alt attribute at all.', 'crawlbright' ), $no_alt ), __( 'Add alt text in the editor. Theme images without alt need a fix from the theme author.', 'crawlbright' ), 'image_alt' );
		} else {
			$this->add( 'img_alt_page', $cat, __( 'Images on pages have alt attributes', 'crawlbright' ), 'pass', __( 'All checked images have an alt attribute.', 'crawlbright' ) );
		}

		if ( '' === $home['lang'] ) {
			$this->add( 'lang', $cat, __( 'Page language declared', 'crawlbright' ), 'warn', __( 'The <html> tag has no lang attribute, so the language has to be guessed.', 'crawlbright' ), __( 'Your theme should call language_attributes(); ask the theme author.', 'crawlbright' ) );
		} else {
			/* translators: %s: language code. */
			$this->add( 'lang', $cat, __( 'Page language declared', 'crawlbright' ), 'pass', sprintf( __( 'Language: %s.', 'crawlbright' ), $home['lang'] ) );
		}

		if ( has_site_icon() ) {
			$this->add( 'site_icon', $cat, __( 'Site icon', 'crawlbright' ), 'pass', __( 'A site icon is set (shown next to your result in Google).', 'crawlbright' ) );
		} else {
			$this->add( 'site_icon', $cat, __( 'Site icon', 'crawlbright' ), 'warn', __( 'No site icon. Search results and browser tabs show a generic icon.', 'crawlbright' ), __( 'Upload a square image of at least 512×512 px in Appearance → Customize → Site Identity (or Settings → General).', 'crawlbright' ) );
		}
	}

	/**
	 * Social checks.
	 */
	private function check_social() {
		$cat = 'social';
		if ( empty( $this->pages['home']['dom'] ) ) {
			return;
		}
		$need    = array( 'og:title', 'og:description', 'og:image', 'og:url', 'og:type' );
		$missing = array();
		foreach ( array( 'home', 'post' ) as $key ) {
			if ( empty( $this->pages[ $key ]['dom'] ) ) {
				continue;
			}
			foreach ( $need as $tag ) {
				if ( '' === $this->meta( $key, $tag ) ) {
					$missing[ $tag ] = $tag;
				}
			}
		}
		if ( ! $missing ) {
			$this->add( 'open_graph', $cat, __( 'Open Graph tags', 'crawlbright' ), 'pass', __( 'Shared links get a proper title, description and image.', 'crawlbright' ) );
		} else {
			$status = count( $missing ) >= 4 ? 'fail' : 'warn';
			/* translators: %s: list of tags. */
			$this->add( 'open_graph', $cat, __( 'Open Graph tags', 'crawlbright' ), $status, sprintf( __( 'Missing: %s. Links shared on Facebook, LinkedIn, Slack or WhatsApp may look bare.', 'crawlbright' ), implode( ', ', $missing ) ), $this->handled_by( 'open_graph', __( 'Turn on the Open Graph module. Set a default share image for pages without a featured image.', 'crawlbright' ) ), 'open_graph' );
		}
		if ( '' !== $this->meta( 'home', 'twitter:card' ) ) {
			$this->add( 'twitter_card', $cat, __( 'X (Twitter) card', 'crawlbright' ), 'pass', __( 'A twitter:card tag is present.', 'crawlbright' ) );
		} else {
			$this->add( 'twitter_card', $cat, __( 'X (Twitter) card', 'crawlbright' ), 'warn', __( 'No twitter:card tag, so links on X show as plain text.', 'crawlbright' ), $this->handled_by( 'open_graph', __( 'Turn on the Open Graph module (it adds X cards too).', 'crawlbright' ) ), 'open_graph' );
		}
	}

	/**
	 * Structured data checks.
	 */
	private function check_structured() {
		$cat = 'structured';
		if ( empty( $this->pages['home']['dom'] ) ) {
			return;
		}
		$home  = $this->pages['home']['dom'];
		$types = $home['jsonld'];
		$bad   = (int) $home['jsonld_bad'] + ( isset( $this->pages['post']['dom'] ) ? (int) $this->pages['post']['dom']['jsonld_bad'] : 0 );
		if ( $bad ) {
			/* translators: %d: count. */
			$this->add( 'jsonld_valid', $cat, __( 'Structured data is valid JSON', 'crawlbright' ), 'fail', sprintf( __( '%d JSON-LD blocks could not be read. Search engines ignore broken blocks.', 'crawlbright' ), $bad ), __( 'Find which plugin or theme prints them and test the page in Google\'s Rich Results Test.', 'crawlbright' ) );
		}
		if ( ! $types ) {
			$this->add( 'jsonld', $cat, __( 'Structured data present', 'crawlbright' ), 'fail', __( 'No schema.org JSON-LD on the homepage. Structured data tells search engines and AI tools exactly who you are.', 'crawlbright' ), $this->handled_by( 'schema', __( 'Turn on the structured data module.', 'crawlbright' ) ), 'schema' );
		} else {
			/* translators: %s: list of types. */
			$this->add( 'jsonld', $cat, __( 'Structured data present', 'crawlbright' ), 'pass', sprintf( __( 'Found types: %s.', 'crawlbright' ), implode( ', ', array_unique( $types ) ) ) );
		}
		$org_types = array( 'Organization', 'Corporation', 'LocalBusiness', 'Person', 'Store', 'OnlineStore', 'Restaurant', 'ProfessionalService', 'NGO', 'EducationalOrganization' );
		if ( array_intersect( $org_types, $types ) ) {
			$this->add( 'jsonld_org', $cat, __( 'Organization or person described', 'crawlbright' ), 'pass', __( 'The homepage says who is behind the site.', 'crawlbright' ) );
		} else {
			$this->add( 'jsonld_org', $cat, __( 'Organization or person described', 'crawlbright' ), 'warn', __( 'No Organization, LocalBusiness or Person data. This is how search engines and assistants learn your name, logo and profiles.', 'crawlbright' ), $this->handled_by( 'schema', __( 'Turn on the structured data module and fill in the name and profile links.', 'crawlbright' ) ), 'schema' );
		}
		if ( in_array( 'WebSite', $types, true ) ) {
			$this->add( 'jsonld_website', $cat, __( 'WebSite data', 'crawlbright' ), 'pass', __( 'WebSite data with the site name is present.', 'crawlbright' ) );
		} else {
			$this->add( 'jsonld_website', $cat, __( 'WebSite data', 'crawlbright' ), 'warn', __( 'No WebSite data. Google uses it to show your site name in results.', 'crawlbright' ), $this->handled_by( 'schema', __( 'Turn on the structured data module.', 'crawlbright' ) ), 'schema' );
		}
		if ( isset( $this->pages['post']['dom'] ) && 'post' === get_post_type( $this->pages['post']['id'] ) ) {
			$ptypes = $this->pages['post']['dom']['jsonld'];
			if ( array_intersect( array( 'Article', 'BlogPosting', 'NewsArticle', 'TechArticle' ), $ptypes ) ) {
				$this->add( 'jsonld_article', $cat, __( 'Article data on posts', 'crawlbright' ), 'pass', __( 'Posts carry Article data (headline, dates, author).', 'crawlbright' ) );
			} else {
				$this->add( 'jsonld_article', $cat, __( 'Article data on posts', 'crawlbright' ), 'warn', __( 'Posts have no Article/BlogPosting data with author and dates.', 'crawlbright' ), $this->handled_by( 'schema', __( 'Turn on the structured data module.', 'crawlbright' ) ), 'schema' );
			}
		}
	}

	/**
	 * AI search and agent checks.
	 */
	private function check_ai() {
		$cat = 'ai';

		$llms = $this->fetch( home_url( '/llms.txt' ) );
		if ( 200 === $llms['code'] && 0 === strpos( ltrim( $llms['body'] ), '# ' ) ) {
			$this->add( 'llms_txt', $cat, __( 'llms.txt', 'crawlbright' ), 'pass', __( '/llms.txt exists and starts with a title, as the llmstxt.org proposal describes.', 'crawlbright' ) );
		} elseif ( 200 === $llms['code'] && false === stripos( (string) $llms['ctype'], 'html' ) ) {
			$this->add( 'llms_txt', $cat, __( 'llms.txt', 'crawlbright' ), 'warn', __( '/llms.txt exists but does not start with "# Site name".', 'crawlbright' ), __( 'Start the file with a Markdown H1 line, a "> summary" line, then lists of key links.', 'crawlbright' ) );
		} else {
			$this->add( 'llms_txt', $cat, __( 'llms.txt', 'crawlbright' ), 'fail', __( 'No /llms.txt. This short Markdown file gives AI assistants a summary of your site and its most important pages.', 'crawlbright' ), file_exists( ABSPATH . 'llms.txt' ) ? __( 'A llms.txt file exists on disk but did not load; check server rules.', 'crawlbright' ) : __( 'Turn on the llms.txt module. It builds the file from your pages and posts and updates itself.', 'crawlbright' ), file_exists( ABSPATH . 'llms.txt' ) ? '' : 'llms_txt' );
		}

		if ( null !== $this->robots ) {
			$blocked_search   = array();
			$blocked_training = array();
			foreach ( Crawlbright_Plugin::ai_bots() as $ua => $info ) {
				if ( $this->robots_blocks_root( $ua ) ) {
					if ( 'training' === $info['type'] ) {
						$blocked_training[] = $ua;
					} else {
						$blocked_search[] = $ua;
					}
				}
			}
			$fix_module = file_exists( ABSPATH . 'robots.txt' ) ? '' : 'robots_txt';
			if ( $blocked_search ) {
				/* translators: %s: list of bots. */
				$this->add( 'ai_search_bots', $cat, __( 'AI search crawlers allowed', 'crawlbright' ), 'fail', sprintf( __( 'robots.txt blocks crawlers that fetch pages for AI answers and citations: %s. Your site cannot be quoted or linked by those assistants.', 'crawlbright' ), implode( ', ', $blocked_search ) ), __( 'Remove those Disallow rules, or set the AI policy to "Allow AI search, block training" in the robots.txt module.', 'crawlbright' ), $fix_module );
			} else {
				$this->add( 'ai_search_bots', $cat, __( 'AI search crawlers allowed', 'crawlbright' ), 'pass', __( 'robots.txt lets ChatGPT, Claude, Perplexity, Google and Bing search crawlers in.', 'crawlbright' ) );
			}
			if ( $blocked_training ) {
				/* translators: %s: list of bots. */
				$this->add( 'ai_training_bots', $cat, __( 'AI training crawlers', 'crawlbright' ), 'info', sprintf( __( 'Blocked from training use: %s. This is your choice and does not affect AI search answers.', 'crawlbright' ), implode( ', ', $blocked_training ) ) );
			} else {
				$this->add( 'ai_training_bots', $cat, __( 'AI training crawlers', 'crawlbright' ), 'info', __( 'AI training crawlers are allowed. If you prefer to opt out, choose "Allow AI search, block training" in the robots.txt module.', 'crawlbright' ) );
			}
			if ( preg_match( '/^\s*Content-Signal:/mi', $this->robots ) ) {
				$this->add( 'content_signals', $cat, __( 'Content use preferences', 'crawlbright' ), 'pass', __( 'robots.txt states how your content may be used (search, AI answers, AI training).', 'crawlbright' ) );
			} else {
				$this->add( 'content_signals', $cat, __( 'Content use preferences', 'crawlbright' ), 'warn', __( 'robots.txt does not say whether your content may be used for search, AI answers or AI training (Content-Signal line, contentsignals.org).', 'crawlbright' ), __( 'Turn on the robots.txt module and pick your preferences.', 'crawlbright' ), $fix_module );
			}
		}

		$normal = (int) $this->pages['home']['code'];
		if ( $normal >= 200 && $normal < 400 ) {
			$blocked = array();
			foreach ( array(
				'GPTBot'        => 'Mozilla/5.0 AppleWebKit/537.36 (KHTML, like Gecko; compatible; GPTBot/1.2; +https://openai.com/gptbot)',
				'ClaudeBot'     => 'Mozilla/5.0 AppleWebKit/537.36 (KHTML, like Gecko; compatible; ClaudeBot/1.0; +claudebot@anthropic.com)',
				'PerplexityBot' => 'Mozilla/5.0 AppleWebKit/537.36 (KHTML, like Gecko; compatible; PerplexityBot/1.0; +https://perplexity.ai/perplexitybot)',
			) as $name => $ua ) {
				$r = $this->fetch( home_url( '/' ), $ua );
				if ( $r['code'] < 200 || $r['code'] >= 400 ) {
					$blocked[] = $name . ' (' . $r['code'] . ')';
				}
			}
			if ( $blocked ) {
				/* translators: %s: list of bots and status codes. */
				$this->add( 'ai_firewall', $cat, __( 'Security tools let AI crawlers through', 'crawlbright' ), 'fail', sprintf( __( 'Requests that identify as AI crawlers were refused: %s. A firewall, CDN or security plugin is blocking them even if robots.txt allows them.', 'crawlbright' ), implode( ', ', $blocked ) ), __( 'Check bot settings in your security plugin, host firewall or CDN (for example "Block AI bots" switches). Note: this test runs from your own server, so CDN rules may not show up here.', 'crawlbright' ) );
			} else {
				$this->add( 'ai_firewall', $cat, __( 'Security tools let AI crawlers through', 'crawlbright' ), 'pass', __( 'Requests identifying as GPTBot, ClaudeBot and PerplexityBot got the page. (Tested from your server; a CDN in front may still behave differently.)', 'crawlbright' ) );
			}
		}

		$snippet = strtolower( $this->meta( 'home', 'robots' ) );
		if ( preg_match( '/nosnippet|max-snippet:\s*0/', $snippet ) ) {
			$this->add( 'snippets', $cat, __( 'Snippets allowed', 'crawlbright' ), 'warn', __( 'The homepage forbids text snippets (nosnippet). Google also keeps such pages out of AI Overviews.', 'crawlbright' ), __( 'Remove nosnippet unless you really want no preview text.', 'crawlbright' ) );
		} else {
			$this->add( 'snippets', $cat, __( 'Snippets allowed', 'crawlbright' ), 'pass', __( 'Search engines may show text from your pages, including in AI summaries.', 'crawlbright' ) );
		}

		if ( isset( $this->pages['post']['dom'] ) ) {
			if ( in_array( 'text/markdown', $this->pages['post']['dom']['alternates'], true ) ) {
				$this->add( 'markdown', $cat, __( 'Text version for AI agents', 'crawlbright' ), 'pass', __( 'Posts link to a clean Markdown version.', 'crawlbright' ) );
			} else {
				$this->add( 'markdown', $cat, __( 'Text version for AI agents', 'crawlbright' ), 'warn', __( 'Posts have no plain-text/Markdown version. Agents must dig the text out of menus, scripts and widgets.', 'crawlbright' ), __( 'Turn on the Markdown versions module.', 'crawlbright' ), 'markdown' );
			}
		}

		$rest = $this->fetch( rest_url() );
		if ( 200 === $rest['code'] && is_array( json_decode( $rest['body'], true ) ) ) {
			$this->add( 'rest_api', $cat, __( 'Machine-readable API', 'crawlbright' ), 'pass', __( 'The WordPress REST API answers, so tools and agents can read public content as data.', 'crawlbright' ) );
		} else {
			/* translators: %d: status. */
			$this->add( 'rest_api', $cat, __( 'Machine-readable API', 'crawlbright' ), 'info', sprintf( __( 'The REST API did not answer publicly (status %d). That is fine if you turned it off on purpose.', 'crawlbright' ), $rest['code'] ) );
		}

		if ( isset( $this->pages['home']['dom'] ) ) {
			$alts = $this->pages['home']['dom']['alternates'];
			if ( in_array( 'application/rss+xml', $alts, true ) || in_array( 'application/atom+xml', $alts, true ) ) {
				$this->add( 'feed', $cat, __( 'Feed discoverable', 'crawlbright' ), 'pass', __( 'The homepage links to your RSS feed, an easy way for tools to follow new content.', 'crawlbright' ) );
			} else {
				$this->add( 'feed', $cat, __( 'Feed discoverable', 'crawlbright' ), 'warn', __( 'No RSS feed link in the page head.', 'crawlbright' ), __( 'Turn on the feed discovery links module.', 'crawlbright' ), 'feed_links' );
			}
		}
	}

	/**
	 * Speed and mobile checks.
	 */
	private function check_performance() {
		$cat  = 'performance';
		$page = $this->pages['home'];
		if ( empty( $page['dom'] ) ) {
			return;
		}
		$dom = $page['dom'];
		$t   = $page['time'];
		/* translators: %s: seconds. */
		$msg = sprintf( __( 'The homepage took %s s to download from the server.', 'crawlbright' ), number_format_i18n( $t, 2 ) );
		if ( $t < 0.8 ) {
			$this->add( 'response_time', $cat, __( 'Server response time', 'crawlbright' ), 'pass', $msg );
		} else {
			$this->add( 'response_time', $cat, __( 'Server response time', 'crawlbright' ), $t < 1.8 ? 'warn' : 'fail', $msg, __( 'Use page caching (many hosts include it) and remove heavy plugins you do not need. Check Core Web Vitals in Google Search Console.', 'crawlbright' ) );
		}

		$kb = strlen( $page['body'] ) / 1024;
		/* translators: %s: size in KB. */
		$msg = sprintf( __( 'Homepage HTML is %s KB.', 'crawlbright' ), number_format_i18n( $kb ) );
		$this->add( 'html_size', $cat, __( 'Page size', 'crawlbright' ), $kb < 300 ? 'pass' : 'warn', $msg, __( 'Very large HTML slows phones and some crawlers only read the first part. Look for page builders inlining a lot of code.', 'crawlbright' ) );

		$enc = isset( $page['headers']['content-encoding'] ) ? strtolower( implode( ',', (array) $page['headers']['content-encoding'] ) ) : '';
		if ( preg_match( '/gzip|br|deflate|zstd/', $enc ) ) {
			$this->add( 'compression', $cat, __( 'Compression', 'crawlbright' ), 'pass', __( 'Pages are sent compressed.', 'crawlbright' ) );
		} else {
			$this->add( 'compression', $cat, __( 'Compression', 'crawlbright' ), 'warn', __( 'The homepage was not sent compressed (gzip or Brotli).', 'crawlbright' ), __( 'Ask your host to turn on compression, or use a caching plugin that enables it.', 'crawlbright' ) );
		}

		if ( $dom['head_js'] > 3 ) {
			/* translators: %d: count. */
			$this->add( 'render_blocking', $cat, __( 'Render-blocking scripts', 'crawlbright' ), 'warn', sprintf( __( '%d scripts in the page head load without async or defer and delay the first paint.', 'crawlbright' ), $dom['head_js'] ), __( 'Use a performance plugin to defer non-critical scripts, and drop plugins you do not use.', 'crawlbright' ) );
		} else {
			$this->add( 'render_blocking', $cat, __( 'Render-blocking scripts', 'crawlbright' ), 'pass', __( 'Few or no blocking scripts in the head.', 'crawlbright' ) );
		}

		if ( $dom['imgs'] > 0 && $dom['imgs_no_dim'] > 0 ) {
			/* translators: %d: count. */
			$this->add( 'img_dimensions', $cat, __( 'Image sizes set', 'crawlbright' ), 'warn', sprintf( __( '%d images have no width/height, which makes the layout jump while loading (CLS).', 'crawlbright' ), $dom['imgs_no_dim'] ), __( 'Insert images through the editor/Media Library so WordPress adds sizes, or ask the theme author.', 'crawlbright' ) );
		} else {
			$this->add( 'img_dimensions', $cat, __( 'Image sizes set', 'crawlbright' ), 'pass', __( 'Images declare their size.', 'crawlbright' ) );
		}

		if ( $dom['imgs'] > 3 && 0 === $dom['imgs_lazy'] ) {
			$this->add( 'lazy_load', $cat, __( 'Lazy loading', 'crawlbright' ), 'warn', __( 'None of the homepage images load lazily, so the browser downloads all of them up front.', 'crawlbright' ), __( 'WordPress lazy-loads images it outputs. Images hard-coded by the theme or a page builder may need its own setting.', 'crawlbright' ) );
		} else {
			$this->add( 'lazy_load', $cat, __( 'Lazy loading', 'crawlbright' ), 'pass', __( 'Images below the fold can load lazily.', 'crawlbright' ) );
		}

		$viewport = $this->meta( 'home', 'viewport' );
		if ( '' === $viewport ) {
			$this->add( 'viewport', $cat, __( 'Mobile viewport', 'crawlbright' ), 'fail', __( 'No viewport meta tag: phones will show a zoomed-out desktop page. Google indexes the mobile version first.', 'crawlbright' ), __( 'Use a responsive theme.', 'crawlbright' ) );
		} else {
			$this->add( 'viewport', $cat, __( 'Mobile viewport', 'crawlbright' ), 'pass', __( 'The page is set up for mobile screens.', 'crawlbright' ) );
		}

		if ( 0 === stripos( home_url(), 'https://' ) && $dom['http_res'] > 0 ) {
			/* translators: %d: count. */
			$this->add( 'mixed_content', $cat, __( 'No insecure resources', 'crawlbright' ), 'fail', sprintf( __( '%d images, scripts or styles load over plain HTTP on an HTTPS page and may be blocked by browsers.', 'crawlbright' ), $dom['http_res'] ), __( 'Update old http:// links in your content and theme settings to https://.', 'crawlbright' ) );
		} elseif ( 0 === stripos( home_url(), 'https://' ) ) {
			$this->add( 'mixed_content', $cat, __( 'No insecure resources', 'crawlbright' ), 'pass', __( 'Everything loads over HTTPS.', 'crawlbright' ) );
		}
	}
}
