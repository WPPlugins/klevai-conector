<?php
/**
 * Read-only content inventory that klevAI reads page by page.
 *
 * @package klevai-conector
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Registers the read-only /inventario route.
 */
function klevai_inventario_registrar_ruta() {
	register_rest_route(
		'klevai/v1',
		'/inventario',
		array(
			'methods'             => 'GET',
			'callback'            => 'klevai_inventario_leer',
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
				'tipo'       => array(
					'default'           => 'post',
					'sanitize_callback' => 'sanitize_key',
				),
				'desde'      => array(
					'default'           => '',
					'sanitize_callback' => 'sanitize_text_field',
				),
			),
		)
	);
}

/**
 * Builds one page of the inventory: only published posts (or pages), newest first.
 * `desde` (YYYY-MM-DD) keeps only items modified on or after that day, so klevAI can
 * ask for what changed instead of the whole site each time.
 *
 * @param WP_REST_Request $request Request.
 * @return array
 */
function klevai_inventario_leer( $request ) {
	$pagina = max( 1, (int) $request->get_param( 'pagina' ) );
	$por    = min( 100, max( 1, (int) $request->get_param( 'por_pagina' ) ) );
	$tipo   = 'page' === (string) $request->get_param( 'tipo' ) ? 'page' : 'post';
	$desde  = (string) $request->get_param( 'desde' );

	$args = array(
		'post_type'              => $tipo,
		'post_status'            => 'publish',
		'posts_per_page'         => $por,
		'paged'                  => $pagina,
		'fields'                 => 'ids',
		'orderby'                => 'ID',
		'order'                  => 'DESC',
		'ignore_sticky_posts'    => true,
		'update_post_meta_cache' => false,
		'update_post_term_cache' => false,
	);

	if ( 1 === preg_match( '/^\d{4}-\d{2}-\d{2}$/', $desde ) ) {
		$args['date_query'] = array(
			array(
				'column'    => 'post_modified_gmt',
				'after'     => $desde . ' 00:00:00',
				'inclusive' => true,
			),
		);
	}

	$consulta  = new WP_Query( $args );
	$elementos = array();

	foreach ( $consulta->posts as $id ) {
		$id        = (int) $id;
		$contenido = get_post_field( 'post_content', $id );
		$limpio    = wp_strip_all_tags( is_string( $contenido ) ? $contenido : '' );

		$elementos[] = array(
			'id'         => $id,
			'url'        => (string) get_permalink( $id ),
			'titulo'     => (string) get_the_title( $id ),
			'publicado'  => (string) get_post_time( 'Y-m-d', true, $id ),
			'modificado' => (string) get_post_modified_time( 'Y-m-d', true, $id ),
			'palabras'   => str_word_count( $limpio ),
		);
	}

	return array(
		'total'      => (int) $consulta->found_posts,
		'paginas'    => (int) $consulta->max_num_pages,
		'pagina'     => $pagina,
		'elementos'  => $elementos,
	);
}

add_action( 'rest_api_init', 'klevai_inventario_registrar_ruta' );
