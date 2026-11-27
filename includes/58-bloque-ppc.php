<?php
/**
 * PPC block on a product or a product category (Alejandra 4.2): a text of its own for visitors who come
 * from ads, without touching the description that ranks in organic search. It is printed hidden, with
 * data-nosnippet, and a tiny script shows it only when the visit comes from an ad (gclid, gbraid, wbraid
 * or utm_medium cpc/ppc/paid) and for the rest of that visit. Works with page caches because the page
 * is the same for everybody.
 *
 * @package klevai-conector
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'KLEVAI_PPC_META', '_klevai_bloque_ppc' );

add_action( 'klevai_acciones', 'klevai_ppc_registrar' );
function klevai_ppc_registrar() {
	klevai_registrar_accion( 'ppc.bloque', array(
		'campos'        => array(
			'producto_id' => array( 'tipo' => 'entero' ),
			'termino_id'  => array( 'tipo' => 'entero' ),
			'taxonomia'   => array( 'tipo' => 'texto', 'max' => 64 ),
			'html'        => array( 'tipo' => 'html' ),
			'posicion'    => array( 'tipo' => 'lista', 'valores' => array( 'antes', 'despues' ) ),
			'quitar'      => array( 'tipo' => 'booleano' ),
		),
		'aplicar'       => 'klevai_ppc_aplicar',
		'deshacer'      => 'klevai_ppc_deshacer',
		'previsualizar' => 'klevai_ppc_previsualizar',
	) );
}

/**
 * Where the block goes and what it will be, without writing anything.
 *
 * @param array $datos Validated data.
 * @return array|WP_Error array( tipo post|term, id, actual, nuevo ).
 */
function klevai_ppc_preparar( $datos ) {
	if ( ! empty( $datos['producto_id'] ) ) {
		$post = get_post( absint( $datos['producto_id'] ) );
		if ( ! $post || 'product' !== $post->post_type ) {
			return new WP_Error( 'producto_no_esta', __( 'The product was not found.', 'klevai-conector' ), array( 'status' => 404 ) );
		}
		if ( ! current_user_can( 'edit_post', $post->ID ) ) {
			return new WP_Error( 'klevai_permiso', __( 'You are not allowed to edit this product.', 'klevai-conector' ), array( 'status' => 403 ) );
		}
		$tipo = 'post';
		$id   = (int) $post->ID;
	} elseif ( ! empty( $datos['termino_id'] ) ) {
		$taxonomia = ! empty( $datos['taxonomia'] ) ? sanitize_key( $datos['taxonomia'] ) : 'product_cat';
		$termino   = get_term( absint( $datos['termino_id'] ), $taxonomia );
		if ( ! $termino || is_wp_error( $termino ) ) {
			return new WP_Error( 'termino_no_esta', __( 'The category was not found.', 'klevai-conector' ), array( 'status' => 404 ) );
		}
		if ( ! current_user_can( 'edit_term', $termino->term_id ) ) {
			return new WP_Error( 'klevai_permiso', __( 'You are not allowed to edit this category.', 'klevai-conector' ), array( 'status' => 403 ) );
		}
		$tipo = 'term';
		$id   = (int) $termino->term_id;
	} else {
		return new WP_Error( 'klevai_dato', __( 'Say which product (producto_id) or category (termino_id).', 'klevai-conector' ), array( 'status' => 400 ) );
	}

	if ( empty( $datos['quitar'] ) && empty( $datos['html'] ) ) {
		return new WP_Error( 'klevai_dato', __( 'Send the html of the block, or quitar to take it away.', 'klevai-conector' ), array( 'status' => 400 ) );
	}

	$actual = 'term' === $tipo ? get_term_meta( $id, KLEVAI_PPC_META, true ) : get_post_meta( $id, KLEVAI_PPC_META, true );
	$nuevo  = empty( $datos['quitar'] ) ? array(
		'html'     => (string) $datos['html'],
		'posicion' => isset( $datos['posicion'] ) ? $datos['posicion'] : 'antes',
	) : null;

	return array(
		'tipo'   => $tipo,
		'id'     => $id,
		'actual' => is_array( $actual ) ? $actual : null,
		'nuevo'  => $nuevo,
	);
}

function klevai_ppc_aplicar( $datos ) {
	$p = klevai_ppc_preparar( $datos );
	if ( is_wp_error( $p ) ) {
		return $p;
	}
	if ( $p['actual'] === $p['nuevo'] ) {
		return array( 'sin_cambios' => true, 'resumen' => __( 'The PPC block is already like that.', 'klevai-conector' ) );
	}

	$borrar   = 'term' === $p['tipo'] ? 'delete_term_meta' : 'delete_post_meta';
	$escribir = 'term' === $p['tipo'] ? 'update_term_meta' : 'update_post_meta';
	if ( null === $p['nuevo'] ) {
		call_user_func( $borrar, $p['id'], KLEVAI_PPC_META );
	} else {
		call_user_func( $escribir, $p['id'], KLEVAI_PPC_META, $p['nuevo'] );
	}

	return array(
		'objeto'  => $p['tipo'] . ':' . $p['id'],
		'resumen' => null === $p['nuevo'] ? __( 'PPC block removed', 'klevai-conector' ) : __( 'PPC block saved', 'klevai-conector' ),
		'antes'   => array( 'tipo' => $p['tipo'], 'id' => $p['id'], 'meta' => array( KLEVAI_PPC_META => $p['actual'] ) ),
		'despues' => array( KLEVAI_PPC_META => $p['nuevo'] ),
	);
}

/**
 * Undo: only if the block is still the one klevAI left (02-lotes.php).
 */
function klevai_ppc_deshacer( $antes, $datos, $despues = array() ) {
	unset( $datos );
	if ( empty( $antes['id'] ) || ! isset( $antes['meta'] ) ) {
		return false;
	}
	$id = absint( $antes['id'] );
	if ( 'term' === $antes['tipo'] ) {
		return current_user_can( 'edit_term', $id ) ? klevai_term_meta_deshacer_seguro( $id, $antes['meta'], $despues ) : false;
	}

	return current_user_can( 'edit_post', $id ) ? klevai_meta_deshacer_seguro( $id, $antes['meta'], $despues ) : false;
}

function klevai_ppc_previsualizar( $datos ) {
	$p = klevai_ppc_preparar( $datos );
	if ( is_wp_error( $p ) ) {
		return $p;
	}
	$cambios = array();
	if ( $p['actual'] !== $p['nuevo'] ) {
		$cambios[] = array(
			'objeto'  => $p['tipo'] . ':' . $p['id'],
			'campo'   => 'bloque_ppc',
			'antes'   => $p['actual'] ? $p['actual']['posicion'] . ': ' . $p['actual']['html'] : '',
			'despues' => $p['nuevo'] ? $p['nuevo']['posicion'] . ': ' . $p['nuevo']['html'] : '',
		);
	}

	return array(
		'resumen' => $p['tipo'] . ':' . $p['id'],
		'cambios' => $cambios,
		'avisos'  => array( __( 'Only visitors who come from an ad see this block. The description for organic search does not change.', 'klevai-conector' ) ),
	);
}

/**
 * The block of the page being shown, or null.
 *
 * @return array|null
 */
function klevai_ppc_bloque_actual() {
	$valor = null;
	if ( function_exists( 'is_product' ) && is_product() ) {
		$valor = get_post_meta( get_queried_object_id(), KLEVAI_PPC_META, true );
	} elseif ( function_exists( 'is_product_taxonomy' ) && is_product_taxonomy() ) {
		$valor = get_term_meta( get_queried_object_id(), KLEVAI_PPC_META, true );
	}

	return is_array( $valor ) && ! empty( $valor['html'] ) ? $valor : null;
}

/**
 * HTML of the block, hidden until the script shows it.
 */
function klevai_ppc_html( $bloque ) {
	return '<div class="klevai-ppc" data-nosnippet hidden>' . wp_kses( $bloque['html'], klevai_html_permitido() ) . '</div>';
}

add_filter( 'the_content', 'klevai_ppc_en_producto', 20 );
function klevai_ppc_en_producto( $contenido ) {
	if ( ! in_the_loop() || ! is_main_query() || ! function_exists( 'is_product' ) || ! is_product() ) {
		return $contenido;
	}
	$bloque = klevai_ppc_bloque_actual();
	if ( ! $bloque ) {
		return $contenido;
	}

	return 'despues' === $bloque['posicion'] ? $contenido . klevai_ppc_html( $bloque ) : klevai_ppc_html( $bloque ) . $contenido;
}

add_action( 'woocommerce_archive_description', 'klevai_ppc_en_categoria_antes', 5 );
add_action( 'woocommerce_archive_description', 'klevai_ppc_en_categoria_despues', 20 );
function klevai_ppc_en_categoria_antes() {
	klevai_ppc_en_categoria( 'antes' );
}
function klevai_ppc_en_categoria_despues() {
	klevai_ppc_en_categoria( 'despues' );
}
function klevai_ppc_en_categoria( $posicion ) {
	$bloque = klevai_ppc_bloque_actual();
	if ( $bloque && $posicion === $bloque['posicion'] && function_exists( 'is_product_taxonomy' ) && is_product_taxonomy() ) {
		echo klevai_ppc_html( $bloque ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- wp_kses in klevai_ppc_html.
	}
}

add_action( 'wp_enqueue_scripts', 'klevai_ppc_script' );
function klevai_ppc_script() {
	if ( ! klevai_ppc_bloque_actual() ) {
		return;
	}
	wp_register_script( 'klevai-ppc', false, array(), KLEVAI_VERSION, true );
	wp_enqueue_script( 'klevai-ppc' );
	wp_add_inline_script( 'klevai-ppc', "(function(){var q=location.search,s;try{s=window.sessionStorage}catch(e){}var ads=/[?&](gclid|gbraid|wbraid)=/.test(q)||/[?&]utm_medium=(cpc|ppc|paid)(&|$)/i.test(q);if(ads&&s){try{s.setItem('klevai_ppc','1')}catch(e){}}if(!ads&&s){try{ads=s.getItem('klevai_ppc')==='1'}catch(e){}}if(!ads)return;var b=document.querySelectorAll('.klevai-ppc');for(var i=0;i<b.length;i++){b[i].hidden=false}})();" );
}
