<?php
/**
 * Texts of a WooCommerce product and of a category or term (actions producto.texto and termino.texto), same permission as the
 * rest of klevAI. What was there before is kept outside the change log (last five per product or term) so Undo can put it back;
 * Undo refuses when somebody changed the text again after klevAI. Both have a preview (previa). Changing the slug leaves a 301
 * from the old address (Alejandra 3.6).
 *
 * @package klevai-conector
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

add_action( 'klevai_acciones', 'klevai_textos_tienda_registrar' );

/** Registers producto.texto. */
function klevai_textos_tienda_registrar() {
	klevai_registrar_accion( 'producto.texto', array(
		'campos'        => array( 'producto_id' => array( 'tipo' => 'entero' ), 'url' => array( 'tipo' => 'url' ), 'descripcion' => array( 'tipo' => 'html' ), 'descripcion_corta' => array( 'tipo' => 'html' ), 'titulo' => array( 'tipo' => 'texto', 'max' => 200 ), 'slug' => array( 'tipo' => 'texto', 'max' => 190 ) ),
		'aplicar'       => 'klevai_producto_texto_aplicar',
		'deshacer'      => 'klevai_producto_texto_deshacer',
		'previsualizar' => 'klevai_producto_texto_previsualizar',
	) );
}

/** Error with a stable code the panel translates. */
function klevai_textos_error( $codigo, $mensaje, $estado = 400 ) {
	return new WP_Error( $codigo, $mensaje, array( 'status' => $estado ) );
}

/** Keeps the previous texts in post or term meta (last five) and returns the token to find them again. */
function klevai_textos_guardar_previo( $donde, $id, $valores ) {
	$escribir  = 'term' === $donde ? 'update_term_meta' : 'update_post_meta';
	$guardados = call_user_func( 'term' === $donde ? 'get_term_meta' : 'get_post_meta', $id, '_klevai_textos_previos', true );
	$guardados = is_array( $guardados ) ? $guardados : array();
	$token               = wp_generate_password( 12, false );
	$guardados[ $token ] = $valores;
	if ( count( $guardados ) > 5 ) {
		$guardados = array_slice( $guardados, -5, null, true );
	}
	call_user_func( $escribir, $id, '_klevai_textos_previos', $guardados );
	return $token;
}

/** Takes the previous texts back out of the meta (and forgets them). */
function klevai_textos_sacar_previo( $donde, $id, $token ) {
	$escribir  = 'term' === $donde ? 'update_term_meta' : 'update_post_meta';
	$guardados = call_user_func( 'term' === $donde ? 'get_term_meta' : 'get_post_meta', $id, '_klevai_textos_previos', true );
	if ( ! is_array( $guardados ) || ! isset( $guardados[ $token ] ) || ! is_array( $guardados[ $token ] ) ) {
		return null;
	}
	$valores = $guardados[ $token ];
	unset( $guardados[ $token ] );
	call_user_func( $escribir, $id, '_klevai_textos_previos', $guardados );
	return $valores;
}

/** Prepares producto.texto without writing anything (used by the action and by the dry run). */
function klevai_producto_texto_preparar( $datos ) {
	if ( ! post_type_exists( 'product' ) ) {
		return klevai_textos_error( 'woocommerce_inactivo', __( 'WooCommerce is not active on this site.', 'klevai-conector' ), 409 );
	}
	$campos = array();
	if ( isset( $datos['descripcion'] ) ) {
		$campos['post_content'] = (string) $datos['descripcion'];
	}
	if ( isset( $datos['descripcion_corta'] ) ) {
		$campos['post_excerpt'] = (string) $datos['descripcion_corta'];
	}
	if ( isset( $datos['titulo'] ) && '' !== $datos['titulo'] ) {
		$campos['post_title'] = (string) $datos['titulo'];
	}
	if ( isset( $datos['slug'] ) && '' !== $datos['slug'] ) {
		$campos['post_name'] = sanitize_title( $datos['slug'] );
	}
	if ( ! $campos ) {
		return klevai_textos_error( 'klevai_dato', __( 'Give the new description, the new short description or both.', 'klevai-conector' ) );
	}
	$id = isset( $datos['producto_id'] ) ? absint( $datos['producto_id'] ) : 0;
	if ( ! $id && ! empty( $datos['url'] ) ) {
		$id = absint( url_to_postid( $datos['url'] ) );
	}
	$post = $id ? get_post( $id ) : null;
	if ( ! $post || 'product' !== $post->post_type || ! in_array( $post->post_status, array( 'publish', 'draft', 'future', 'pending', 'private' ), true ) ) {
		return klevai_textos_error( 'producto_no_esta', __( 'The product was not found. Give its ID or its address.', 'klevai-conector' ), 404 );
	}
	if ( ! current_user_can( 'edit_post', $id ) ) {
		return klevai_textos_error( 'klevai_permiso', __( 'You are not allowed to edit this product.', 'klevai-conector' ), 403 );
	}
	$antes = array();
	foreach ( array_keys( $campos ) as $campo ) {
		$antes[ $campo ] = (string) $post->{$campo};
		if ( $antes[ $campo ] === $campos[ $campo ] ) {
			unset( $antes[ $campo ], $campos[ $campo ] );
		}
	}
	return array( 'id' => $id, 'antes' => $antes, 'despues' => $campos, 'ruta' => klevai_textos_ruta( get_permalink( $id ) ) );
}

/** Action producto.texto. */
function klevai_producto_texto_aplicar( $datos ) {
	$cambio = klevai_producto_texto_preparar( $datos );
	if ( is_wp_error( $cambio ) ) {
		return $cambio;
	}
	if ( ! $cambio['despues'] ) {
		return array( 'sin_cambios' => true, 'resumen' => __( 'The product already has these texts.', 'klevai-conector' ) );
	}
	$token     = klevai_textos_guardar_previo( 'post', $cambio['id'], $cambio['antes'] );
	$resultado = wp_update_post( wp_slash( array_merge( array( 'ID' => $cambio['id'] ), $cambio['despues'] ) ), true );
	if ( is_wp_error( $resultado ) || ! $resultado ) {
		klevai_textos_sacar_previo( 'post', $cambio['id'], $token );
		return klevai_textos_error( 'klevai_guardar', __( 'Could not update the product.', 'klevai-conector' ), 500 );
	}
	$guardado = get_post( $cambio['id'] );
	$huella   = array();
	foreach ( array_keys( $cambio['despues'] ) as $campo ) {
		$huella[ $campo ] = md5( (string) $guardado->{$campo} );
	}
	return array(
		'objeto'  => 'post:' . $cambio['id'],
		/* translators: %s: product name. */
		'resumen' => sprintf( __( 'Product texts updated: "%s".', 'klevai-conector' ), get_the_title( $cambio['id'] ) ),
		'antes'   => array( 'post_id' => $cambio['id'], 'previo' => $token, 'huella' => $huella, 'redireccion' => klevai_textos_redirigir( $cambio['ruta'], get_permalink( $cambio['id'] ) ) ),
	);
}

/** Undo for producto.texto: puts back the previous texts, if nobody changed them after klevAI. */
function klevai_producto_texto_deshacer( $antes, $datos ) {
	unset( $datos );
	$id = isset( $antes['post_id'] ) ? absint( $antes['post_id'] ) : 0;
	if ( ! $id || empty( $antes['previo'] ) || empty( $antes['huella'] ) || ! is_array( $antes['huella'] ) ) {
		return false;
	}
	if ( ! current_user_can( 'edit_post', $id ) ) {
		return klevai_textos_error( 'klevai_permiso', __( 'You are not allowed to edit this product.', 'klevai-conector' ), 403 );
	}
	$post = get_post( $id );
	foreach ( $antes['huella'] as $campo => $md5 ) {
		if ( ! $post || ! in_array( $campo, array( 'post_content', 'post_excerpt', 'post_title', 'post_name' ), true ) || md5( (string) $post->{$campo} ) !== $md5 ) {
			return klevai_textos_error( 'texto_cambiado', __( 'The text has changed since klevAI changed it: undo it by hand.', 'klevai-conector' ), 409 );
		}
	}
	$previo = klevai_textos_sacar_previo( 'post', $id, (string) $antes['previo'] );
	if ( null === $previo ) {
		return klevai_textos_error( 'no_existe', __( 'The previous text is no longer available.', 'klevai-conector' ), 410 );
	}
	$restaurar = array( 'ID' => $id );
	foreach ( array( 'post_content', 'post_excerpt' ) as $campo ) {
		if ( array_key_exists( $campo, $previo ) ) {
			$restaurar[ $campo ] = (string) $previo[ $campo ];
		}
	}
	foreach ( array( 'post_title', 'post_name' ) as $campo ) {
		if ( array_key_exists( $campo, $previo ) ) {
			$restaurar[ $campo ] = (string) $previo[ $campo ];
		}
	}
	$resultado = wp_update_post( wp_slash( $restaurar ), true );
	if ( is_wp_error( $resultado ) || ! $resultado ) {
		return klevai_textos_error( 'klevai_guardar', __( 'Could not restore the product.', 'klevai-conector' ), 500 );
	}
	klevai_textos_quitar_redireccion( isset( $antes['redireccion'] ) ? $antes['redireccion'] : null );
	return true;
}

/** Path of an address in the shape of redirect origins ('' if none). */
function klevai_textos_ruta( $url ) {
	return is_string( $url ) && function_exists( 'klevai_redirecciones_ruta_destino' ) ? klevai_redirecciones_ruta_destino( $url ) : '';
}

/**
 * When the address changed, the old one redirects (301) to the new one, with klevAI's redirects.
 * Returns what undo needs to take it away again, or null.
 */
function klevai_textos_redirigir( $ruta_vieja, $url_nueva ) {
	$ruta_nueva = klevai_textos_ruta( $url_nueva );
	if ( '' === $ruta_vieja || '' === $ruta_nueva || $ruta_vieja === $ruta_nueva || ! function_exists( 'klevai_redirecciones_escribir' ) ) {
		return null;
	}
	$entrada = array( 'destino' => '/' . $ruta_nueva . '/', 'codigo' => 301, 'fecha' => gmdate( 'c' ) );
	$antes   = klevai_redirecciones_escribir( array( $ruta_vieja => $entrada ) );
	return array( 'origen' => $ruta_vieja, 'entrada' => $entrada, 'anterior' => $antes[ $ruta_vieja ] );
}

/** Undo of the 301: only if it is still the one klevAI left. */
function klevai_textos_quitar_redireccion( $redireccion ) {
	if ( ! is_array( $redireccion ) || ! function_exists( 'klevai_redirecciones_escribir' ) ) {
		return;
	}
	$todas = klevai_redirecciones_guardadas();
	$ahora = isset( $todas[ $redireccion['origen'] ] ) ? $todas[ $redireccion['origen'] ] : null;
	if ( wp_json_encode( $ahora ) === wp_json_encode( $redireccion['entrada'] ) ) {
		klevai_redirecciones_escribir( array( $redireccion['origen'] => $redireccion['anterior'] ) );
	}
}

/** Preview lines and warnings shared by producto.texto and termino.texto. */
function klevai_textos_previa( $objeto, $cambio, $nombre ) {
	$lineas = array();
	foreach ( $cambio['despues'] as $campo => $valor ) {
		$lineas[] = array( 'objeto' => $objeto, 'campo' => $campo, 'antes' => $cambio['antes'][ $campo ], 'despues' => $valor );
	}
	$avisos = array();
	if ( isset( $cambio['despues']['post_name'] ) || isset( $cambio['despues']['slug'] ) ) {
		/* translators: %s: old address */
		$avisos[] = sprintf( __( 'The address changes: /%s will redirect (301) to the new one.', 'klevai-conector' ), $cambio['ruta'] );
	}
	return array( 'resumen' => $nombre, 'cambios' => $lineas, 'avisos' => $avisos );
}

function klevai_producto_texto_previsualizar( $datos ) {
	$cambio = klevai_producto_texto_preparar( $datos );
	return is_wp_error( $cambio ) ? $cambio : klevai_textos_previa( 'post:' . $cambio['id'], $cambio, get_the_title( $cambio['id'] ) );
}
