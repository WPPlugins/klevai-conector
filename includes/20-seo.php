<?php
/**
 * SEO actions and front-end output.
 *
 * @package klevai-conector
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Registers the meta keys used by the klevAI Blog so they remain available
 * through the REST API for both posts and pages ('post' and 'page').
 */
function klevai_seo_registrar_metas() {
	$claves = array(
		'_yoast_wpseo_title',
		'_yoast_wpseo_metadesc',
		'_yoast_wpseo_focuskw',
		'rank_math_title',
		'rank_math_description',
		'rank_math_focus_keyword',
		'_klevai_schema',
	);

	foreach ( klevai_tipos_editables() as $tipo ) {
		foreach ( $claves as $clave ) {
			register_post_meta( $tipo, $clave, array(
				'type'          => 'string',
				'single'        => true,
				'show_in_rest'  => true,
				'auth_callback' => function () {
					return current_user_can( 'edit_posts' );
				},
			) );
		}
	}
}

/**
 * Registers the seo.meta action.
 */
function klevai_seo_registrar_accion() {
	klevai_registrar_accion( 'seo.meta', array(
		'campos' => array(
			'post_id' => array(
				'tipo'       => 'entero',
			),
			'url' => array(
				'tipo' => 'url',
			),
			'titulo' => array(
				'tipo' => 'texto',
				'max'  => 120,
			),
			'descripcion' => array(
				'tipo' => 'texto',
				'max'  => 320,
			),
			'palabra_clave' => array(
				'tipo' => 'texto',
				'max'  => 100,
			),
			'canonical' => array(
				'tipo' => 'url',
			),
			'noindex' => array(
				'tipo' => 'booleano',
			),
			'imagen_redes' => array(
				'tipo' => 'url',
			),
		),
		'aplicar'  => 'klevai_seo_aplicar',
		'deshacer' => 'klevai_seo_deshacer',
	) );
}

/**
 * Applies seo.meta for the current post/page.
 *
 * @param array $datos Validated action data.
 * @return array|WP_Error
 */
function klevai_seo_aplicar( $datos ) {
	$post_id = isset( $datos['post_id'] ) ? (int) $datos['post_id'] : 0;
	if ( ! $post_id && ! empty( $datos['url'] ) ) {
		$post_id = url_to_postid( $datos['url'] );
	}

	if ( ! $post_id ) {
		return new WP_Error( 'klevai_seo', __( 'The URL does not point to any published page or post.', 'klevai-conector' ), array( 'status' => 404 ) );
	}

	$post = klevai_post_valido( $post_id );
	if ( is_wp_error( $post ) ) {
		return $post;
	}

	$post_id = (int) $post->ID;
	$plugin  = klevai_plugin_seo();

	if ( '' === $plugin ) {
		return klevai_seo_aplicar_sin_plugin( $post_id, $datos );
	}
	if ( 'yoast' === $plugin ) {
		return klevai_seo_aplicar_yoast( $post_id, $datos );
	}
	if ( 'rankmath' === $plugin ) {
		return klevai_seo_aplicar_rankmath( $post_id, $datos );
	}
	if ( 'aioseo' === $plugin ) {
		return klevai_seo_aplicar_aioseo( $post_id, $datos );
	}

	return new WP_Error( 'klevai_seo', __( 'Unknown SEO plugin.', 'klevai-conector' ) );
}

/**
 * Yoast implementation.
 */
function klevai_seo_aplicar_yoast( $post_id, $datos ) {
	$mapa = array(
		'titulo'        => '_yoast_wpseo_title',
		'descripcion'   => '_yoast_wpseo_metadesc',
		'palabra_clave' => '_yoast_wpseo_focuskw',
		'canonical'     => '_yoast_wpseo_canonical',
		'imagen_redes'  => '_yoast_wpseo_opengraph-image',
	);

	$claves = array();
	foreach ( $mapa as $campo => $clave ) {
		if ( array_key_exists( $campo, $datos ) ) {
			$claves[] = $clave;
		}
	}
	if ( array_key_exists( 'noindex', $datos ) ) {
		$claves[] = '_yoast_wpseo_meta-robots-noindex';
	}

	$foto = klevai_meta_foto( $post_id, $claves );

	foreach ( $mapa as $campo => $clave ) {
		if ( array_key_exists( $campo, $datos ) ) {
			update_post_meta( $post_id, $clave, $datos[ $campo ] );
		}
	}
	if ( array_key_exists( 'noindex', $datos ) ) {
		update_post_meta( $post_id, '_yoast_wpseo_meta-robots-noindex', $datos['noindex'] ? '1' : '2' );
	}

	return klevai_seo_respuesta_post( $post_id, $foto, $datos );
}

/**
 * Rank Math implementation.
 */
function klevai_seo_aplicar_rankmath( $post_id, $datos ) {
	$mapa = array(
		'titulo'        => 'rank_math_title',
		'descripcion'   => 'rank_math_description',
		'palabra_clave' => 'rank_math_focus_keyword',
		'canonical'     => 'rank_math_canonical_url',
		'imagen_redes'  => 'rank_math_facebook_image',
	);

	$claves = array();
	foreach ( $mapa as $campo => $clave ) {
		if ( array_key_exists( $campo, $datos ) ) {
			$claves[] = $clave;
		}
	}
	if ( array_key_exists( 'noindex', $datos ) ) {
		$claves[] = 'rank_math_robots';
	}

	$foto = klevai_meta_foto( $post_id, $claves );

	foreach ( $mapa as $campo => $clave ) {
		if ( array_key_exists( $campo, $datos ) ) {
			update_post_meta( $post_id, $clave, $datos[ $campo ] );
		}
	}
	if ( array_key_exists( 'noindex', $datos ) ) {
		update_post_meta( $post_id, 'rank_math_robots', $datos['noindex'] ? array( 'noindex' ) : array( 'index' ) );
	}

	return klevai_seo_respuesta_post( $post_id, $foto, $datos );
}

/**
 * AIOSEO implementation.
 */
function klevai_seo_aplicar_aioseo( $post_id, $datos ) {
	if ( ! class_exists( 'AIOSEO\Plugin\Common\Models\Post' ) ) {
		return klevai_seo_aplicar_sin_plugin( $post_id, $datos );
	}

	$modelo = \AIOSEO\Plugin\Common\Models\Post::getPost( $post_id );
	if ( empty( $modelo ) ) {
		return new WP_Error( 'klevai_seo', __( 'AIOSEO model not found.', 'klevai-conector' ) );
	}

	$campos = array( 'title', 'description', 'keyphrases', 'canonical_url', 'robots_default', 'robots_noindex', 'og_image_type', 'og_image_custom_url' );
	$antes = array();
	foreach ( $campos as $campo ) {
		$antes[ $campo ] = isset( $modelo->$campo ) ? $modelo->$campo : null;
	}

	if ( array_key_exists( 'titulo', $datos ) ) {
		$modelo->title = $datos['titulo'];
	}
	if ( array_key_exists( 'descripcion', $datos ) ) {
		$modelo->description = $datos['descripcion'];
	}
	if ( array_key_exists( 'palabra_clave', $datos ) ) {
		$modelo->keyphrases = wp_json_encode( array( 'focus' => array( 'keyphrase' => $datos['palabra_clave'] ) ) );
	}
	if ( array_key_exists( 'canonical', $datos ) ) {
		$modelo->canonical_url = $datos['canonical'];
	}
	if ( array_key_exists( 'noindex', $datos ) ) {
		$modelo->robots_default = 0;
		$modelo->robots_noindex = $datos['noindex'] ? 1 : 0;
	}
	if ( array_key_exists( 'imagen_redes', $datos ) ) {
		$modelo->og_image_type       = 'custom_image';
		$modelo->og_image_custom_url = $datos['imagen_redes'];
	}

	$modelo->save();

	return klevai_seo_respuesta_post( $post_id, $antes, $datos );
}

/**
 * No-plugin implementation.
 */
function klevai_seo_aplicar_sin_plugin( $post_id, $datos ) {
	$actual = get_post_meta( $post_id, '_klevai_seo', true );
	if ( ! is_array( $actual ) ) {
		$actual = array();
	}

	$foto = klevai_meta_foto( $post_id, array( '_klevai_seo' ) );

	$nuevo = $actual;
	$mapa  = array(
		'titulo'        => 'titulo',
		'descripcion'   => 'descripcion',
		'palabra_clave' => 'palabra_clave',
		'canonical'     => 'canonical',
		'noindex'       => 'noindex',
		'imagen_redes'  => 'imagen_redes',
	);
	foreach ( $mapa as $campo_datos => $campo_meta ) {
		if ( array_key_exists( $campo_datos, $datos ) ) {
			$nuevo[ $campo_meta ] = $datos[ $campo_datos ];
		}
	}

	update_post_meta( $post_id, '_klevai_seo', $nuevo );

	return klevai_seo_respuesta_post( $post_id, $foto, $datos );
}

/**
 * Undoes seo.meta.
 */
function klevai_seo_deshacer( $antes, $datos ) {
	$post_id = isset( $datos['post_id'] ) ? (int) $datos['post_id'] : 0;
	if ( ! $post_id && isset( $antes['post_id'] ) ) {
		$post_id = (int) $antes['post_id'];
	}
	if ( ! $post_id ) {
		return new WP_Error( 'klevai_seo', __( 'Missing post ID.', 'klevai-conector' ) );
	}

	unset( $antes['post_id'] );

	if ( array_key_exists( 'og_image_type', $antes ) || array_key_exists( 'robots_noindex', $antes ) || array_key_exists( 'keyphrases', $antes ) ) {
		if ( ! class_exists( 'AIOSEO\Plugin\Common\Models\Post' ) ) {
			return new WP_Error( 'klevai_seo', __( 'AIOSEO is not available.', 'klevai-conector' ) );
		}
		$modelo = \AIOSEO\Plugin\Common\Models\Post::getPost( $post_id );
		if ( empty( $modelo ) ) {
			return new WP_Error( 'klevai_seo', __( 'AIOSEO model not found.', 'klevai-conector' ) );
		}
		foreach ( $antes as $campo => $valor ) {
			$modelo->$campo = $valor;
		}
		$modelo->save();
		return true;
	}

	return klevai_meta_restaurar( $post_id, $antes );
}

/**
 * Builds the standard action response.
 */
function klevai_seo_respuesta_post( $post_id, $foto, $datos ) {
	$titulo = get_the_title( $post_id );
	if ( '' === $titulo ) {
		$titulo = 'Post ' . $post_id;
	}

	$nombres = array(
		'titulo'        => 'title',
		'descripcion'   => 'description',
		'palabra_clave' => 'focus keyword',
		'canonical'     => 'canonical',
		'noindex'       => 'noindex',
		'imagen_redes'  => 'social image',
	);
	$partes = array();
	foreach ( $nombres as $campo => $nombre ) {
		if ( array_key_exists( $campo, $datos ) ) {
			$partes[] = $nombre;
		}
	}
	if ( ! $partes ) {
		$partes[] = 'SEO';
	}

	if ( is_array( $foto ) ) {
		$foto['post_id'] = $post_id;
	}

	return array(
		'objeto'  => 'post:' . $post_id,
		'resumen' => sprintf(
			/* translators: %1$s = post title, %2$s = changed SEO fields. */
			__( 'SEO updated on "%1$s": %2$s', 'klevai-conector' ),
			$titulo,
			implode( ', ', $partes )
		),
		'antes'   => $foto,
	);
}

/**
 * Returns the data that should be printed in the front-end when no SEO
 * plugin is active. Falls back to the old rank_math meta used by the blog.
 */
function klevai_seo_datos_meta( $post_id ) {
	$datos = get_post_meta( $post_id, '_klevai_seo', true );
	if ( ! is_array( $datos ) ) {
		$datos = array();
	}

	if ( empty( $datos['titulo'] ) ) {
		$titulo = get_post_meta( $post_id, 'rank_math_title', true );
		if ( is_string( $titulo ) && trim( $titulo ) !== '' ) {
			$datos['titulo'] = $titulo;
		}
	}
	if ( empty( $datos['descripcion'] ) ) {
		$descripcion = get_post_meta( $post_id, 'rank_math_description', true );
		if ( is_string( $descripcion ) && trim( $descripcion ) !== '' ) {
			$datos['descripcion'] = $descripcion;
		}
	}

	return $datos;
}

/**
 * Front-end document title when no SEO plugin is active.
 */
function klevai_seo_titulo_documento( $titulo ) {
	if ( '' !== klevai_plugin_seo() || ! is_singular( klevai_tipos_editables() ) ) {
		return $titulo;
	}
	$id = get_queried_object_id();
	if ( ! $id ) {
		return $titulo;
	}
	$datos = klevai_seo_datos_meta( $id );
	if ( isset( $datos['titulo'] ) && trim( (string) $datos['titulo'] ) !== '' ) {
		return $datos['titulo'];
	}
	return $titulo;
}

/**
 * Front-end meta tags when no SEO plugin is active.
 */
function klevai_seo_meta_output() {
	if ( '' !== klevai_plugin_seo() || ! is_singular( klevai_tipos_editables() ) ) {
		return;
	}
	$id = get_queried_object_id();
	if ( ! $id ) {
		return;
	}
	$datos = klevai_seo_datos_meta( $id );

	if ( isset( $datos['descripcion'] ) && trim( (string) $datos['descripcion'] ) !== '' ) {
		echo '<meta name="description" content="' . esc_attr( $datos['descripcion'] ) . '">' . "\n";
	}

	$titulo       = isset( $datos['titulo'] ) ? trim( (string) $datos['titulo'] ) : '';
	$descripcion   = isset( $datos['descripcion'] ) ? trim( (string) $datos['descripcion'] ) : '';
	$url           = get_permalink( $id );
	$tipo          = is_page( $id ) ? 'website' : 'article';

	if ( $titulo !== '' ) {
		echo '<meta property="og:title" content="' . esc_attr( $titulo ) . '">' . "\n";
	}
	if ( $descripcion !== '' ) {
		echo '<meta property="og:description" content="' . esc_attr( $descripcion ) . '">' . "\n";
	}
	if ( $url ) {
		echo '<meta property="og:url" content="' . esc_url( $url ) . '">' . "\n";
	}
	echo '<meta property="og:type" content="' . esc_attr( $tipo ) . '">' . "\n";

	$imagen = isset( $datos['imagen_redes'] ) ? trim( (string) $datos['imagen_redes'] ) : '';
	if ( $imagen === '' ) {
		$imagen = get_the_post_thumbnail_url( $id, 'large' );
	}
	if ( $imagen && is_string( $imagen ) ) {
		echo '<meta property="og:image" content="' . esc_url( $imagen ) . '">' . "\n";
	}

	echo '<meta name="twitter:card" content="summary_large_image">' . "\n";
}

/**
 * Canonical URL when no SEO plugin is active.
 */
function klevai_seo_canonical_filtro( $canonical, $post ) {
	if ( '' !== klevai_plugin_seo() || ! is_singular( klevai_tipos_editables() ) ) {
		return $canonical;
	}

	$id = 0;
	if ( is_object( $post ) && isset( $post->ID ) ) {
		$id = (int) $post->ID;
	} else {
		$id = get_queried_object_id();
	}
	if ( ! $id ) {
		return $canonical;
	}

	$datos = klevai_seo_datos_meta( $id );
	if ( isset( $datos['canonical'] ) && trim( (string) $datos['canonical'] ) !== '' ) {
		return $datos['canonical'];
	}

	return $canonical;
}

/**
 * Robots noindex when no SEO plugin is active.
 */
function klevai_seo_robots( $robots ) {
	if ( '' !== klevai_plugin_seo() || ! is_singular( klevai_tipos_editables() ) ) {
		return $robots;
	}

	$id = get_queried_object_id();
	if ( ! $id ) {
		return $robots;
	}

	$datos = klevai_seo_datos_meta( $id );
	if ( isset( $datos['noindex'] ) && true === (bool) $datos['noindex'] ) {
		$robots['noindex'] = true;
		$robots['follow']  = true;
	}

	return $robots;
}

add_action( 'init', 'klevai_seo_registrar_metas' );
add_action( 'klevai_acciones', 'klevai_seo_registrar_accion' );
add_filter( 'pre_get_document_title', 'klevai_seo_titulo_documento' );
add_action( 'wp_head', 'klevai_seo_meta_output', 1 );
add_filter( 'get_canonical_url', 'klevai_seo_canonical_filtro', 10, 2 );
add_filter( 'wp_robots', 'klevai_seo_robots' );
