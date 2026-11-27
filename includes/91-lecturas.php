<?php
/**
 * Read-only routes klevAI uses to plan work: media library, site settings and menus,
 * duplicated titles and descriptions, and redirect chains.
 *
 * @package klevai-conector
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Registers the read-only routes.
 */
function klevai_lecturas_registrar_rutas() {
	register_rest_route(
		'klevai/v1',
		'/imagenes',
		array(
			'methods'             => 'GET',
			'callback'            => 'klevai_lecturas_imagenes',
			'permission_callback' => 'klevai_puede_gestionar',
			'args'                => array(
				'filtro'     => array(
					'default'           => 'sin_uso',
					'sanitize_callback' => 'sanitize_key',
				),
				'pagina'     => array(
					'default'           => 1,
					'sanitize_callback' => 'absint',
				),
				'por_pagina' => array(
					'default'           => 10,
					'sanitize_callback' => 'absint',
				),
			),
		)
	);

	register_rest_route(
		'klevai/v1',
		'/sitio',
		array(
			'methods'             => 'GET',
			'callback'            => 'klevai_lecturas_sitio',
			'permission_callback' => 'klevai_puede_gestionar',
		)
	);

	register_rest_route(
		'klevai/v1',
		'/duplicados',
		array(
			'methods'             => 'GET',
			'callback'            => 'klevai_lecturas_duplicados',
			'permission_callback' => 'klevai_puede_gestionar',
			'args'                => array(
				'pagina'     => array(
					'default'           => 1,
					'sanitize_callback' => 'absint',
				),
				'por_pagina' => array(
					'default'           => 50,
					'sanitize_callback' => 'absint',
				),
			),
		)
	);

	register_rest_route(
		'klevai/v1',
		'/cadenas-redirecciones',
		array(
			'methods'             => 'GET',
			'callback'            => 'klevai_lecturas_cadenas_redirecciones',
			'permission_callback' => 'klevai_puede_gestionar',
		)
	);
}
add_action( 'rest_api_init', 'klevai_lecturas_registrar_rutas' );

/**
 * Relative upload path of an attachment without extension, size suffix or "-scaled".
 * It matches the original file and every resized copy inside content.
 *
 * @param int $id Attachment ID.
 * @return string Path such as 2024/05/photo, or an empty string.
 */
function klevai_lecturas_ruta_base( $id ) {
	$archivo = get_post_meta( $id, '_wp_attached_file', true );
	if ( ! is_string( $archivo ) || '' === $archivo ) {
		return '';
	}

	$ruta = preg_replace( '/\.[A-Za-z0-9]+$/', '', $archivo );
	$ruta = preg_replace( '/-scaled$/', '', (string) $ruta );
	$ruta = preg_replace( '/-\d+x\d+$/', '', (string) $ruta );

	return (string) $ruta;
}

/**
 * Looks for each attachment in the places a site can use an image. Read only.
 * The count is the number of places found (each place is capped), not exact views.
 *
 * @param int[] $ids   Attachment IDs (at most 50).
 * @param bool  $corto When true, skips the slow searches for images already found in use.
 * @return array Map of attachment ID to number of places where it was found.
 */
function klevai_lecturas_usos( $ids, $corto ) {
	global $wpdb;

	$ids   = array_values( array_unique( array_map( 'absint', $ids ) ) );
	$usos  = array_fill_keys( $ids, 0 );
	$total = count( $ids );

	if ( 0 === $total ) {
		return $usos;
	}

	// Featured images.
	$marcadores = implode( ',', array_fill( 0, $total, '%d' ) );
	// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Read-only lookup; the placeholders list only holds %d for IDs that were already cast to integers.
	$filas = $wpdb->get_results(
		$wpdb->prepare(
			"SELECT meta_value, COUNT(*) AS n FROM {$wpdb->postmeta} WHERE meta_key = '_thumbnail_id' AND meta_value IN ($marcadores) GROUP BY meta_value",
			$ids
		)
	);
	// phpcs:enable
	if ( is_array( $filas ) ) {
		foreach ( $filas as $fila ) {
			$clave = (int) $fila->meta_value;
			if ( isset( $usos[ $clave ] ) ) {
				$usos[ $clave ] += (int) $fila->n;
			}
		}
	}

	// Theme: logo, site icon, header, background and any other theme setting.
	$mods     = get_theme_mods();
	$tema     = is_array( $mods ) ? (string) wp_json_encode( $mods ) : '';
	$logo     = (int) get_theme_mod( 'custom_logo' );
	$icono    = (int) get_option( 'site_icon' );
	$cabecera = ( is_array( $mods ) && isset( $mods['header_image_data'] ) && is_object( $mods['header_image_data'] ) && isset( $mods['header_image_data']->attachment_id ) ) ? (int) $mods['header_image_data']->attachment_id : 0;

	// Image, gallery and block widgets.
	$widgets = (string) wp_json_encode(
		array(
			get_option( 'widget_media_image' ),
			get_option( 'widget_media_gallery' ),
			get_option( 'widget_block' ),
		)
	);

	foreach ( $ids as $id ) {
		$ruta      = klevai_lecturas_ruta_base( $id );
		$ruta_json = str_replace( '/', '\\/', $ruta );

		if ( $id === $logo ) {
			++$usos[ $id ];
		}
		if ( $id === $icono ) {
			++$usos[ $id ];
		}
		if ( $id === $cabecera ) {
			++$usos[ $id ];
		}
		if ( '' !== $ruta && ( false !== strpos( $tema, $ruta ) || false !== strpos( $tema, $ruta_json ) ) ) {
			++$usos[ $id ];
		}
		if ( '' !== $widgets && ( 1 === preg_match( '/"attachment_id":' . $id . '[,}]/', $widgets ) || 1 === preg_match( '/wp-image-' . $id . '[^0-9]/', $widgets ) ) ) {
			++$usos[ $id ];
		}

		if ( $corto && $usos[ $id ] > 0 ) {
			continue;
		}

		$usos[ $id ] += klevai_lecturas_usos_contenido( $id, $ruta );
		$usos[ $id ] += klevai_lecturas_usos_metas( $id, $ruta, $ruta_json );
	}

	return $usos;
}

/**
 * Published, draft and scheduled content that mentions one attachment (at most 20 items).
 *
 * @param int    $id   Attachment ID.
 * @param string $ruta Base upload path of the attachment.
 * @return int
 */
function klevai_lecturas_usos_contenido( $id, $ruta ) {
	global $wpdb;

	$condiciones = array(
		'post_content LIKE %s',
		'post_content LIKE %s',
		'post_content LIKE %s',
		'post_content LIKE %s',
	);
	$argumentos  = array(
		'%' . $wpdb->esc_like( 'wp-image-' . $id . '"' ) . '%',
		'%' . $wpdb->esc_like( 'wp-image-' . $id . ' ' ) . '%',
		'%' . $wpdb->esc_like( '"id":' . $id . ',' ) . '%',
		'%' . $wpdb->esc_like( '"id":' . $id . '}' ) . '%',
	);

	if ( '' !== $ruta ) {
		$condiciones[] = 'post_content LIKE %s';
		$argumentos[]  = '%' . $wpdb->esc_like( $ruta ) . '%';
	}

	$sql = "SELECT ID FROM {$wpdb->posts} WHERE post_type NOT IN ('revision','attachment','nav_menu_item') AND post_status NOT IN ('inherit','auto-draft','trash') AND ( " . implode( ' OR ', $condiciones ) . ' ) LIMIT 20';

	// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared -- Read-only lookup; the SQL only joins fixed fragments and every value goes through prepare().
	$filas = $wpdb->get_col( $wpdb->prepare( $sql, $argumentos ) );
	// phpcs:enable

	return is_array( $filas ) ? count( $filas ) : 0;
}

/**
 * Custom fields that point to one attachment: page builders, product galleries and ACF image fields
 * (at most 20 items).
 *
 * @param int    $id        Attachment ID.
 * @param string $ruta      Base upload path of the attachment.
 * @param string $ruta_json Same path with escaped slashes, as page builders store it.
 * @return int
 */
function klevai_lecturas_usos_metas( $id, $ruta, $ruta_json ) {
	global $wpdb;

	$condiciones = array(
		"( m.meta_key = '_product_image_gallery' AND FIND_IN_SET( %d, m.meta_value ) )",
		"( m.meta_value = %s AND EXISTS ( SELECT 1 FROM {$wpdb->postmeta} r WHERE r.post_id = m.post_id AND r.meta_key = CONCAT( '_', m.meta_key ) AND r.meta_value LIKE %s ) )",
	);
	$argumentos  = array(
		$id,
		(string) $id,
		$wpdb->esc_like( 'field_' ) . '%',
	);

	if ( '' !== $ruta ) {
		$condiciones[] = 'm.meta_value LIKE %s';
		$argumentos[]  = '%' . $wpdb->esc_like( $ruta ) . '%';
	}
	if ( '' !== $ruta_json && $ruta_json !== $ruta ) {
		$condiciones[] = 'm.meta_value LIKE %s';
		$argumentos[]  = '%' . $wpdb->esc_like( $ruta_json ) . '%';
	}

	$sql = "SELECT DISTINCT m.post_id FROM {$wpdb->postmeta} m WHERE m.post_id <> %d AND m.meta_key <> '_thumbnail_id' AND m.meta_key NOT LIKE %s AND ( " . implode( ' OR ', $condiciones ) . ' ) LIMIT 20';

	array_unshift( $argumentos, $id, $wpdb->esc_like( '_wp_attachment' ) . '%' );

	// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Read-only lookup; the SQL only joins fixed fragments and every value goes through prepare().
	$filas = $wpdb->get_col( $wpdb->prepare( $sql, $argumentos ) );
	// phpcs:enable

	return is_array( $filas ) ? count( $filas ) : 0;
}

/**
 * Size in bytes of the original file of an attachment.
 *
 * @param int   $id    Attachment ID.
 * @param array $datos Attachment metadata.
 * @return int
 */
function klevai_lecturas_bytes( $id, $datos ) {
	if ( is_array( $datos ) && isset( $datos['filesize'] ) ) {
		return (int) $datos['filesize'];
	}

	$ruta = get_attached_file( $id );
	if ( is_string( $ruta ) && '' !== $ruta && file_exists( $ruta ) ) {
		return (int) filesize( $ruta );
	}

	return 0;
}

/**
 * Media library images, filtered by use or alternative text. Read only.
 *
 * With the "sin_uso" filter each page is a slice of the library (newest first) and the response lists
 * only the images of that slice that were not found anywhere, heaviest first. Walk the pages to cover everything.
 *
 * @param WP_REST_Request $request Request.
 * @return array
 */
function klevai_lecturas_imagenes( $request ) {
	$filtro = (string) $request->get_param( 'filtro' );
	if ( ! in_array( $filtro, array( 'sin_uso', 'sin_alt', 'todas' ), true ) ) {
		$filtro = 'sin_uso';
	}

	$pagina = max( 1, (int) $request->get_param( 'pagina' ) );
	$por    = min( 50, max( 1, (int) $request->get_param( 'por_pagina' ) ) );

	$args = array(
		'post_type'              => 'attachment',
		'post_status'            => 'inherit',
		'post_mime_type'         => 'image',
		'posts_per_page'         => $por,
		'paged'                  => $pagina,
		'fields'                 => 'ids',
		'orderby'                => 'sin_uso' === $filtro ? 'ID' : 'date',
		'order'                  => 'DESC',
		'update_post_term_cache' => false,
	);

	if ( 'sin_alt' === $filtro ) {
		$args['meta_query'] = array( // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_meta_query -- Read-only, one page of at most 50 images.
			'relation' => 'OR',
			array(
				'key'     => '_wp_attachment_image_alt',
				'compare' => 'NOT EXISTS',
			),
			array(
				'key'     => '_wp_attachment_image_alt',
				'value'   => '',
				'compare' => '=',
			),
		);
	}

	$consulta  = new WP_Query( $args );
	$ids       = array_map( 'intval', $consulta->posts );
	$usos      = klevai_lecturas_usos( $ids, 'sin_uso' === $filtro );
	$elementos = array();

	foreach ( $ids as $id ) {
		if ( 'sin_uso' === $filtro && ! empty( $usos[ $id ] ) ) {
			continue;
		}

		$datos = wp_get_attachment_metadata( $id );
		$alt   = get_post_meta( $id, '_wp_attachment_image_alt', true );

		$elementos[] = array(
			'id'     => $id,
			'url'    => (string) wp_get_attachment_url( $id ),
			'titulo' => (string) get_the_title( $id ),
			'alt'    => is_string( $alt ) ? $alt : '',
			'bytes'  => klevai_lecturas_bytes( $id, $datos ),
			'ancho'  => ( is_array( $datos ) && isset( $datos['width'] ) ) ? (int) $datos['width'] : 0,
			'alto'   => ( is_array( $datos ) && isset( $datos['height'] ) ) ? (int) $datos['height'] : 0,
			'subida' => (string) get_post_time( 'Y-m-d', true, $id ),
			'usos'   => isset( $usos[ $id ] ) ? (int) $usos[ $id ] : 0,
		);
	}

	if ( 'sin_uso' === $filtro ) {
		usort(
			$elementos,
			static function ( $a, $b ) {
				return $b['bytes'] <=> $a['bytes'];
			}
		);
	}

	return array(
		'filtro'    => $filtro,
		'total'     => (int) $consulta->found_posts,
		'paginas'   => (int) $consulta->max_num_pages,
		'pagina'    => $pagina,
		'elementos' => $elementos,
		'nota'      => __( 'Unused means klevAI did not find the image in content, custom fields, menus, widgets or theme settings. It is a detection, not a guarantee: check before deleting anything.', 'klevai-conector' ),
	);
}

/**
 * Site settings and navigation menus. Read only.
 *
 * @return array
 */
function klevai_lecturas_sitio() {
	$modo = ( 'page' === get_option( 'show_on_front' ) ) ? 'pagina' : 'entradas';

	$sitemap = false;
	if ( function_exists( 'wp_sitemaps_get_server' ) ) {
		$sitemap = (bool) apply_filters( 'wp_sitemaps_enabled', true ) && (bool) get_option( 'blog_public' );
	}

	$ubicaciones = get_nav_menu_locations();
	$ubicaciones = is_array( $ubicaciones ) ? $ubicaciones : array();
	$menus       = array();

	$lista = wp_get_nav_menus();
	$lista = is_array( $lista ) ? array_slice( $lista, 0, 10 ) : array();

	foreach ( $lista as $menu ) {
		$sitios = array();
		foreach ( $ubicaciones as $ubicacion => $menu_id ) {
			if ( (int) $menu_id === (int) $menu->term_id ) {
				$sitios[] = (string) $ubicacion;
			}
		}

		$elementos = array();
		$items     = wp_get_nav_menu_items( $menu->term_id );
		if ( is_array( $items ) ) {
			foreach ( array_slice( $items, 0, 50 ) as $item ) {
				$elementos[] = array(
					'titulo' => (string) $item->title,
					'url'    => (string) $item->url,
				);
			}
		}

		$menus[] = array(
			'nombre'      => (string) $menu->name,
			'ubicaciones' => $sitios,
			'elementos'   => $elementos,
		);
	}

	return array(
		'titulo'             => (string) get_bloginfo( 'name' ),
		'eslogan'            => (string) get_bloginfo( 'description' ),
		'idioma'             => (string) get_locale(),
		'zona_horaria'       => (string) wp_timezone_string(),
		'permalinks'         => (string) get_option( 'permalink_structure' ),
		'visible_buscadores' => (bool) get_option( 'blog_public' ),
		'pagina_inicio'      => array(
			'modo' => $modo,
			'id'   => 'pagina' === $modo ? (int) get_option( 'page_on_front' ) : 0,
		),
		'sitemap_nativo'     => $sitemap,
		'menus'              => $menus,
	);
}

/**
 * Lowercases a text and collapses spaces so equal values compare equal.
 *
 * @param string $texto Text.
 * @return string
 */
function klevai_lecturas_normalizar( $texto ) {
	$texto = trim( preg_replace( '/\s+/u', ' ', wp_strip_all_tags( (string) $texto ) ) );

	return function_exists( 'mb_strtolower' ) ? mb_strtolower( $texto ) : strtolower( $texto );
}

/**
 * Groups items that share the same normalized value.
 *
 * @param array  $items Each item: id, url, titulo and valor.
 * @param string $tipo  Group type.
 * @return array Groups with two or more items.
 */
function klevai_lecturas_agrupar( $items, $tipo ) {
	$mapa = array();

	foreach ( $items as $item ) {
		$clave = klevai_lecturas_normalizar( isset( $item['valor'] ) ? $item['valor'] : '' );
		if ( '' === $clave ) {
			continue;
		}
		$mapa[ $clave ][] = array(
			'id'     => (int) $item['id'],
			'url'    => (string) $item['url'],
			'titulo' => (string) $item['titulo'],
		);
	}

	$grupos = array();
	foreach ( $mapa as $clave => $elementos ) {
		if ( count( $elementos ) < 2 ) {
			continue;
		}
		$grupos[] = array(
			'tipo'      => $tipo,
			'valor'     => (string) $clave,
			'elementos' => array_slice( $elementos, 0, 20 ),
		);
	}

	return $grupos;
}

/**
 * Published posts and pages with the same title, SEO title or SEO description. Read only.
 * Looks at the first 500 items per call and says so in "parcial".
 *
 * @param WP_REST_Request $request Request.
 * @return array
 */
function klevai_lecturas_duplicados( $request ) {
	$pagina = max( 1, (int) $request->get_param( 'pagina' ) );
	$por    = min( 100, max( 1, (int) $request->get_param( 'por_pagina' ) ) );

	$consulta = new WP_Query(
		array(
			'post_type'              => array( 'post', 'page' ),
			'post_status'            => 'publish',
			'posts_per_page'         => 500,
			'fields'                 => 'ids',
			'orderby'                => 'ID',
			'order'                  => 'DESC',
			'ignore_sticky_posts'    => true,
			'update_post_term_cache' => false,
		)
	);

	$ids = array_map( 'intval', $consulta->posts );
	if ( $ids && function_exists( 'update_postmeta_cache' ) ) {
		update_postmeta_cache( $ids );
	}

	$plugin  = klevai_plugin_seo();
	$con_seo = function_exists( 'klevai_salud_leer_seo' );
	$titulos = array();
	$seo_t   = array();
	$seo_d   = array();

	foreach ( $ids as $id ) {
		$base = array(
			'id'     => $id,
			'url'    => (string) get_permalink( $id ),
			'titulo' => (string) get_the_title( $id ),
		);

		$titulos[] = array_merge( $base, array( 'valor' => $base['titulo'] ) );

		if ( $con_seo ) {
			$seo     = klevai_salud_leer_seo( $id, $plugin );
			$seo_t[] = array_merge( $base, array( 'valor' => isset( $seo['titulo'] ) ? $seo['titulo'] : '' ) );
			$seo_d[] = array_merge( $base, array( 'valor' => isset( $seo['descripcion'] ) ? $seo['descripcion'] : '' ) );
		}
	}

	$grupos = klevai_lecturas_agrupar( $titulos, 'titulo' );
	if ( $con_seo ) {
		$grupos = array_merge( $grupos, klevai_lecturas_agrupar( $seo_t, 'seo_titulo' ), klevai_lecturas_agrupar( $seo_d, 'seo_descripcion' ) );
	}

	$total = count( $grupos );

	return array(
		'total'      => $total,
		'paginas'    => (int) ceil( $total / $por ),
		'pagina'     => $pagina,
		'analizados' => count( $ids ),
		'parcial'    => (int) $consulta->found_posts > count( $ids ),
		'grupos'     => array_slice( $grupos, ( $pagina - 1 ) * $por, $por ),
	);
}

/**
 * Path of a redirect destination, in the same shape as the origins.
 *
 * @param string $valor Destination.
 * @return string
 */
function klevai_lecturas_ruta_redireccion( $valor ) {
	if ( function_exists( 'klevai_redirecciones_ruta_destino' ) ) {
		return klevai_redirecciones_ruta_destino( $valor );
	}

	$ruta = wp_parse_url( trim( (string) $valor ), PHP_URL_PATH );

	return is_string( $ruta ) ? trim( strtolower( $ruta ), '/' ) : '';
}

/**
 * Finds redirects that lead to another redirect, and loops.
 *
 * @param array $redirecciones Map of origin path to array( 'destino' => ... ).
 * @return array Chains, each with origen, pasos and bucle.
 */
function klevai_lecturas_cadenas( $redirecciones ) {
	$destinos = array();
	foreach ( $redirecciones as $origen => $datos ) {
		$destinos[ (string) $origen ] = klevai_lecturas_ruta_redireccion( isset( $datos['destino'] ) ? $datos['destino'] : '' );
	}

	$apuntados = array_flip( array_filter( $destinos, 'strlen' ) );
	$cadenas   = array();

	foreach ( $destinos as $origen => $destino ) {
		$origen = (string) $origen;
		$pasos  = array();
		$vistos = array( $origen => true );
		$bucle  = false;
		$actual = $destino;

		while ( '' !== $actual && count( $pasos ) < 20 ) {
			$pasos[] = $actual;
			if ( isset( $vistos[ $actual ] ) ) {
				$bucle = true;
				break;
			}
			$vistos[ $actual ] = true;
			if ( ! isset( $destinos[ $actual ] ) ) {
				break;
			}
			$actual = $destinos[ $actual ];
		}

		if ( ! $bucle && count( $pasos ) < 2 ) {
			continue;
		}

		if ( $bucle ) {
			// A loop is reported once, from its smallest address.
			$orden    = array_map( 'strval', array_keys( $vistos ) );
			$miembros = array_slice( $orden, (int) array_search( (string) end( $pasos ), $orden, true ) );
			if ( isset( $apuntados[ $origen ] ) && $origen !== (string) min( $miembros ) ) {
				continue;
			}
		} elseif ( isset( $apuntados[ $origen ] ) ) {
			// Middle link of a longer chain: it is reported from the first origin.
			continue;
		}

		$cadenas[] = array(
			'origen' => $origen,
			'pasos'  => $pasos,
			'bucle'  => $bucle,
		);
	}

	return $cadenas;
}

/**
 * Redirect chains and loops among all the redirects of the site. Read only.
 *
 * @return array
 */
function klevai_lecturas_cadenas_redirecciones() {
	// Todas las de la web (klevAI, Yoast Premium y Redirection), cada cadena con la fuente de su primera regla.
	$guardadas = function_exists( 'klevai_redirecciones_todas' ) ? klevai_redirecciones_todas() : array();
	$cadenas   = klevai_lecturas_cadenas( $guardadas );
	foreach ( $cadenas as $i => $cadena ) {
		$cadenas[ $i ]['fuente'] = isset( $guardadas[ $cadena['origen'] ]['fuente'] ) ? $guardadas[ $cadena['origen'] ]['fuente'] : 'klevai';
	}

	return array(
		'total'   => count( $cadenas ),
		'cadenas' => array_slice( $cadenas, 0, 100 ),
	);
}
