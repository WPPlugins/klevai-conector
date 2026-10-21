<?php
/**
 * WooCommerce product actions and structured data.
 *
 * @package klevai-conector
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Adds WooCommerce products to the editable post types.
 */
function klevai_woo_tipos_editables( $tipos ) {
	if ( ! class_exists( 'WooCommerce' ) ) {
		return $tipos;
	}
	if ( ! is_array( $tipos ) ) {
		$tipos = array();
	}
	$tipos[] = 'product';

	return array_unique( $tipos );
}
add_filter( 'klevai_tipos_editables', 'klevai_woo_tipos_editables' );

/**
 * Guarda el gclid de Google Ads cuando un cliente entra en la web.
 */
function klevai_woo_capturar_gclid_cookie() {
	if ( is_admin() || empty( $_GET['gclid'] ) ) {
		return;
	}

	$bruto = sanitize_text_field( wp_unslash( $_GET['gclid'] ) );
	$gclid = preg_replace( '/[^A-Za-z0-9_-]/', '', (string) $bruto );
	$gclid = substr( (string) $gclid, 0, 120 );

	if ( '' === $gclid ) {
		return;
	}

	setcookie( 'klevai_gclid', $gclid, time() + 30 * DAY_IN_SECONDS, COOKIEPATH, COOKIE_DOMAIN, is_ssl(), true );
}
add_action( 'init', 'klevai_woo_capturar_gclid_cookie' );

/**
 * Pasa el gclid guardado al pedido al completarse el checkout.
 */
function klevai_woo_gclid_pedido( $order_id, $posted_data, $order ) {
	if ( ! $order instanceof WC_Order ) {
		return;
	}

	$gclid = isset( $_COOKIE['klevai_gclid'] ) ? sanitize_text_field( wp_unslash( $_COOKIE['klevai_gclid'] ) ) : '';
	$gclid = substr( (string) preg_replace( '/[^A-Za-z0-9_-]/', '', (string) $gclid ), 0, 120 );

	if ( '' === $gclid ) {
		return;
	}

	$order->update_meta_data( '_klevai_gclid', $gclid );
	$order->save();
}
add_action( 'woocommerce_checkout_order_processed', 'klevai_woo_gclid_pedido', 10, 3 );

// La misma autenticación de la conexión WordPress autoriza la configuración de ventas.
add_action( 'rest_api_init', function () {
 register_rest_route( 'klevai/v1', '/ventas-configuracion', array(
  'methods' => 'POST', 'permission_callback' => 'klevai_puede_gestionar',
  'callback' => function ( $request ) {
   $cliente = (string) $request->get_param( 'cliente_id' );
   $clave = (string) $request->get_param( 'clave' );
   if ( ! preg_match( '/^[A-Za-z0-9_-]{1,120}$/', $cliente ) || ! preg_match( '/^[A-Za-z0-9_-]{10,200}$/', $clave ) ) {
    return new WP_Error( 'klevai_datos', 'No se pudo configurar el envío de ventas.', array( 'status' => 400 ) );
   }
   update_option( 'klevai_woo_ventas', array( 'cliente_id' => $cliente, 'clave' => $clave ), false );
   return array( 'ok' => true );
  },
 ) );
} );

/**
 * Prepara y avisa a klevAI de una venta o un reembolso de WooCommerce.
 */
function klevai_woo_preparar_aviso( $order_id, $tipo, $valor = null ) {
	if ( ! class_exists( 'WooCommerce' ) ) {
		return null;
	}

	$order = wc_get_order( $order_id );
	if ( ! $order ) {
		return null;
	}

	$gclid = $order->get_meta( '_klevai_gclid', true );
	$gclid = $gclid && is_string( $gclid ) ? substr( (string) preg_replace( '/[^A-Za-z0-9_-]/', '', $gclid ), 0, 120 ) : '';
	$email = is_string( $order->get_billing_email() ) ? sanitize_email( $order->get_billing_email() ) : '';

	if ( 'venta' === $tipo && '' === $gclid && '' === $email ) {
		return null;
	}

	$config = get_option( 'klevai_woo_ventas', array() );
	$cliente_id = isset( $config['cliente_id'] ) ? (string) $config['cliente_id'] : '';
	$url = 'https://app.klevai.es/api/ads-sync/venta';
	$clave = isset( $config['clave'] ) ? (string) $config['clave'] : '';

	if ( '' === $cliente_id || '' === $url || '' === $clave ) {
		update_option( 'klevai_ultimo_error', __( 'WooCommerce sales are not configured yet.', 'klevai-conector' ) );
		return null;
	}

	$payload = array(
		'cliente_id' => $cliente_id,
		'lead_id'    => (string) $order_id,
		'order_id'   => (string) $order_id,
		'gclid'      => $gclid,
		'email'      => $email,
		'datos'      => array( 'tipo' => $tipo ),
		'fecha'      => gmdate( 'c' ),
	);

	if ( null !== $valor ) {
		$payload['valor'] = (float) $valor;
	}

	$http      = new WP_Http();
	$respuesta = $http->post(
		$url,
		array(
			'headers' => array(
				'Content-Type' => 'application/json',
				'x-clave'     => $clave,
			),
			'body'    => wp_json_encode( $payload ),
			'timeout' => 15,
		)
	);

	$codigo = is_array( $respuesta ) && isset( $respuesta['response']['code'] ) ? (int) $respuesta['response']['code'] : 500;

	$datos = is_wp_error( $respuesta ) ? null : json_decode( isset( $respuesta['body'] ) ? (string) $respuesta['body'] : '', true );
	if ( is_wp_error( $respuesta ) || 200 !== $codigo || ! is_array( $datos ) || empty( $datos['ok'] ) || ! empty( $datos['error'] ) ) {
		update_option( 'klevai_ultimo_error', __( 'Could not send the WooCommerce sale to klevAI.', 'klevai-conector' ) );
		return null;
	}

	do_action( 'klevai_woo_venta_avisada', $payload, $order_id, $tipo );

	return $payload;
}

/**
 * Aviso cuando un pedido de WooCommerce se completa.
 */
function klevai_woo_avisar_completada( $order_id ) {
	$order = wc_get_order( $order_id );
	if ( ! $order ) {
		return;
	}

	klevai_woo_preparar_aviso( $order_id, 'venta', (float) $order->get_total() - $order->get_total_tax() - $order->get_shipping_total() );
}
add_action( 'woocommerce_order_status_completed', 'klevai_woo_avisar_completada', 10, 1 );

/**
 * Aviso cuando un pedido de WooCommerce se reembolsa.
 */
function klevai_woo_avisar_reembolsada( $order_id ) {
	$order = wc_get_order( $order_id );
	if ( ! $order ) {
		return;
	}

	$total = (float) $order->get_total() - (float) $order->get_total_tax() - (float) $order->get_shipping_total();
	$reembolso = 0;
	foreach ( $order->get_refunds() as $refund ) {
	 foreach ( $refund->get_items( 'line_item' ) as $item ) {
	  $reembolso += abs( (float) $item->get_total() );
	 }
	}
	$restante  = max( 0, $total - $reembolso );
	$tipo      = ( $total > 0 && abs( $total - $reembolso ) < 0.01 ) ? 'reembolso_total' : 'reembolso_parcial';

	klevai_woo_preparar_aviso( $order_id, $tipo, $restante );
}
add_action( 'woocommerce_order_refunded', 'klevai_woo_avisar_reembolsada', 10, 1 );

/**
 * Registers the WooCommerce schema actions.
 */
function klevai_woo_registrar_acciones() {
	klevai_registrar_accion( 'woo.schema.activar', array(
		'campos'   => array(),
		'aplicar'  => 'klevai_woo_schema_activar',
		'deshacer' => 'klevai_woo_schema_deshacer',
	) );

	klevai_registrar_accion( 'woo.schema.desactivar', array(
		'campos'   => array(),
		'aplicar'  => 'klevai_woo_schema_desactivar',
		'deshacer' => 'klevai_woo_schema_deshacer',
	) );
}
add_action( 'klevai_acciones', 'klevai_woo_registrar_acciones' );

/**
 * Returns the schema option value before changes.
 */
function klevai_woo_schema_anterior() {
	$valor = get_option( 'klevai_woo_schema', null );
	return null === $valor ? null : $valor;
}

/**
 * Applies woo.schema.activar.
 */
function klevai_woo_schema_activar( $datos = array() ) {
	if ( ! class_exists( 'WooCommerce' ) ) {
		return new WP_Error( 'klevai_woo', __( 'WooCommerce is not active.', 'klevai-conector' ), array( 'status' => 400 ) );
	}

	$antes = klevai_woo_schema_anterior();
	update_option( 'klevai_woo_schema', '1', false );

	return array(
		'objeto'  => 'woocommerce:product-schema',
		'resumen' => __( 'Product structured data enabled.', 'klevai-conector' ),
		'antes'   => array( 'klevai_woo_schema' => $antes ),
	);
}

/**
 * Applies woo.schema.desactivar.
 */
function klevai_woo_schema_desactivar( $datos = array() ) {
	if ( ! class_exists( 'WooCommerce' ) ) {
		return new WP_Error( 'klevai_woo', __( 'WooCommerce is not active.', 'klevai-conector' ), array( 'status' => 400 ) );
	}

	$antes = klevai_woo_schema_anterior();
	update_option( 'klevai_woo_schema', '0', false );

	return array(
		'objeto'  => 'woocommerce:product-schema',
		'resumen' => __( 'Product structured data disabled.', 'klevai-conector' ),
		'antes'   => array( 'klevai_woo_schema' => $antes ),
	);
}

/**
 * Restores the previous schema option.
 */
function klevai_woo_schema_deshacer( $antes, $datos ) {
	$anterior = isset( $antes['klevai_woo_schema'] ) ? $antes['klevai_woo_schema'] : null;

	if ( null === $anterior ) {
		delete_option( 'klevai_woo_schema' );
	} else {
		update_option( 'klevai_woo_schema', $anterior, false );
	}

	return true;
}

/**
 * Adds WooCommerce info to the plugin state.
 */
function klevai_woo_estado( $estado ) {
	$activo = class_exists( 'WooCommerce' );

	$estado['woocommerce'] = $activo;
	$estado['woo_version'] = ( $activo && defined( 'WC_VERSION' ) ) ? WC_VERSION : '';

	return $estado;
}
add_filter( 'klevai_estado', 'klevai_woo_estado' );

/**
 * Builds the Product structured data array.
 */
function klevai_woo_producto_schema( $product ) {
	$nombre = $product->get_name();
	$nombre = $nombre && is_string( $nombre ) ? sanitize_text_field( $nombre ) : 'Product ' . $product->get_id();

	$datos = array(
		'@context' => 'https://schema.org',
		'@type'    => 'Product',
		'name'     => $nombre,
	);

	$descripcion = $product->get_short_description();
	if ( '' === $descripcion ) {
		$descripcion = $product->get_description();
	}
	$descripcion = trim( wp_strip_all_tags( $descripcion ) );
	if ( function_exists( 'mb_substr' ) ) {
		$descripcion = mb_substr( $descripcion, 0, 300 );
	} else {
		$descripcion = substr( $descripcion, 0, 300 );
	}
	if ( '' !== $descripcion ) {
		$datos['description'] = $descripcion;
	}

	$imagen_id = $product->get_image_id();
	if ( $imagen_id ) {
		$imagen = wp_get_attachment_image_url( $imagen_id, 'full' );
		if ( $imagen && is_string( $imagen ) ) {
			$datos['image'] = $imagen;
		}
	}

	$sku = $product->get_sku();
	if ( ! empty( $sku ) ) {
		$datos['sku'] = sanitize_text_field( $sku );
	}

	$brand = klevai_woo_product_brand( $product );
	if ( '' !== $brand ) {
		$datos['brand'] = array(
			'@type' => 'Brand',
			'name'  => $brand,
		);
	}

	$moneda = get_woocommerce_currency();
	$url    = get_permalink( $product->get_id() );
	$url    = is_string( $url ) ? $url : '';

	if ( $product->is_type( 'variable' ) ) {
		$precio_min = $product->get_variation_price( 'min', true );
		$precio_max = $product->get_variation_price( 'max', true );

		$datos['offers'] = array(
			'@type'         => 'AggregateOffer',
			'lowPrice'      => wc_format_decimal( $precio_min, wc_get_price_decimals() ),
			'highPrice'     => wc_format_decimal( $precio_max, wc_get_price_decimals() ),
			'priceCurrency' => $moneda,
			'url'           => $url,
		);
	} else {
		$datos['offers'] = array(
			'@type'         => 'Offer',
			'price'         => wc_format_decimal( $product->get_price(), wc_get_price_decimals() ),
			'priceCurrency' => $moneda,
			'availability'  => $product->is_in_stock() ? 'https://schema.org/InStock' : 'https://schema.org/OutOfStock',
			'url'           => $url,
		);
	}

	if ( $product->get_review_count() > 0 ) {
		$datos['aggregateRating'] = array(
			'@type'       => 'AggregateRating',
			'ratingValue' => wc_format_decimal( $product->get_average_rating(), 2 ),
			'reviewCount' => (int) $product->get_review_count(),
		);
	}

	return $datos;
}

/**
 * Returns the product brand from pa_brand or pa_marca.
 */
function klevai_woo_product_brand( $product ) {
	foreach ( array( 'pa_brand', 'pa_marca' ) as $taxonomia ) {
		$nombres = wc_get_product_terms( $product->get_id(), $taxonomia, array( 'fields' => 'names' ) );
		if ( is_wp_error( $nombres ) ) {
			$nombres = array();
		}
		$nombres = array_filter( array_map( 'trim', (array) $nombres ) );
		if ( ! empty( $nombres ) ) {
			return sanitize_text_field( (string) reset( $nombres ) );
		}
	}

	return '';
}

/**
 * Improves WooCommerce's own Product structured data.
 *
 * @param array $markup  Schema data generated by WooCommerce.
 * @param WC_Product $product
 * @return array
 */
function klevai_woo_mejorar_schema_wc( $markup, $product ) {
	if ( get_option( 'klevai_woo_schema' ) !== '1' ) {
		return $markup;
	}

	if ( ! is_array( $markup ) || ! is_a( $product, 'WC_Product' ) ) {
		return $markup;
	}

	$marca = klevai_woo_product_brand( $product );
	if ( '' !== $marca && ( ! isset( $markup['brand'] ) || empty( $markup['brand'] ) ) ) {
		$markup['brand'] = array(
			'@type' => 'Brand',
			'name'  => $marca,
		);
	}

	$sku = $product->get_sku();
	if ( ! empty( $sku ) && ( ! isset( $markup['sku'] ) || '' === trim( (string) $markup['sku'] ) ) ) {
		$markup['sku'] = sanitize_text_field( $sku );
	}

	if ( empty( $markup['description'] ) ) {
		$descripcion = $product->get_short_description();
		if ( '' === $descripcion ) {
			$descripcion = $product->get_description();
		}
		$descripcion = trim( wp_strip_all_tags( $descripcion ) );
		if ( function_exists( 'mb_substr' ) ) {
			$descripcion = mb_substr( $descripcion, 0, 300 );
		} else {
			$descripcion = substr( $descripcion, 0, 300 );
		}
		if ( '' !== $descripcion ) {
			$markup['description'] = sanitize_text_field( $descripcion );
		}
	}

	if ( empty( $markup['image'] ) ) {
		$image_id = $product->get_image_id();
		if ( $image_id ) {
			$url = wp_get_attachment_image_url( $image_id, 'full' );
			if ( $url && is_string( $url ) ) {
				$markup['image'] = esc_url_raw( $url );
			}
		}
	}

	return $markup;
}

/**
 * Prints the Product structured data on product pages.
 */
function klevai_woo_imprimir_schema() {
	if ( ! class_exists( 'WooCommerce' ) || get_option( 'klevai_woo_schema' ) !== '1' || ! is_singular( 'product' ) ) {
		return;
	}

	if ( defined( 'WPSEO_WOO_VERSION' ) || klevai_plugin_seo() === 'rankmath' ) {
		return;
	}

	$wc_structured_data = null;
	if ( function_exists( 'WC' ) && WC() && isset( WC()->structured_data ) ) {
		$wc_structured_data = WC()->structured_data;
	}

	$wc_imprime_schema = false;
	if ( $wc_structured_data ) {
		$wc_imprime_schema = has_action( 'wp_footer', array( $wc_structured_data, 'output_structured_data' ) )
			|| has_action( 'woocommerce_single_product_summary', array( $wc_structured_data, 'generate_product_data' ) );
	}

	if ( $wc_imprime_schema ) {
		add_filter( 'woocommerce_structured_data_product', 'klevai_woo_mejorar_schema_wc', 10, 2 );
		return;
	}

	$producto_id = get_queried_object_id();
	$producto    = wc_get_product( $producto_id );

	if ( ! $producto ) {
		return;
	}

	$datos = klevai_woo_producto_schema( $producto );
	if ( empty( $datos ) ) {
		return;
	}

	// Mismo pintado que el resto de datos estructurados (con JSON_HEX_TAG, para que un texto del
	// producto nunca pueda cerrar la etiqueta <script>).
	klevai_schema_script( $datos );
}
add_action( 'wp_head', 'klevai_woo_imprimir_schema', 5 );
