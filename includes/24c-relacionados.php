<?php
/**
 * «Related» block (Alejandra 2.6): a short list of links to other pages of the site, chosen by klevAI,
 * shown at the end of a post or page (also with Elementor, which goes through the_content). It is stored
 * apart from the text, so the text is never touched. Preview and safe undo.
 *
 * @package klevai-conector
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

add_action( 'klevai_acciones', 'klevai_relacionados_registrar' );
function klevai_relacionados_registrar() {
	klevai_registrar_accion( 'relacionados.bloque', array(
		'campos'        => array(
			'post_id' => array( 'tipo' => 'entero', 'obligatorio' => true ),
			'titulo'  => array( 'tipo' => 'texto', 'max' => 80 ),
			'enlaces' => array( 'tipo' => 'lista_objetos', 'max' => 8 ),
		),
		'aplicar'       => 'klevai_relacionados_aplicar',
		'deshacer'      => 'klevai_relacionados_deshacer',
		'previsualizar' => 'klevai_relacionados_previsualizar',
	) );
}

/**
 * The block as it would be saved (null = no block), without writing.
 */
function klevai_relacionados_preparar( $datos ) {
	$post = klevai_post_valido( $datos['post_id'] );
	if ( is_wp_error( $post ) ) {
		return $post;
	}
	$host   = strtolower( (string) wp_parse_url( home_url(), PHP_URL_HOST ) );
	$propia = untrailingslashit( (string) get_permalink( $post->ID ) );
	$lista  = array();
	foreach ( isset( $datos['enlaces'] ) ? $datos['enlaces'] : array() as $e ) {
		$url = isset( $e['url'] ) ? esc_url_raw( $e['url'] ) : '';
		if ( '' === $url || strtolower( (string) wp_parse_url( $url, PHP_URL_HOST ) ) !== $host || untrailingslashit( $url ) === $propia ) {
			continue;
		}
		$lista[] = array( 'url' => $url, 'texto' => isset( $e['texto'] ) && '' !== $e['texto'] ? $e['texto'] : $url );
	}
	$actual = get_post_meta( $post->ID, '_klevai_relacionados', true );
	$nuevo  = $lista ? array( 'titulo' => isset( $datos['titulo'] ) && '' !== $datos['titulo'] ? $datos['titulo'] : __( 'You may also like', 'klevai-conector' ), 'enlaces' => $lista ) : null;

	return array( 'post_id' => (int) $post->ID, 'actual' => is_array( $actual ) ? $actual : null, 'nuevo' => $nuevo );
}

function klevai_relacionados_aplicar( $datos ) {
	$p = klevai_relacionados_preparar( $datos );
	if ( is_wp_error( $p ) ) {
		return $p;
	}
	if ( $p['actual'] === $p['nuevo'] ) {
		return array( 'sin_cambios' => true, 'resumen' => __( 'The related block is already like that.', 'klevai-conector' ) );
	}
	if ( null === $p['nuevo'] ) {
		delete_post_meta( $p['post_id'], '_klevai_relacionados' );
	} else {
		update_post_meta( $p['post_id'], '_klevai_relacionados', $p['nuevo'] );
	}

	return array(
		'objeto'  => 'post:' . $p['post_id'],
		/* translators: %d: number of links */
		'resumen' => sprintf( __( 'Related block with %d links', 'klevai-conector' ), $p['nuevo'] ? count( $p['nuevo']['enlaces'] ) : 0 ),
		'antes'   => array( 'post_id' => $p['post_id'], 'meta' => array( '_klevai_relacionados' => $p['actual'] ) ),
		'despues' => array( '_klevai_relacionados' => $p['nuevo'] ),
	);
}

function klevai_relacionados_deshacer( $antes, $datos, $despues = array() ) {
	unset( $datos );
	$post_id = isset( $antes['post_id'] ) ? absint( $antes['post_id'] ) : 0;

	return $post_id && current_user_can( 'edit_post', $post_id ) ? klevai_meta_deshacer_seguro( $post_id, $antes['meta'], $despues ) : false;
}

function klevai_relacionados_previsualizar( $datos ) {
	$p = klevai_relacionados_preparar( $datos );
	if ( is_wp_error( $p ) ) {
		return $p;
	}
	$texto = function ( $b ) {
		return $b ? $b['titulo'] . ': ' . implode( ', ', wp_list_pluck( $b['enlaces'], 'url' ) ) : '';
	};

	return array(
		'resumen' => 'post:' . $p['post_id'],
		'cambios' => $p['actual'] === $p['nuevo'] ? array() : array( array( 'objeto' => 'post:' . $p['post_id'], 'campo' => 'relacionados', 'antes' => $texto( $p['actual'] ), 'despues' => $texto( $p['nuevo'] ) ) ),
		'avisos'  => array(),
	);
}

add_filter( 'the_content', 'klevai_relacionados_mostrar', 30 );
function klevai_relacionados_mostrar( $contenido ) {
	if ( ! is_singular() || ! in_the_loop() || ! is_main_query() ) {
		return $contenido;
	}
	$b = get_post_meta( get_the_ID(), '_klevai_relacionados', true );
	if ( ! is_array( $b ) || empty( $b['enlaces'] ) ) {
		return $contenido;
	}
	$html = '<nav class="klevai-relacionados" aria-label="' . esc_attr( $b['titulo'] ) . '"><p class="klevai-relacionados-titulo"><strong>' . esc_html( $b['titulo'] ) . '</strong></p><ul>';
	foreach ( $b['enlaces'] as $e ) {
		$html .= '<li><a href="' . esc_url( $e['url'] ) . '">' . esc_html( $e['texto'] ) . '</a></li>';
	}

	return $contenido . $html . '</ul></nav>';
}
