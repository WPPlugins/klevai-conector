<?php
/**
 * Menus (Alejandra 3.8): read the menus with their places and items, add an item (a page, post or
 * category of the site, or an address), change its text, address, parent or order, and hide it. Hiding
 * leaves the item as a draft (menus only show published items): nothing is deleted. Preview and safe undo.
 *
 * @package klevai-conector
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** The fields of a menu item that klevAI can change, as wp_update_nav_menu_item() wants them. */
function klevai_menu_foto( $item ) {
	return array(
		'menu-item-title'     => (string) $item->title,
		'menu-item-url'       => (string) $item->url,
		'menu-item-parent-id' => (int) $item->menu_item_parent,
		'menu-item-position'  => (int) $item->menu_order,
		'menu-item-status'    => (string) $item->post_status,
	);
}

function klevai_menu_item( $item_id ) {
	$post = get_post( absint( $item_id ) );
	if ( ! $post || 'nav_menu_item' !== $post->post_type ) {
		return new WP_Error( 'menu_no_esta', __( 'The menu item was not found.', 'klevai-conector' ), array( 'status' => 404 ) );
	}
	$item  = wp_setup_nav_menu_item( $post );
	$menus = wp_get_object_terms( $post->ID, 'nav_menu', array( 'fields' => 'ids' ) );

	return array( $item, is_array( $menus ) && $menus ? (int) $menus[0] : 0 );
}

/**
 * Menu of a call: by id or by its place in the theme (ubicacion).
 */
function klevai_menu_id( $datos ) {
	if ( ! empty( $datos['menu_id'] ) ) {
		$menu = wp_get_nav_menu_object( absint( $datos['menu_id'] ) );
	} else {
		$lugares = get_nav_menu_locations();
		$menu    = ! empty( $datos['ubicacion'] ) && isset( $lugares[ $datos['ubicacion'] ] ) ? wp_get_nav_menu_object( $lugares[ $datos['ubicacion'] ] ) : null;
	}

	return $menu ? (int) $menu->term_id : new WP_Error( 'menu_no_esta', __( 'The menu was not found.', 'klevai-conector' ), array( 'status' => 404 ) );
}

/**
 * What would be written, without writing: array( menu_id, item_id (0 = new), antes, despues ).
 */
function klevai_menu_preparar( $datos ) {
	if ( ! current_user_can( 'edit_theme_options' ) ) {
		return new WP_Error( 'klevai_permiso', __( 'You are not allowed to edit menus.', 'klevai-conector' ), array( 'status' => 403 ) );
	}
	$antes = null;
	if ( ! empty( $datos['item_id'] ) ) {
		$cargado = klevai_menu_item( $datos['item_id'] );
		if ( is_wp_error( $cargado ) ) {
			return $cargado;
		}
		list( $item, $menu_id ) = $cargado;
		$antes                  = klevai_menu_foto( $item );
	} else {
		$menu_id = klevai_menu_id( $datos );
		if ( is_wp_error( $menu_id ) ) {
			return $menu_id;
		}
	}
	$despues = $antes ? $antes : array( 'menu-item-title' => '', 'menu-item-url' => '', 'menu-item-parent-id' => 0, 'menu-item-position' => 0, 'menu-item-status' => 'publish' );
	if ( ! empty( $datos['ocultar'] ) ) {
		$despues['menu-item-status'] = 'draft';
	} elseif ( null !== $antes ) {
		$despues['menu-item-status'] = 'publish';
	}
	if ( isset( $datos['titulo'] ) && '' !== $datos['titulo'] ) {
		$despues['menu-item-title'] = $datos['titulo'];
	}
	if ( ! empty( $datos['post_id'] ) ) {
		$destino = get_post( absint( $datos['post_id'] ) );
		if ( ! $destino || 'publish' !== $destino->post_status ) {
			return new WP_Error( 'klevai_post', __( 'The page to link is not published.', 'klevai-conector' ), array( 'status' => 404 ) );
		}
		$despues['menu-item-object-id'] = (int) $destino->ID;
		$despues['menu-item-object']    = $destino->post_type;
		$despues['menu-item-type']      = 'post_type';
		$despues['menu-item-url']       = (string) get_permalink( $destino );
		if ( '' === $despues['menu-item-title'] ) {
			$despues['menu-item-title'] = get_the_title( $destino );
		}
	} elseif ( ! empty( $datos['url'] ) ) {
		$despues['menu-item-url']  = $datos['url'];
		$despues['menu-item-type'] = 'custom';
	}
	foreach ( array( 'padre_id' => 'menu-item-parent-id', 'posicion' => 'menu-item-position' ) as $campo => $clave ) {
		if ( isset( $datos[ $campo ] ) ) {
			$despues[ $clave ] = absint( $datos[ $campo ] );
		}
	}
	if ( null === $antes && ( '' === $despues['menu-item-title'] || '' === $despues['menu-item-url'] ) ) {
		return new WP_Error( 'klevai_dato', __( 'A new menu item needs a title and a page (post_id) or an address (url).', 'klevai-conector' ), array( 'status' => 400 ) );
	}

	return array( 'menu_id' => $menu_id, 'item_id' => ! empty( $datos['item_id'] ) ? absint( $datos['item_id'] ) : 0, 'antes' => $antes, 'despues' => $despues );
}

function klevai_menu_aplicar( $datos ) {
	$p = klevai_menu_preparar( $datos );
	if ( is_wp_error( $p ) ) {
		return $p;
	}
	if ( $p['antes'] === $p['despues'] ) {
		return array( 'sin_cambios' => true, 'resumen' => __( 'The menu item is already like that.', 'klevai-conector' ) );
	}
	$id = wp_update_nav_menu_item( $p['menu_id'], $p['item_id'], $p['despues'] );
	if ( is_wp_error( $id ) || ! $id ) {
		return new WP_Error( 'klevai_menu', __( 'Could not save the menu item.', 'klevai-conector' ), array( 'status' => 500 ) );
	}
	$cargado = klevai_menu_item( $id );

	return array(
		'objeto'  => 'menu:' . $p['menu_id'] . ':' . $id,
		/* translators: %s: menu item title */
		'resumen' => sprintf( __( 'Menu item "%s" saved', 'klevai-conector' ), $p['despues']['menu-item-title'] ),
		'antes'   => array( 'menu_id' => $p['menu_id'], 'item_id' => (int) $id, 'item' => $p['antes'] ),
		'despues' => is_wp_error( $cargado ) ? array() : array( 'item' => klevai_menu_foto( $cargado[0] ) ),
		'id'      => (int) $id,
	);
}

/**
 * Undo: a new item is hidden (draft), a changed one gets its fields back; never if somebody changed it after.
 */
function klevai_menu_deshacer( $antes, $datos, $despues = array() ) {
	unset( $datos );
	$cargado = klevai_menu_item( isset( $antes['item_id'] ) ? $antes['item_id'] : 0 );
	if ( is_wp_error( $cargado ) ) {
		return $cargado;
	}
	if ( isset( $despues['item'] ) && wp_json_encode( klevai_menu_foto( $cargado[0] ) ) !== wp_json_encode( $despues['item'] ) ) {
		return klevai_error_cambiado_despues( array( 'menu:' . $antes['item_id'] ) );
	}
	$volver = null === $antes['item'] ? array_merge( klevai_menu_foto( $cargado[0] ), array( 'menu-item-status' => 'draft' ) ) : $antes['item'];

	return wp_update_nav_menu_item( $antes['menu_id'], $antes['item_id'], $volver ) ? true : false;
}

function klevai_menu_previsualizar( $datos ) {
	$p = klevai_menu_preparar( $datos );
	if ( is_wp_error( $p ) ) {
		return $p;
	}
	$cambios = array();
	foreach ( $p['despues'] as $clave => $valor ) {
		$viejo = $p['antes'] && isset( $p['antes'][ $clave ] ) ? $p['antes'][ $clave ] : '';
		if ( (string) $viejo !== (string) $valor ) {
			$cambios[] = array( 'objeto' => 'menu:' . $p['menu_id'] . ':' . ( $p['item_id'] ? $p['item_id'] : 'nuevo' ), 'campo' => $clave, 'antes' => $viejo, 'despues' => $valor );
		}
	}

	return array( 'resumen' => 'menu:' . $p['menu_id'], 'cambios' => $cambios, 'avisos' => array() );
}

add_action( 'klevai_acciones', 'klevai_menu_registrar' );
function klevai_menu_registrar() {
	klevai_registrar_accion( 'menu.elemento', array(
		'campos'        => array(
			'menu_id'   => array( 'tipo' => 'entero' ),
			'ubicacion' => array( 'tipo' => 'texto', 'max' => 60 ),
			'item_id'   => array( 'tipo' => 'entero' ),
			'titulo'    => array( 'tipo' => 'texto', 'max' => 120 ),
			'post_id'   => array( 'tipo' => 'entero' ),
			'url'       => array( 'tipo' => 'url' ),
			'padre_id'  => array( 'tipo' => 'entero' ),
			'posicion'  => array( 'tipo' => 'entero' ),
			'ocultar'   => array( 'tipo' => 'booleano' ),
		),
		'aplicar'       => 'klevai_menu_aplicar',
		'deshacer'      => 'klevai_menu_deshacer',
		'previsualizar' => 'klevai_menu_previsualizar',
	) );
}

/**
 * GET /menus: every menu with its places in the theme and its published items.
 */
function klevai_menus_leer() {
	$lugares = array_flip( array_filter( (array) get_nav_menu_locations() ) );
	$salida  = array();
	foreach ( wp_get_nav_menus() as $menu ) {
		$items = array();
		foreach ( (array) wp_get_nav_menu_items( $menu->term_id ) as $i ) {
			$items[] = array( 'id' => (int) $i->ID, 'titulo' => $i->title, 'url' => $i->url, 'padre_id' => (int) $i->menu_item_parent, 'posicion' => (int) $i->menu_order );
		}
		$salida[] = array( 'id' => (int) $menu->term_id, 'nombre' => $menu->name, 'ubicacion' => isset( $lugares[ $menu->term_id ] ) ? $lugares[ $menu->term_id ] : '', 'elementos' => $items );
	}

	return array( 'menus' => $salida );
}

add_action( 'rest_api_init', function () {
	register_rest_route( 'klevai/v1', '/menus', array(
		'methods'             => 'GET',
		'callback'            => 'klevai_menus_leer',
		'permission_callback' => 'klevai_puede_gestionar',
	) );
} );
