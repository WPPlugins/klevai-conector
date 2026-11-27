<?php
/**
 * Piezas de las metas SEO de la 1.9.0 (Alejandra 2.1): dónde guarda cada plugin (Yoast, Rank Math,
 * SEOPress o sin plugin) cada campo, cómo guarda el noindex, buscar el contenido (también la portada
 * y cualquier tipo público), calcular qué cambiaría sin escribir, avisos de longitud y poner al día la
 * ficha de Yoast. Las usa seo.meta (21-seo-campos.php).
 *
 * @package klevai-conector
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Campo de klevAI → meta del plugin SEO. Null si el plugin no guarda en metas (sin plugin o AIOSEO).
 */
function klevai_seo_mapa_post( $plugin ) {
	$mapas = array(
		'yoast'    => array(
			'titulo'        => '_yoast_wpseo_title',
			'descripcion'   => '_yoast_wpseo_metadesc',
			'palabra_clave' => '_yoast_wpseo_focuskw',
			'canonical'     => '_yoast_wpseo_canonical',
			'imagen_redes'  => '_yoast_wpseo_opengraph-image',
			'noindex'       => '_yoast_wpseo_meta-robots-noindex',
		),
		'rankmath' => array(
			'titulo'        => 'rank_math_title',
			'descripcion'   => 'rank_math_description',
			'palabra_clave' => 'rank_math_focus_keyword',
			'canonical'     => 'rank_math_canonical_url',
			'imagen_redes'  => 'rank_math_facebook_image',
			'noindex'       => 'rank_math_robots',
		),
		'seopress' => array(
			'titulo'        => '_seopress_titles_title',
			'descripcion'   => '_seopress_titles_desc',
			'palabra_clave' => '_seopress_analysis_target_kw',
			'canonical'     => '_seopress_robots_canonical',
			'imagen_redes'  => '_seopress_social_fb_img',
			'noindex'       => '_seopress_robots_index',
		),
	);

	return isset( $mapas[ $plugin ] ) ? $mapas[ $plugin ] : null;
}

/**
 * Valor que guarda cada plugin para noindex.
 */
function klevai_seo_noindex_guardado( $plugin, $noindex ) {
	if ( 'yoast' === $plugin ) {
		return $noindex ? '1' : '2';
	}
	if ( 'rankmath' === $plugin ) {
		return $noindex ? array( 'noindex' ) : array( 'index' );
	}
	if ( 'seopress' === $plugin ) {
		return $noindex ? 'yes' : '';
	}

	return (bool) $noindex;
}

function klevai_seo_noindex_leido( $plugin, $valor ) {
	if ( 'yoast' === $plugin ) {
		return '1' === (string) $valor;
	}
	if ( 'rankmath' === $plugin ) {
		return is_array( $valor ) && in_array( 'noindex', $valor, true );
	}
	if ( 'seopress' === $plugin ) {
		return 'yes' === (string) $valor;
	}

	return (bool) $valor;
}

/**
 * Busca el contenido por id o por URL (también la portada) y comprueba que es un tipo público editable.
 */
function klevai_seo_resolver_post( $datos ) {
	$post_id = isset( $datos['post_id'] ) ? (int) $datos['post_id'] : 0;
	if ( ! $post_id && ! empty( $datos['url'] ) ) {
		$url     = (string) $datos['url'];
		$post_id = url_to_postid( $url );
		if ( ! $post_id && untrailingslashit( strtok( $url, '?#' ) ) === untrailingslashit( home_url( '/' ) ) ) {
			$post_id = (int) get_option( 'page_on_front' );
		}
	}
	if ( ! $post_id ) {
		return new WP_Error( 'klevai_seo', __( 'The URL does not point to any published page or post.', 'klevai-conector' ), array( 'status' => 404 ) );
	}

	$post = get_post( $post_id );
	$tipos = array_diff( array_values( get_post_types( array( 'public' => true ) ) ), array( 'attachment' ) );
	if ( ! $post instanceof WP_Post || ! in_array( $post->post_type, $tipos, true ) ) {
		return new WP_Error( 'klevai_post', __( 'Post not found.', 'klevai-conector' ), array( 'status' => 404 ) );
	}
	if ( ! in_array( $post->post_status, array( 'publish', 'draft', 'future', 'pending', 'private' ), true ) ) {
		return new WP_Error( 'klevai_post', __( 'Post is not editable.', 'klevai-conector' ), array( 'status' => 404 ) );
	}

	return $post;
}

/**
 * Calcula, sin escribir nada, qué metas cambiarían: claves, valores de antes y de después.
 */
function klevai_seo_calcular_post( $post_id, $datos, $plugin ) {
	$campos = array( 'titulo', 'descripcion', 'palabra_clave', 'canonical', 'imagen_redes', 'noindex' );
	$mapa   = klevai_seo_mapa_post( $plugin );

	if ( null === $mapa ) {
		// Sin plugin SEO: todo va en la meta _klevai_seo.
		$actual = get_post_meta( $post_id, '_klevai_seo', true );
		$actual = is_array( $actual ) ? $actual : array();
		$nuevo  = $actual;
		$campos_cambian = array();
		foreach ( $campos as $campo ) {
			if ( array_key_exists( $campo, $datos ) && ( ! array_key_exists( $campo, $actual ) || $actual[ $campo ] !== $datos[ $campo ] ) ) {
				$nuevo[ $campo ]  = $datos[ $campo ];
				$campos_cambian[] = array( $campo, isset( $actual[ $campo ] ) ? $actual[ $campo ] : '', $datos[ $campo ] );
			}
		}
		return array(
			'antes'   => klevai_meta_foto( $post_id, array( '_klevai_seo' ) ),
			'despues' => array( '_klevai_seo' => $nuevo ),
			'campos'  => $campos_cambian,
		);
	}

	$antes   = array();
	$despues = array();
	$lista   = array();
	foreach ( $campos as $campo ) {
		if ( ! array_key_exists( $campo, $datos ) ) {
			continue;
		}
		$clave = $mapa[ $campo ];
		$foto  = klevai_meta_foto( $post_id, array( $clave ) );
		$nuevo = 'noindex' === $campo ? klevai_seo_noindex_guardado( $plugin, $datos[ $campo ] ) : $datos[ $campo ];
		$viejo = $foto[ $clave ];
		$igual = 'noindex' === $campo
			? ( null !== $viejo && klevai_seo_noindex_leido( $plugin, $viejo ) === (bool) $datos[ $campo ] )
			: ( (string) $viejo === (string) $nuevo );
		if ( $igual ) {
			continue;
		}
		$antes[ $clave ]   = $viejo;
		$despues[ $clave ] = $nuevo;
		$lista[]           = array( $campo, 'noindex' === $campo ? klevai_seo_noindex_leido( $plugin, $viejo ) : (string) $viejo, $datos[ $campo ] );
	}

	return array( 'antes' => $antes, 'despues' => $despues, 'campos' => $lista );
}

/**
 * Avisos de longitud para Google (no frenan el cambio).
 */
function klevai_seo_avisos_longitud( $datos ) {
	$avisos = array();
	$largo  = function_exists( 'mb_strlen' ) ? 'mb_strlen' : 'strlen';
	if ( isset( $datos['titulo'] ) && $largo( $datos['titulo'] ) > 60 ) {
		/* translators: %d: characters */
		$avisos[] = sprintf( __( 'The SEO title has %d characters: Google usually cuts it after 60.', 'klevai-conector' ), $largo( $datos['titulo'] ) );
	}
	if ( isset( $datos['descripcion'] ) ) {
		$n = $largo( $datos['descripcion'] );
		if ( $n > 0 && ( $n < 120 || $n > 155 ) ) {
			/* translators: %d: characters */
			$avisos[] = sprintf( __( 'The meta description has %d characters: between 120 and 155 is best.', 'klevai-conector' ), $n );
		}
	}

	return $avisos;
}

/**
 * Pone al día la ficha (indexable) de Yoast para que la página publicada use ya las metas nuevas.
 */
function klevai_seo_yoast_refrescar( $id, $tipo = 'post' ) {
	if ( 'yoast' !== klevai_plugin_seo() || ! function_exists( 'YoastSEO' ) ) {
		return;
	}
	try {
		$repositorio = YoastSEO()->classes->get( 'Yoast\WP\SEO\Repositories\Indexable_Repository' );
		$constructor = YoastSEO()->classes->get( 'Yoast\WP\SEO\Builders\Indexable_Builder' );
		$ficha       = $repositorio->find_by_id_and_type( (int) $id, $tipo, false );
		$constructor->build_for_id_and_type( (int) $id, $tipo, $ficha ? $ficha : false );
	} catch ( \Throwable $e ) {
		update_option( 'klevai_ultimo_error', array( 'donde' => 'yoast_indexable', 'mensaje' => $e->getMessage(), 'fecha' => gmdate( 'c' ) ), false );
	}
}
