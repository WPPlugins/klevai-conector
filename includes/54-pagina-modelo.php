<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// pagina.desde_modelo: a new page with the design of an existing one.
// Copies a page chosen as model (Elementor data and settings, template, Gutenberg blocks and the
// rest of its post meta), always as a DRAFT with a new title and slug, swaps the given texts
// (every "antes" must appear in the model) and sets the SEO fields. The model is never written.
// Undo moves the draft to the trash. The preview (previa) answers what would change without writing.
// PPC landings (Alejandra 4.1, ppc = true): noindex and out of the sitemap. A/B variants and the
// thank-you page are more calls of the same action (one per variant, «variante» = A, B…), for example
// in one /lote.
add_action( 'klevai_acciones', 'klevai_pagina_modelo_registrar' );
function klevai_pagina_modelo_registrar() {
	klevai_registrar_accion( 'pagina.desde_modelo', array(
		'campos'   => array(
			'modelo_id'       => array( 'tipo' => 'entero' ),
			'modelo_url'      => array( 'tipo' => 'texto', 'max' => 500 ),
			'titulo'          => array( 'tipo' => 'texto', 'obligatorio' => true, 'max' => 200 ),
			'slug'            => array( 'tipo' => 'texto', 'max' => 200 ),
			'cambios'         => array( 'tipo' => 'lista_objetos', 'max' => 60 ),
			'titulo_seo'      => array( 'tipo' => 'texto', 'max' => 120 ),
			'descripcion_seo' => array( 'tipo' => 'texto', 'max' => 320 ),
			'palabra_clave'   => array( 'tipo' => 'texto', 'max' => 100 ),
			'ppc'             => array( 'tipo' => 'booleano' ),
			'variante'        => array( 'tipo' => 'texto', 'max' => 20 ),
		),
		'aplicar'       => 'klevai_pagina_modelo_aplicar',
		'deshacer'      => 'klevai_pagina_modelo_deshacer',
		'previsualizar' => 'klevai_pagina_modelo_previsualizar',
	) );
}

// Meta keys that are never copied: edit locks, old slugs, the generated Elementor CSS, klevAI's own
// marks and the SEO fields of the model (its canonical would point to the model).
function klevai_pagina_modelo_meta_excluida( $clave ) {
	if ( in_array( $clave, array( '_edit_lock', '_edit_last', '_wp_old_slug', '_wp_old_date', '_elementor_css', '_elementor_data' ), true ) ) {
		return true;
	}
	foreach ( array( '_yoast_wpseo_', 'rank_math_', '_aioseo_', '_klevai' ) as $prefijo ) {
		if ( 0 === strpos( $clave, $prefijo ) ) {
			return true;
		}
	}
	return false;
}

// Replaces every pair in a string and counts the hits per pair.
function klevai_pagina_modelo_cambiar_texto( $texto, $pares, &$cuentas ) {
	foreach ( $pares as $i => $par ) {
		$veces = substr_count( $texto, $par[0] );
		if ( $veces > 0 ) {
			$cuentas[ $i ] += $veces;
			$texto          = str_replace( $par[0], $par[1], $texto );
		}
	}
	return $texto;
}

// Walks the decoded Elementor data and swaps texts in every string value.
function klevai_pagina_modelo_cambiar_elementor( $valor, $pares, &$cuentas ) {
	if ( is_string( $valor ) ) {
		return klevai_pagina_modelo_cambiar_texto( $valor, $pares, $cuentas );
	}
	if ( is_array( $valor ) ) {
		foreach ( $valor as $clave => $dentro ) {
			// Ids, widget types and the like are not texts: only settings and the nested elements change.
			if ( in_array( $clave, array( 'id', 'elType', 'widgetType' ), true ) ) {
				continue;
			}
			$valor[ $clave ] = klevai_pagina_modelo_cambiar_elementor( $dentro, $pares, $cuentas );
		}
	}
	return $valor;
}

// Everything the new page will be, without writing anything (used by the action and by the preview).
function klevai_pagina_modelo_preparar( $datos ) {
	if ( ! current_user_can( 'edit_pages' ) ) {
		return new WP_Error( 'klevai_modelo', __( 'You are not allowed to create page drafts.', 'klevai-conector' ), array( 'status' => 403 ) );
	}
	$modelo_id = isset( $datos['modelo_id'] ) ? absint( $datos['modelo_id'] ) : 0;
	if ( ! $modelo_id && ! empty( $datos['modelo_url'] ) ) {
		$modelo_id = absint( url_to_postid( $datos['modelo_url'] ) );
	}
	$modelo = $modelo_id ? get_post( $modelo_id ) : null;
	if ( ! $modelo instanceof WP_Post || 'page' !== $modelo->post_type || ! in_array( $modelo->post_status, array( 'publish', 'draft', 'private' ), true ) ) {
		return new WP_Error( 'klevai_modelo', __( 'The model page does not exist.', 'klevai-conector' ), array( 'status' => 404 ) );
	}
	$pares = array();
	foreach ( isset( $datos['cambios'] ) ? $datos['cambios'] : array() as $cambio ) {
		$antes   = isset( $cambio['antes'] ) ? (string) $cambio['antes'] : '';
		$despues = isset( $cambio['despues'] ) ? (string) $cambio['despues'] : '';
		if ( '' === $antes ) {
			return new WP_Error( 'klevai_modelo', __( 'Every change needs the text to replace.', 'klevai-conector' ), array( 'status' => 400 ) );
		}
		$pares[] = array( $antes, $despues );
	}
	$cuentas   = array_fill( 0, count( $pares ), 0 );
	$en_datos  = $cuentas;
	$contenido = klevai_pagina_modelo_cambiar_texto( (string) $modelo->post_content, $pares, $cuentas );
	$elementor = null;
	$crudo     = get_post_meta( $modelo->ID, '_elementor_data', true );
	if ( 'builder' === get_post_meta( $modelo->ID, '_elementor_edit_mode', true ) && is_string( $crudo ) && '' !== $crudo ) {
		$decodificado = json_decode( $crudo, true );
		if ( ! is_array( $decodificado ) ) {
			return new WP_Error( 'klevai_modelo', __( 'The Elementor data of the model cannot be read.', 'klevai-conector' ), array( 'status' => 400 ) );
		}
		$elementor = wp_json_encode( klevai_pagina_modelo_cambiar_elementor( $decodificado, $pares, $en_datos ) );
		// On an Elementor page what shows is _elementor_data: post_content is only a copy for search engines.
		$cuentas = $en_datos;
	}
	$detalle = array();
	$faltan  = array();
	foreach ( $pares as $i => $par ) {
		$detalle[] = array( 'antes' => $par[0], 'despues' => $par[1], 'veces' => $cuentas[ $i ] );
		if ( 0 === $cuentas[ $i ] ) {
			$faltan[] = $par[0];
		}
	}
	if ( $faltan ) {
		/* translators: %s: texts that were not found. */
		return new WP_Error( 'klevai_modelo_texto', sprintf( __( 'These texts do not appear in the model: %s', 'klevai-conector' ), implode( ' | ', $faltan ) ), array( 'status' => 400, 'faltan' => $faltan ) );
	}
	$titulo  = (string) $datos['titulo'];
	$slug    = sanitize_title( ! empty( $datos['slug'] ) ? $datos['slug'] : $titulo );
	$editor  = null !== $elementor ? 'elementor' : ( false !== strpos( $contenido, '<!-- wp:' ) ? 'bloques' : 'clasico' );
	$seo     = array();
	foreach ( array( 'titulo_seo' => 'titulo', 'descripcion_seo' => 'descripcion', 'palabra_clave' => 'palabra_clave' ) as $campo => $clave ) {
		if ( isset( $datos[ $campo ] ) && '' !== $datos[ $campo ] ) {
			$seo[ $clave ] = $datos[ $campo ];
		}
	}
	empty( $datos['ppc'] ) || $seo['noindex'] = true;
	return compact( 'modelo', 'contenido', 'elementor', 'detalle', 'titulo', 'slug', 'editor', 'seo' );
}

// Preview: the texts that would change (and how many times), the slug and the editor of the model.
function klevai_pagina_modelo_previsualizar( $datos ) {
	$p = klevai_pagina_modelo_preparar( $datos );
	if ( is_wp_error( $p ) ) {
		return $p;
	}
	$cambios = array( array( 'objeto' => 'post:nuevo', 'campo' => 'post_title', 'antes' => '', 'despues' => $p['titulo'] ) );
	foreach ( $p['detalle'] as $uno ) {
		$cambios[] = array( 'objeto' => 'post:nuevo', 'campo' => 'texto', 'antes' => $uno['antes'], 'despues' => $uno['despues'], 'veces' => $uno['veces'] );
	}
	/* translators: 1: slug, 2: editor (elementor, bloques or clasico) */
	$avisos = array( sprintf( __( 'Draft at /%1$s/ made with %2$s.', 'klevai-conector' ), $p['slug'], $p['editor'] ) );
	empty( $datos['ppc'] ) || $avisos[] = __( 'PPC landing: noindex and out of the sitemap.', 'klevai-conector' );
	return array(
		/* translators: 1: new page title, 2: model page title. */
		'resumen' => sprintf( __( 'Draft "%1$s" would be created from "%2$s".', 'klevai-conector' ), $p['titulo'], get_the_title( $p['modelo']->ID ) ),
		'cambios' => $cambios,
		'avisos'  => $avisos,
	);
}

// Action pagina.desde_modelo.
function klevai_pagina_modelo_aplicar( $datos ) {
	$p = klevai_pagina_modelo_preparar( $datos );
	if ( is_wp_error( $p ) ) { // phpcs:ignore Generic.ControlStructures
		return $p;
	}
	list( $modelo, $contenido, $elementor, $titulo, $slug, $seo ) = array( $p['modelo'], $p['contenido'], $p['elementor'], $p['titulo'], $p['slug'], $p['seo'] );
	$nueva    = array( 'post_type' => 'page', 'post_status' => 'draft', 'post_title' => $titulo, 'post_name' => $slug, 'post_content' => $contenido );
	$nueva   += array( 'post_excerpt' => $modelo->post_excerpt, 'post_parent' => (int) $modelo->post_parent, 'comment_status' => $modelo->comment_status );
	$nuevo_id = wp_insert_post( wp_slash( $nueva ), true );
	if ( is_wp_error( $nuevo_id ) || ! $nuevo_id ) {
		return new WP_Error( 'klevai_modelo', __( 'Could not create the draft page.', 'klevai-conector' ), array( 'status' => 500 ) );
	}
	$nuevo_id = (int) $nuevo_id;
	$metas = get_post_meta( $modelo->ID );
	foreach ( is_array( $metas ) ? $metas : array() as $clave => $valores ) {
		if ( klevai_pagina_modelo_meta_excluida( (string) $clave ) ) {
			continue;
		}
		foreach ( (array) $valores as $valor ) {
			add_post_meta( $nuevo_id, $clave, wp_slash( maybe_unserialize( $valor ) ) );
		}
	}
	foreach ( array( 'ppc' => '_klevai_ppc', 'variante' => '_klevai_variante' ) as $campo => $clave ) {
		empty( $datos[ $campo ] ) || update_post_meta( $nuevo_id, $clave, true === $datos[ $campo ] ? '1' : $datos[ $campo ] );
	}
	if ( null !== $elementor ) {
		update_post_meta( $nuevo_id, '_elementor_data', wp_slash( $elementor ) );
		klevai_pagina_modelo_css( $nuevo_id );
	}
	if ( $seo ) {
		$seo['post_id'] = $nuevo_id;
		$hecho          = klevai_seo_aplicar( $seo );
		if ( is_wp_error( $hecho ) ) {
			// Nothing half-finished is left: the draft goes to the trash and the model was never touched.
			wp_trash_post( $nuevo_id );
			return $hecho;
		}
	}
	$enlace = get_edit_post_link( $nuevo_id, 'raw' );
	return array(
		'objeto'  => 'post:' . $nuevo_id,
		/* translators: 1: new page title, 2: page ID, 3: model page title. */
		'resumen' => sprintf( __( 'Draft page "%1$s" (ID %2$d) created from "%3$s".', 'klevai-conector' ), $titulo, $nuevo_id, get_the_title( $modelo->ID ) ),
		'antes'   => array( 'modo' => 'creado', 'post_id' => $nuevo_id ),
		'id'      => $nuevo_id,
		'enlace'  => is_string( $enlace ) ? $enlace : '',
	);
}

// Builds the Elementor CSS file of the new page. If it fails it is noted and Elementor builds it
// the first time the page is opened.
function klevai_pagina_modelo_css( $post_id ) {
	if ( ! class_exists( '\Elementor\Core\Files\CSS\Post' ) ) {
		return;
	}
	try {
		\Elementor\Core\Files\CSS\Post::create( $post_id )->update();
	} catch ( \Throwable $e ) {
		update_option( 'klevai_ultimo_error', array( 'donde' => 'pagina_modelo_css', 'mensaje' => $e->getMessage(), 'fecha' => gmdate( 'c' ) ), false );
	}
}

// Undo: the draft goes to the trash (never deleted for good).
function klevai_pagina_modelo_deshacer( $antes, $datos ) {
	unset( $datos );
	$post_id = isset( $antes['post_id'] ) ? absint( $antes['post_id'] ) : 0;
	if ( ! $post_id ) {
		return false;
	}
	if ( ! current_user_can( 'delete_post', $post_id ) ) {
		return new WP_Error( 'klevai_modelo', __( 'You are not allowed to move this draft to the trash.', 'klevai-conector' ), array( 'status' => 403 ) );
	} elseif ( ! defined( 'EMPTY_TRASH_DAYS' ) || ! EMPTY_TRASH_DAYS ) {
		return new WP_Error( 'klevai_modelo', __( 'The trash is disabled, so the draft would be deleted permanently.', 'klevai-conector' ), array( 'status' => 400 ) );
	}
	return wp_trash_post( $post_id ) ? true : new WP_Error( 'klevai_modelo', __( 'Could not move the draft page to the trash.', 'klevai-conector' ), array( 'status' => 500 ) );
}

// PPC landings stay out of the WordPress sitemap (SEO plugins already leave noindex pages out of theirs).
add_filter( 'wp_sitemaps_posts_query_args', 'klevai_pagina_modelo_fuera_sitemap' );
function klevai_pagina_modelo_fuera_sitemap( $args ) {
	$args['meta_query']   = isset( $args['meta_query'] ) && is_array( $args['meta_query'] ) ? $args['meta_query'] : array(); // phpcs:ignore WordPress.DB.SlowDBQuery
	$args['meta_query'][] = array( 'key' => '_klevai_ppc', 'compare' => 'NOT EXISTS' );

	return $args;
}
