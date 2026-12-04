<?php
/**
 * Minimal HTML to Markdown conversion for post content.
 *
 * @package Crawlbright
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * HTML to Markdown.
 */
class Crawlbright_Markdown {

	/**
	 * Markdown document for a post.
	 *
	 * @param WP_Post $post Post.
	 * @return string
	 */
	public static function post( $post ) {
		$title = html_entity_decode( wp_strip_all_tags( get_the_title( $post ) ), ENT_QUOTES, 'UTF-8' );
		$html  = apply_filters( 'the_content', $post->post_content ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- core hook.
		$out   = '# ' . $title . "\n\n";
		$out  .= 'URL: ' . esc_url_raw( get_permalink( $post ) ) . "\n";
		if ( 'post' === $post->post_type ) {
			$out .= 'Published: ' . get_post_time( 'Y-m-d', false, $post ) . "\n";
			$out .= 'Updated: ' . get_post_modified_time( 'Y-m-d', false, $post ) . "\n";
		}
		$out .= "\n" . self::convert( $html ) . "\n";
		return (string) apply_filters( 'crawlbright_markdown', $out, $post );
	}

	/**
	 * Convert HTML fragment.
	 *
	 * @param string $html HTML.
	 * @return string
	 */
	public static function convert( $html ) {
		if ( '' === trim( (string) $html ) || ! class_exists( 'DOMDocument' ) ) {
			return trim( wp_strip_all_tags( (string) $html ) );
		}
		$doc  = new DOMDocument();
		$prev = libxml_use_internal_errors( true );
		$doc->loadHTML( '<?xml encoding="utf-8"?><div id="crawlbright-root">' . $html . '</div>' );
		libxml_clear_errors();
		libxml_use_internal_errors( $prev );
		$root = $doc->getElementById( 'crawlbright-root' );
		if ( ! $root ) {
			return trim( wp_strip_all_tags( (string) $html ) );
		}
		$md = self::children( $root );
		$md = preg_replace( "/\n{3,}/", "\n\n", $md );
		return trim( $md );
	}

	/**
	 * Convert children.
	 *
	 * @param DOMNode $node Node.
	 * @return string
	 */
	private static function children( $node ) {
		$out = '';
		foreach ( $node->childNodes as $child ) { // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase -- DOM API.
			$out .= self::node( $child );
		}
		return $out;
	}

	/**
	 * Convert one node.
	 *
	 * @param DOMNode $n Node.
	 * @return string
	 */
	private static function node( $n ) {
		// phpcs:disable WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase -- DOM API.
		if ( XML_TEXT_NODE === $n->nodeType ) {
			return preg_replace( '/\s+/u', ' ', $n->nodeValue );
		}
		if ( XML_ELEMENT_NODE !== $n->nodeType ) {
			return '';
		}
		$tag = strtolower( $n->nodeName );
		switch ( $tag ) {
			case 'script':
			case 'style':
			case 'noscript':
			case 'iframe':
			case 'form':
			case 'svg':
				return '';
			case 'h1':
			case 'h2':
			case 'h3':
			case 'h4':
			case 'h5':
			case 'h6':
				return "\n\n" . str_repeat( '#', (int) substr( $tag, 1 ) ) . ' ' . trim( self::children( $n ) ) . "\n\n";
			case 'p':
			case 'div':
			case 'section':
			case 'article':
			case 'figure':
				return "\n\n" . trim( self::children( $n ) ) . "\n\n";
			case 'figcaption':
				return "\n_" . trim( self::children( $n ) ) . "_\n";
			case 'br':
				return "  \n";
			case 'hr':
				return "\n\n---\n\n";
			case 'strong':
			case 'b':
				$t = trim( self::children( $n ) );
				return '' === $t ? '' : '**' . $t . '**';
			case 'em':
			case 'i':
				$t = trim( self::children( $n ) );
				return '' === $t ? '' : '_' . $t . '_';
			case 'code':
				return '`' . $n->textContent . '`';
			case 'pre':
				return "\n\n```\n" . rtrim( $n->textContent ) . "\n```\n\n";
			case 'blockquote':
				$inner = trim( self::children( $n ) );
				return "\n\n> " . str_replace( "\n", "\n> ", $inner ) . "\n\n";
			case 'a':
				$text = trim( self::children( $n ) );
				$href = $n->getAttribute( 'href' );
				if ( '' === $href || 0 === strpos( $href, 'javascript:' ) ) {
					return $text;
				}
				return '[' . ( '' === $text ? $href : $text ) . '](' . $href . ')';
			case 'img':
				return '![' . $n->getAttribute( 'alt' ) . '](' . $n->getAttribute( 'src' ) . ')';
			case 'ul':
			case 'ol':
				$out = "\n\n";
				$i   = 1;
				foreach ( $n->childNodes as $li ) {
					if ( XML_ELEMENT_NODE === $li->nodeType && 'li' === strtolower( $li->nodeName ) ) {
						$out .= ( 'ol' === $tag ? $i . '. ' : '- ' ) . trim( preg_replace( "/\n+/", ' ', self::children( $li ) ) ) . "\n";
						++$i;
					}
				}
				return $out . "\n";
			case 'table':
				return "\n\n" . self::table( $n ) . "\n\n";
			default:
				return self::children( $n );
		}
		// phpcs:enable
	}

	/**
	 * Simple table.
	 *
	 * @param DOMElement $table Table.
	 * @return string
	 */
	private static function table( $table ) {
		$rows = array();
		foreach ( $table->getElementsByTagName( 'tr' ) as $tr ) {
			$cells = array();
			foreach ( $tr->childNodes as $cell ) { // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase -- DOM API.
				if ( XML_ELEMENT_NODE === $cell->nodeType ) { // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase -- DOM API.
					$cells[] = str_replace( '|', '\|', trim( preg_replace( '/\s+/u', ' ', self::children( $cell ) ) ) );
				}
			}
			if ( $cells ) {
				$rows[] = '| ' . implode( ' | ', $cells ) . ' |';
			}
		}
		if ( ! $rows ) {
			return '';
		}
		$cols = substr_count( $rows[0], ' | ' ) + 1;
		array_splice( $rows, 1, 0, '|' . str_repeat( ' --- |', $cols ) );
		return implode( "\n", $rows );
	}
}
