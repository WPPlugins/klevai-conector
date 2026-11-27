<?php
/**
 * Metas SEO de cualquier contenido público (páginas, entradas, productos, tipos propios) con
 * Yoast, Rank Math, SEOPress o sin plugin, con vista previa, avisos de longitud, «después» para
 * el deshacer seguro y la ficha de Yoast puesta al día (sin tener que volver a guardar el contenido).
 * Las piezas (mapa de campos, buscar, calcular, avisos) están en 21b-seo-mapa.php. AIOSEO sigue con
 * su modelo propio (20-seo.php).
 *
 * @package klevai-conector
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

function klevai_seo_previsualizar( $datos ) {
	$post = klevai_seo_resolver_post( $datos );
	if ( is_wp_error( $post ) ) {
		return $post;
	}
	$plugin = klevai_plugin_seo();
	$avisos = klevai_seo_avisos_longitud( $datos );
	if ( 'aioseo' === $plugin ) {
		$avisos[] = __( 'With AIOSEO the preview shows the new values only.', 'klevai-conector' );
		$calculo  = array( 'campos' => array() );
		foreach ( array( 'titulo', 'descripcion', 'palabra_clave', 'canonical', 'imagen_redes', 'noindex' ) as $campo ) {
			if ( array_key_exists( $campo, $datos ) ) {
				$calculo['campos'][] = array( $campo, null, $datos[ $campo ] );
			}
		}
	} else {
		$calculo = klevai_seo_calcular_post( $post->ID, $datos, $plugin );
	}

	$cambios = array();
	foreach ( $calculo['campos'] as $c ) {
		$cambios[] = array( 'objeto' => 'post:' . $post->ID, 'url' => (string) get_permalink( $post ), 'campo' => $c[0], 'antes' => $c[1], 'despues' => $c[2] );
	}

	return array( 'cambios' => $cambios, 'avisos' => $avisos, 'resumen' => get_the_title( $post ) );
}

/**
 * seo.meta: escribe solo los campos que llegan y solo si cambian.
 */
function klevai_seo_aplicar( $datos ) {
	$post = klevai_seo_resolver_post( $datos );
	if ( is_wp_error( $post ) ) {
		return $post;
	}
	$post_id = (int) $post->ID;
	$plugin  = klevai_plugin_seo();

	if ( 'aioseo' === $plugin ) {
		return klevai_seo_aplicar_aioseo( $post_id, $datos );
	}

	$calculo = klevai_seo_calcular_post( $post_id, $datos, $plugin );
	if ( empty( $calculo['despues'] ) || empty( $calculo['campos'] ) ) {
		return array( 'sin_cambios' => true, 'objeto' => 'post:' . $post_id, 'resumen' => __( 'The SEO fields already had these values.', 'klevai-conector' ), 'antes' => array( 'post_id' => $post_id ) );
	}
	foreach ( $calculo['despues'] as $clave => $valor ) {
		update_post_meta( $post_id, $clave, $valor );
	}
	klevai_seo_yoast_refrescar( $post_id );

	$respuesta            = klevai_seo_respuesta_post( $post_id, $calculo['antes'], $datos );
	$respuesta['despues'] = $calculo['despues'];

	return $respuesta;
}

/**
 * Deshace seo.meta: solo los campos que cambió klevAI y solo si siguen como los dejó.
 */
function klevai_seo_deshacer( $antes, $datos, $despues = array() ) {
	$post_id = isset( $antes['post_id'] ) ? (int) $antes['post_id'] : ( isset( $datos['post_id'] ) ? (int) $datos['post_id'] : 0 );
	if ( ! $post_id ) {
		return new WP_Error( 'klevai_seo', __( 'Missing post ID.', 'klevai-conector' ) );
	}
	unset( $antes['post_id'] );

	if ( array_key_exists( 'og_image_type', $antes ) || array_key_exists( 'robots_noindex', $antes ) || array_key_exists( 'keyphrases', $antes ) ) {
		return klevai_seo_deshacer_aioseo( $post_id, $antes );
	}

	$hecho = klevai_meta_deshacer_seguro( $post_id, $antes, $despues );
	if ( true === $hecho ) {
		klevai_seo_yoast_refrescar( $post_id );
	}

	return $hecho;
}
