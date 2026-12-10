<?php
/**
 * Plugin Name: Anchor Fragment (prototype)
 * Description: Prototype. Fetches Vatican documents on the server, builds browser text-fragment links to numbered paragraphs, and matches quotations in posts to their source paragraph. No front-end output.
 * Version: 0.32.1
 * Requires PHP: 7.4
 * Author: WPI
 * License: GPL-2.0-or-later
 */

defined( 'ABSPATH' ) || exit;

define( 'AF_VERSION', '0.32.1' );
define( 'AF_DIR', plugin_dir_path( __FILE__ ) );

require_once AF_DIR . 'includes/class-af-parser.php';
require_once AF_DIR . 'includes/class-af-fragment.php';
require_once AF_DIR . 'includes/class-af-matcher.php';
require_once AF_DIR . 'includes/class-af-analyzer.php';
require_once AF_DIR . 'includes/class-af-quote.php';
require_once AF_DIR . 'includes/class-af-graph.php';
require_once AF_DIR . 'includes/class-af-semantic.php';
require_once AF_DIR . 'includes/class-af-xref.php';
require_once AF_DIR . 'includes/class-af-links.php';
require_once AF_DIR . 'includes/class-af-shortcode.php';
require_once AF_DIR . 'includes/class-af-service.php';
require_once AF_DIR . 'includes/class-af-rest.php';
require_once AF_DIR . 'includes/class-af-fix.php';
require_once AF_DIR . 'includes/class-af-draft.php';
require_once AF_DIR . 'includes/class-af-views.php';
require_once AF_DIR . 'includes/class-af-related.php';

// The shared request helper: retries once with a fresh token when WordPress says the page's token has expired.
add_action(
	'admin_enqueue_scripts',
	function ( $hook ) {
		wp_register_script( 'af-fetch', plugins_url( 'assets/af-fetch.js', __FILE__ ), array(), AF_VERSION, false );
		if ( 'tools_page_af-fix' === $hook ) {
			wp_enqueue_script( 'af-fetch' );
		}
	},
	5
);

AF_Rest::init();
AF_Fix::init();
AF_Quote::init();
AF_Draft::init();
AF_Views::init();
AF_Graph::init();
AF_Cite_Links::init();
AF_Related::init();
AF_Shortcode::init();

if ( defined( 'WP_CLI' ) && WP_CLI ) {
	require_once AF_DIR . 'includes/class-af-cli.php';
	WP_CLI::add_command( 'anchor', 'AF_CLI' );
}
