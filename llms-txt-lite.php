<?php
/**
 * Plugin Name: LLMs.txt Lite
 * Description: Serves /llms.txt and Markdown versions of posts and pages for AI agents. Search engines and visitors keep the normal HTML.
 * Version: 1.0.1
 * Requires at least: 6.0
 * Requires PHP: 7.4
 * License: GPL-2.0-or-later
 * Text Domain: llms-txt-lite
 */

defined( 'ABSPATH' ) || exit;

require __DIR__ . '/includes/markdown.php';
require __DIR__ . '/includes/content.php';
if ( is_admin() ) {
	require __DIR__ . '/includes/admin.php';
}

/** Search crawlers are never redirected: showing them different content is cloaking. */
const LLMSL_SEARCH_BOTS = array( 'googlebot', 'google-inspectiontool', 'googleother', 'bingbot', 'applebot', 'duckduckbot', 'yandexbot', 'baiduspider' );

function llmsl_defaults() {
	return array(
		'enable_index' => 1,
		'enable_md'    => 1,
		'redirect'     => 1,
		'agents'       => "ChatGPT-User\nClaude-User\nPerplexity-User\nMistralAI-User\nGPTBot\nClaudeBot",
		'post_types'   => array( 'page', 'post' ),
		'limit'        => 100,
		'intro'        => '',
		'extra'        => '',
		'robots'       => "# AI/LLM friendly content\n# See https://llmstxt.org for the llms.txt specification\n# llms.txt provides curated content for AI assistants and LLMs\n\n# AI-friendly content locations\n# - /llms.txt - Curated overview for AI/LLMs (markdown)\n# - /llms-full.txt - Full expanded content for larger context windows\n# - /*.md - Markdown versions of public pages (append .md to the URL)",
	);
}

function llmsl_opt( $key ) {
	$opts = wp_parse_args( (array) get_option( 'llmsl_settings', array() ), llmsl_defaults() );
	return $opts[ $key ];
}

add_action( 'wp_loaded', 'llmsl_route', 20 );
add_action( 'template_redirect', 'llmsl_redirect_agents', 1 );
add_action( 'wp_head', 'llmsl_head_link' );
// A missing .md file should be a plain 404, not a guessed redirect.
add_filter(
	'redirect_canonical',
	function ( $url ) {
		return '.md' === substr( llmsl_path(), -3 ) ? false : $url;
	}
);
add_filter(
	'robots_txt',
	function ( $output, $public ) {
		$text = trim( llmsl_opt( 'robots' ) );
		return $public && '' !== $text ? rtrim( $output ) . "\n\n" . $text . "\n" : $output;
	},
	20,
	2
);

/** Path of the current request, relative to the WordPress home URL. */
function llmsl_path() {
	$path = (string) wp_parse_url( isset( $_SERVER['REQUEST_URI'] ) ? wp_unslash( $_SERVER['REQUEST_URI'] ) : '', PHP_URL_PATH );
	$home = rtrim( (string) wp_parse_url( home_url(), PHP_URL_PATH ), '/' );
	if ( '' !== $home && 0 === strpos( $path, $home . '/' ) ) {
		$path = substr( $path, strlen( $home ) );
	}
	return '/' . ltrim( $path, '/' );
}

function llmsl_route() {
	if ( is_admin() || ! get_option( 'blog_public' ) ) {
		return;
	}
	$method = isset( $_SERVER['REQUEST_METHOD'] ) ? $_SERVER['REQUEST_METHOD'] : 'GET';
	if ( 'GET' !== $method && 'HEAD' !== $method ) {
		return;
	}
	$path = llmsl_path();

	if ( '/llms.txt' === $path && llmsl_opt( 'enable_index' ) ) {
		llmsl_send( llmsl_index(), 'text/plain', home_url( '/' ) );
	}
	if ( ! llmsl_opt( 'enable_md' ) ) {
		return;
	}

	if ( '/llms-full.txt' === $path && llmsl_opt( 'enable_index' ) ) {
		llmsl_send( llmsl_full(), 'text/plain', home_url( '/' ) );
	}

	$post_id = 0;
	if ( isset( $_GET['llms_md'] ) ) { // Plain permalinks.
		$post_id = absint( $_GET['llms_md'] );
	} elseif ( '.md' === substr( $path, -3 ) ) {
		$base = substr( $path, 0, -3 );
		if ( '/index' === $base ) {
			$post_id = (int) get_option( 'page_on_front' );
		} else {
			$post_id = url_to_postid( home_url( user_trailingslashit( $base ) ) );
		}
	}

	$post = $post_id ? get_post( $post_id ) : null;
	if ( $post && llmsl_is_allowed( $post ) ) {
		llmsl_send( llmsl_post_markdown( $post ), 'text/markdown', get_permalink( $post ) );
	}
}

function llmsl_send( $body, $type, $canonical ) {
	status_header( 200 );
	header( 'Content-Type: ' . $type . '; charset=utf-8' );
	header( 'X-Robots-Tag: noindex' );
	header( 'X-Content-Type-Options: nosniff' );
	header( 'Link: <' . esc_url_raw( $canonical ) . '>; rel="canonical"' );
	header( 'Cache-Control: ' . ( is_user_logged_in() ? 'private, no-store' : 'public, max-age=300' ) );
	echo $body; // phpcs:ignore WordPress.Security.EscapeOutput -- plain text response.
	exit;
}

function llmsl_wants_markdown() {
	$ua = isset( $_SERVER['HTTP_USER_AGENT'] ) ? strtolower( wp_unslash( $_SERVER['HTTP_USER_AGENT'] ) ) : '';
	foreach ( LLMSL_SEARCH_BOTS as $bot ) {
		if ( false !== strpos( $ua, $bot ) ) {
			return false;
		}
	}
	$accept = isset( $_SERVER['HTTP_ACCEPT'] ) ? strtolower( wp_unslash( $_SERVER['HTTP_ACCEPT'] ) ) : '';
	$wants  = false !== strpos( $accept, 'text/markdown' );
	foreach ( preg_split( '/\R/', llmsl_opt( 'agents' ) ) as $agent ) {
		$agent = strtolower( trim( $agent ) );
		if ( '' !== $agent && false !== strpos( $ua, $agent ) ) {
			$wants = true;
		}
	}
	return (bool) apply_filters( 'llmsl_wants_markdown', $wants, $ua );
}

function llmsl_redirect_agents() {
	if ( ! llmsl_opt( 'redirect' ) || ! llmsl_opt( 'enable_md' ) || ! get_option( 'blog_public' ) ) {
		return;
	}
	if ( ! is_singular() || is_preview() || is_feed() || is_embed() || ! llmsl_wants_markdown() ) {
		return;
	}
	$post = get_queried_object();
	if ( ! $post instanceof WP_Post || ! llmsl_is_allowed( $post ) ) {
		return;
	}
	if ( ! defined( 'DONOTCACHEPAGE' ) ) {
		define( 'DONOTCACHEPAGE', true ); // Stop page caches storing the redirect for humans.
	}
	nocache_headers();
	header( 'Vary: User-Agent, Accept' );
	wp_safe_redirect( llmsl_md_url( $post ), 302 );
	exit;
}

function llmsl_head_link() {
	$post = is_singular() ? get_queried_object() : null;
	if ( llmsl_opt( 'enable_md' ) && get_option( 'blog_public' ) && $post instanceof WP_Post && llmsl_is_allowed( $post ) ) {
		printf( '<link rel="alternate" type="text/markdown" href="%s">' . "\n", esc_url( llmsl_md_url( $post ) ) );
	}
}
