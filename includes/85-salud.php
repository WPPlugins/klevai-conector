<?php
/**
 * Read-only SEO health report that klevAI can read.
 *
 * @package klevai-conector
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Registers the read-only /salud route.
 */
function klevai_salud_registrar_ruta() {
	register_rest_route(
		'klevai/v1',
		'/salud',
		array(
			'methods'             => 'GET',
			'callback'            => 'klevai_salud_leer',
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
				'detalle'    => array(
					'default'           => '',
					'sanitize_callback' => 'sanitize_key',
				),
			),
		)
	);
}

/**
 * Builds the health report.
 *
 * @param WP_REST_Request $request Request.
 * @return WP_REST_Response
 */
function klevai_salud_leer( $request ) {
	$pagina = (int) $request->get_param( 'pagina' );
	if ( $pagina < 1 ) {
		$pagina = 1;
	}

	$por_pagina = (int) $request->get_param( 'por_pagina' );
	$por_pagina = min( 100, max( 1, $por_pagina ) );

	$detalle = (string) $request->get_param( 'detalle' );

	$consulta = klevai_salud_consulta_contenidos( $pagina, $por_pagina );

	$respuesta = array(
		'pagina'           => $pagina,
		'por_pagina'       => $por_pagina,
		'sitio'            => klevai_salud_sitio(),
		'plugins'          => klevai_salud_plugins(),
		'sitemap'          => klevai_salud_sitemap(),
		'analytics_id'     => klevai_analytics_id_guardado(),
		'sin_seo'          => klevai_salud_sin_seo( $consulta ),
		'imagenes_sin_alt' => klevai_salud_imagenes_sin_alt( $pagina, $por_pagina ),
		'enlaces_rotos'    => klevai_salud_enlaces_rotos( $consulta ),
	);

	if ( 'seo' === $detalle ) {
		$respuesta['paginas_seo'] = klevai_salud_detalle_seo( $consulta );
	}

	return rest_ensure_response( $respuesta );
}

/**
 * General information about the site.
 *
 * @return array
 */
function klevai_salud_sitio() {
	$tema = wp_get_theme();

	return array(
		'wordpress'       => get_bloginfo( 'version' ),
		'php'             => PHP_VERSION,
		'idioma'          => get_bloginfo( 'language' ),
		'tema'            => array(
			'nombre'  => (string) $tema->get( 'Name' ),
			'version' => (string) $tema->get( 'Version' ),
		),
		'multisitio'      => is_multisite(),
		'contrasenas_app' => wp_is_application_passwords_available(),
		'plugin_seo'      => klevai_plugin_seo(),
	);
}

/**
 * Active plugins with their version and available update. Read only.
 *
 * @return array
 */
function klevai_salud_plugins() {
	if ( ! function_exists( 'get_plugins' ) ) {
		require_once ABSPATH . 'wp-admin/includes/plugin.php';
	}

	$activos = (array) get_option( 'active_plugins', array() );
	if ( is_multisite() ) {
		$de_red  = array_keys( (array) get_site_option( 'active_sitewide_plugins', array() ) );
		$activos = array_merge( $activos, $de_red );
	}
	$activos = array_values( array_unique( $activos ) );

	$todos           = get_plugins();
	$actualizaciones = get_site_transient( 'update_plugins' );
	$disponibles     = array();
	if ( is_object( $actualizaciones ) && isset( $actualizaciones->response ) && is_array( $actualizaciones->response ) ) {
		$disponibles = $actualizaciones->response;
	}

	$lista = array();
	foreach ( $activos as $archivo ) {
		$info  = isset( $todos[ $archivo ] ) ? $todos[ $archivo ] : array();
		$nueva = '';
		if ( isset( $disponibles[ $archivo ] ) && isset( $disponibles[ $archivo ]->new_version ) ) {
			$nueva = (string) $disponibles[ $archivo ]->new_version;
		}

		$lista[] = array(
			'archivo'       => (string) $archivo,
			'nombre'        => isset( $info['Name'] ) ? (string) $info['Name'] : (string) $archivo,
			'version'       => isset( $info['Version'] ) ? (string) $info['Version'] : '',
			'actualizacion' => $nueva,
		);
	}

	return $lista;
}

/**
 * Sitemap URL, using the dedicated helper when it exists.
 *
 * @return string
 */
function klevai_salud_sitemap() {
	if ( function_exists( 'klevai_sitemap_url' ) ) {
		return klevai_sitemap_url();
	}
	if ( function_exists( 'get_sitemap_url' ) ) {
		return get_sitemap_url( 'index' );
	}

	return '';
}

/**
 * Paginated query of published posts and pages.
 *
 * @param int $pagina     Page number.
 * @param int $por_pagina Items per page.
 * @return WP_Query
 */
function klevai_salud_consulta_contenidos( $pagina, $por_pagina ) {
	return new WP_Query(
		array(
			'post_type'              => array( 'post', 'page' ),
			'post_status'            => 'publish',
			'posts_per_page'         => $por_pagina,
			'paged'                  => $pagina,
			'fields'                 => 'ids',
			'no_found_rows'          => false,
			'orderby'                => 'date',
			'order'                  => 'DESC',
			'ignore_sticky_posts'    => true,
			'update_post_term_cache' => false,
		)
	);
}

/**
 * Posts and pages missing a Google title or description.
 *
 * @param WP_Query $consulta Query of posts and pages.
 * @return array
 */
function klevai_salud_sin_seo( $consulta ) {
	$plugin    = klevai_plugin_seo();
	$elementos = array();

	foreach ( $consulta->posts as $post_id ) {
		$post_id = (int) $post_id;
		$falta   = klevai_salud_falta_seo( $post_id, $plugin );
		if ( $falta ) {
			$elementos[] = array(
				'id'     => $post_id,
				'titulo' => get_the_title( $post_id ),
				'url'    => get_permalink( $post_id ),
				'falta'  => $falta,
			);
		}
	}

	return array(
		'total'     => (int) $consulta->found_posts,
		'elementos' => $elementos,
	);
}

/**
 * Reads the SEO title and description with the keys of the active plugin.
 *
 * @param int    $post_id Post ID.
 * @param string $plugin  Active SEO plugin.
 * @return array List of missing fields.
 */
function klevai_salud_falta_seo( $post_id, $plugin ) {
	if ( 'aioseo' === $plugin && ! class_exists( 'AIOSEO\Plugin\Common\Models\Post' ) ) {
		return array();
	}

	$seo = klevai_salud_leer_seo( $post_id, $plugin );
	$falta = array();

	if ( '' === trim( $seo['titulo'] ) ) {
		$falta[] = 'titulo';
	}
	if ( '' === trim( $seo['descripcion'] ) ) {
		$falta[] = 'descripcion';
	}

	return $falta;
}

/**
 * Reads the SEO title and description using the active plugin keys.
 *
 * @param int    $post_id Post ID.
 * @param string $plugin  Active SEO plugin.
 * @return array SEO title and description.
 */
function klevai_salud_leer_seo( $post_id, $plugin ) {
	$titulo      = '';
	$descripcion = '';

	if ( 'yoast' === $plugin ) {
		$titulo      = get_post_meta( $post_id, '_yoast_wpseo_title', true );
		$descripcion = get_post_meta( $post_id, '_yoast_wpseo_metadesc', true );
	} elseif ( 'rankmath' === $plugin ) {
		$titulo      = get_post_meta( $post_id, 'rank_math_title', true );
		$descripcion = get_post_meta( $post_id, 'rank_math_description', true );
	} elseif ( 'seopress' === $plugin ) {
		$titulo      = get_post_meta( $post_id, '_seopress_titles_title', true );
		$descripcion = get_post_meta( $post_id, '_seopress_titles_desc', true );
	} elseif ( 'aioseo' === $plugin ) {
		if ( ! class_exists( 'AIOSEO\Plugin\Common\Models\Post' ) ) {
			return array(
				'titulo'      => '',
				'descripcion' => '',
			);
		}
		$modelo = \AIOSEO\Plugin\Common\Models\Post::getPost( $post_id );
		if ( ! empty( $modelo ) ) {
			$titulo      = isset( $modelo->title ) ? $modelo->title : '';
			$descripcion = isset( $modelo->description ) ? $modelo->description : '';
		}
	} else {
		$datos = get_post_meta( $post_id, '_klevai_seo', true );
		if ( ! is_array( $datos ) ) {
			$datos = array();
		}
		$titulo      = isset( $datos['titulo'] ) ? $datos['titulo'] : '';
		$descripcion = isset( $datos['descripcion'] ) ? $datos['descripcion'] : '';
	}

	return array(
		'titulo'      => (string) $titulo,
		'descripcion' => (string) $descripcion,
	);
}

/**
 * SEO details for each content item in the paginated query.
 *
 * @param WP_Query $consulta Paginated query of posts and pages.
 * @return array
 */
function klevai_salud_detalle_seo( $consulta ) {
	$plugin    = klevai_plugin_seo();
	$elementos = array();

	foreach ( $consulta->posts as $post_id ) {
		$post_id   = (int) $post_id;
		$contenido = get_post_field( 'post_content', $post_id );
		$contenido = is_string( $contenido ) ? $contenido : '';

		$seo = klevai_salud_leer_seo( $post_id, $plugin );

		$contenido_limpio = wp_strip_all_tags( $contenido );
		$palabras         = str_word_count( $contenido_limpio );

		$tiene_h1 = ( preg_match( '/<h1[\s>]/i', $contenido ) === 1 );
		if ( ! $tiene_h1 && function_exists( 'has_blocks' ) && has_blocks( $post_id ) ) {
			$bloques = parse_blocks( $contenido );
			foreach ( $bloques as $bloque ) {
				if ( isset( $bloque['blockName'], $bloque['attrs']['level'] ) && 'core/heading' === $bloque['blockName'] && 1 === (int) $bloque['attrs']['level'] ) {
					$tiene_h1 = true;
					break;
				}
			}
		}

		$elementos[] = array(
			'id'              => $post_id,
			'tipo'            => (string) get_post_type( $post_id ),
			'url'             => (string) get_permalink( $post_id ),
			'titulo_post'     => (string) get_the_title( $post_id ),
			'titulo_seo'      => $seo['titulo'],
			'descripcion_seo' => $seo['descripcion'],
			'palabras'        => $palabras,
			'tiene_h1'        => $tiene_h1,
			'resumen'         => (string) wp_trim_words( $contenido_limpio, 40, '' ),
		);
	}

	return array(
		'total'     => (int) $consulta->found_posts,
		'elementos' => $elementos,
	);
}

/**
 * Image attachments without alternative text. Read only.
 *
 * @param int $pagina     Page number.
 * @param int $por_pagina Items per page.
 * @return array
 */
function klevai_salud_imagenes_sin_alt( $pagina, $por_pagina ) {
	$consulta = new WP_Query(
		array(
			'post_type'      => 'attachment',
			'post_status'    => 'inherit',
			'post_mime_type' => 'image',
			'posts_per_page' => $por_pagina,
			'paged'          => $pagina,
			'fields'         => 'ids',
			'no_found_rows'  => false,
			'meta_query'     => array( // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- Admin-only report, paginated.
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
			),
		)
	);

	$elementos = array();
	foreach ( $consulta->posts as $adjunto_id ) {
		$adjunto_id  = (int) $adjunto_id;
		$elementos[] = array(
			'id'  => $adjunto_id,
			'url' => (string) wp_get_attachment_url( $adjunto_id ),
		);
	}

	return array(
		'total'     => (int) $consulta->found_posts,
		'elementos' => $elementos,
	);
}

/**
 * Internal links of the current page of posts that point to nothing.
 * No HTTP requests are made.
 *
 * @param WP_Query $consulta Query of posts and pages.
 * @return array
 */
function klevai_salud_enlaces_rotos( $consulta ) {
	$host    = wp_parse_url( home_url(), PHP_URL_HOST );
	$host    = is_string( $host ) ? strtolower( $host ) : '';
	$portada = untrailingslashit( home_url() );

	$rotos = array();
	foreach ( $consulta->posts as $post_id ) {
		$post_id   = (int) $post_id;
		$contenido = get_post_field( 'post_content', $post_id );
		if ( ! is_string( $contenido ) || '' === $contenido ) {
			continue;
		}
		if ( ! preg_match_all( '/<a\b[^>]*\bhref=("|\')([^"\']+)\1/i', $contenido, $coincidencias ) ) {
			continue;
		}

		foreach ( $coincidencias[2] as $enlace ) {
			$enlace = trim( html_entity_decode( $enlace, ENT_QUOTES, 'UTF-8' ) );
			if ( '' === $enlace || '#' === $enlace[0] ) {
				continue;
			}
			if ( 0 === strpos( $enlace, 'mailto:' ) || 0 === strpos( $enlace, 'tel:' ) ) {
				continue;
			}

			$absoluto = $enlace;
			if ( 0 === strpos( $enlace, '/' ) ) {
				$absoluto = home_url( $enlace );
			}

			$partes = wp_parse_url( $absoluto );
			if ( empty( $partes['host'] ) || strtolower( $partes['host'] ) !== $host ) {
				continue;
			}

			$ruta = isset( $partes['path'] ) ? $partes['path'] : '';
			if ( '' === $ruta || '/' === $ruta ) {
				continue;
			}
			if ( untrailingslashit( $absoluto ) === $portada ) {
				continue;
			}
			if ( false !== strpos( $ruta, '/wp-content/uploads/' ) ) {
				continue;
			}
			if ( false !== strpos( $ruta, '/category/' ) || false !== strpos( $ruta, '/tag/' ) || false !== strpos( $ruta, '/author/' ) ) {
				continue;
			}
			if ( 0 === url_to_postid( $absoluto ) ) {
				$rotos[] = array(
					'post_id' => $post_id,
					'enlace'  => esc_url_raw( $absoluto ),
				);
			}
		}
	}

	return $rotos;
}

add_action( 'rest_api_init', 'klevai_salud_registrar_ruta' );
