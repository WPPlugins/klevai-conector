<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// New posts in blocks: when the site edits posts with the block editor (Gutenberg), the HTML of a
// post created by klevAI is stored as blocks (paragraph, heading, list) instead of one "Classic"
// block. Anything else goes in a Custom HTML block, so the post always opens without block errors.
// Sites with the Classic Editor keep the plain HTML.

// Whether the site edits posts with the block editor.
function klevai_bloques_usa_editor() {
	if ( ! function_exists( 'use_block_editor_for_post_type' ) && file_exists( ABSPATH . 'wp-admin/includes/post.php' ) ) {
		require_once ABSPATH . 'wp-admin/includes/post.php';
	}

	return function_exists( 'use_block_editor_for_post_type' ) && use_block_editor_for_post_type( 'post' );
}

// Inner HTML of a node.
function klevai_bloques_interior( $nodo ) {
	$html = '';
	foreach ( $nodo->childNodes as $hijo ) {
		$html .= $nodo->ownerDocument->saveHTML( $hijo );
	}

	return trim( $html );
}

// One block. $tipo null = Custom HTML block.
function klevai_bloques_uno( $tipo, $html, $atributos = array() ) {
	$tipo = $tipo ? $tipo : 'html';
	$json = $atributos ? ' ' . wp_json_encode( $atributos ) : '';

	return '<!-- wp:' . $tipo . $json . " -->\n" . $html . "\n<!-- /wp:" . $tipo . ' -->';
}

// A list (ul/ol) as a list block with list items, or null when it is not a plain list.
function klevai_bloques_lista( $nodo ) {
	$items = array();
	foreach ( $nodo->childNodes as $hijo ) {
		if ( XML_TEXT_NODE === $hijo->nodeType && '' === trim( $hijo->textContent ) ) {
			continue;
		}
		if ( XML_ELEMENT_NODE !== $hijo->nodeType || 'li' !== strtolower( $hijo->nodeName ) || $hijo->hasAttributes() || $hijo->getElementsByTagName( 'ul' )->length || $hijo->getElementsByTagName( 'ol' )->length ) {
			return null;
		}
		$items[] = klevai_bloques_uno( 'list-item', '<li>' . klevai_bloques_interior( $hijo ) . '</li>' );
	}
	$etiqueta = strtolower( $nodo->nodeName );

	return klevai_bloques_uno( 'list', '<' . $etiqueta . ' class="wp-block-list">' . implode( '', $items ) . '</' . $etiqueta . '>', 'ol' === $etiqueta ? array( 'ordered' => true ) : array() );
}

// Turns plain HTML into serialized blocks. HTML that already has blocks, or that cannot be read, is returned as it came.
function klevai_html_a_bloques( $html ) {
	if ( '' === trim( (string) $html ) || false !== strpos( $html, '<!-- wp:' ) || ! class_exists( 'DOMDocument' ) ) {
		return $html;
	}

	$doc    = new DOMDocument();
	$previo = libxml_use_internal_errors( true );
	$leido  = $doc->loadHTML( '<?xml encoding="utf-8"?><div>' . $html . '</div>', LIBXML_HTML_NOIMPLIED | LIBXML_HTML_NODEFDTD );
	libxml_clear_errors();
	libxml_use_internal_errors( $previo );
	$raiz = $leido ? $doc->getElementsByTagName( 'div' )->item( 0 ) : null;
	if ( ! $raiz ) {
		return $html;
	}

	$en_linea = array( 'a', 'strong', 'em', 'b', 'i', 'span', 'br', 'code', 'mark', 'sub', 'sup', 'abbr' );
	$bloques  = array();
	$suelto   = '';
	$cerrar   = function () use ( &$suelto, &$bloques ) {
		if ( '' !== trim( $suelto ) ) {
			$bloques[] = klevai_bloques_uno( 'paragraph', '<p>' . trim( $suelto ) . '</p>' );
		}
		$suelto = '';
	};

	foreach ( $raiz->childNodes as $nodo ) {
		$etiqueta = XML_ELEMENT_NODE === $nodo->nodeType ? strtolower( $nodo->nodeName ) : '';
		if ( XML_TEXT_NODE === $nodo->nodeType || in_array( $etiqueta, $en_linea, true ) ) {
			$suelto .= $doc->saveHTML( $nodo );
			continue;
		}
		$cerrar();
		if ( '' === $etiqueta ) {
			continue;
		}
		$bloque = null;
		if ( 'p' === $etiqueta && ! $nodo->hasAttributes() ) {
			$bloque = klevai_bloques_uno( 'paragraph', '<p>' . klevai_bloques_interior( $nodo ) . '</p>' );
		} elseif ( preg_match( '/^h([1-6])$/', $etiqueta, $nivel ) && ! $nodo->hasAttributes() ) {
			$bloque = klevai_bloques_uno( 'heading', '<' . $etiqueta . ' class="wp-block-heading">' . klevai_bloques_interior( $nodo ) . '</' . $etiqueta . '>', '2' === $nivel[1] ? array() : array( 'level' => (int) $nivel[1] ) );
		} elseif ( ( 'ul' === $etiqueta || 'ol' === $etiqueta ) && ! $nodo->hasAttributes() ) {
			$bloque = klevai_bloques_lista( $nodo );
		}
		$bloques[] = $bloque ? $bloque : klevai_bloques_uno( null, $doc->saveHTML( $nodo ) );
	}
	$cerrar();

	return $bloques ? implode( "\n\n", $bloques ) : $html;
}
