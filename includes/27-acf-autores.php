<?php
/**
 * ACF fields and author biographies (Alejandra 3.9).
 * - acf.campo: the value of an Advanced Custom Fields field of a post or page, only text kinds (text,
 *   textarea, wysiwyg, url, email, number). Repeaters, images, relations… are not touched.
 * - autor.biografia: the biography of a user who writes on the site (shown in author boxes and in the
 *   author schema of SEO plugins).
 * Both with preview and undo that refuses if somebody changed the value after klevAI.
 *
 * @package klevai-conector
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

function klevai_acf_preparar( $datos ) {
	if ( ! function_exists( 'get_field_object' ) || ! function_exists( 'update_field' ) ) {
		return new WP_Error( 'acf_inactivo', __( 'Advanced Custom Fields is not active on this site.', 'klevai-conector' ), array( 'status' => 409 ) );
	}
	$post = klevai_post_valido( $datos['post_id'] );
	if ( is_wp_error( $post ) ) {
		return $post;
	}
	if ( ! current_user_can( 'edit_post', $post->ID ) ) {
		return new WP_Error( 'klevai_permiso', __( 'You are not allowed to edit this content.', 'klevai-conector' ), array( 'status' => 403 ) );
	}
	$campo = get_field_object( $datos['campo'], $post->ID, false, false );
	if ( ! is_array( $campo ) || empty( $campo['type'] ) ) {
		return new WP_Error( 'acf_campo', __( 'That ACF field does not exist for this content.', 'klevai-conector' ), array( 'status' => 404 ) );
	}
	if ( ! in_array( $campo['type'], array( 'text', 'textarea', 'wysiwyg', 'url', 'email', 'number' ), true ) ) {
		/* translators: %s: ACF field type */
		return new WP_Error( 'acf_tipo', sprintf( __( 'klevAI only changes text fields, not fields of type %s.', 'klevai-conector' ), $campo['type'] ), array( 'status' => 400 ) );
	}
	$valor = (string) $datos['valor'];
	if ( 'wysiwyg' === $campo['type'] ) {
		$valor = wp_kses( $valor, klevai_html_permitido() );
	} elseif ( 'url' === $campo['type'] ) {
		$valor = esc_url_raw( $valor );
	} elseif ( 'email' === $campo['type'] ) {
		$valor = sanitize_email( $valor );
	} elseif ( 'number' === $campo['type'] && ! is_numeric( $valor ) ) {
		return new WP_Error( 'klevai_dato', __( 'This field needs a number.', 'klevai-conector' ), array( 'status' => 400 ) );
	} elseif ( 'textarea' === $campo['type'] ) {
		$valor = sanitize_textarea_field( $valor );
	} elseif ( 'text' === $campo['type'] ) {
		$valor = sanitize_text_field( $valor );
	}

	return array( 'post_id' => (int) $post->ID, 'clave' => $campo['key'], 'nombre' => $campo['name'], 'antes' => is_scalar( $campo['value'] ) || null === $campo['value'] ? $campo['value'] : '', 'despues' => $valor );
}

function klevai_acf_aplicar( $datos ) {
	$p = klevai_acf_preparar( $datos );
	if ( is_wp_error( $p ) ) {
		return $p;
	}
	if ( (string) $p['antes'] === $p['despues'] ) {
		return array( 'sin_cambios' => true, 'resumen' => __( 'The field already has that value.', 'klevai-conector' ) );
	}
	update_field( $p['clave'], $p['despues'], $p['post_id'] );

	return array(
		'objeto'  => 'post:' . $p['post_id'],
		/* translators: %s: field name */
		'resumen' => sprintf( __( 'ACF field %s changed', 'klevai-conector' ), $p['nombre'] ),
		'antes'   => array( 'post_id' => $p['post_id'], 'clave' => $p['clave'], 'valor' => $p['antes'] ),
		'despues' => array( 'valor' => $p['despues'] ),
	);
}

function klevai_acf_deshacer( $antes, $datos, $despues = array() ) {
	unset( $datos );
	if ( ! function_exists( 'get_field' ) || empty( $antes['post_id'] ) || ! current_user_can( 'edit_post', $antes['post_id'] ) ) {
		return false;
	}
	if ( isset( $despues['valor'] ) && (string) get_field( $antes['clave'], $antes['post_id'], false ) !== (string) $despues['valor'] ) {
		return klevai_error_cambiado_despues( array( $antes['clave'] ) );
	}
	update_field( $antes['clave'], $antes['valor'], $antes['post_id'] );

	return true;
}

function klevai_autor_preparar( $datos ) {
	$usuario = get_userdata( absint( $datos['user_id'] ) );
	if ( ! $usuario || ! user_can( $usuario, 'edit_posts' ) ) {
		return new WP_Error( 'autor_no_esta', __( 'That user does not exist or does not write on the site.', 'klevai-conector' ), array( 'status' => 404 ) );
	}
	if ( ! current_user_can( 'edit_user', $usuario->ID ) ) {
		return new WP_Error( 'klevai_permiso', __( 'You are not allowed to edit this user.', 'klevai-conector' ), array( 'status' => 403 ) );
	}

	return array( 'user_id' => (int) $usuario->ID, 'antes' => (string) get_user_meta( $usuario->ID, 'description', true ), 'despues' => wp_kses( (string) $datos['biografia'], array( 'a' => array( 'href' => true ), 'strong' => array(), 'em' => array() ) ) );
}

function klevai_autor_aplicar( $datos ) {
	$p = klevai_autor_preparar( $datos );
	if ( is_wp_error( $p ) ) {
		return $p;
	}
	if ( $p['antes'] === $p['despues'] ) {
		return array( 'sin_cambios' => true, 'resumen' => __( 'The biography is already like that.', 'klevai-conector' ) );
	}
	update_user_meta( $p['user_id'], 'description', $p['despues'] );

	return array(
		'objeto'  => 'user:' . $p['user_id'],
		'resumen' => __( 'Author biography changed', 'klevai-conector' ),
		'antes'   => array( 'user_id' => $p['user_id'], 'valor' => $p['antes'] ),
		'despues' => array( 'valor' => $p['despues'] ),
	);
}

function klevai_autor_deshacer( $antes, $datos, $despues = array() ) {
	unset( $datos );
	$id = isset( $antes['user_id'] ) ? absint( $antes['user_id'] ) : 0;
	if ( ! $id || ! current_user_can( 'edit_user', $id ) ) {
		return false;
	}
	if ( isset( $despues['valor'] ) && (string) get_user_meta( $id, 'description', true ) !== $despues['valor'] ) {
		return klevai_error_cambiado_despues( array( 'description' ) );
	}
	update_user_meta( $id, 'description', $antes['valor'] );

	return true;
}

/** Shared preview: one line, before and after. */
function klevai_acf_autor_previa( $p, $objeto, $campo ) {
	return array(
		'resumen' => $objeto,
		'cambios' => (string) $p['antes'] === $p['despues'] ? array() : array( array( 'objeto' => $objeto, 'campo' => $campo, 'antes' => (string) $p['antes'], 'despues' => $p['despues'] ) ),
		'avisos'  => array(),
	);
}

function klevai_acf_previsualizar( $datos ) {
	$p = klevai_acf_preparar( $datos );
	return is_wp_error( $p ) ? $p : klevai_acf_autor_previa( $p, 'post:' . $p['post_id'], $p['nombre'] );
}

function klevai_autor_previsualizar( $datos ) {
	$p = klevai_autor_preparar( $datos );
	return is_wp_error( $p ) ? $p : klevai_acf_autor_previa( $p, 'user:' . $p['user_id'], 'description' );
}

add_action( 'klevai_acciones', 'klevai_acf_autores_registrar' );
function klevai_acf_autores_registrar() {
	klevai_registrar_accion( 'acf.campo', array(
		'campos'        => array(
			'post_id' => array( 'tipo' => 'entero', 'obligatorio' => true ),
			'campo'   => array( 'tipo' => 'texto', 'max' => 100, 'obligatorio' => true ),
			'valor'   => array( 'tipo' => 'html', 'obligatorio' => true ),
		),
		'aplicar'       => 'klevai_acf_aplicar',
		'deshacer'      => 'klevai_acf_deshacer',
		'previsualizar' => 'klevai_acf_previsualizar',
	) );
	klevai_registrar_accion( 'autor.biografia', array(
		'campos'        => array(
			'user_id'   => array( 'tipo' => 'entero', 'obligatorio' => true ),
			'biografia' => array( 'tipo' => 'texto_largo', 'max' => 3000 ),
		),
		'aplicar'       => 'klevai_autor_aplicar',
		'deshacer'      => 'klevai_autor_deshacer',
		'previsualizar' => 'klevai_autor_previsualizar',
	) );
}
