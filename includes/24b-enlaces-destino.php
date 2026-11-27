<?php
/**
 * Cambiar el destino de enlaces que ya existen (petición de Alejandra 3.4): tras un rastreo, los
 * enlaces que pasan por una redirección o dan error se apuntan directamente al destino bueno.
 *
 * - enlaces.destino {post_id o menu_item_id, cambios: [{de, a}] ≤ 100}: cambia los href="de" por "a" en
 *   el contenido (Gutenberg o clásico), en Elementor (enlaces de widgets y HTML de los editores) o en un
 *   elemento de menú. Para muchas páginas: /lote, una página por elemento.
 * - GET /enlaces-donde (24c-enlaces-donde.php): qué contenidos y menús enlazan a esa dirección.
 * - Deshacer, enlace a enlace: cada cambio se localiza por lo que tiene alrededor; si alguien lo ha
 *   cambiado después, no se toca.
 *
 * @package klevai-conector
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** Variantes con las que una URL puede estar escrita en un href (con y sin barra final, & como &amp;). */
function klevai_enlaces_variantes( $url ) {
	$url  = (string) $url;
	$base = untrailingslashit( $url );
	$vars = array( $url, $base, $base . '/' );
	foreach ( $vars as $v ) {
		$vars[] = str_replace( '&', '&amp;', $v );
	}

	return array_values( array_unique( array_filter( $vars ) ) );
}

/**
 * Cambia en un texto los href que apuntan a «de» (cualquier variante) por «a». Devuelve el texto nuevo y,
 * por cada cambio, su huella (20 caracteres antes y después) para deshacerlo solo a él.
 */
function klevai_enlaces_cambiar_en_texto( $texto, $de, $a ) {
	$cambios = array();
	$texto   = (string) $texto;
	foreach ( klevai_enlaces_variantes( $de ) as $variante ) {
		foreach ( array( '"', "'" ) as $comilla ) {
			$buscar = 'href=' . $comilla . $variante . $comilla;
			$poner  = 'href=' . $comilla . esc_url( $a ) . $comilla;
			for ( $p = strpos( $texto, $buscar ); false !== $p; $p = strpos( $texto, $buscar, $p + strlen( $poner ) ) ) {
				$previo    = substr( $texto, max( 0, $p - 20 ), min( $p, 20 ) );
				$texto     = substr_replace( $texto, $poner, $p, strlen( $buscar ) );
				$siguiente = substr( $texto, $p + strlen( $poner ), 20 );
				$cambios[] = array( 'previo' => $previo, 'puesto' => $poner, 'siguiente' => $siguiente, 'quitado' => $buscar );
			}
		}
	}

	return array( $texto, $cambios );
}

/** Deshace en un texto los cambios guardados (al revés). Null si alguno ya no está entero y único. */
function klevai_enlaces_deshacer_en_texto( $texto, $cambios ) {
	foreach ( array_reverse( (array) $cambios ) as $c ) {
		$huella = $c['previo'] . $c['puesto'] . $c['siguiente'];
		if ( 1 !== substr_count( $texto, $huella ) ) {
			return null;
		}
		$texto = str_replace( $huella, $c['previo'] . $c['quitado'] . $c['siguiente'], $texto );
	}

	return $texto;
}

/** Recorre el JSON de Elementor y cambia los enlaces: campos «url» de los widgets y href dentro de textos. */
function klevai_enlaces_elementor( &$nodo, $de, $a, &$hechos, $ruta = array() ) {
	if ( is_string( $nodo ) ) {
		$ultima = end( $ruta );
		if ( 'url' === $ultima && in_array( $nodo, klevai_enlaces_variantes( $de ), true ) ) {
			$hechos[] = array( 'ruta' => $ruta, 'anterior' => $nodo, 'nuevo' => esc_url_raw( $a ) );
			$nodo     = esc_url_raw( $a );
		} elseif ( false !== strpos( $nodo, 'href=' ) ) {
			list( $nuevo, $cambios ) = klevai_enlaces_cambiar_en_texto( $nodo, $de, $a );
			if ( $cambios ) {
				$hechos[] = array( 'ruta' => $ruta, 'anterior' => $nodo, 'nuevo' => $nuevo );
				$nodo     = $nuevo;
			}
		}
		return;
	}
	if ( is_array( $nodo ) || is_object( $nodo ) ) {
		foreach ( $nodo as $clave => &$hijo ) {
			if ( is_string( $clave ) && 0 === strpos( $clave, '__' ) ) {
				continue;
			}
			$ruta_hijo   = $ruta;
			$ruta_hijo[] = $clave;
			klevai_enlaces_elementor( $hijo, $de, $a, $hechos, $ruta_hijo );
		}
		unset( $hijo );
	}
}

/**
 * Calcula sin escribir. Devuelve array( tipo, id, datos para escribir, lista para la vista previa ) o WP_Error.
 */
function klevai_enlaces_destino_calcular( $datos ) {
	$cambios = isset( $datos['cambios'] ) ? $datos['cambios'] : array();
	if ( ! $cambios ) {
		return new WP_Error( 'klevai_dato', __( 'Send the list of links to change: cambios [{de, a}].', 'klevai-conector' ), array( 'status' => 400 ) );
	}
	foreach ( $cambios as $c ) {
		if ( empty( $c['de'] ) || empty( $c['a'] ) || ! preg_match( '#^https?://#i', (string) $c['a'] ) ) {
			return new WP_Error( 'klevai_dato', __( 'Each change needs «de» and a full «a» address (https://…).', 'klevai-conector' ), array( 'status' => 400 ) );
		}
	}

	// Elemento de menú.
	if ( ! empty( $datos['menu_item_id'] ) ) {
		$id    = absint( $datos['menu_item_id'] );
		$item  = get_post( $id );
		$antes = (string) get_post_meta( $id, '_menu_item_url', true );
		if ( ! $item instanceof WP_Post || 'nav_menu_item' !== $item->post_type ) {
			return new WP_Error( 'klevai_menu', __( 'Menu item not found.', 'klevai-conector' ), array( 'status' => 404 ) );
		}
		$nuevo = $antes;
		foreach ( $cambios as $c ) {
			if ( in_array( $antes, klevai_enlaces_variantes( $c['de'] ), true ) ) {
				$nuevo = esc_url_raw( $c['a'] );
			}
		}
		$vista = $nuevo === $antes ? array() : array( array( 'objeto' => 'menu:' . $id, 'campo' => 'url', 'antes' => $antes, 'despues' => $nuevo ) );
		return array( 'menu', $id, array( 'antes' => $antes, 'nuevo' => $nuevo ), $vista );
	}

	$post = get_post( isset( $datos['post_id'] ) ? absint( $datos['post_id'] ) : 0 );
	if ( ! $post instanceof WP_Post || 'attachment' === $post->post_type ) {
		return new WP_Error( 'klevai_post', __( 'Post not found.', 'klevai-conector' ), array( 'status' => 404 ) );
	}
	if ( ! current_user_can( 'edit_post', $post->ID ) ) {
		return new WP_Error( 'klevai_pagina', __( 'You are not allowed to edit this content.', 'klevai-conector' ), array( 'status' => 403 ) );
	}

	$contenido = (string) $post->post_content;
	$huellas   = array();
	$vista     = array();
	foreach ( $cambios as $c ) {
		list( $contenido, $hechos ) = klevai_enlaces_cambiar_en_texto( $contenido, $c['de'], $c['a'] );
		$huellas = array_merge( $huellas, $hechos );
		if ( $hechos ) {
			$vista[] = array( 'objeto' => 'post:' . $post->ID, 'campo' => 'contenido', 'antes' => $c['de'], 'despues' => $c['a'], 'veces' => count( $hechos ) );
		}
	}

	$elementor = array();
	$json      = null;
	if ( function_exists( 'klevai_es_elementor' ) && klevai_es_elementor( $post->ID ) ) {
		$json = json_decode( (string) get_post_meta( $post->ID, '_elementor_data', true ) );
		if ( is_array( $json ) ) {
			foreach ( $cambios as $c ) {
				$de_esta = array();
				klevai_enlaces_elementor( $json, $c['de'], $c['a'], $de_esta );
				$elementor = array_merge( $elementor, $de_esta );
				if ( $de_esta ) {
					$vista[] = array( 'objeto' => 'post:' . $post->ID, 'campo' => 'elementor', 'antes' => $c['de'], 'despues' => $c['a'], 'veces' => count( $de_esta ) );
				}
			}
		}
	}

	return array( 'post', $post->ID, array( 'contenido' => $contenido, 'huellas' => $huellas, 'json' => $json, 'elementor' => $elementor ), $vista );
}

function klevai_enlaces_destino_previsualizar( $datos ) {
	$calculo = klevai_enlaces_destino_calcular( $datos );

	return is_wp_error( $calculo ) ? $calculo : array( 'cambios' => $calculo[3] );
}

function klevai_enlaces_destino_aplicar( $datos ) {
	$calculo = klevai_enlaces_destino_calcular( $datos );
	if ( is_wp_error( $calculo ) ) {
		return $calculo;
	}
	list( $tipo, $id, $escribir, $vista ) = $calculo;
	if ( ! $vista ) {
		return array( 'sin_cambios' => true, 'resumen' => __( 'None of these links is on this page.', 'klevai-conector' ) );
	}

	if ( 'menu' === $tipo ) {
		update_post_meta( $id, '_menu_item_url', $escribir['nuevo'] );
		return array(
			'objeto'  => 'sitio',
			'resumen' => __( 'Menu link updated.', 'klevai-conector' ),
			'antes'   => array( 'menu_item_id' => $id, '_menu_item_url' => $escribir['antes'] ),
			'despues' => array( '_menu_item_url' => $escribir['nuevo'] ),
		);
	}

	if ( $escribir['huellas'] ) {
		$hecho = wp_update_post( wp_slash( array( 'ID' => $id, 'post_content' => $escribir['contenido'] ) ), true );
		if ( is_wp_error( $hecho ) || ! $hecho ) {
			return new WP_Error( 'klevai_pagina', __( 'Could not update the page content.', 'klevai-conector' ), array( 'status' => 500 ) );
		}
	}
	if ( $escribir['elementor'] ) {
		$guardado = klevai_elementor_guardar( $id, $escribir['json'], array() );
		if ( is_wp_error( $guardado ) ) {
			return $guardado;
		}
	}
	$veces = array_sum( array_column( $vista, 'veces' ) );

	return array(
		'objeto'  => 'post:' . $id,
		/* translators: %1$d: number of links, %2$s: page title */
		'resumen' => sprintf( __( '%1$d link(s) now point to the final address on "%2$s".', 'klevai-conector' ), $veces, get_the_title( $id ) ),
		'antes'   => array( 'post_id' => $id, 'huellas' => $escribir['huellas'], 'elementor' => $escribir['elementor'] ),
		'extra'   => array( 'cambiados' => $veces ),
	);
}

function klevai_enlaces_destino_deshacer( $antes, $datos, $despues = array() ) {
	if ( ! empty( $antes['menu_item_id'] ) ) {
		$id = absint( $antes['menu_item_id'] );
		return klevai_meta_deshacer_seguro( $id, array( '_menu_item_url' => $antes['_menu_item_url'] ), $despues );
	}
	$post = get_post( isset( $antes['post_id'] ) ? absint( $antes['post_id'] ) : 0 );
	if ( ! $post instanceof WP_Post ) {
		return new WP_Error( 'klevai_post', __( 'Post not found.', 'klevai-conector' ), array( 'status' => 404 ) );
	}
	$contenido = (string) $post->post_content;
	if ( ! empty( $antes['huellas'] ) ) {
		$contenido = klevai_enlaces_deshacer_en_texto( $contenido, $antes['huellas'] );
		if ( null === $contenido ) {
			return klevai_error_cambiado_despues( array( 'enlace' ) );
		}
	}
	$json = null;
	if ( ! empty( $antes['elementor'] ) ) {
		$json = json_decode( (string) get_post_meta( $post->ID, '_elementor_data', true ) );
		foreach ( array_reverse( $antes['elementor'] ) as $e ) {
			if ( klevai_elementor_leer( $json, $e['ruta'] ) !== $e['nuevo'] ) {
				return klevai_error_cambiado_despues( array( 'elementor' ) );
			}
			klevai_elementor_escribir( $json, $e['ruta'], $e['anterior'] );
		}
	}
	if ( ! empty( $antes['huellas'] ) ) {
		wp_update_post( wp_slash( array( 'ID' => $post->ID, 'post_content' => $contenido ) ) );
	}

	return null === $json ? true : klevai_elementor_guardar( $post->ID, $json, array() );
}

add_action( 'klevai_acciones', 'klevai_enlaces_destino_registrar' );
function klevai_enlaces_destino_registrar() {
	klevai_registrar_accion( 'enlaces.destino', array(
		'campos'        => array(
			'post_id'      => array( 'tipo' => 'entero' ),
			'menu_item_id' => array( 'tipo' => 'entero' ),
			'cambios'      => array( 'tipo' => 'lista_objetos', 'obligatorio' => true, 'max' => 100 ),
		),
		'previsualizar' => 'klevai_enlaces_destino_previsualizar',
		'aplicar'       => 'klevai_enlaces_destino_aplicar',
		'deshacer'      => 'klevai_enlaces_destino_deshacer',
	) );
}
