<?php
/**
 * Plugin Name: Cookie Consent Gate
 * Description: Cookie banner that blocks Google Analytics, Microsoft Clarity, Facebook, X, Donorbox, YouTube and Vimeo until the visitor accepts, with a consent log.
 * Version: 2.3.1
 * Author: Jon Nish
 * Author URI: https://github.com/JonM365
 * Requires at least: 6.0
 * Requires PHP: 7.4
 * Tested up to: 7.2
 * License: GPL-2.0-or-later
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'CCG_VERSION', '2.3.1' );
// Updates are read from a small file on the latest GitHub release. This avoids the
// GitHub API, whose anonymous limit is shared by every site on the same server IP.
require __DIR__ . '/plugin-update-checker/plugin-update-checker.php';
\YahnisElsts\PluginUpdateChecker\v5\PucFactory::buildUpdateChecker(
	'https://github.com/JonM365/cookie-consent-gate/releases/latest/download/update.json',
	__FILE__,
	'cookie-consent-gate'
);

require __DIR__ . '/includes-blocker.php';
require __DIR__ . '/includes-log.php';
require __DIR__ . '/includes-settings.php';

register_activation_hook( __FILE__, array( 'CCG_Log', 'activate' ) );
register_deactivation_hook( __FILE__, array( 'CCG_Log', 'deactivate' ) );
CCG_Log::init();
CCG_Settings::init();

add_filter( 'plugin_action_links_' . plugin_basename( __FILE__ ), function ( $links ) {
	array_unshift( $links, '<a href="' . esc_url( admin_url( 'admin.php?page=ccg' ) ) . '">Settings</a>' );
	return $links;
} );

// Show the compatibility figures from the header on the Plugins screen.
add_filter( 'plugin_row_meta', function ( $meta, $file ) {
	if ( plugin_basename( __FILE__ ) === $file ) {
		$h      = get_file_data( __FILE__, array( 'wp' => 'Requires at least', 'tested' => 'Tested up to', 'php' => 'Requires PHP' ) );
		$meta[] = esc_html( sprintf( 'WordPress %s to %s, PHP %s or later', $h['wp'], $h['tested'], $h['php'] ) );
	}
	return $meta;
}, 10, 2 );

/** True on normal front-end pages only (not admin, feeds or the Divi visual builder). */
function ccg_is_front() {
	if ( is_admin() || is_feed() || is_embed() || wp_doing_ajax() || isset( $_GET['et_fb'] ) || is_customize_preview() ) {
		return false;
	}
	return ! ( defined( 'REST_REQUEST' ) && REST_REQUEST );
}

add_action( 'template_redirect', function () {
	if ( ccg_is_front() ) {
		ob_start( array( 'CCG_Blocker', 'filter' ) );
	}
}, 0 );

add_action( 'wp_enqueue_scripts', function () {
	if ( ! ccg_is_front() ) {
		return;
	}
	$o = CCG_Settings::get();
	wp_enqueue_style( 'ccg', plugins_url( 'assets/gate.css', __FILE__ ), array(), CCG_VERSION );
	wp_add_inline_style( 'ccg', ':root{--ccg:' . $o['colour'] . '}' );
	wp_enqueue_script( 'ccg', plugins_url( 'assets/gate.js', __FILE__ ), array(), CCG_VERSION, true );
	wp_add_inline_script( 'ccg', 'window.CCG=' . wp_json_encode( array(
		'ga'      => $o['ga_id'],
		'privacy' => $o['privacy_url'],
		'text'    => $o['banner_text'],
		'version' => $o['banner_version'],
		'button'  => (bool) $o['float_button'],
		'log'     => esc_url_raw( rest_url( 'ccg/v1/consent' ) ),
	) ) . ';', 'before' );
} );

// Stub so that page content can call prcGate() before gate.js has loaded.
add_action( 'wp_head', function () {
	if ( ccg_is_front() ) {
		echo "<script>window.prcGate=function(){(window.ccgQ=window.ccgQ||[]).push(arguments)};</script>\n";
	}
}, 1 );

add_shortcode( 'ccg_settings', function () {
	return '<a href="#cookie-settings">Cookie settings</a>';
} );
