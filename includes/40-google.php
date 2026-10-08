<?php
/**
 * Etiquetas de verificación de Search Console y Bing Webmaster Tools.
 *
 * @package klevai-conector
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Relación entre el servicio y el nombre de la etiqueta meta.
 *
 * @return array
 */
function klevai_google_etiquetas() {
	return array(
		'google' => 'google-site-verification',
		'bing'   => 'msvalidate.01',
	);
}

/**
 * Deja solo el código: si llega la etiqueta <meta> entera, saca su content.
 *
 * @param string $codigo Código o etiqueta completa.
 * @return string
 */
function klevai_google_limpiar_codigo( $codigo ) {
	$codigo = trim( (string) $codigo );
	if ( $codigo === '' ) {
		return '';
	}
	if ( strpos( $codigo, '<meta' ) !== false && preg_match( '/content\s*=\s*["\']([^"\']+)["\']/i', $codigo, $coincidencia ) ) {
		$codigo = $coincidencia[1];
	}
	return trim( $codigo );
}

/**
 * Códigos de verificación guardados, por servicio.
 *
 * @return array
 */
function klevai_google_verificacion_guardada() {
	$valores = get_option( 'klevai_verificacion', array() );
	return is_array( $valores ) ? $valores : array();
}

/**
 * Acción: poner la etiqueta de verificación de un servicio.
 *
 * @param array $datos Datos ya validados y saneados.
 * @return array|WP_Error
 */
function klevai_google_verificacion_poner( $datos ) {
	$etiquetas = klevai_google_etiquetas();
	$servicio  = isset( $datos['servicio'] ) ? (string) $datos['servicio'] : '';
	$codigo    = klevai_google_limpiar_codigo( isset( $datos['codigo'] ) ? $datos['codigo'] : '' );

	if ( ! isset( $etiquetas[ $servicio ] ) ) {
		return new WP_Error( 'klevai_servicio', __( 'Unknown verification service.', 'klevai-conector' ), array( 'status' => 400 ) );
	}
	if ( ! preg_match( '/^[A-Za-z0-9_-]{10,120}$/', $codigo ) ) {
		return new WP_Error( 'klevai_codigo', __( 'That verification code is not valid.', 'klevai-conector' ), array( 'status' => 400 ) );
	}

	$antes   = klevai_opcion_foto( 'klevai_verificacion' );
	$valores = is_array( $antes ) ? $antes : array();
	$valores[ $servicio ] = $codigo;
	update_option( 'klevai_verificacion', $valores, false );

	$resumen = ( 'bing' === $servicio )
		? __( 'Bing verification tag added', 'klevai-conector' )
		: __( 'Google Search Console verification tag added', 'klevai-conector' );

	return array(
		'objeto'  => 'sitio',
		'resumen' => $resumen,
		'antes'   => $antes,
	);
}

/**
 * Acción: quitar la etiqueta de verificación de un servicio.
 *
 * @param array $datos Datos ya validados y saneados.
 * @return array|WP_Error
 */
function klevai_google_verificacion_quitar( $datos ) {
	$etiquetas = klevai_google_etiquetas();
	$servicio  = isset( $datos['servicio'] ) ? (string) $datos['servicio'] : '';

	if ( ! isset( $etiquetas[ $servicio ] ) ) {
		return new WP_Error( 'klevai_servicio', __( 'Unknown verification service.', 'klevai-conector' ), array( 'status' => 400 ) );
	}

	$antes   = klevai_opcion_foto( 'klevai_verificacion' );
	$valores = is_array( $antes ) ? $antes : array();

	if ( ! isset( $valores[ $servicio ] ) ) {
		return new WP_Error( 'klevai_no_existe', __( 'That verification tag was not there.', 'klevai-conector' ), array( 'status' => 404 ) );
	}

	unset( $valores[ $servicio ] );
	if ( empty( $valores ) ) {
		delete_option( 'klevai_verificacion' );
	} else {
		update_option( 'klevai_verificacion', $valores, false );
	}

	return array(
		'objeto'  => 'sitio',
		'resumen' => __( 'Verification tag removed', 'klevai-conector' ),
		'antes'   => $antes,
	);
}

/**
 * Deshacer: deja la opción de verificación como estaba.
 *
 * @param mixed $antes Foto de la opción antes de aplicar (o null).
 * @param array $datos Datos de la acción.
 * @return bool|WP_Error
 */
function klevai_google_verificacion_deshacer( $antes, $datos ) {
	unset( $datos );
	$resultado = klevai_opcion_restaurar( 'klevai_verificacion', $antes );
	if ( is_wp_error( $resultado ) ) {
		return $resultado;
	}
	return true;
}

/**
 * ID de Google Analytics guardado, si lo hay.
 *
 * @return string
 */
function klevai_analytics_id_guardado() {
	return (string) get_option( 'klevai_analytics_id', '' );
}

/**
 * Acción: poner la etiqueta de Google Analytics.
 *
 * @param array $datos Datos ya validados y saneados.
 * @return array|WP_Error
 */
function klevai_analytics_poner( $datos ) {
	$id = isset( $datos['id'] ) ? trim( (string) $datos['id'] ) : '';

	if ( ! preg_match( '/^G-[A-Z0-9]{4,20}$/', $id ) ) {
		return new WP_Error( 'klevai_analytics_id', __( 'That Google Analytics ID is not valid.', 'klevai-conector' ), array( 'status' => 400 ) );
	}

	$antes = klevai_opcion_foto( 'klevai_analytics_id' );
	update_option( 'klevai_analytics_id', $id, false );

	return array(
		'objeto'  => 'sitio',
		'resumen' => __( 'Google Analytics tag updated', 'klevai-conector' ),
		'antes'   => $antes,
	);
}

/**
 * Acción: quitar la etiqueta de Google Analytics.
 *
 * @param array $datos Datos ya validados y saneados.
 * @return array|WP_Error
 */
function klevai_analytics_quitar( $datos ) {
	unset( $datos );

	$antes = klevai_opcion_foto( 'klevai_analytics_id' );
	if ( '' === klevai_analytics_id_guardado() ) {
		return new WP_Error( 'klevai_no_existe', __( 'That Google Analytics tag was not there.', 'klevai-conector' ), array( 'status' => 404 ) );
	}

	delete_option( 'klevai_analytics_id' );

	return array(
		'objeto'  => 'sitio',
		'resumen' => __( 'Google Analytics tag removed', 'klevai-conector' ),
		'antes'   => $antes,
	);
}

/**
 * Deshacer: deja la opción de Analytics como estaba.
 *
 * @param mixed $antes Foto de la opción antes de aplicar (o null).
 * @param array $datos Datos de la acción.
 * @return bool|WP_Error
 */
function klevai_analytics_deshacer( $antes, $datos ) {
	unset( $datos );
	$resultado = klevai_opcion_restaurar( 'klevai_analytics_id', $antes );
	if ( is_wp_error( $resultado ) ) {
		return $resultado;
	}
	return true;
}

/**
 * Registra las acciones de esta funcionalidad.
 */
add_action( 'klevai_acciones', 'klevai_google_registrar_acciones' );
function klevai_google_registrar_acciones() {
	klevai_registrar_accion(
		'verificacion.poner',
		array(
			'campos'   => array(
				'servicio' => array(
					'tipo'        => 'lista',
					'obligatorio' => true,
					'valores'     => array( 'google', 'bing' ),
				),
				'codigo'   => array(
					'tipo'        => 'texto',
					'obligatorio' => true,
					'max'         => 120,
				),
			),
			'aplicar'  => 'klevai_google_verificacion_poner',
			'deshacer' => 'klevai_google_verificacion_deshacer',
		)
	);

	klevai_registrar_accion(
		'verificacion.quitar',
		array(
			'campos'   => array(
				'servicio' => array(
					'tipo'        => 'lista',
					'obligatorio' => true,
					'valores'     => array( 'google', 'bing' ),
				),
			),
			'aplicar'  => 'klevai_google_verificacion_quitar',
			'deshacer' => 'klevai_google_verificacion_deshacer',
		)
	);

	klevai_registrar_accion(
		'analytics.poner',
		array(
			'campos'   => array(
				'id' => array(
					'tipo'        => 'texto',
					'obligatorio' => true,
					'max'         => 30,
				),
			),
			'aplicar'  => 'klevai_analytics_poner',
			'deshacer' => 'klevai_analytics_deshacer',
		)
	);

	klevai_registrar_accion(
		'analytics.quitar',
		array(
			'campos'   => array(),
			'aplicar'  => 'klevai_analytics_quitar',
			'deshacer' => 'klevai_analytics_deshacer',
		)
	);
}

/**
 * Imprime las etiquetas de verificación en la cabecera de la web.
 */
add_action( 'wp_head', 'klevai_google_meta_verificacion', 1 );
function klevai_google_meta_verificacion() {
	$valores = klevai_google_verificacion_guardada();
	if ( ! $valores ) {
		return;
	}
	foreach ( klevai_google_etiquetas() as $servicio => $nombre ) {
		if ( empty( $valores[ $servicio ] ) || ! is_string( $valores[ $servicio ] ) ) {
			continue;
		}
		echo '<meta name="' . esc_attr( $nombre ) . '" content="' . esc_attr( $valores[ $servicio ] ) . '">' . "\n";
	}
}

/**
 * Id de Analytics que hay que poner, o '' si no hay o si ya lo pinta Site Kit (para no contar doble).
 *
 * @return string
 */
function klevai_analytics_id_a_pintar() {
	$id = klevai_analytics_id_guardado();
	if ( '' === $id || ! preg_match( '/^G-[A-Z0-9]{4,20}$/', $id ) ) {
		return '';
	}

	$sitekit    = get_option( 'googlesitekit_analytics-4_settings' );
	$sitekit_id = '';
	if ( is_array( $sitekit ) && isset( $sitekit['measurementID'] ) ) {
		$sitekit_id = (string) $sitekit['measurementID'];
	} elseif ( is_object( $sitekit ) && isset( $sitekit->measurementID ) ) {
		$sitekit_id = (string) $sitekit->measurementID;
	}
	return $sitekit_id === $id ? '' : $id;
}

/**
 * Encola la etiqueta oficial de Google Analytics (gtag.js) con las funciones de WordPress.
 */
add_action( 'wp_enqueue_scripts', 'klevai_google_encolar_analytics', 2 );
function klevai_google_encolar_analytics() {
	$id = klevai_analytics_id_a_pintar();
	if ( '' === $id ) {
		return;
	}

	wp_enqueue_script(
		'klevai-gtag',
		esc_url_raw( 'https://www.googletagmanager.com/gtag/js?id=' . rawurlencode( $id ) ),
		array(),
		null,
		array(
			'in_footer' => false,
			'strategy'  => 'async',
		)
	);
	wp_add_inline_script(
		'klevai-gtag',
		"window.dataLayer = window.dataLayer || [];\nfunction gtag(){dataLayer.push(arguments);}\ngtag('js', new Date());\ngtag('config', '" . esc_js( $id ) . "');",
		'after'
	);
}
