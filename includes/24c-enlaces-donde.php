<?php
/**
 * GET /enlaces-donde?url=…&pagina=1 (Alejandra 3.4): qué contenidos (también de Elementor) y menús enlazan a
 * una dirección, paginado, para preparar el lote de enlaces.destino. Solo lectura.
 *
 * @package klevai-conector
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * GET /enlaces-donde?url=…&pagina=1: contenidos (también de Elementor) y menús que enlazan a esa dirección.
 */
function klevai_rest_enlaces_donde( $request ) {
	$url = esc_url_raw( (string) $request->get_param( 'url' ) );
	if ( ! preg_match( '#^https?://#i', $url ) ) {
		return new WP_Error( 'klevai_dato', __( 'A valid URL is required.', 'klevai-conector' ), array( 'status' => 400 ) );
	}
	$ruta   = (string) wp_parse_url( $url, PHP_URL_PATH );
	$pagina = max( 1, absint( $request->get_param( 'pagina' ) ) );
	$tipos  = array_diff( array_values( get_post_types( array( 'public' => true ) ) ), array( 'attachment' ) );
	$q      = new WP_Query( array(
		'post_type'      => array_merge( $tipos, array( 'elementor_library' ) ),
		'post_status'    => array( 'publish', 'draft', 'pending', 'future', 'private' ),
		's'              => untrailingslashit( $url ),
		'posts_per_page' => 50,
		'paged'          => $pagina,
		'fields'         => 'ids',
		'no_found_rows'  => false,
	) );
	$elementor = new WP_Query( array(
		'post_type'      => 'any',
		'posts_per_page' => 50,
		'paged'          => $pagina,
		'fields'         => 'ids',
		'meta_query'     => array( array( 'key' => '_elementor_data', 'value' => str_replace( '/', '\/', untrailingslashit( '' !== $ruta ? $ruta : $url ) ), 'compare' => 'LIKE' ) ),
	) );
	$menus = get_posts( array( 'post_type' => 'nav_menu_item', 'numberposts' => 100, 'fields' => 'ids', 'meta_query' => array( array( 'key' => '_menu_item_url', 'value' => klevai_enlaces_variantes( $url ), 'compare' => 'IN' ) ) ) );

	return array(
		'url'          => $url,
		'pagina'       => $pagina,
		'post_ids'     => array_values( array_unique( array_merge( array_map( 'intval', $q->posts ), array_map( 'intval', $elementor->posts ) ) ) ),
		'menu_items'   => array_map( 'intval', $menus ),
		'hay_mas'      => $pagina < max( (int) $q->max_num_pages, (int) $elementor->max_num_pages ),
	);
}

add_action( 'rest_api_init', 'klevai_enlaces_destino_rest' );
function klevai_enlaces_destino_rest() {
	register_rest_route( 'klevai/v1', '/enlaces-donde', array(
		'methods'             => 'GET',
		'callback'            => 'klevai_rest_enlaces_donde',
		'permission_callback' => 'klevai_puede_gestionar',
	) );
}
