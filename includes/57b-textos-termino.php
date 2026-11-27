<?php
/**
 * Texts of a category or term (action termino.texto): description, name and slug, with a 301 when the
 * slug changes, preview and undo that does not overwrite later edits (Alejandra 3.6). Shared pieces in
 * 57-textos-tienda.php.
 *
 * @package klevai-conector
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

add_action( 'klevai_acciones', 'klevai_textos_termino_registrar' );

/** Registers termino.texto. */
function klevai_textos_termino_registrar() {
	klevai_registrar_accion( 'termino.texto', array(
		'campos'        => array( 'termino_id' => array( 'tipo' => 'entero' ), 'url' => array( 'tipo' => 'url' ), 'taxonomia' => array( 'tipo' => 'texto', 'max' => 64 ), 'descripcion' => array( 'tipo' => 'html' ), 'nombre' => array( 'tipo' => 'texto', 'max' => 200 ), 'slug' => array( 'tipo' => 'texto', 'max' => 190 ) ),
		'aplicar'       => 'klevai_termino_texto_aplicar',
		'deshacer'      => 'klevai_termino_texto_deshacer',
		'previsualizar' => 'klevai_termino_texto_previsualizar',
	) );
}

/** Prepares termino.texto without writing anything. */
function klevai_termino_texto_preparar( $datos ) {
	$taxonomia = isset( $datos['taxonomia'] ) && '' !== $datos['taxonomia'] ? sanitize_key( $datos['taxonomia'] ) : 'product_cat';
	if ( ! taxonomy_exists( $taxonomia ) || ! is_taxonomy_viewable( $taxonomia ) ) {
		return klevai_textos_error( 'taxonomia_no_valida', __( 'That kind of category does not exist on this site.', 'klevai-conector' ) );
	}
	$id = isset( $datos['termino_id'] ) ? absint( $datos['termino_id'] ) : 0;
	if ( ! $id && ! empty( $datos['url'] ) ) { // By its address: the last part of the path is the slug.
		$por_slug = get_term_by( 'slug', sanitize_title( basename( (string) wp_parse_url( $datos['url'], PHP_URL_PATH ) ) ), $taxonomia );
		$id       = $por_slug ? absint( $por_slug->term_id ) : 0;
	}
	$termino = $id ? get_term( $id, $taxonomia ) : null;
	if ( ! $termino || is_wp_error( $termino ) ) {
		return klevai_textos_error( 'termino_no_esta', __( 'The category was not found.', 'klevai-conector' ), 404 );
	}
	if ( ! current_user_can( 'edit_term', $id ) ) {
		return klevai_textos_error( 'klevai_permiso', __( 'You are not allowed to edit this category.', 'klevai-conector' ), 403 );
	}
	$antes   = array();
	$despues = array();
	foreach ( array( 'descripcion' => 'description', 'nombre' => 'name', 'slug' => 'slug' ) as $dato => $campo ) {
		if ( ! isset( $datos[ $dato ] ) || '' === $datos[ $dato ] ) {
			continue;
		}
		$nuevo = 'slug' === $campo ? sanitize_title( $datos[ $dato ] ) : (string) $datos[ $dato ];
		if ( (string) $termino->$campo !== $nuevo ) {
			$antes[ $campo ]   = (string) $termino->$campo;
			$despues[ $campo ] = $nuevo;
		}
	}
	if ( ! isset( $datos['descripcion'] ) && ! isset( $datos['nombre'] ) && ! isset( $datos['slug'] ) ) {
		return klevai_textos_error( 'klevai_dato', __( 'Give the new description, name or slug.', 'klevai-conector' ) );
	}
	return array( 'id' => $id, 'taxonomia' => $taxonomia, 'antes' => $antes, 'despues' => $despues, 'ruta' => klevai_textos_ruta( get_term_link( $termino ) ) );
}

/** Action termino.texto. */
function klevai_termino_texto_aplicar( $datos ) {
	$cambio = klevai_termino_texto_preparar( $datos );
	if ( is_wp_error( $cambio ) ) {
		return $cambio;
	}
	if ( ! $cambio['despues'] ) {
		return array( 'sin_cambios' => true, 'resumen' => __( 'The category already has these texts.', 'klevai-conector' ) );
	}
	$token     = klevai_textos_guardar_previo( 'term', $cambio['id'], $cambio['antes'] );
	$resultado = wp_update_term( $cambio['id'], $cambio['taxonomia'], wp_slash( $cambio['despues'] ) );
	if ( is_wp_error( $resultado ) ) {
		klevai_textos_sacar_previo( 'term', $cambio['id'], $token );
		return klevai_textos_error( 'klevai_guardar', __( 'Could not update the category.', 'klevai-conector' ), 500 );
	}
	$guardado = get_term( $cambio['id'], $cambio['taxonomia'] );
	return array(
		'objeto'  => 'term:' . $cambio['id'],
		/* translators: %s: category name. */
		'resumen' => sprintf( __( 'Category description updated: "%s".', 'klevai-conector' ), $guardado && ! is_wp_error( $guardado ) ? $guardado->name : $cambio['id'] ),
		'antes'   => array( 'termino_id' => $cambio['id'], 'taxonomia' => $cambio['taxonomia'], 'previo' => $token, 'huella' => klevai_textos_huella_termino( $guardado ), 'redireccion' => klevai_textos_redirigir( $cambio['ruta'], $guardado && ! is_wp_error( $guardado ) ? get_term_link( $guardado ) : '' ) ),
	);
}

/** Undo for termino.texto. */
function klevai_termino_texto_deshacer( $antes, $datos ) {
	unset( $datos );
	$id        = isset( $antes['termino_id'] ) ? absint( $antes['termino_id'] ) : 0;
	$taxonomia = isset( $antes['taxonomia'] ) ? sanitize_key( $antes['taxonomia'] ) : '';
	if ( ! $id || '' === $taxonomia || empty( $antes['previo'] ) || empty( $antes['huella'] ) ) {
		return false;
	}
	if ( ! current_user_can( 'edit_term', $id ) ) {
		return klevai_textos_error( 'klevai_permiso', __( 'You are not allowed to edit this category.', 'klevai-conector' ), 403 );
	}
	$termino = get_term( $id, $taxonomia );
	// Huella antigua (solo la descripción, 1.12.0 sin publicar) o de los tres campos.
	$huella = 0 !== strpos( (string) $antes['huella'], 'v2:' ) && $termino && ! is_wp_error( $termino ) ? md5( (string) $termino->description ) : klevai_textos_huella_termino( $termino );
	if ( ! $termino || is_wp_error( $termino ) || $huella !== $antes['huella'] ) {
		return klevai_textos_error( 'texto_cambiado', __( 'The text has changed since klevAI changed it: undo it by hand.', 'klevai-conector' ), 409 );
	}
	$previo = klevai_textos_sacar_previo( 'term', $id, (string) $antes['previo'] );
	if ( null === $previo ) {
		return klevai_textos_error( 'no_existe', __( 'The previous text is no longer available.', 'klevai-conector' ), 410 );
	}
	$resultado = wp_update_term( $id, $taxonomia, wp_slash( array_intersect_key( $previo, array_flip( array( 'description', 'name', 'slug' ) ) ) ) );
	if ( is_wp_error( $resultado ) ) {
		return klevai_textos_error( 'klevai_guardar', __( 'Could not restore the category.', 'klevai-conector' ), 500 );
	}
	klevai_textos_quitar_redireccion( isset( $antes['redireccion'] ) ? $antes['redireccion'] : null );
	return true;
}

/** Fingerprint of the three texts of a term, to know on undo if somebody changed them. */
function klevai_textos_huella_termino( $termino ) {
	if ( ! $termino || is_wp_error( $termino ) ) {
		return '';
	}
	return 'v2:' . md5( (string) $termino->description . '|' . (string) $termino->name . '|' . (string) $termino->slug );
}

function klevai_termino_texto_previsualizar( $datos ) {
	$cambio = klevai_termino_texto_preparar( $datos );
	return is_wp_error( $cambio ) ? $cambio : klevai_textos_previa( 'term:' . $cambio['id'], $cambio, (string) $cambio['id'] );
}
