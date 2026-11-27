<?php
/**
 * Product data for Google Merchant Center (Alejandra 4.3): GTIN, MPN, brand and condition of a
 * WooCommerce product, written where the feed plugin of the site reads them: Google for WooCommerce
 * (Google Listings & Ads) or Product Feed PRO (AdTribes). The GTIN also goes to WooCommerce's own
 * field (9.2+). Preview and safe undo.
 *
 * @package klevai-conector
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** Feed plugin of the site and the meta keys it reads. */
function klevai_merchant_plugin() {
	if ( defined( 'WC_GLA_VERSION' ) ) {
		return array( 'google-for-woocommerce', array( 'gtin' => '_wc_gla_gtin', 'mpn' => '_wc_gla_mpn', 'marca' => '_wc_gla_brand', 'estado' => '_wc_gla_condition' ) );
	}
	if ( defined( 'WOOCOMMERCESEA_PLUGIN_VERSION' ) ) {
		return array( 'product-feed-pro', array( 'gtin' => '_woosea_gtin', 'mpn' => '_woosea_mpn', 'marca' => '_woosea_brand', 'estado' => '_woosea_condition' ) );
	}

	return array( '', array() );
}

function klevai_merchant_preparar( $datos ) {
	$post = get_post( absint( $datos['producto_id'] ) );
	if ( ! $post || 'product' !== $post->post_type ) {
		return new WP_Error( 'producto_no_esta', __( 'The product was not found.', 'klevai-conector' ), array( 'status' => 404 ) );
	}
	if ( ! current_user_can( 'edit_post', $post->ID ) ) {
		return new WP_Error( 'klevai_permiso', __( 'You are not allowed to edit this product.', 'klevai-conector' ), array( 'status' => 403 ) );
	}
	if ( isset( $datos['gtin'] ) && '' !== $datos['gtin'] && ! preg_match( '/^\d{8}$|^\d{12,14}$/', $datos['gtin'] ) ) {
		return new WP_Error( 'klevai_dato', __( 'The GTIN must have 8, 12, 13 or 14 digits.', 'klevai-conector' ), array( 'status' => 400 ) );
	}
	list( $plugin, $claves ) = klevai_merchant_plugin();
	$avisos                  = array();
	if ( '' === $plugin ) {
		$avisos[] = __( 'No feed plugin found (Google for WooCommerce or Product Feed PRO): only the GTIN of WooCommerce is saved.', 'klevai-conector' );
	}
	if ( isset( $datos['gtin'] ) && version_compare( defined( 'WC_VERSION' ) ? WC_VERSION : '0', '9.2', '>=' ) ) {
		$claves['gtin_woo'] = '_global_unique_id';
		$datos['gtin_woo']  = $datos['gtin'];
	}
	$despues = array();
	foreach ( $claves as $campo => $meta ) {
		if ( isset( $datos[ $campo ] ) ) {
			$despues[ $meta ] = (string) $datos[ $campo ];
		}
	}
	$antes = klevai_meta_foto( $post->ID, array_keys( $despues ) );
	foreach ( $despues as $meta => $valor ) {
		if ( (string) $antes[ $meta ] === $valor ) {
			unset( $despues[ $meta ], $antes[ $meta ] );
		}
	}

	return array( 'id' => (int) $post->ID, 'plugin' => $plugin, 'antes' => $antes, 'despues' => $despues, 'avisos' => $avisos );
}

function klevai_merchant_aplicar( $datos ) {
	$p = klevai_merchant_preparar( $datos );
	if ( is_wp_error( $p ) ) {
		return $p;
	}
	if ( ! $p['despues'] ) {
		return array( 'sin_cambios' => true, 'resumen' => __( 'The product data is already like that.', 'klevai-conector' ) );
	}
	klevai_meta_restaurar( $p['id'], $p['despues'] );

	return array(
		'objeto'  => 'post:' . $p['id'],
		/* translators: %s: feed plugin */
		'resumen' => sprintf( __( 'Merchant Center data saved (%s)', 'klevai-conector' ), '' === $p['plugin'] ? 'WooCommerce' : $p['plugin'] ),
		'antes'   => array( 'post_id' => $p['id'], 'meta' => $p['antes'] ),
		'despues' => $p['despues'],
	);
}

function klevai_merchant_deshacer( $antes, $datos, $despues = array() ) {
	unset( $datos );
	$id = isset( $antes['post_id'] ) ? absint( $antes['post_id'] ) : 0;

	return $id && current_user_can( 'edit_post', $id ) ? klevai_meta_deshacer_seguro( $id, $antes['meta'], $despues ) : false;
}

function klevai_merchant_previsualizar( $datos ) {
	$p = klevai_merchant_preparar( $datos );
	if ( is_wp_error( $p ) ) {
		return $p;
	}
	$cambios = array();
	foreach ( $p['despues'] as $meta => $valor ) {
		$cambios[] = array( 'objeto' => 'post:' . $p['id'], 'campo' => $meta, 'antes' => (string) $p['antes'][ $meta ], 'despues' => $valor );
	}

	return array( 'resumen' => 'post:' . $p['id'], 'cambios' => $cambios, 'avisos' => $p['avisos'] );
}

add_action( 'klevai_acciones', 'klevai_merchant_registrar' );
function klevai_merchant_registrar() {
	klevai_registrar_accion( 'producto.merchant', array(
		'campos'        => array(
			'producto_id' => array( 'tipo' => 'entero', 'obligatorio' => true ),
			'gtin'        => array( 'tipo' => 'texto', 'max' => 14 ),
			'mpn'         => array( 'tipo' => 'texto', 'max' => 70 ),
			'marca'       => array( 'tipo' => 'texto', 'max' => 70 ),
			'estado'      => array( 'tipo' => 'lista', 'valores' => array( 'new', 'refurbished', 'used' ) ),
		),
		'aplicar'       => 'klevai_merchant_aplicar',
		'deshacer'      => 'klevai_merchant_deshacer',
		'previsualizar' => 'klevai_merchant_previsualizar',
	) );
}
