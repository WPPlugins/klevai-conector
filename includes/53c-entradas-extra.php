<?php
/**
 * Blog posts, extras (Alejandra 2.2): images inside the text go to the media library and
 * preview of entrada.crear and entrada.actualizar (what would change, with warnings).
 *
 * @package klevai-conector
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'KLEVAI_ENTRADAS_IMAGENES_MAX', 10 );

/**
 * Addresses of the images in the text that live on another site (https only), at most 10.
 *
 * @param string $html Post content.
 * @return string[]
 */
function klevai_entradas_imagenes_fuera( $html ) {
	$propio = strtolower( (string) wp_parse_url( home_url( '/' ), PHP_URL_HOST ) );
	$fuera  = array();

	if ( ! preg_match_all( '#<img\b[^>]*\ssrc\s*=\s*(["\'])(https://[^"\']+)\1#i', (string) $html, $m ) ) {
		return $fuera;
	}
	foreach ( $m[2] as $url ) {
		$url  = html_entity_decode( $url, ENT_QUOTES, 'UTF-8' );
		$host = strtolower( (string) wp_parse_url( $url, PHP_URL_HOST ) );
		if ( '' === $host || $host === $propio || in_array( $url, $fuera, true ) ) {
			continue;
		}
		$fuera[] = $url;
		if ( count( $fuera ) >= KLEVAI_ENTRADAS_IMAGENES_MAX ) {
			break;
		}
	}

	return $fuera;
}

/**
 * Downloads the outside images of a post into the media library and points the text to them.
 * An image that cannot be downloaded keeps its address and is reported; the post is never left
 * half written.
 *
 * @param int $post_id Post id.
 * @return array { subidas: int[], fallos: string[] }
 */
function klevai_entradas_subir_imagenes_cuerpo( $post_id ) {
	$post   = get_post( $post_id );
	$salida = array(
		'subidas' => array(),
		'fallos'  => array(),
	);
	if ( ! $post ) {
		return $salida;
	}

	$html = (string) $post->post_content;
	foreach ( klevai_entradas_imagenes_fuera( $html ) as $url ) {
		$adjunto = klevai_entradas_descargar_imagen( $url, $post_id );
		$nueva   = is_wp_error( $adjunto ) ? '' : (string) wp_get_attachment_url( $adjunto );
		if ( '' === $nueva ) {
			$salida['fallos'][] = $url;
			continue;
		}
		$salida['subidas'][] = (int) $adjunto;
		$html                = str_replace( array( $url, esc_attr( $url ) ), $nueva, $html );
	}

	if ( $salida['subidas'] ) {
		wp_update_post( wp_slash( array( 'ID' => $post_id, 'post_content' => $html ) ) );
	}

	return $salida;
}

/**
 * Warnings shared by both previews.
 *
 * @param array $datos Validated data.
 * @return string[]
 */
function klevai_entradas_avisos( $datos ) {
	$avisos = array();
	$largo  = function ( $t ) {
		return function_exists( 'mb_strlen' ) ? mb_strlen( (string) $t ) : strlen( (string) $t );
	};

	if ( isset( $datos['titulo_seo'] ) && $largo( $datos['titulo_seo'] ) > 60 ) {
		/* translators: %d: characters */
		$avisos[] = sprintf( __( 'The SEO title has %d characters: Google usually cuts it after 60.', 'klevai-conector' ), $largo( $datos['titulo_seo'] ) );
	}
	if ( isset( $datos['descripcion_seo'] ) && ( $largo( $datos['descripcion_seo'] ) > 160 || $largo( $datos['descripcion_seo'] ) < 70 ) ) {
		/* translators: %d: characters */
		$avisos[] = sprintf( __( 'The meta description has %d characters: between 70 and 160 is best.', 'klevai-conector' ), $largo( $datos['descripcion_seo'] ) );
	}
	if ( isset( $datos['html'] ) ) {
		$fuera = count( klevai_entradas_imagenes_fuera( $datos['html'] ) );
		if ( $fuera && ! empty( $datos['imagenes_mediateca'] ) ) {
			/* translators: %d: number of images */
			$avisos[] = sprintf( __( '%d images from other sites will be copied to the media library.', 'klevai-conector' ), $fuera );
		} elseif ( $fuera ) {
			/* translators: %d: number of images */
			$avisos[] = sprintf( __( '%d images are loaded from other sites. Send imagenes_mediateca to copy them to the media library.', 'klevai-conector' ), $fuera );
		}
	}
	if ( isset( $datos['estado'] ) && 'publish' === $datos['estado'] ) {
		$avisos[] = __( 'The post will be published straight away.', 'klevai-conector' );
	}

	return $avisos;
}

/**
 * How a field looks in the preview (the text of the post as a short excerpt with its length).
 *
 * @param string $campo Field.
 * @param mixed  $valor Value.
 * @return string
 */
function klevai_entradas_valor_previa( $campo, $valor ) {
	if ( 'post_content' === $campo ) {
		$texto    = trim( preg_replace( '/\s+/', ' ', wp_strip_all_tags( (string) $valor ) ) );
		$palabras = '' === $texto ? 0 : count( explode( ' ', $texto ) );
		/* translators: 1: number of words, 2: beginning of the text */
		return sprintf( __( '%1$d words: %2$s', 'klevai-conector' ), $palabras, wp_html_excerpt( $texto, 160, '…' ) );
	}

	return is_scalar( $valor ) ? (string) $valor : (string) wp_json_encode( $valor );
}

/**
 * Preview of entrada.crear.
 *
 * @param array $datos Validated data.
 * @return array|WP_Error
 */
function klevai_entrada_crear_previsualizar( $datos ) {
	$estado = isset( $datos['estado'] ) ? $datos['estado'] : 'draft';
	if ( ! klevai_entradas_puede( $estado ) ) {
		return new WP_Error( 'klevai_entrada', __( 'You are not allowed to create posts.', 'klevai-conector' ), array( 'status' => 403 ) );
	}
	$args = klevai_entradas_argumentos( $datos );
	if ( is_wp_error( $args ) ) {
		return $args;
	}
	$args['post_status'] = $estado;

	$cambios = array();
	foreach ( $args as $campo => $valor ) {
		if ( 'edit_date' === $campo || 'post_date_gmt' === $campo ) {
			continue;
		}
		$cambios[] = array( 'objeto' => 'post:nuevo', 'campo' => $campo, 'antes' => '', 'despues' => klevai_entradas_valor_previa( $campo, $valor ) );
	}
	foreach ( array( 'categorias', 'etiquetas', 'titulo_seo', 'descripcion_seo', 'palabra_clave', 'imagen_url', 'imagen_id' ) as $campo ) {
		if ( isset( $datos[ $campo ] ) && '' !== (string) $datos[ $campo ] ) {
			$cambios[] = array( 'objeto' => 'post:nuevo', 'campo' => $campo, 'antes' => '', 'despues' => (string) $datos[ $campo ] );
		}
	}

	$avisos = klevai_entradas_avisos( $datos );
	if ( isset( $args['post_content'] ) && function_exists( 'klevai_bloques_usa_editor' ) && klevai_bloques_usa_editor() ) {
		$avisos[] = __( 'The site uses the block editor: the text will be saved as blocks.', 'klevai-conector' );
	}

	return array(
		/* translators: %s: post title */
		'resumen' => sprintf( __( 'A new post "%s" would be created.', 'klevai-conector' ), isset( $datos['titulo'] ) ? $datos['titulo'] : '' ),
		'cambios' => $cambios,
		'avisos'  => $avisos,
	);
}

/**
 * Preview of entrada.actualizar: only the fields that really change.
 *
 * @param array $datos Validated data.
 * @return array|WP_Error
 */
function klevai_entrada_actualizar_previsualizar( $datos ) {
	$post_id = isset( $datos['post_id'] ) ? absint( $datos['post_id'] ) : 0;
	if ( ! $post_id && ! empty( $datos['url'] ) ) {
		$post_id = url_to_postid( $datos['url'] );
	}
	$post = klevai_post_valido( $post_id );
	if ( is_wp_error( $post ) ) {
		return $post;
	}
	if ( ! current_user_can( 'edit_post', $post->ID ) ) {
		return new WP_Error( 'klevai_entrada', __( 'You are not allowed to edit this content.', 'klevai-conector' ), array( 'status' => 403 ) );
	}
	$args = klevai_entradas_argumentos( $datos );
	if ( is_wp_error( $args ) ) {
		return $args;
	}

	$cambios = array();
	foreach ( $args as $campo => $valor ) {
		if ( 'edit_date' === $campo || 'post_date_gmt' === $campo || ! property_exists( $post, $campo ) ) {
			continue;
		}
		if ( (string) $post->$campo === (string) $valor ) {
			continue;
		}
		$cambios[] = array(
			'objeto'  => 'post:' . $post->ID,
			'campo'   => $campo,
			'antes'   => klevai_entradas_valor_previa( $campo, $post->$campo ),
			'despues' => klevai_entradas_valor_previa( $campo, $valor ),
		);
	}
	foreach ( array( 'categorias', 'etiquetas', 'titulo_seo', 'descripcion_seo', 'palabra_clave', 'imagen_url', 'imagen_id' ) as $campo ) {
		if ( isset( $datos[ $campo ] ) ) {
			$cambios[] = array( 'objeto' => 'post:' . $post->ID, 'campo' => $campo, 'antes' => '', 'despues' => (string) $datos[ $campo ] );
		}
	}

	return array(
		/* translators: 1: number of fields, 2: post title */
		'resumen' => sprintf( __( '%1$d fields of "%2$s" would change.', 'klevai-conector' ), count( $cambios ), get_the_title( $post->ID ) ),
		'cambios' => $cambios,
		'avisos'  => klevai_entradas_avisos( $datos ),
	);
}
