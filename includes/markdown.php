<?php
/** Small HTML to Markdown converter. No external libraries. */
defined( 'ABSPATH' ) || exit;

function llmsl_html_to_markdown( $html ) {
	$html = trim( (string) $html );
	if ( '' === $html ) {
		return '';
	}
	if ( ! class_exists( 'DOMDocument' ) ) {
		return trim( wp_strip_all_tags( $html ) );
	}
	$doc      = new DOMDocument();
	$previous = libxml_use_internal_errors( true );
	$doc->loadHTML( '<?xml encoding="utf-8"?><body>' . $html . '</body>' );
	libxml_clear_errors();
	libxml_use_internal_errors( $previous );

	$body = $doc->getElementsByTagName( 'body' )->item( 0 );
	$md   = $body ? llmsl_children( $body ) : '';

	// Tidy whitespace everywhere except inside fenced code.
	$parts = preg_split( '/(^```.*?^```)/ms', $md, -1, PREG_SPLIT_DELIM_CAPTURE );
	foreach ( $parts as $i => $part ) {
		if ( 0 === $i % 2 ) {
			$part        = preg_replace( '/[ \t]+$/m', '', $part );
			$parts[ $i ] = preg_replace( '/\n{3,}/', "\n\n", $part );
		}
	}
	return trim( implode( '', $parts ) );
}

function llmsl_children( $node ) {
	$out = '';
	foreach ( $node->childNodes as $child ) {
		$piece = llmsl_node( $child );
		// Drop indentation that the HTML source left after a line break.
		if ( '' === $out || "\n" === substr( $out, -1 ) ) {
			$piece = ltrim( $piece, ' ' );
		}
		$out .= $piece;
	}
	return $out;
}

function llmsl_node( $node ) {
	if ( XML_TEXT_NODE === $node->nodeType ) {
		return preg_replace( '/\s+/u', ' ', $node->nodeValue );
	}
	if ( XML_ELEMENT_NODE !== $node->nodeType ) {
		return '';
	}
	$tag = strtolower( $node->nodeName );

	if ( in_array( $tag, array( 'script', 'style', 'noscript', 'template', 'svg', 'form', 'button', 'input', 'select', 'textarea', 'nav' ), true ) ) {
		return '';
	}
	if ( 'pre' === $tag ) {
		return "\n\n```\n" . trim( $node->textContent, "\n" ) . "\n```\n\n";
	}
	if ( 'table' === $tag ) {
		return llmsl_table( $node );
	}
	if ( 'ul' === $tag || 'ol' === $tag ) {
		return llmsl_list( $node, 'ol' === $tag );
	}

	$inner = llmsl_children( $node );
	$text  = trim( $inner );

	switch ( $tag ) {
		case 'h1':
		case 'h2':
		case 'h3':
		case 'h4':
		case 'h5':
		case 'h6':
			return $text ? "\n\n" . str_repeat( '#', (int) $tag[1] ) . ' ' . $text . "\n\n" : '';
		case 'strong':
		case 'b':
			return $text ? llmsl_wrap( $inner, '**' ) : $inner;
		case 'em':
		case 'i':
			return $text ? llmsl_wrap( $inner, '*' ) : $inner;
		case 'code':
			return $text ? llmsl_wrap( $inner, '`' ) : $inner;
		case 'a':
			$href = $node->getAttribute( 'href' );
			if ( ! $text || ! $href || '#' === $href[0] || 0 === stripos( $href, 'javascript:' ) ) {
				return $inner;
			}
			return '[' . $text . '](' . str_replace( array( ' ', ')' ), array( '%20', '%29' ), $href ) . ')';
		case 'img':
			$alt = trim( $node->getAttribute( 'alt' ) );
			$src = $node->getAttribute( 'src' );
			return ( $alt && $src && 0 !== strpos( $src, 'data:' ) ) ? '![' . $alt . '](' . $src . ')' : '';
		case 'iframe':
			$src = $node->getAttribute( 'src' );
			return $src ? "\n\n[Embedded content](" . $src . ")\n\n" : '';
		case 'br':
			return "\n";
		case 'hr':
			return "\n\n---\n\n";
		case 'blockquote':
			return $text ? "\n\n> " . str_replace( "\n", "\n> ", preg_replace( '/\n{3,}/', "\n\n", $text ) ) . "\n\n" : '';
		case 'p':
		case 'div':
		case 'section':
		case 'article':
		case 'header':
		case 'footer':
		case 'aside':
		case 'figure':
		case 'figcaption':
		case 'details':
		case 'summary':
			return $text ? "\n\n" . $text . "\n\n" : '';
		default:
			return $inner;
	}
}

/** Wrap inline text in markers, keeping the surrounding spaces outside them. */
function llmsl_wrap( $inner, $mark ) {
	$lead  = ' ' === substr( $inner, 0, 1 ) ? ' ' : '';
	$trail = ' ' === substr( $inner, -1 ) ? ' ' : '';
	return $lead . $mark . trim( $inner ) . $mark . $trail;
}

function llmsl_list( $node, $ordered ) {
	$out = '';
	$n   = 0;
	foreach ( $node->childNodes as $li ) {
		if ( 'li' !== strtolower( $li->nodeName ) ) {
			continue;
		}
		$text = trim( preg_replace( '/\n{2,}/', "\n", llmsl_children( $li ) ) );
		if ( '' === $text ) {
			continue;
		}
		$marker = $ordered ? ( ++$n ) . '. ' : '- ';
		$out   .= $marker . str_replace( "\n", "\n" . str_repeat( ' ', strlen( $marker ) ), $text ) . "\n";
	}
	return "\n\n" . $out . "\n";
}

function llmsl_table( $table ) {
	$rows = array();
	foreach ( $table->getElementsByTagName( 'tr' ) as $tr ) {
		$cells = array();
		foreach ( $tr->childNodes as $cell ) {
			if ( in_array( strtolower( $cell->nodeName ), array( 'td', 'th' ), true ) ) {
				$cells[] = str_replace( '|', '\|', trim( preg_replace( '/\s+/u', ' ', llmsl_children( $cell ) ) ) );
			}
		}
		if ( $cells ) {
			$rows[] = $cells;
		}
	}
	if ( ! $rows ) {
		return '';
	}
	$width = max( array_map( 'count', $rows ) );
	$out   = '';
	foreach ( $rows as $i => $row ) {
		$out .= '| ' . implode( ' | ', array_pad( $row, $width, '' ) ) . " |\n";
		if ( 0 === $i ) {
			$out .= '|' . str_repeat( ' --- |', $width ) . "\n";
		}
	}
	return "\n\n" . $out . "\n";
}
