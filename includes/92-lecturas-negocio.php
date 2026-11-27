<?php
/**
 * Business readings (Alejandra 2.8), read only and WITHOUT personal data: WooCommerce orders and form
 * entries between two dates, as totals (per day, status, product, form and source). Never a name,
 * email, phone, address or the text of a message.
 *
 * @package klevai-conector
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'KLEVAI_LECTURAS_MAX', 2000 );

/**
 * Dates of the reading: desde and hasta as Y-m-d (default: the last 30 days), at most 366 days.
 *
 * @return array|WP_Error array( desde, hasta ).
 */
function klevai_lecturas_fechas( $request ) {
	$hasta = (string) $request->get_param( 'hasta' );
	$desde = (string) $request->get_param( 'desde' );
	$hasta = preg_match( '/^\d{4}-\d{2}-\d{2}$/', $hasta ) ? $hasta : gmdate( 'Y-m-d' );
	$desde = preg_match( '/^\d{4}-\d{2}-\d{2}$/', $desde ) ? $desde : gmdate( 'Y-m-d', strtotime( $hasta . ' -29 days' ) );
	$dias  = ( strtotime( $hasta ) - strtotime( $desde ) ) / DAY_IN_SECONDS;
	if ( $dias < 0 || $dias > 366 ) {
		return new WP_Error( 'klevai_fechas', __( 'Give desde and hasta (YYYY-MM-DD), at most one year apart.', 'klevai-conector' ), array( 'status' => 400 ) );
	}

	return array( $desde, $hasta );
}

function klevai_lecturas_sumar( &$mapa, $clave, $n = 1, $importe = 0.0 ) {
	$clave = '' === (string) $clave ? '(none)' : (string) $clave;
	if ( ! isset( $mapa[ $clave ] ) ) {
		$mapa[ $clave ] = array( 'numero' => 0, 'importe' => 0.0 );
	}
	$mapa[ $clave ]['numero']  += $n;
	$mapa[ $clave ]['importe'] += $importe;
}

/**
 * GET /pedidos?desde=&hasta=: number of orders and revenue per day, status, source and product.
 */
function klevai_lecturas_pedidos( $request ) {
	if ( ! function_exists( 'wc_get_orders' ) ) {
		return new WP_Error( 'woocommerce_inactivo', __( 'WooCommerce is not active on this site.', 'klevai-conector' ), array( 'status' => 409 ) );
	}
	$fechas = klevai_lecturas_fechas( $request );
	if ( is_wp_error( $fechas ) ) {
		return $fechas;
	}
	$salida = array( 'desde' => $fechas[0], 'hasta' => $fechas[1], 'pedidos' => 0, 'importe' => 0.0, 'moneda' => get_option( 'woocommerce_currency', '' ), 'por_dia' => array(), 'por_estado' => array(), 'por_origen' => array(), 'productos' => array(), 'truncado' => false );
	$pagina = 1;
	do {
		$pedidos = wc_get_orders( array( 'type' => 'shop_order', 'limit' => 200, 'paged' => $pagina, 'date_created' => $fechas[0] . '...' . $fechas[1], 'orderby' => 'date', 'order' => 'ASC' ) );
		foreach ( $pedidos as $pedido ) {
			$total = (float) $pedido->get_total();
			$fecha = $pedido->get_date_created();
			$salida['pedidos']++;
			$salida['importe'] += $total;
			klevai_lecturas_sumar( $salida['por_dia'], $fecha ? $fecha->date( 'Y-m-d' ) : '', 1, $total );
			klevai_lecturas_sumar( $salida['por_estado'], $pedido->get_status(), 1, $total );
			// Order attribution of WooCommerce (8.5+): where the sale came from, never who bought.
			$origen = trim( $pedido->get_meta( '_wc_order_attribution_source_type' ) . ' ' . $pedido->get_meta( '_wc_order_attribution_utm_source' ) );
			klevai_lecturas_sumar( $salida['por_origen'], $origen, 1, $total );
			foreach ( $pedido->get_items() as $linea ) {
				klevai_lecturas_sumar( $salida['productos'], $linea->get_name(), (int) $linea->get_quantity(), (float) $linea->get_total() );
			}
		}
		$pagina++;
		if ( $salida['pedidos'] >= KLEVAI_LECTURAS_MAX ) {
			$salida['truncado'] = true;
			break;
		}
	} while ( count( $pedidos ) === 200 );

	uasort( $salida['productos'], function ( $a, $b ) {
		return $b['importe'] <=> $a['importe'];
	} );
	$salida['productos'] = array_slice( $salida['productos'], 0, 50, true );
	$salida['importe']   = round( $salida['importe'], 2 );

	return $salida;
}

/**
 * GET /formularios-entradas?desde=&hasta=: entries saved by klevAI (any form plugin it listens to) per
 * day, form, page and campaign. Only counts.
 */
function klevai_lecturas_formularios( $request ) {
	$fechas = klevai_lecturas_fechas( $request );
	if ( is_wp_error( $fechas ) ) {
		return $fechas;
	}
	$ids    = get_posts( array( 'post_type' => 'klevai_contacto', 'post_status' => 'private', 'fields' => 'ids', 'numberposts' => KLEVAI_LECTURAS_MAX, 'date_query' => array( array( 'after' => $fechas[0] . ' 00:00:00', 'before' => $fechas[1] . ' 23:59:59', 'inclusive' => true ) ) ) );
	$salida = array( 'desde' => $fechas[0], 'hasta' => $fechas[1], 'entradas' => count( $ids ), 'por_dia' => array(), 'por_formulario' => array(), 'por_pagina' => array(), 'por_campana' => array(), 'truncado' => count( $ids ) >= KLEVAI_LECTURAS_MAX );
	foreach ( $ids as $id ) {
		klevai_lecturas_sumar( $salida['por_dia'], get_the_date( 'Y-m-d', $id ) );
		klevai_lecturas_sumar( $salida['por_formulario'], get_the_title( $id ) . ' (' . get_post_meta( $id, '_klevai_origen', true ) . ')' );
		klevai_lecturas_sumar( $salida['por_pagina'], (string) wp_parse_url( (string) get_post_meta( $id, '_klevai_pagina', true ), PHP_URL_PATH ) );
		$utm = json_decode( (string) get_post_meta( $id, '_klevai_utm', true ), true );
		klevai_lecturas_sumar( $salida['por_campana'], is_array( $utm ) ? trim( ( isset( $utm['utm_source'] ) ? $utm['utm_source'] : '' ) . ' / ' . ( isset( $utm['utm_campaign'] ) ? $utm['utm_campaign'] : '' ), ' /' ) : '' );
	}
	foreach ( array( 'por_dia', 'por_formulario', 'por_pagina', 'por_campana' ) as $clave ) {
		$salida[ $clave ] = array_map( function ( $x ) {
			return $x['numero'];
		}, $salida[ $clave ] );
	}

	return $salida;
}

add_action( 'rest_api_init', function () {
	foreach ( array( '/pedidos' => 'klevai_lecturas_pedidos', '/formularios-entradas' => 'klevai_lecturas_formularios' ) as $ruta => $funcion ) {
		register_rest_route( 'klevai/v1', $ruta, array(
			'methods'             => 'GET',
			'callback'            => $funcion,
			'permission_callback' => 'klevai_puede_gestionar',
			'args'                => array(
				'desde' => array( 'default' => '', 'sanitize_callback' => 'sanitize_text_field' ),
				'hasta' => array( 'default' => '', 'sanitize_callback' => 'sanitize_text_field' ),
			),
		) );
	}
} );
