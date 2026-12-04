<?php
/**
 * WP-CLI commands.
 *
 * @package Crawlbright
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Run Crawlbright checks and manage fix modules.
 */
class Crawlbright_CLI {

	/**
	 * Run the site check.
	 *
	 * ## OPTIONS
	 *
	 * [--format=<format>]
	 * : table, json or csv.
	 * ---
	 * default: table
	 * ---
	 *
	 * @param array $args  Args.
	 * @param array $assoc Assoc args.
	 */
	public function scan( $args, $assoc ) {
		$record = Crawlbright_Scanner::run_and_store();
		$rows   = array();
		foreach ( $record['results'] as $r ) {
			$rows[] = array(
				'category' => $r['category'],
				'id'       => $r['id'],
				'status'   => $r['status'],
				'message'  => $r['message'],
				'fix'      => $r['module'],
			);
		}
		$format = isset( $assoc['format'] ) ? $assoc['format'] : 'table';
		WP_CLI\Utils\format_items( $format, $rows, array( 'category', 'id', 'status', 'message', 'fix' ) );
		if ( 'table' === $format ) {
			WP_CLI::log( 'Score: ' . $record['score'] . '/100' . ( $record['seo_plugin'] ? ' (SEO plugin: ' . $record['seo_plugin'] . ')' : '' ) );
		}
	}

	/**
	 * Turn a fix module on or off, or list modules.
	 *
	 * ## OPTIONS
	 *
	 * <action>
	 * : list, enable or disable.
	 *
	 * [<module>]
	 * : Module ID, or "all".
	 *
	 * @param array $args Args.
	 */
	public function module( $args ) {
		$action = $args[0];
		if ( 'list' === $action ) {
			$rows = array();
			foreach ( Crawlbright_Plugin::modules() as $id => $m ) {
				$rows[] = array(
					'id'      => $id,
					'label'   => $m['label'],
					'enabled' => Crawlbright_Plugin::module_enabled( $id ) ? 'yes' : 'no',
					'active'  => Crawlbright_Plugin::module_active( $id ) ? 'yes' : 'no',
				);
			}
			WP_CLI\Utils\format_items( 'table', $rows, array( 'id', 'label', 'enabled', 'active' ) );
			return;
		}
		if ( ! in_array( $action, array( 'enable', 'disable' ), true ) || empty( $args[1] ) ) {
			WP_CLI::error( 'Usage: wp crawlbright module <list|enable|disable> [<module>|all]' );
		}
		$ids = 'all' === $args[1] ? array_keys( Crawlbright_Plugin::modules() ) : array( $args[1] );
		foreach ( $ids as $id ) {
			if ( ! Crawlbright_Plugin::set_module( $id, 'enable' === $action ) ) {
				WP_CLI::error( 'Unknown module: ' . $id );
			}
		}
		WP_CLI::success( implode( ', ', $ids ) . ' ' . $action . 'd.' );
	}
}
