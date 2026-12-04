<?php
/**
 * Admin screens.
 *
 * @package Crawlbright
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Admin UI.
 */
class Crawlbright_Admin {

	const SLUG = 'crawlbright';

	/**
	 * Hooks.
	 */
	public static function init() {
		add_action( 'admin_menu', array( __CLASS__, 'menu' ) );
		add_action( 'admin_init', array( __CLASS__, 'register_settings' ) );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'assets' ) );
		add_action( 'admin_post_crawlbright_scan', array( __CLASS__, 'handle_scan' ) );
		add_action( 'admin_post_crawlbright_module', array( __CLASS__, 'handle_module' ) );
		add_action( 'add_meta_boxes', array( __CLASS__, 'meta_box' ) );
		add_action( 'save_post', array( __CLASS__, 'save_meta' ), 10, 2 );
		add_filter( 'plugin_action_links_' . plugin_basename( CRAWLBRIGHT_FILE ), array( __CLASS__, 'action_links' ) );
	}

	/**
	 * Menu.
	 */
	public static function menu() {
		add_menu_page(
			__( 'Crawlbright', 'crawlbright' ),
			__( 'Crawlbright', 'crawlbright' ),
			'manage_options',
			self::SLUG,
			array( __CLASS__, 'render' ),
			'dashicons-visibility',
			81
		);
	}

	/**
	 * Settings link on plugins screen.
	 *
	 * @param array $links Links.
	 * @return array
	 */
	public static function action_links( $links ) {
		array_unshift( $links, '<a href="' . esc_url( admin_url( 'admin.php?page=' . self::SLUG ) ) . '">' . esc_html__( 'Run check', 'crawlbright' ) . '</a>' );
		return $links;
	}

	/**
	 * Styles.
	 *
	 * @param string $hook Hook.
	 */
	public static function assets( $hook ) {
		if ( 'toplevel_page_' . self::SLUG === $hook ) {
			wp_enqueue_style( 'crawlbright-admin', CRAWLBRIGHT_URL . 'assets/admin.css', array(), CRAWLBRIGHT_VERSION );
		}
	}

	/**
	 * Register settings.
	 */
	public static function register_settings() {
		register_setting(
			'crawlbright',
			Crawlbright_Plugin::OPTION,
			array(
				'type'              => 'array',
				'sanitize_callback' => array( __CLASS__, 'sanitize' ),
				'default'           => Crawlbright_Plugin::defaults(),
			)
		);
	}

	/**
	 * Sanitize settings.
	 *
	 * @param mixed $input Input.
	 * @return array
	 */
	public static function sanitize( $input ) {
		$input = is_array( $input ) ? $input : array();
		$out   = Crawlbright_Plugin::defaults();
		foreach ( array_keys( Crawlbright_Plugin::modules() ) as $id ) {
			$out['modules'][ $id ] = empty( $input['modules'][ $id ] ) ? 0 : 1;
		}
		$out['home_description'] = isset( $input['home_description'] ) ? sanitize_textarea_field( $input['home_description'] ) : '';
		$out['default_image']    = isset( $input['default_image'] ) ? esc_url_raw( $input['default_image'] ) : '';
		$out['twitter_site']     = isset( $input['twitter_site'] ) ? preg_replace( '/[^A-Za-z0-9_]/', '', $input['twitter_site'] ) : '';
		$out['org_type']         = ( isset( $input['org_type'] ) && 'Person' === $input['org_type'] ) ? 'Person' : 'Organization';
		$out['org_name']         = isset( $input['org_name'] ) ? sanitize_text_field( $input['org_name'] ) : '';
		$same                    = isset( $input['same_as'] ) ? explode( "\n", (string) $input['same_as'] ) : array();
		$out['same_as']          = implode( "\n", array_filter( array_map( 'esc_url_raw', array_map( 'trim', $same ) ) ) );
		$out['ai_policy']        = ( isset( $input['ai_policy'] ) && in_array( $input['ai_policy'], array( 'allow', 'block_training', 'block_all' ), true ) ) ? $input['ai_policy'] : 'allow';
		foreach ( array( 'signal_search', 'signal_ai_input', 'signal_ai_train' ) as $k ) {
			$out[ $k ] = ( isset( $input[ $k ] ) && 'no' === $input[ $k ] ) ? 'no' : 'yes';
		}
		$out['llms_intro']     = isset( $input['llms_intro'] ) ? sanitize_textarea_field( $input['llms_intro'] ) : '';
		$out['llms_max_items'] = isset( $input['llms_max_items'] ) ? max( 1, min( 100, absint( $input['llms_max_items'] ) ) ) : 20;
		foreach ( array( 'verify_google', 'verify_bing', 'verify_yandex', 'verify_pinterest' ) as $k ) {
			$val       = isset( $input[ $k ] ) ? (string) $input[ $k ] : '';
			// Accept a full meta tag pasted from the search console, keep only the code.
			if ( preg_match( '/content=["\']([^"\']+)["\']/', $val, $m ) ) {
				$val = $m[1];
			}
			$out[ $k ] = preg_replace( '/[^A-Za-z0-9_\-=.]/', '', $val );
		}
		return $out;
	}

	/**
	 * Run scan.
	 */
	public static function handle_scan() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You are not allowed to do this.', 'crawlbright' ), '', array( 'response' => 403 ) );
		}
		check_admin_referer( 'crawlbright_scan' );
		Crawlbright_Scanner::run_and_store();
		wp_safe_redirect( admin_url( 'admin.php?page=' . self::SLUG . '&crawlbright_notice=scanned' ) );
		exit;
	}

	/**
	 * Enable/disable a module from the scan screen, then rescan.
	 */
	public static function handle_module() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You are not allowed to do this.', 'crawlbright' ), '', array( 'response' => 403 ) );
		}
		check_admin_referer( 'crawlbright_module' );
		$id = isset( $_POST['module'] ) ? sanitize_key( wp_unslash( $_POST['module'] ) ) : '';
		$on = ! empty( $_POST['enable'] );
		if ( ! Crawlbright_Plugin::set_module( $id, $on ) ) {
			wp_die( esc_html__( 'Unknown module.', 'crawlbright' ) );
		}
		Crawlbright_Scanner::run_and_store();
		wp_safe_redirect( admin_url( 'admin.php?page=' . self::SLUG . '&crawlbright_notice=' . ( $on ? 'enabled' : 'disabled' ) . '&crawlbright_module=' . $id ) );
		exit;
	}

	/**
	 * Page.
	 */
	public static function render() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- read-only display parameters.
		$tab    = isset( $_GET['tab'] ) ? sanitize_key( wp_unslash( $_GET['tab'] ) ) : 'scan';
		$notice = isset( $_GET['crawlbright_notice'] ) ? sanitize_key( wp_unslash( $_GET['crawlbright_notice'] ) ) : '';
		$mod    = isset( $_GET['crawlbright_module'] ) ? sanitize_key( wp_unslash( $_GET['crawlbright_module'] ) ) : '';
		// phpcs:enable
		$tabs = array(
			'scan'     => __( 'Site check', 'crawlbright' ),
			'modules'  => __( 'Fixes and settings', 'crawlbright' ),
			'about'    => __( 'About', 'crawlbright' ),
		);
		if ( ! isset( $tabs[ $tab ] ) ) {
			$tab = 'scan';
		}
		echo '<div class="wrap crawlbright">';
		echo '<h1>' . esc_html__( 'Crawlbright – SEO & AI Search Self-Check', 'crawlbright' ) . '</h1>';

		$modules = Crawlbright_Plugin::modules();
		if ( 'scanned' === $notice ) {
			echo '<div class="notice notice-success is-dismissible"><p>' . esc_html__( 'Check finished.', 'crawlbright' ) . '</p></div>';
		} elseif ( ( 'enabled' === $notice || 'disabled' === $notice ) && isset( $modules[ $mod ] ) ) {
			$text = 'enabled' === $notice
				/* translators: %s: module name. */
				? sprintf( __( '"%s" is on. The check was run again.', 'crawlbright' ), $modules[ $mod ]['label'] )
				/* translators: %s: module name. */
				: sprintf( __( '"%s" is off. The check was run again.', 'crawlbright' ), $modules[ $mod ]['label'] );
			echo '<div class="notice notice-success is-dismissible"><p>' . esc_html( $text ) . '</p></div>';
		}
		$seo = Crawlbright_Plugin::seo_plugin();
		if ( $seo ) {
			/* translators: %s: plugin name. */
			echo '<div class="notice notice-info"><p>' . esc_html( sprintf( __( '%s is active. Crawlbright still runs every check, but its meta, social, schema, canonical, sitemap and verification output stays off so nothing is printed twice. Fix those items in that plugin.', 'crawlbright' ), $seo ) ) . '</p></div>';
		}

		echo '<nav class="nav-tab-wrapper">';
		foreach ( $tabs as $id => $label ) {
			printf(
				'<a href="%1$s" class="nav-tab%2$s">%3$s</a>',
				esc_url( admin_url( 'admin.php?page=' . self::SLUG . '&tab=' . $id ) ),
				$tab === $id ? ' nav-tab-active' : '',
				esc_html( $label )
			);
		}
		echo '</nav>';

		if ( 'modules' === $tab ) {
			self::render_modules();
		} elseif ( 'about' === $tab ) {
			self::render_about();
		} else {
			self::render_scan();
		}
		echo '</div>';
	}

	/**
	 * Scan tab.
	 */
	private static function render_scan() {
		$scan = get_option( Crawlbright_Plugin::SCAN );
		echo '<div class="crawlbright-head">';
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
		wp_nonce_field( 'crawlbright_scan' );
		echo '<input type="hidden" name="action" value="crawlbright_scan" />';
		submit_button( $scan ? __( 'Run the check again', 'crawlbright' ) : __( 'Check my site', 'crawlbright' ), 'primary large', 'submit', false );
		echo '</form>';
		echo '<p class="description">' . esc_html__( 'Crawlbright loads your public pages, robots.txt, sitemap and llms.txt from your own server, as a crawler would. It takes 5–30 seconds and sends no data anywhere else.', 'crawlbright' ) . '</p>';
		echo '</div>';

		if ( ! is_array( $scan ) || empty( $scan['results'] ) ) {
			echo '<p>' . esc_html__( 'No check has been run yet.', 'crawlbright' ) . '</p>';
			return;
		}

		$counts = array(
			'pass' => 0,
			'warn' => 0,
			'fail' => 0,
			'info' => 0,
		);
		foreach ( $scan['results'] as $r ) {
			++$counts[ $r['status'] ];
		}
		$score = (int) $scan['score'];
		$class = $score >= 80 ? 'good' : ( $score >= 50 ? 'ok' : 'bad' );
		echo '<div class="crawlbright-summary">';
		printf( '<div class="crawlbright-score crawlbright-%1$s"><span>%2$d</span><small>/100</small></div>', esc_attr( $class ), (int) $score );
		echo '<ul>';
		/* translators: %d: count. */
		printf( '<li class="crawlbright-pass">%s</li>', esc_html( sprintf( __( '%d passed', 'crawlbright' ), $counts['pass'] ) ) );
		/* translators: %d: count. */
		printf( '<li class="crawlbright-warn">%s</li>', esc_html( sprintf( __( '%d to improve', 'crawlbright' ), $counts['warn'] ) ) );
		/* translators: %d: count. */
		printf( '<li class="crawlbright-fail">%s</li>', esc_html( sprintf( __( '%d problems', 'crawlbright' ), $counts['fail'] ) ) );
		/* translators: %s: date and time. */
		printf( '<li class="crawlbright-time">%s</li>', esc_html( sprintf( __( 'Checked %s', 'crawlbright' ), wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), (int) $scan['time'] ) ) ) );
		echo '</ul></div>';

		$modules = Crawlbright_Plugin::modules();
		$labels  = array(
			'pass' => __( 'Pass', 'crawlbright' ),
			'warn' => __( 'Improve', 'crawlbright' ),
			'fail' => __( 'Problem', 'crawlbright' ),
			'info' => __( 'Info', 'crawlbright' ),
		);
		$order   = array(
			'fail' => 0,
			'warn' => 1,
			'info' => 2,
			'pass' => 3,
		);
		foreach ( Crawlbright_Scanner::categories() as $cat => $cat_label ) {
			$rows = array_filter(
				$scan['results'],
				function ( $r ) use ( $cat ) {
					return $r['category'] === $cat;
				}
			);
			if ( ! $rows ) {
				continue;
			}
			uasort(
				$rows,
				function ( $a, $b ) use ( $order ) {
					return $order[ $a['status'] ] - $order[ $b['status'] ];
				}
			);
			echo '<h2>' . esc_html( $cat_label ) . '</h2>';
			echo '<table class="widefat striped crawlbright-results"><tbody>';
			foreach ( $rows as $r ) {
				echo '<tr>';
				printf( '<td class="crawlbright-status"><span class="crawlbright-badge crawlbright-%1$s">%2$s</span></td>', esc_attr( $r['status'] ), esc_html( $labels[ $r['status'] ] ) );
				echo '<td><strong>' . esc_html( $r['label'] ) . '</strong><br />' . esc_html( $r['message'] );
				if ( '' !== $r['suggest'] ) {
					echo '<br /><span class="crawlbright-suggest">' . esc_html( $r['suggest'] ) . '</span>';
				}
				echo '</td><td class="crawlbright-action">';
				$mid = $r['module'];
				if ( $mid && isset( $modules[ $mid ] ) ) {
					$blocked = ! empty( $modules[ $mid ]['overlap'] ) && Crawlbright_Plugin::seo_plugin();
					if ( $blocked ) {
						echo '<em>' . esc_html__( 'Handled by your SEO plugin', 'crawlbright' ) . '</em>';
					} elseif ( Crawlbright_Plugin::module_enabled( $mid ) ) {
						echo '<em>' . esc_html__( 'Fix is on. If this still shows, clear your page cache and run the check again.', 'crawlbright' ) . '</em>';
					} else {
						self::module_button( $mid, true, $modules[ $mid ]['label'] );
					}
				}
				echo '</td></tr>';
			}
			echo '</tbody></table>';
		}
	}

	/**
	 * Enable/disable button.
	 *
	 * @param string $id     Module.
	 * @param bool   $enable Enable.
	 * @param string $label  Label.
	 */
	private static function module_button( $id, $enable, $label ) {
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
		wp_nonce_field( 'crawlbright_module' );
		echo '<input type="hidden" name="action" value="crawlbright_module" />';
		echo '<input type="hidden" name="module" value="' . esc_attr( $id ) . '" />';
		echo '<input type="hidden" name="enable" value="' . ( $enable ? '1' : '' ) . '" />';
		/* translators: %s: module name. */
		$text = $enable ? sprintf( __( 'Fix: turn on %s', 'crawlbright' ), $label ) : __( 'Turn off', 'crawlbright' );
		echo '<button type="submit" class="button ' . ( $enable ? 'button-primary' : '' ) . '">' . esc_html( $text ) . '</button>';
		echo '</form>';
	}

	/**
	 * Field helper: text input.
	 *
	 * @param string $key   Key.
	 * @param string $label Label.
	 * @param string $help  Help.
	 * @param string $type  Input type.
	 */
	private static function text_field( $key, $label, $help = '', $type = 'text' ) {
		$val  = Crawlbright_Plugin::get( $key );
		$name = Crawlbright_Plugin::OPTION . '[' . $key . ']';
		echo '<tr><th scope="row"><label for="crawlbright-' . esc_attr( $key ) . '">' . esc_html( $label ) . '</label></th><td>';
		printf( '<input type="%1$s" class="regular-text" id="crawlbright-%2$s" name="%3$s" value="%4$s" />', esc_attr( $type ), esc_attr( $key ), esc_attr( $name ), esc_attr( (string) $val ) );
		if ( $help ) {
			echo '<p class="description">' . esc_html( $help ) . '</p>';
		}
		echo '</td></tr>';
	}

	/**
	 * Field helper: textarea.
	 *
	 * @param string $key   Key.
	 * @param string $label Label.
	 * @param string $help  Help.
	 */
	private static function textarea_field( $key, $label, $help = '' ) {
		$val = Crawlbright_Plugin::get( $key );
		echo '<tr><th scope="row"><label for="crawlbright-' . esc_attr( $key ) . '">' . esc_html( $label ) . '</label></th><td>';
		printf( '<textarea class="large-text" rows="4" id="crawlbright-%1$s" name="%2$s">%3$s</textarea>', esc_attr( $key ), esc_attr( Crawlbright_Plugin::OPTION . '[' . $key . ']' ), esc_textarea( (string) $val ) );
		if ( $help ) {
			echo '<p class="description">' . esc_html( $help ) . '</p>';
		}
		echo '</td></tr>';
	}

	/**
	 * Field helper: select.
	 *
	 * @param string $key     Key.
	 * @param string $label   Label.
	 * @param array  $options Options.
	 */
	private static function select_field( $key, $label, $options ) {
		$val = (string) Crawlbright_Plugin::get( $key );
		echo '<tr><th scope="row"><label for="crawlbright-' . esc_attr( $key ) . '">' . esc_html( $label ) . '</label></th><td>';
		echo '<select id="crawlbright-' . esc_attr( $key ) . '" name="' . esc_attr( Crawlbright_Plugin::OPTION . '[' . $key . ']' ) . '">';
		foreach ( $options as $k => $l ) {
			printf( '<option value="%1$s"%2$s>%3$s</option>', esc_attr( $k ), selected( $val, $k, false ), esc_html( $l ) );
		}
		echo '</select></td></tr>';
	}

	/**
	 * Modules/settings tab.
	 */
	private static function render_modules() {
		$s   = Crawlbright_Plugin::settings();
		$seo = Crawlbright_Plugin::seo_plugin();
		echo '<form method="post" action="options.php">';
		settings_fields( 'crawlbright' );
		echo '<h2>' . esc_html__( 'Fix modules', 'crawlbright' ) . '</h2>';
		echo '<p>' . esc_html__( 'Every module is off until you switch it on. Turning one off removes its output straight away; nothing is written into your theme or files.', 'crawlbright' ) . '</p>';
		echo '<table class="widefat striped crawlbright-modules"><tbody>';
		foreach ( Crawlbright_Plugin::modules() as $id => $m ) {
			$blocked = ! empty( $m['overlap'] ) && $seo;
			echo '<tr><td class="check-column crawlbright-toggle">';
			printf(
				'<input type="checkbox" id="crawlbright-mod-%1$s" name="%2$s" value="1"%3$s />',
				esc_attr( $id ),
				esc_attr( Crawlbright_Plugin::OPTION . '[modules][' . $id . ']' ),
				checked( ! empty( $s['modules'][ $id ] ), true, false )
			);
			echo '</td><td><label for="crawlbright-mod-' . esc_attr( $id ) . '"><strong>' . esc_html( $m['label'] ) . '</strong></label><br />' . esc_html( $m['desc'] );
			if ( $blocked ) {
				/* translators: %s: SEO plugin name. */
				echo '<br /><em>' . esc_html( sprintf( __( 'Paused while %s is active, to avoid duplicate output.', 'crawlbright' ), $seo ) ) . '</em>';
			}
			echo '</td></tr>';
		}
		echo '</tbody></table>';

		echo '<h2>' . esc_html__( 'Descriptions and sharing', 'crawlbright' ) . '</h2><table class="form-table" role="presentation">';
		self::textarea_field( 'home_description', __( 'Homepage description', 'crawlbright' ), __( 'Used for the homepage meta description and social cards. Empty = your tagline.', 'crawlbright' ) );
		self::text_field( 'default_image', __( 'Default share image URL', 'crawlbright' ), __( 'Used when a page has no featured image. 1200×630 px works best.', 'crawlbright' ), 'url' );
		self::text_field( 'twitter_site', __( 'X (Twitter) username', 'crawlbright' ), __( 'Without the @.', 'crawlbright' ) );
		echo '</table>';

		echo '<h2>' . esc_html__( 'Structured data', 'crawlbright' ) . '</h2><table class="form-table" role="presentation">';
		self::select_field(
			'org_type',
			__( 'This site represents', 'crawlbright' ),
			array(
				'Organization' => __( 'An organization or business', 'crawlbright' ),
				'Person'       => __( 'A person', 'crawlbright' ),
			)
		);
		self::text_field( 'org_name', __( 'Name', 'crawlbright' ), __( 'Empty = site title.', 'crawlbright' ) );
		self::textarea_field( 'same_as', __( 'Profile links', 'crawlbright' ), __( 'One URL per line: social profiles, Wikipedia, business listings. Helps search engines and assistants connect your site to you.', 'crawlbright' ) );
		echo '</table>';

		echo '<h2>' . esc_html__( 'AI crawlers and content use', 'crawlbright' ) . '</h2><table class="form-table" role="presentation">';
		self::select_field(
			'ai_policy',
			__( 'AI crawler policy', 'crawlbright' ),
			array(
				'allow'          => __( 'Welcome all AI crawlers', 'crawlbright' ),
				'block_training' => __( 'Allow AI search and assistants, block AI training', 'crawlbright' ),
				'block_all'      => __( 'Block all AI crawlers (not recommended: you will not appear in AI answers)', 'crawlbright' ),
			)
		);
		$yn = array(
			'yes' => __( 'Yes', 'crawlbright' ),
			'no'  => __( 'No', 'crawlbright' ),
		);
		self::select_field( 'signal_search', __( 'Content may be used for search', 'crawlbright' ), $yn );
		self::select_field( 'signal_ai_input', __( 'Content may be used in AI answers', 'crawlbright' ), $yn );
		self::select_field( 'signal_ai_train', __( 'Content may be used for AI training', 'crawlbright' ), $yn );
		echo '</table>';

		echo '<h2>' . esc_html__( 'llms.txt', 'crawlbright' ) . '</h2><table class="form-table" role="presentation">';
		self::textarea_field( 'llms_intro', __( 'About your site', 'crawlbright' ), __( 'A few plain sentences for AI assistants: what you offer, for whom, where, and how to contact you.', 'crawlbright' ) );
		self::text_field( 'llms_max_items', __( 'Pages and posts to list', 'crawlbright' ), __( 'Per section, 1–100.', 'crawlbright' ), 'number' );
		echo '</table>';

		echo '<h2>' . esc_html__( 'Verification codes', 'crawlbright' ) . '</h2><table class="form-table" role="presentation">';
		self::text_field( 'verify_google', __( 'Google Search Console', 'crawlbright' ), __( 'Paste the code or the whole meta tag.', 'crawlbright' ) );
		self::text_field( 'verify_bing', __( 'Bing Webmaster Tools', 'crawlbright' ) );
		self::text_field( 'verify_yandex', __( 'Yandex Webmaster', 'crawlbright' ) );
		self::text_field( 'verify_pinterest', __( 'Pinterest', 'crawlbright' ) );
		echo '</table>';

		submit_button();
		echo '</form>';
	}

	/**
	 * About tab.
	 */
	private static function render_about() {
		echo '<div class="crawlbright-about">';
		echo '<p>' . esc_html__( 'Crawlbright is free, with no paid version, no ads, no tracking and no account. It never contacts any outside service: checks are requests to your own site.', 'crawlbright' ) . '</p>';
		echo '<h2>' . esc_html__( 'What the checks are based on', 'crawlbright' ) . '</h2><ul class="ul-disc">';
		$items = array(
			__( 'Google Search Central guidance on titles, descriptions, canonical URLs, sitemaps, robots rules and structured data.', 'crawlbright' ),
			__( 'The Robots Exclusion Protocol (RFC 9309) and the sitemaps.org protocol.', 'crawlbright' ),
			__( 'schema.org vocabulary in JSON-LD, the Open Graph protocol and X (Twitter) cards.', 'crawlbright' ),
			__( 'The llms.txt proposal (llmstxt.org) and Content Signals (contentsignals.org).', 'crawlbright' ),
			__( 'Crawler documentation published by OpenAI, Anthropic, Perplexity, Google, Apple, Microsoft and Common Crawl.', 'crawlbright' ),
			__( 'Core Web Vitals and mobile-friendly basics.', 'crawlbright' ),
		);
		foreach ( $items as $item ) {
			echo '<li>' . esc_html( $item ) . '</li>';
		}
		echo '</ul>';
		echo '<p>' . esc_html__( 'A good score means machines can find, read and understand your site. No tool can guarantee rankings or mentions in AI answers; useful, clearly written content still matters most.', 'crawlbright' ) . '</p>';
		echo '</div>';
	}

	/**
	 * Per-post description box.
	 */
	public static function meta_box() {
		if ( ! Crawlbright_Plugin::module_active( 'meta_description' ) ) {
			return;
		}
		$types = get_post_types( array( 'public' => true ) );
		unset( $types['attachment'] );
		add_meta_box( 'crawlbright-description', __( 'Search description', 'crawlbright' ), array( __CLASS__, 'render_meta_box' ), array_values( $types ), 'side', 'default' );
	}

	/**
	 * Render meta box.
	 *
	 * @param WP_Post $post Post.
	 */
	public static function render_meta_box( $post ) {
		wp_nonce_field( 'crawlbright_meta', 'crawlbright_meta_nonce' );
		$val = get_post_meta( $post->ID, '_crawlbright_description', true );
		echo '<label class="screen-reader-text" for="crawlbright-desc">' . esc_html__( 'Search description', 'crawlbright' ) . '</label>';
		echo '<textarea id="crawlbright-desc" name="crawlbright_description" rows="4" style="width:100%" maxlength="320">' . esc_textarea( (string) $val ) . '</textarea>';
		echo '<p class="description">' . esc_html__( 'One or two sentences, about 70–160 characters. Empty = excerpt or opening text.', 'crawlbright' ) . '</p>';
	}

	/**
	 * Save meta.
	 *
	 * @param int     $post_id Post ID.
	 * @param WP_Post $post    Post.
	 */
	public static function save_meta( $post_id, $post ) {
		if ( ! isset( $_POST['crawlbright_meta_nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['crawlbright_meta_nonce'] ) ), 'crawlbright_meta' ) ) {
			return;
		}
		if ( ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) || wp_is_post_revision( $post_id ) || ! current_user_can( 'edit_post', $post_id ) ) {
			return;
		}
		$val = isset( $_POST['crawlbright_description'] ) ? sanitize_textarea_field( wp_unslash( $_POST['crawlbright_description'] ) ) : '';
		if ( '' === $val ) {
			delete_post_meta( $post_id, '_crawlbright_description' );
		} else {
			update_post_meta( $post_id, '_crawlbright_description', $val );
		}
	}
}
