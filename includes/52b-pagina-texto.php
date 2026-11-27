<?php
/**
 * pagina.texto (petición de Alejandra 2.3): cambiar textos de una página, entrada, producto o tipo
 * propio, publicado o en borrador (no Elementor: eso es elementor.texto).
 *
 * - Un cambio (buscar/poner, como siempre) o varios (cambios: [{buscar, poner, aparicion}]).
 * - Sin «aparicion», el texto tiene que salir una sola vez (como hasta la 1.8.0). Con «todas» o un
 *   número, se cambian todas o solo esa, viendo antes en la vista previa dónde está cada una.
 * - Deshacer devuelve solo esos fragmentos: localiza cada texto puesto por su huella (lo que hay justo
 *   antes y después) y, si alguien lo ha cambiado, se niega sin tocar nada. Nunca restaura la página entera.
 *
 * @package klevai-conector
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'KLEVAI_HUELLA', 40 );

function klevai_pagina_texto_post( $datos ) {
	$post_id = isset( $datos['post_id'] ) ? absint( $datos['post_id'] ) : 0;
	if ( ! $post_id && ! empty( $datos['url'] ) ) {
		$post_id = url_to_postid( $datos['url'] );
		if ( ! $post_id && untrailingslashit( strtok( (string) $datos['url'], '?#' ) ) === untrailingslashit( home_url( '/' ) ) ) {
			$post_id = (int) get_option( 'page_on_front' );
		}
	}
	$post  = $post_id ? get_post( $post_id ) : null;
	$tipos = array_diff( array_values( get_post_types( array( 'public' => true ) ) ), array( 'attachment' ) );
	if ( ! $post instanceof WP_Post || ! in_array( $post->post_type, $tipos, true ) || ! in_array( $post->post_status, array( 'publish', 'draft', 'pending', 'future', 'private' ), true ) ) {
		return new WP_Error( 'klevai_pagina', __( 'The URL does not point to a page, post or product of this site.', 'klevai-conector' ), array( 'status' => 404 ) );
	}
	if ( ! current_user_can( 'edit_post', $post->ID ) ) {
		return new WP_Error( 'klevai_pagina', __( 'You are not allowed to edit this content.', 'klevai-conector' ), array( 'status' => 403 ) );
	}
	$elementor = klevai_rechazar_si_elementor( $post->ID );

	return $elementor ? $elementor : $post;
}

/**
 * Lista de cambios pedida: la forma de siempre (buscar/poner) o la lista «cambios».
 */
function klevai_pagina_texto_lista( $datos ) {
	if ( ! empty( $datos['cambios'] ) ) {
		return $datos['cambios'];
	}
	if ( isset( $datos['buscar'] ) ) {
		return array( array( 'buscar' => $datos['buscar'], 'poner' => isset( $datos['poner'] ) ? $datos['poner'] : '' ) );
	}

	return array();
}

/**
 * Aplica los cambios sobre el texto en memoria. Devuelve el contenido nuevo, cada fragmento puesto con su
 * huella y lo que hay que enseñar en la vista previa; o WP_Error si un texto no está o está repetido.
 */
function klevai_pagina_texto_calcular( $contenido, $cambios ) {
	if ( empty( $cambios ) ) {
		return new WP_Error( 'klevai_pagina', __( 'Say what to change: buscar and poner, or a list of cambios.', 'klevai-conector' ), array( 'status' => 400 ) );
	}
	$fragmentos = array();
	$vista      = array();
	foreach ( $cambios as $cambio ) {
		$buscar = isset( $cambio['buscar'] ) ? (string) $cambio['buscar'] : '';
		$poner  = isset( $cambio['poner'] ) ? (string) $cambio['poner'] : '';
		$poner  = wp_kses_post( $poner );
		if ( '' === $buscar ) {
			return new WP_Error( 'klevai_pagina', __( 'The text to replace cannot be empty.', 'klevai-conector' ), array( 'status' => 400 ) );
		}
		$posiciones = array();
		for ( $p = strpos( $contenido, $buscar ); false !== $p; $p = strpos( $contenido, $buscar, $p + strlen( $buscar ) ) ) {
			$posiciones[] = $p;
		}
		$aparicion = isset( $cambio['aparicion'] ) ? (string) $cambio['aparicion'] : '';
		if ( ! $posiciones ) {
			/* translators: %s: text */
			return new WP_Error( 'texto_no_esta', sprintf( __( 'The text "%s" is not on the page.', 'klevai-conector' ), wp_html_excerpt( $buscar, 80, '…' ) ), array( 'status' => 400 ) );
		}
		if ( '' === $aparicion && count( $posiciones ) > 1 ) {
			/* translators: %1$s: text, %2$d: times */
			return new WP_Error( 'texto_repetido', sprintf( __( 'The text "%1$s" appears %2$d times: say aparicion "todas" or which one (1, 2…).', 'klevai-conector' ), wp_html_excerpt( $buscar, 80, '…' ), count( $posiciones ) ), array( 'status' => 400 ) );
		}
		if ( '' !== $aparicion && 'todas' !== $aparicion ) {
			$n = (int) $aparicion;
			if ( $n < 1 || $n > count( $posiciones ) ) {
				/* translators: %1$s: text, %2$d: times */
				return new WP_Error( 'aparicion', sprintf( __( 'The text "%1$s" appears %2$d time(s) only.', 'klevai-conector' ), wp_html_excerpt( $buscar, 80, '…' ), count( $posiciones ) ), array( 'status' => 400 ) );
			}
			$posiciones = array( $posiciones[ $n - 1 ] );
		}
		// De atrás adelante, para que las posiciones de antes sigan valiendo.
		foreach ( array_reverse( $posiciones ) as $p ) {
			$previo    = substr( $contenido, max( 0, $p - KLEVAI_HUELLA ), min( $p, KLEVAI_HUELLA ) );
			$siguiente = substr( $contenido, $p + strlen( $buscar ), KLEVAI_HUELLA );
			$contenido = substr_replace( $contenido, $poner, $p, strlen( $buscar ) );
			$fragmentos[] = array( 'previo' => $previo, 'puesto' => $poner, 'siguiente' => $siguiente, 'quitado' => $buscar );
			$vista[]      = array( 'campo' => 'texto', 'contexto' => wp_html_excerpt( wp_strip_all_tags( $previo . $buscar . $siguiente ), 160, '…' ), 'antes' => $buscar, 'despues' => $poner );
		}
	}

	return array( 'contenido' => $contenido, 'fragmentos' => $fragmentos, 'vista' => array_reverse( $vista ) );
}

function klevai_pagina_texto_previsualizar( $datos ) {
	$post = klevai_pagina_texto_post( $datos );
	if ( is_wp_error( $post ) ) {
		return $post;
	}
	$calculo = klevai_pagina_texto_calcular( $post->post_content, klevai_pagina_texto_lista( $datos ) );
	if ( is_wp_error( $calculo ) ) {
		return $calculo;
	}
	$cambios = array();
	foreach ( $calculo['vista'] as $v ) {
		$cambios[] = array_merge( array( 'objeto' => 'post:' . $post->ID, 'url' => (string) get_permalink( $post ) ), $v );
	}

	return array( 'cambios' => $cambios, 'resumen' => get_the_title( $post ) );
}

function klevai_pagina_texto_aplicar( $datos ) {
	$post = klevai_pagina_texto_post( $datos );
	if ( is_wp_error( $post ) ) {
		return $post;
	}
	$calculo = klevai_pagina_texto_calcular( $post->post_content, klevai_pagina_texto_lista( $datos ) );
	if ( is_wp_error( $calculo ) ) {
		return $calculo;
	}
	if ( $calculo['contenido'] === $post->post_content ) {
		return array( 'sin_cambios' => true );
	}
	$hecho = wp_update_post( wp_slash( array( 'ID' => $post->ID, 'post_content' => $calculo['contenido'] ) ), true );
	if ( is_wp_error( $hecho ) || ! $hecho ) {
		return new WP_Error( 'klevai_pagina', __( 'Could not update the page content.', 'klevai-conector' ), array( 'status' => 500 ) );
	}

	return array(
		'objeto'  => 'post:' . $post->ID,
		/* translators: %1$d: number of texts, %2$s: post title. */
		'resumen' => sprintf( __( '%1$d text(s) updated on "%2$s".', 'klevai-conector' ), count( $calculo['fragmentos'] ), get_the_title( $post->ID ) ),
		'antes'   => array( 'modo' => 'fragmentos', 'post_id' => (int) $post->ID, 'fragmentos' => $calculo['fragmentos'] ),
	);
}

/**
 * Deshacer: cada fragmento vuelve a su texto de antes si su huella sigue en la página exactamente una vez.
 * Si alguno no está, no se toca ninguno. Los cambios guardados antes de la 1.9.0 (página entera) no se
 * deshacen desde klevAI: se dice que se haga a mano.
 */
function klevai_pagina_texto_deshacer( $antes, $datos ) {
	$post_id = isset( $antes['post_id'] ) ? absint( $antes['post_id'] ) : 0;
	$post    = $post_id ? get_post( $post_id ) : null;
	if ( ! $post instanceof WP_Post ) {
		return new WP_Error( 'klevai_pagina', __( 'The page no longer exists.', 'klevai-conector' ), array( 'status' => 404 ) );
	}
	if ( ! current_user_can( 'edit_post', $post_id ) ) {
		return new WP_Error( 'klevai_pagina', __( 'You are not allowed to edit this content.', 'klevai-conector' ), array( 'status' => 403 ) );
	}
	$contenido = (string) $post->post_content;

	if ( isset( $antes['modo'] ) && 'fragmentos' === $antes['modo'] ) {
		// Al revés de como se pusieron: así la huella de cada uno es justo lo que hay ahora en la página.
		foreach ( array_reverse( (array) $antes['fragmentos'] ) as $f ) {
			$hecho = false;
			// Primero con 40 caracteres a cada lado; si alguien ha editado cerca, con 20 y con 10. Nunca
			// menos: el texto de klevAI tiene que estar entero y en un único sitio.
			foreach ( array( KLEVAI_HUELLA, 20, 10 ) as $k ) {
				$previo    = substr( $f['previo'], -min( $k, strlen( $f['previo'] ) ) );
				$previo    = '' === $f['previo'] ? '' : $previo;
				$siguiente = substr( $f['siguiente'], 0, $k );
				$huella    = $previo . $f['puesto'] . $siguiente;
				if ( 1 === substr_count( $contenido, $huella ) ) {
					$contenido = str_replace( $huella, $previo . $f['quitado'] . $siguiente, $contenido );
					$hecho     = true;
					break;
				}
			}
			if ( ! $hecho ) {
				return klevai_error_cambiado_despues( array( 'texto' ) );
			}
		}
	} else {
		// Cambio de la 1.8.0 o anterior: se guardó la página entera y deshacerlo podría borrar lo que otros
		// hayan escrito después. No se toca.
		return new WP_Error( 'version_anterior', __( 'This change was made with an older version of the plugin and undoing it could delete later edits: undo it by hand in WordPress.', 'klevai-conector' ), array( 'status' => 409 ) );
	}

	$hecho = wp_update_post( wp_slash( array( 'ID' => $post_id, 'post_content' => $contenido ) ), true );

	return is_wp_error( $hecho ) || ! $hecho
		? new WP_Error( 'klevai_pagina', __( 'Could not restore the previous text.', 'klevai-conector' ), array( 'status' => 500 ) )
		: true;
}

add_action( 'klevai_acciones', 'klevai_pagina_texto_registrar' );
function klevai_pagina_texto_registrar() {
	klevai_registrar_accion( 'pagina.texto', array(
		'campos'        => array(
			'url'     => array( 'tipo' => 'texto' ),
			'post_id' => array( 'tipo' => 'entero' ),
			'buscar'  => array( 'tipo' => 'texto', 'max' => 2000 ),
			'poner'   => array( 'tipo' => 'texto', 'max' => 4000 ),
			'cambios' => array( 'tipo' => 'lista_objetos', 'max' => 50 ),
		),
		'previsualizar' => 'klevai_pagina_texto_previsualizar',
		'aplicar'       => 'klevai_pagina_texto_aplicar',
		'deshacer'      => 'klevai_pagina_texto_deshacer',
	) );
}
