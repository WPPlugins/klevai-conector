<?php
/**
 * Term SEO actions and archive output.
 *
 * @package klevai-conector
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Taxonomies supported by seo.termino.
 */
function klevai_seo_terminos_soportados() {
	return array( 'category', 'post_tag', 'product_cat', 'product_tag' );
}

/**
 * Checks whether a taxonomy is one of the supported ones.
 */
function klevai_seo_termino_taxonomia_valida( $taxonomia ) {
	return in_array( $taxonomia, klevai_seo_terminos_soportados(), true );
}

/**
 * Gets the current archive term, or null.
 */
function klevai_seo_termino_actual() {
	if ( ! is_category() && ! is_tag() && ! is_tax( 'product_cat' ) && ! is_tax( 'product_tag' ) ) {
		return null;
	}

	$term = get_queried_object();
	if ( ! $term instanceof WP_Term ) {
		return null;
	}

	return $term;
}

/**
 * Reads the current SEO values for a term according to the active SEO plugin.
 */
function klevai_seo_datos_termino( WP_Term $term ) {
	$plugin = klevai_plugin_seo();
	$taxonomy = $term->taxonomy;
	$term_id = (int) $term->term_id;

	if ( 'yoast' === $plugin ) {
		$opcion = get_option( 'wpseo_taxonomy_meta', array() );
		$meta = array();
		if ( is_array( $opcion ) && isset( $opcion[ $taxonomy ][ $term_id ] ) && is_array( $opcion[ $taxonomy ][ $term_id ] ) ) {
			$meta = $opcion[ $taxonomy ][ $term_id ];
		}

		return array(
			'titulo'       => isset( $meta['wpseo_title'] ) ? $meta['wpseo_title'] : '',
			'descripcion'  => isset( $meta['wpseo_desc'] ) ? $meta['wpseo_desc'] : '',
			'noindex'      => isset( $meta['wpseo_noindex'] ) && 'noindex' === $meta['wpseo_noindex'],
		);
	}

	if ( 'rankmath' === $plugin ) {
		$robots = (array) get_term_meta( $term_id, 'rank_math_robots', true );

		return array(
			'titulo'       => (string) get_term_meta( $term_id, 'rank_math_title', true ),
			'descripcion'  => (string) get_term_meta( $term_id, 'rank_math_description', true ),
			'noindex'      => in_array( 'noindex', $robots, true ),
		);
	}

	return array(
		'titulo'       => (string) get_term_meta( $term_id, '_klevai_title', true ),
		'descripcion'  => (string) get_term_meta( $term_id, '_klevai_description', true ),
		'noindex'      => '1' === (string) get_term_meta( $term_id, '_klevai_noindex', true ),
	);
}

/**
 * Registers the seo.termino action.
 */
function klevai_seo_terminos_registrar_accion() {
	klevai_registrar_accion( 'seo.termino', array(
		'campos' => array(
			'termino_id' => array(
				'tipo'        => 'entero',
				'obligatorio' => true,
			),
			'taxonomia' => array(
				'tipo'        => 'texto',
				'obligatorio' => true,
			),
			'titulo' => array(
				'tipo' => 'texto',
				'max'  => 120,
			),
			'descripcion' => array(
				'tipo' => 'texto',
				'max'  => 320,
			),
			'noindex' => array(
				'tipo' => 'booleano',
			),
		),
		'aplicar'  => 'klevai_seo_aplicar_termino',
		'deshacer' => 'klevai_seo_deshacer_termino',
	) );
}
add_action( 'klevai_acciones', 'klevai_seo_terminos_registrar_accion' );

/**
 * Applies seo.termino, dispatching to the storage used by the active SEO plugin.
 */
function klevai_seo_aplicar_termino( $datos ) {
	$termino_id = isset( $datos['termino_id'] ) ? (int) $datos['termino_id'] : 0;
	$taxonomia  = isset( $datos['taxonomia'] ) ? sanitize_text_field( $datos['taxonomia'] ) : '';

	if ( $termino_id <= 0 ) {
		return new WP_Error( 'klevai_seo', __( 'Missing term ID.', 'klevai-conector' ) );
	}
	if ( ! klevai_seo_termino_taxonomia_valida( $taxonomia ) ) {
		return new WP_Error( 'klevai_seo', __( 'Invalid taxonomy.', 'klevai-conector' ), array( 'status' => 400 ) );
	}

	$term = get_term( $termino_id, $taxonomia );
	if ( ! $term instanceof WP_Term ) {
		return new WP_Error( 'klevai_seo', __( 'Term not found.', 'klevai-conector' ), array( 'status' => 404 ) );
	}

	$plugin = klevai_plugin_seo();
	switch ( $plugin ) {
		case 'yoast':
			return klevai_seo_aplicar_termino_yoast( $term, $datos );
		case 'rankmath':
			return klevai_seo_aplicar_termino_rankmath( $term, $datos );
		case 'aioseo':
		case '':
			return klevai_seo_aplicar_termino_propio( $term, $datos, $plugin );
		default:
			return new WP_Error( 'klevai_seo', __( 'Unknown SEO plugin.', 'klevai-conector' ) );
	}
}

/**
 * Stores SEO values for a term in Yoast's wpseo_taxonomy_meta option.
 */
function klevai_seo_aplicar_termino_yoast( WP_Term $term, $datos ) {
	$opcion = get_option( 'wpseo_taxonomy_meta', array() );
	if ( ! is_array( $opcion ) ) {
		$opcion = array();
	}

	$taxonomy = $term->taxonomy;
	$term_id  = (int) $term->term_id;

	$antes = array(
		'yoast_termino' => array(
			'existia' => isset( $opcion[ $taxonomy ][ $term_id ] ),
			'valor'   => isset( $opcion[ $taxonomy ][ $term_id ] ) ? $opcion[ $taxonomy ][ $term_id ] : array(),
		),
	);

	if ( ! isset( $opcion[ $taxonomy ] ) || ! is_array( $opcion[ $taxonomy ] ) ) {
		$opcion[ $taxonomy ] = array();
	}
	if ( ! isset( $opcion[ $taxonomy ][ $term_id ] ) || ! is_array( $opcion[ $taxonomy ][ $term_id ] ) ) {
		$opcion[ $taxonomy ][ $term_id ] = array();
	}

	$nuevo = $opcion[ $taxonomy ][ $term_id ];
	if ( array_key_exists( 'titulo', $datos ) ) {
		$nuevo['wpseo_title'] = $datos['titulo'];
	}
	if ( array_key_exists( 'descripcion', $datos ) ) {
		$nuevo['wpseo_desc'] = $datos['descripcion'];
	}
	if ( array_key_exists( 'noindex', $datos ) ) {
		$nuevo['wpseo_noindex'] = $datos['noindex'] ? 'noindex' : 'default';
	}

	$opcion[ $taxonomy ][ $term_id ] = $nuevo;
	update_option( 'wpseo_taxonomy_meta', $opcion );

	return klevai_seo_respuesta_termino( $term, $datos, $antes, 'yoast' );
}

/**
 * Stores SEO values for a term in Rank Math term meta.
 */
function klevai_seo_aplicar_termino_rankmath( WP_Term $term, $datos ) {
	$term_id = (int) $term->term_id;
	$antes = array();

	$mapa = array(
		'titulo'       => 'rank_math_title',
		'descripcion'  => 'rank_math_description',
		'noindex'      => 'rank_math_robots',
	);

	foreach ( $mapa as $campo => $meta ) {
		$antes[ $meta ] = array(
			'existia' => metadata_exists( 'term', $term_id, $meta ),
			'valor'   => get_term_meta( $term_id, $meta, true ),
		);

		if ( array_key_exists( $campo, $datos ) ) {
			if ( 'noindex' === $campo ) {
				update_term_meta( $term_id, $meta, $datos['noindex'] ? array( 'noindex' ) : array( 'index' ) );
			} else {
				update_term_meta( $term_id, $meta, $datos[ $campo ] );
			}
		}
	}

	return klevai_seo_respuesta_termino( $term, $datos, $antes, 'rankmath' );
}

/**
 * Stores SEO values for a term in the plugin's own term meta.
 */
function klevai_seo_aplicar_termino_propio( WP_Term $term, $datos, $plugin ) {
	$term_id = (int) $term->term_id;
	$antes = array();

	$mapa = array(
		'titulo'       => '_klevai_title',
		'descripcion'  => '_klevai_description',
		'noindex'      => '_klevai_noindex',
	);

	foreach ( $mapa as $campo => $meta ) {
		$antes[ $meta ] = array(
			'existia' => metadata_exists( 'term', $term_id, $meta ),
			'valor'   => get_term_meta( $term_id, $meta, true ),
		);

		if ( array_key_exists( $campo, $datos ) ) {
			if ( 'noindex' === $campo ) {
				update_term_meta( $term_id, $meta, $datos['noindex'] ? '1' : '' );
			} else {
				update_term_meta( $term_id, $meta, $datos[ $campo ] );
			}
		}
	}

	return klevai_seo_respuesta_termino( $term, $datos, $antes, $plugin );
}

/**
 * Builds the standard seo.termino response.
 */
function klevai_seo_respuesta_termino( WP_Term $term, $datos, $antes, $plugin ) {
	$nombres = array(
		'titulo'       => 'title',
		'descripcion'  => 'description',
		'noindex'      => 'noindex',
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

	$antes['__plugin'] = $plugin;

	return array(
		'objeto'  => 'term:' . (int) $term->term_id,
		'resumen' => sprintf(
			/* translators: %1$s = term name, %2$s = changed SEO fields. */
			__( 'SEO updated on "%1$s": %2$s', 'klevai-conector' ),
			$term->name,
			implode( ', ', $partes )
		),
		'antes'   => $antes,
	);
}

/**
 * Undoes seo.termino for the storage that was used.
 */
function klevai_seo_deshacer_termino( $antes, $datos ) {
	$plugin = isset( $antes['__plugin'] ) ? $antes['__plugin'] : '';
	$termino_id = isset( $datos['termino_id'] ) ? (int) $datos['termino_id'] : 0;
	$taxonomia  = isset( $datos['taxonomia'] ) ? sanitize_text_field( $datos['taxonomia'] ) : '';

	if ( $termino_id <= 0 || ! klevai_seo_termino_taxonomia_valida( $taxonomia ) ) {
		return new WP_Error( 'klevai_seo', __( 'Invalid term data for undo.', 'klevai-conector' ) );
	}

	if ( 'yoast' === $plugin ) {
		$opcion = get_option( 'wpseo_taxonomy_meta', array() );
		if ( ! is_array( $opcion ) ) {
			$opcion = array();
		}

		if ( isset( $antes['yoast_termino']['existia'] ) && true === (bool) $antes['yoast_termino']['existia'] ) {
			if ( ! isset( $opcion[ $taxonomia ] ) || ! is_array( $opcion[ $taxonomia ] ) ) {
				$opcion[ $taxonomia ] = array();
			}
			$opcion[ $taxonomia ][ $termino_id ] = $antes['yoast_termino']['valor'];
		} else {
			unset( $opcion[ $taxonomia ][ $termino_id ] );
		}

		update_option( 'wpseo_taxonomy_meta', $opcion );

		return true;
	}

	if ( 'rankmath' === $plugin || 'aioseo' === $plugin || '' === $plugin ) {
		foreach ( $antes as $clave => $info ) {
			if ( '__plugin' === $clave ) {
				continue;
			}
			if ( ! is_array( $info ) || ! array_key_exists( 'existia', $info ) ) {
				continue;
			}
			if ( $info['existia'] ) {
				update_term_meta( $termino_id, $clave, $info['valor'] );
			} else {
				delete_term_meta( $termino_id, $clave );
			}
		}
		return true;
	}

	return new WP_Error( 'klevai_seo', __( 'Unknown SEO plugin.', 'klevai-conector' ) );
}

/**
 * Returns whether we should print our own SEO data for the current term archive.
 */
function klevai_seo_termino_puede_imprimir() {
	$term = klevai_seo_termino_actual();
	if ( ! $term instanceof WP_Term ) {
		return false;
	}

	$plugin = klevai_plugin_seo();
	if ( 'yoast' === $plugin || 'rankmath' === $plugin ) {
		return false;
	}

	if ( 'aioseo' === $plugin && klevai_seo_aioseo_tiene_valor_termino( $term ) ) {
		return false;
	}

	return true;
}

/**
 * Checks whether AIOSEO has its own value for this term.
 */
function klevai_seo_aioseo_tiene_valor_termino( WP_Term $term ) {
	if ( ! class_exists( 'AIOSEO\Plugin\Common\Models\Term' ) ) {
		return false;
	}

	$modelo = \AIOSEO\Plugin\Common\Models\Term::getTerm( $term->term_id );
	if ( empty( $modelo ) ) {
		return false;
	}

	$propiedades = array( 'title', 'description', 'robots_default', 'robots_noindex' );
	foreach ( $propiedades as $propiedad ) {
		if ( isset( $modelo->$propiedad ) && '' !== $modelo->$propiedad ) {
			return true;
		}
	}

	return false;
}

/**
 * Archive title when no SEO plugin handles it, or when AIOSEO has no value.
 */
function klevai_seo_terminos_titulo_documento( $titulo ) {
	if ( ! klevai_seo_termino_puede_imprimir() ) {
		return $titulo;
	}

	$term = klevai_seo_termino_actual();
	$datos = klevai_seo_datos_termino( $term );

	if ( isset( $datos['titulo'] ) && is_string( $datos['titulo'] ) && trim( $datos['titulo'] ) !== '' ) {
		return $datos['titulo'];
	}

	return $titulo;
}

/**
 * Archive meta description when no SEO plugin handles it.
 */
function klevai_seo_terminos_meta_output() {
	if ( ! klevai_seo_termino_puede_imprimir() ) {
		return;
	}

	$term = klevai_seo_termino_actual();
	$datos = klevai_seo_datos_termino( $term );

	if ( isset( $datos['descripcion'] ) && is_string( $datos['descripcion'] ) && trim( $datos['descripcion'] ) !== '' ) {
		echo '<meta name="description" content="' . esc_attr( $datos['descripcion'] ) . '">' . "\n";
	}
}

/**
 * Archive robots noindex when no SEO plugin handles it.
 */
function klevai_seo_terminos_robots( $robots ) {
	if ( ! klevai_seo_termino_puede_imprimir() ) {
		return $robots;
	}

	$term = klevai_seo_termino_actual();
	$datos = klevai_seo_datos_termino( $term );

	if ( isset( $datos['noindex'] ) && true === (bool) $datos['noindex'] ) {
		$robots['noindex'] = true;
		$robots['follow']  = true;
	}

	return $robots;
}

/**
 * Registers the REST endpoint that lists terms for klevAI.
 */
function klevai_seo_terminos_registrar_ruta() {
	register_rest_route( 'klevai/v1', '/terminos', array(
		'methods'             => 'GET',
		'permission_callback' => function () {
			return klevai_puede_gestionar();
		},
		'callback'            => 'klevai_seo_listar_terminos',
		'args'                => array(
			'taxonomia' => array(
				'required'          => true,
				'validate_callback' => function ( $param ) {
					return klevai_seo_termino_taxonomia_valida( $param );
				},
			),
			'pagina'    => array(
				'default'           => 1,
				'sanitize_callback' => 'absint',
				'validate_callback' => function ( $param ) {
					return absint( $param ) > 0;
				},
			),
		),
	) );
}
add_action( 'rest_api_init', 'klevai_seo_terminos_registrar_ruta' );

/**
 * Returns the list of terms for the requested taxonomy and page.
 */
function klevai_seo_listar_terminos( WP_REST_Request $request ) {
	$taxonomia = sanitize_text_field( $request->get_param( 'taxonomia' ) );
	$pagina    = max( 1, (int) $request->get_param( 'pagina' ) );

	$terminos = get_terms( array(
		'taxonomy'   => $taxonomia,
		'hide_empty' => false,
		'number'     => 100,
		'offset'     => ( $pagina - 1 ) * 100,
		'orderby'    => 'name',
		'order'      => 'ASC',
	) );

	if ( is_wp_error( $terminos ) ) {
		return new WP_Error( 'klevai_seo', __( 'Terms not found.', 'klevai-conector' ) );
	}

	$listado = array();
	foreach ( $terminos as $term ) {
		$listado[] = klevai_seo_datos_listado_termino( $term );
	}

	return rest_ensure_response( array(
		'terminos' => $listado,
		'pagina'   => $pagina,
	) );
}

/**
 * Collects the API representation for a term.
 */
function klevai_seo_datos_listado_termino( WP_Term $term ) {
	$enlace = get_term_link( $term );
	if ( is_wp_error( $enlace ) ) {
		$enlace = '';
	}

	$datos_seo = klevai_seo_datos_termino( $term );

	return array(
		'id'          => (int) $term->term_id,
		'nombre'      => $term->name,
		'url'         => $enlace,
		'cantidad'    => (int) $term->count,
		'titulo'      => isset( $datos_seo['titulo'] ) ? $datos_seo['titulo'] : '',
		'descripcion' => isset( $datos_seo['descripcion'] ) ? $datos_seo['descripcion'] : '',
		'noindex'     => isset( $datos_seo['noindex'] ) ? (bool) $datos_seo['noindex'] : false,
	);
}

add_filter( 'pre_get_document_title', 'klevai_seo_terminos_titulo_documento' );
add_action( 'wp_head', 'klevai_seo_terminos_meta_output', 1 );
add_filter( 'wp_robots', 'klevai_seo_terminos_robots' );
