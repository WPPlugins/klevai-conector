<?php
/**
 * Internal links inside pages built with Elementor (Alejandra 2.6): action enlaces.elementor. Same
 * rules as enlaces.internos (first appearance, never inside links or headings, only to this site, never
 * to the page itself or to an address it already links to), but in the text widgets of _elementor_data.
 * Up to 30 links per call. Undo puts back only those texts, and refuses if somebody changed them after.
 *
 * @package klevai-conector
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Settings that hold rich text where a link can go (text editor, boxes, tabs, accordions, toggles).
 */
function klevai_enlaces_elementor_claves() {
	return array( 'editor', 'description_text', 'tab_content', 'item_description', 'testimonial_content' );
}

/**
 * The links that would be added, without writing.
 *
 * @return array|WP_Error array( post_id, json, cambios, anadidos, no_encontrados ).
 */
function klevai_enlaces_elementor_preparar( $datos ) {
	$cargado = klevai_elementor_cargar( $datos );
	if ( is_wp_error( $cargado ) ) {
		return $cargado;
	}
	list( $post_id, $json ) = $cargado;

	$enlaces = isset( $datos['enlaces'] ) && is_array( $datos['enlaces'] ) ? $datos['enlaces'] : array();
	if ( count( $enlaces ) < 1 || count( $enlaces ) > 30 ) {
		return new WP_Error( 'enlaces_invalidos', __( 'You must send between 1 and 30 links.', 'klevai-conector' ), array( 'status' => 400 ) );
	}

	$textos = array();
	foreach ( klevai_elementor_textos( $json ) as $t ) {
		if ( in_array( (string) end( $t['ruta'] ), klevai_enlaces_elementor_claves(), true ) ) {
			$textos[] = $t;
		}
	}
	$existentes = klevai_enlaces_urls_existentes( implode( "\n", wp_list_pluck( $textos, 'valor' ) ) );
	$host       = strtolower( (string) wp_parse_url( home_url(), PHP_URL_HOST ) );
	$propia     = untrailingslashit( (string) get_permalink( $post_id ) );
	$nuevos     = array();
	$anadidos   = 0;
	$faltan     = array();

	foreach ( $enlaces as $enlace ) {
		$texto = isset( $enlace['texto'] ) ? sanitize_text_field( $enlace['texto'] ) : '';
		$texto = function_exists( 'mb_substr' ) ? mb_substr( $texto, 0, 80 ) : substr( $texto, 0, 80 );
		$url   = isset( $enlace['url'] ) ? esc_url_raw( $enlace['url'] ) : '';
		$norma = untrailingslashit( $url );
		if ( '' === $texto || '' === $url || strtolower( (string) wp_parse_url( $url, PHP_URL_HOST ) ) !== $host || $norma === $propia || in_array( $norma, $existentes, true ) ) {
			continue;
		}
		foreach ( $textos as $i => $t ) {
			$actual    = isset( $nuevos[ $i ] ) ? $nuevos[ $i ] : $t['valor'];
			$candidato = klevai_enlaces_insertar( $actual, $texto, $url );
			if ( $candidato !== $actual ) {
				$nuevos[ $i ] = $candidato;
				$existentes[] = $norma;
				$anadidos++;
				continue 2;
			}
		}
		$faltan[] = $texto;
	}

	$cambios = array();
	foreach ( $nuevos as $i => $valor ) {
		$cambios[] = array( 'ruta' => $textos[ $i ]['ruta'], 'viejo' => $textos[ $i ]['valor'], 'nuevo' => $valor );
	}

	return array( 'post_id' => $post_id, 'json' => $json, 'cambios' => $cambios, 'anadidos' => $anadidos, 'faltan' => $faltan );
}

function klevai_enlaces_elementor_aplicar( $datos ) {
	$p = klevai_enlaces_elementor_preparar( $datos );
	if ( is_wp_error( $p ) ) {
		return $p;
	}
	if ( ! $p['cambios'] ) {
		return new WP_Error( 'sin_enlaces', __( 'No internal links could be added.', 'klevai-conector' ), array( 'status' => 400 ) );
	}
	$hecho = klevai_elementor_guardar( $p['post_id'], $p['json'], $p['cambios'] );
	if ( is_wp_error( $hecho ) ) {
		return $hecho;
	}

	return array(
		'objeto'  => 'post:' . $p['post_id'],
		/* translators: 1: links added, 2: texts not found. */
		'resumen' => sprintf( __( '%1$d links added in Elementor, %2$d not found', 'klevai-conector' ), $p['anadidos'], count( $p['faltan'] ) ),
		'antes'   => array( 'post_id' => $p['post_id'], 'textos' => wp_list_pluck( $p['cambios'], 'viejo' ), 'rutas' => wp_list_pluck( $p['cambios'], 'ruta' ) ),
		'despues' => array( 'textos' => wp_list_pluck( $p['cambios'], 'nuevo' ) ),
	);
}

function klevai_enlaces_elementor_deshacer( $antes, $datos, $despues = array() ) {
	unset( $datos );
	$cargado = klevai_elementor_cargar( array( 'post_id' => isset( $antes['post_id'] ) ? $antes['post_id'] : 0 ) );
	if ( is_wp_error( $cargado ) ) {
		return $cargado;
	}
	list( $post_id, $json ) = $cargado;
	$cambios                 = array();
	foreach ( (array) $antes['rutas'] as $i => $ruta ) {
		$ahora = klevai_elementor_leer( $json, $ruta );
		if ( isset( $despues['textos'][ $i ] ) && $ahora !== $despues['textos'][ $i ] ) {
			return klevai_error_cambiado_despues( array( implode( '/', $ruta ) ) );
		}
		$cambios[] = array( 'ruta' => $ruta, 'nuevo' => $antes['textos'][ $i ] );
	}

	return klevai_elementor_guardar( $post_id, $json, $cambios );
}

function klevai_enlaces_elementor_previsualizar( $datos ) {
	$p = klevai_enlaces_elementor_preparar( $datos );
	if ( is_wp_error( $p ) ) {
		return $p;
	}
	$cambios = array();
	foreach ( $p['cambios'] as $c ) {
		$cambios[] = array( 'objeto' => 'post:' . $p['post_id'], 'campo' => implode( '/', $c['ruta'] ), 'antes' => $c['viejo'], 'despues' => $c['nuevo'] );
	}
	$avisos = array();
	if ( $p['faltan'] ) {
		/* translators: %s: texts */
		$avisos[] = sprintf( __( 'Not found in the text widgets: %s', 'klevai-conector' ), implode( ' | ', $p['faltan'] ) );
	}

	return array(
		/* translators: %d: links */
		'resumen' => sprintf( __( '%d links would be added', 'klevai-conector' ), $p['anadidos'] ),
		'cambios' => $cambios,
		'avisos'  => $avisos,
	);
}

add_action( 'klevai_acciones', 'klevai_enlaces_elementor_registrar' );
function klevai_enlaces_elementor_registrar() {
	klevai_registrar_accion( 'enlaces.elementor', array(
		'campos'        => array(
			'post_id' => array( 'tipo' => 'entero' ),
			'url'     => array( 'tipo' => 'url' ),
			'enlaces' => array( 'tipo' => 'lista_objetos', 'obligatorio' => true, 'max' => 30 ),
		),
		'aplicar'       => 'klevai_enlaces_elementor_aplicar',
		'deshacer'      => 'klevai_enlaces_elementor_deshacer',
		'previsualizar' => 'klevai_enlaces_elementor_previsualizar',
	) );
}
