<?php
/**
 * Base para trabajar con el contenido de Elementor (_elementor_data): cargar una página, entrada o
 * plantilla por id o URL, recorrer los textos de los widgets, leer y escribir por ruta y guardar
 * comprobando que el JSON sigue entero. La usan elementor.texto y las acciones de enlaces de Elementor.
 *
 * @package klevai-conector
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

function klevai_elementor_error( $codigo, $mensaje, $estado = 400 ) {
	return new WP_Error( $codigo, $mensaje, array( 'status' => $estado ) );
}

/**
 * Recorre el JSON y apunta cada texto de los ajustes de los widgets: ruta, widget y valor.
 * Se salta los ajustes internos (los que empiezan por «_», como _css_classes o __dynamic__).
 */
function klevai_elementor_textos( $nodo, $ruta = array(), $en_ajustes = false, $widget = '', &$salida = array() ) {
	if ( is_string( $nodo ) ) {
		if ( $en_ajustes ) {
			$salida[] = array( 'ruta' => $ruta, 'widget' => $widget, 'valor' => $nodo );
		}
		return $salida;
	}
	if ( ! is_array( $nodo ) && ! is_object( $nodo ) ) {
		return $salida;
	}
	if ( is_object( $nodo ) && isset( $nodo->widgetType ) ) {
		$widget = (string) $nodo->widgetType;
	}
	foreach ( $nodo as $clave => $hijo ) {
		if ( $en_ajustes && is_string( $clave ) && 0 === strpos( $clave, '_' ) ) {
			continue;
		}
		$ruta_hijo   = $ruta;
		$ruta_hijo[] = $clave;
		klevai_elementor_textos( $hijo, $ruta_hijo, $en_ajustes || 'settings' === $clave, $widget, $salida );
	}

	return $salida;
}

function klevai_elementor_leer( $nodo, $ruta ) {
	foreach ( (array) $ruta as $clave ) {
		if ( is_array( $nodo ) && array_key_exists( $clave, $nodo ) ) {
			$nodo = $nodo[ $clave ];
		} elseif ( is_object( $nodo ) && property_exists( $nodo, (string) $clave ) ) {
			$nodo = $nodo->{$clave};
		} else {
			return null;
		}
	}

	return $nodo;
}

function klevai_elementor_escribir( &$nodo, $ruta, $valor ) {
	if ( empty( $ruta ) ) {
		$nodo = $valor;
		return;
	}
	$clave = array_shift( $ruta );
	if ( is_array( $nodo ) ) {
		klevai_elementor_escribir( $nodo[ $clave ], $ruta, $valor );
	} elseif ( is_object( $nodo ) ) {
		klevai_elementor_escribir( $nodo->{$clave}, $ruta, $valor );
	}
}

/**
 * Contenido de Elementor por id o URL: array( post_id, JSON con objetos ) o WP_Error.
 * Vale para cualquier tipo público y para las plantillas (elementor_library), publicados o en borrador.
 */
function klevai_elementor_cargar( $datos ) {
	if ( ! defined( 'ELEMENTOR_VERSION' ) ) {
		return klevai_elementor_error( 'elementor_inactivo', __( 'Elementor is not active on this site.', 'klevai-conector' ), 409 );
	}
	$post_id = isset( $datos['post_id'] ) ? absint( $datos['post_id'] ) : 0;
	if ( ! $post_id && ! empty( $datos['url'] ) ) {
		$post_id = url_to_postid( $datos['url'] );
		if ( ! $post_id && untrailingslashit( strtok( (string) $datos['url'], '?#' ) ) === untrailingslashit( home_url( '/' ) ) ) {
			$post_id = (int) get_option( 'page_on_front' );
		}
	}
	$post  = $post_id ? get_post( $post_id ) : null;
	$tipos = array_merge( array_diff( array_values( get_post_types( array( 'public' => true ) ) ), array( 'attachment' ) ), array( 'elementor_library' ) );
	if ( ! $post instanceof WP_Post || ! in_array( $post->post_type, $tipos, true ) || ! in_array( $post->post_status, array( 'publish', 'draft', 'pending', 'future', 'private' ), true ) ) {
		return klevai_elementor_error( 'klevai_pagina', __( 'The URL or id does not point to a page, post or Elementor template.', 'klevai-conector' ), 404 );
	}
	if ( ! current_user_can( 'edit_post', $post_id ) ) {
		return klevai_elementor_error( 'klevai_pagina', __( 'You are not allowed to edit this content.', 'klevai-conector' ), 403 );
	}
	$crudo = get_post_meta( $post_id, '_elementor_data', true );
	if ( ! is_string( $crudo ) || '' === $crudo || ( 'builder' !== get_post_meta( $post_id, '_elementor_edit_mode', true ) && 'elementor_library' !== $post->post_type ) ) {
		return klevai_elementor_error( 'no_elementor', __( 'This content is not built with Elementor.', 'klevai-conector' ) );
	}
	$json = json_decode( $crudo );
	if ( ! is_array( $json ) ) {
		return klevai_elementor_error( 'elementor_json', __( 'The Elementor content of this page could not be read.', 'klevai-conector' ), 409 );
	}

	return array( (int) $post_id, $json );
}

/**
 * Escribe los textos, comprueba que el JSON sigue entero, refresca el texto plano y el CSS SOLO de esa página.
 */
function klevai_elementor_guardar( $post_id, $json, $cambios ) {
	foreach ( $cambios as $c ) {
		klevai_elementor_escribir( $json, $c['ruta'], $c['nuevo'] );
	}
	$codificado = wp_json_encode( $json );
	$comprobado = is_string( $codificado ) ? json_decode( $codificado ) : null;
	if ( ! is_array( $comprobado ) ) {
		return klevai_elementor_error( 'elementor_json', __( 'The Elementor content could not be saved without breaking it.', 'klevai-conector' ), 500 );
	}
	foreach ( $cambios as $c ) {
		if ( klevai_elementor_leer( $comprobado, $c['ruta'] ) !== $c['nuevo'] ) {
			return klevai_elementor_error( 'elementor_json', __( 'The Elementor content could not be saved without breaking it.', 'klevai-conector' ), 500 );
		}
	}
	update_post_meta( $post_id, '_elementor_data', wp_slash( $codificado ) );
	delete_post_meta( $post_id, '_elementor_element_cache' );
	try {
		$elementor = class_exists( '\Elementor\Plugin' ) ? \Elementor\Plugin::$instance : null;
		if ( is_object( $elementor ) && isset( $elementor->db ) && is_object( $elementor->db ) && method_exists( $elementor->db, 'save_plain_text' ) ) {
			$elementor->db->save_plain_text( $post_id );
		}
	} catch ( \Throwable $e ) {
		update_option( 'klevai_ultimo_error', array( 'donde' => 'elementor_texto_plano', 'mensaje' => $e->getMessage(), 'fecha' => gmdate( 'c' ) ), false );
	}
	// Página: su CSS se regenera al vaciar su caché (88-cache.php), justo después de este cambio.
	// Plantilla (cabecera, pie…): su CSS aquí; luego se vacía la caché de página de toda la web.
	if ( 'elementor_library' === get_post_type( $post_id ) && function_exists( 'klevai_elementor_css_regenerar' ) ) {
		klevai_elementor_css_regenerar( $post_id );
	}
	return true;
}
