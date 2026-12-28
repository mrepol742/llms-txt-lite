<?php
defined( 'ABSPATH' ) || exit;

/** Only published, public, unprotected content that nobody has excluded. */
function llmsl_is_allowed( $post ) {
	$robots  = get_post_meta( $post->ID, 'rank_math_robots', true );
	$allowed = 'publish' === $post->post_status
		&& '' === $post->post_password
		&& in_array( $post->post_type, (array) llmsl_opt( 'post_types' ), true )
		&& is_post_type_viewable( $post->post_type )
		&& ! get_post_meta( $post->ID, '_llmsl_exclude', true )
		&& '1' !== (string) get_post_meta( $post->ID, '_yoast_wpseo_meta-robots-noindex', true )
		&& ! ( is_array( $robots ) && in_array( 'noindex', $robots, true ) );
	return (bool) apply_filters( 'llmsl_is_allowed', $allowed, $post );
}

function llmsl_md_url( $post ) {
	$url = get_permalink( $post );
	if ( ! get_option( 'permalink_structure' ) ) {
		return add_query_arg( 'llms_md', $post->ID, home_url( '/' ) );
	}
	if ( untrailingslashit( $url ) === untrailingslashit( home_url() ) ) {
		return home_url( '/index.md' );
	}
	return untrailingslashit( $url ) . '.md';
}

function llmsl_text( $text ) {
	$text = html_entity_decode( wp_strip_all_tags( (string) $text ), ENT_QUOTES | ENT_HTML5, 'UTF-8' );
	return trim( preg_replace( '/\s+/u', ' ', $text ) );
}

/** Rendered HTML of a post, including blocks, shortcodes and page builders. */
function llmsl_render( $post ) {
	global $wp_query;
	$previous        = isset( $GLOBALS['post'] ) ? $GLOBALS['post'] : null;
	$GLOBALS['post'] = $post;
	setup_postdata( $post );

	$html = '';
	// Elementor keeps its layout in post meta, so ask it directly.
	if ( class_exists( '\Elementor\Plugin' ) && 'builder' === get_post_meta( $post->ID, '_elementor_edit_mode', true ) ) {
		$html = \Elementor\Plugin::$instance->frontend->get_builder_content_for_display( $post->ID );
	}
	if ( '' === trim( (string) $html ) ) {
		$html = apply_filters( 'the_content', $post->post_content );
	}

	$GLOBALS['post'] = $previous;
	if ( $previous ) {
		setup_postdata( $previous );
	}
	return apply_filters( 'llmsl_html', $html, $post );
}

function llmsl_post_markdown( $post ) {
	$custom = trim( (string) get_post_meta( $post->ID, '_llmsl_markdown', true ) );
	$body   = '' !== $custom ? $custom : llmsl_html_to_markdown( llmsl_render( $post ) );
	$md     = '# ' . llmsl_text( get_the_title( $post ) ) . "\n\n"
		. 'Source: ' . get_permalink( $post ) . "\n"
		. 'Updated: ' . get_post_modified_time( 'Y-m-d', true, $post ) . "\n\n"
		. $body . "\n";
	return apply_filters( 'llmsl_markdown', $md, $post );
}

function llmsl_index() {
	$intro = llmsl_opt( 'intro' ) ? llmsl_opt( 'intro' ) : get_bloginfo( 'description' );
	$out   = '# ' . llmsl_text( get_bloginfo( 'name' ) ) . "\n";
	if ( '' !== llmsl_text( $intro ) ) {
		$out .= "\n> " . llmsl_text( $intro ) . "\n";
	}

	foreach ( (array) llmsl_opt( 'post_types' ) as $type ) {
		$object = get_post_type_object( $type );
		if ( ! $object ) {
			continue;
		}
		$posts = get_posts(
			array(
				'post_type'        => $type,
				'post_status'      => 'publish',
				'has_password'     => false,
				'numberposts'      => (int) llmsl_opt( 'limit' ),
				'orderby'          => 'page' === $type ? 'menu_order title' : 'date',
				'order'            => 'page' === $type ? 'ASC' : 'DESC',
				'suppress_filters' => false, // Lets WPML / Polylang filter by language.
			)
		);
		$lines = '';
		foreach ( $posts as $post ) {
			if ( ! llmsl_is_allowed( $post ) ) {
				continue;
			}
			$url   = llmsl_opt( 'enable_md' ) ? llmsl_md_url( $post ) : get_permalink( $post );
			$desc  = get_post_meta( $post->ID, '_llmsl_description', true );
			$desc  = llmsl_text( $desc ? $desc : $post->post_excerpt );
			$title = str_replace( array( '[', ']' ), array( '\[', '\]' ), llmsl_text( get_the_title( $post ) ) );
			$lines .= '- [' . $title . '](' . $url . ')' . ( $desc ? ': ' . $desc : '' ) . "\n";
		}
		if ( $lines ) {
			$out .= "\n## " . llmsl_text( $object->labels->name ) . "\n\n" . $lines;
		}
	}

	if ( trim( llmsl_opt( 'extra' ) ) ) {
		$out .= "\n" . trim( llmsl_opt( 'extra' ) ) . "\n";
	}
	return apply_filters( 'llmsl_index', $out );
}

/** Every allowed page and post in one file. */
function llmsl_full() {
	$out = '';
	foreach ( (array) llmsl_opt( 'post_types' ) as $type ) {
		if ( ! post_type_exists( $type ) ) {
			continue;
		}
		$posts = get_posts(
			array(
				'post_type'        => $type,
				'post_status'      => 'publish',
				'has_password'     => false,
				'numberposts'      => (int) llmsl_opt( 'limit' ),
				'suppress_filters' => false,
			)
		);
		foreach ( $posts as $post ) {
			if ( llmsl_is_allowed( $post ) ) {
				$out .= llmsl_post_markdown( $post ) . "\n---\n\n";
			}
		}
	}
	return $out;
}
