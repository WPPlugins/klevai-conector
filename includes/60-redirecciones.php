<?php
/**
 * Redirecciones 301 y 302 para las direcciones que cambian.
 *
 * @package klevai-conector
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Número máximo de redirecciones guardadas.
 *
 * @return int
 */
function klevai_redirecciones_max() {
	return 500;
}

/**
 * Primeras partes de la ruta que nunca se redirigen.
 *
 * @return array
 */
function klevai_redirecciones_reservados() {
	return array( 'wp-admin', 'wp-json', 'wp-login', 'wp-content' );
}

/**
 * Redirecciones guardadas en la opción.
 *
 * @return array
 */
function klevai_redirecciones_guardadas() {
	$valores = get_option( 'klevai_redirecciones', array() );

	return is_array( $valores ) ? $valores : array();
}

/**
 * Lee las redirecciones una sola vez por petición.
 *
 * @return array
 */
function klevai_redirecciones_guardadas_una_vez() {
	static $redirecciones = null;

	if ( null === $redirecciones ) {
		$redirecciones = klevai_redirecciones_guardadas();
	}

	return $redirecciones;
}

/**
 * Deja el origen como ruta relativa limpia.
 *
 * @param string $origen Ruta escrita por klevAI.
 * @return string|WP_Error
 */
function klevai_redirecciones_normalizar_origen( $origen ) {
	if ( ! is_string( $origen ) ) {
		$origen = '';
	}

	$origen = trim( wp_unslash( $origen ) );

	$ruta = wp_parse_url( $origen, PHP_URL_PATH );
	if ( is_string( $ruta ) ) {
		$origen = $ruta;
	}

	$origen = trim( strtolower( $origen ), '/' );

	if ( '' === $origen ) {
		return new WP_Error( 'klevai_redireccion', __( 'The home page cannot be redirected.', 'klevai-conector' ), array( 'status' => 400 ) );
	}

	if ( ! preg_match( '/^[a-z0-9_\/.%\-]+$/', $origen ) ) {
		return new WP_Error( 'klevai_redireccion', __( 'That address is not valid.', 'klevai-conector' ), array( 'status' => 400 ) );
	}

	foreach ( klevai_redirecciones_reservados() as $reservado ) {
		if ( 0 === strpos( $origen, $reservado ) ) {
			return new WP_Error( 'klevai_redireccion', __( 'That address belongs to WordPress and cannot be redirected.', 'klevai-conector' ), array( 'status' => 400 ) );
		}
	}

	return $origen;
}

/**
 * Comprueba que el destino es una ruta del propio sitio.
 *
 * @param string $destino Destino escrito por klevAI.
 * @return string|WP_Error
 */
function klevai_redirecciones_validar_destino( $destino ) {
	$destino = trim( (string) $destino );

	if ( '' === $destino ) {
		return new WP_Error( 'klevai_redireccion', __( 'The destination is required.', 'klevai-conector' ), array( 'status' => 400 ) );
	}

	if ( 0 === strpos( $destino, '//' ) ) {
		return new WP_Error( 'klevai_redireccion', __( 'The destination must be on this same site.', 'klevai-conector' ), array( 'status' => 400 ) );
	}

	if ( 0 === strpos( $destino, 'https://' ) ) {
		$host_destino = wp_parse_url( $destino, PHP_URL_HOST );
		$host_sitio   = wp_parse_url( home_url( '/' ), PHP_URL_HOST );

		if ( ! is_string( $host_destino ) || '' === $host_destino || ! is_string( $host_sitio ) || strtolower( $host_destino ) !== strtolower( $host_sitio ) ) {
			return new WP_Error( 'klevai_redireccion', __( 'The destination must be on this same site.', 'klevai-conector' ), array( 'status' => 400 ) );
		}

		return $destino;
	}

	if ( 0 !== strpos( $destino, '/' ) || false !== strpos( $destino, '://' ) ) {
		return new WP_Error( 'klevai_redireccion', __( 'The destination must be a path on this site.', 'klevai-conector' ), array( 'status' => 400 ) );
	}

	return $destino;
}

/**
 * Ruta normalizada de un destino, para detectar bucles y cadenas.
 *
 * @param string $valor Destino.
 * @return string
 */
function klevai_redirecciones_ruta_destino( $valor ) {
	$valor = trim( (string) $valor );
	$ruta  = wp_parse_url( $valor, PHP_URL_PATH );

	if ( ! is_string( $ruta ) || '' === $ruta ) {
		return '';
	}

	return trim( strtolower( $ruta ), '/' );
}

/**
 * Acción: guarda o cambia una redirección.
 *
 * @param array $datos Datos ya validados y saneados.
 * @return array|WP_Error
 */
function klevai_redirecciones_poner( $datos ) {
	$origen = klevai_redirecciones_normalizar_origen( isset( $datos['origen'] ) ? $datos['origen'] : '' );
	if ( is_wp_error( $origen ) ) {
		return $origen;
	}

	$destino = klevai_redirecciones_validar_destino( isset( $datos['destino'] ) ? $datos['destino'] : '' );
	if ( is_wp_error( $destino ) ) {
		return $destino;
	}

	$codigo = isset( $datos['codigo'] ) ? (int) $datos['codigo'] : 301;
	if ( 301 !== $codigo && 302 !== $codigo ) {
		$codigo = 301;
	}

	$antes   = klevai_opcion_foto( 'klevai_redirecciones' );
	$valores = is_array( $antes ) ? $antes : array();

	if ( ! array_key_exists( $origen, $valores ) && count( $valores ) >= klevai_redirecciones_max() ) {
		return new WP_Error( 'klevai_redireccion', __( 'There are too many redirects already.', 'klevai-conector' ), array( 'status' => 400 ) );
	}

	$ruta_destino = klevai_redirecciones_ruta_destino( $destino );

	if ( '' !== $ruta_destino && ( $ruta_destino === $origen || array_key_exists( $ruta_destino, $valores ) ) ) {
		return new WP_Error( 'klevai_redireccion', __( 'Redirect loop or chain', 'klevai-conector' ), array( 'status' => 400 ) );
	}

	foreach ( $valores as $destino_existente ) {
		$ruta_existente = '';

		if ( isset( $destino_existente['destino'] ) ) {
			$ruta_existente = klevai_redirecciones_ruta_destino( $destino_existente['destino'] );
		}

		if ( '' !== $ruta_existente && $ruta_existente === $origen ) {
			return new WP_Error( 'klevai_redireccion', __( 'Redirect loop or chain', 'klevai-conector' ), array( 'status' => 400 ) );
		}
	}

	$valores[ $origen ] = array(
		'destino' => $destino,
		'codigo'  => $codigo,
		'fecha'   => gmdate( 'c' ),
	);

	update_option( 'klevai_redirecciones', $valores, false );

	return array(
		'objeto'  => 'sitio',
		'resumen' => sprintf( /* translators: %s: the old address that now redirects. */ __( 'Redirect added for /%s', 'klevai-conector' ), $origen ),
		'antes'   => $antes,
	);
}

/**
 * Acción: quita una redirección.
 *
 * @param array $datos Datos ya validados y saneados.
 * @return array|WP_Error
 */
function klevai_redirecciones_quitar( $datos ) {
	$origen = klevai_redirecciones_normalizar_origen( isset( $datos['origen'] ) ? $datos['origen'] : '' );
	if ( is_wp_error( $origen ) ) {
		return $origen;
	}

	$antes   = klevai_opcion_foto( 'klevai_redirecciones' );
	$valores = is_array( $antes ) ? $antes : array();

	if ( ! array_key_exists( $origen, $valores ) ) {
		return new WP_Error( 'klevai_no_existe', __( 'That redirect was not there.', 'klevai-conector' ), array( 'status' => 404 ) );
	}

	unset( $valores[ $origen ] );

	if ( empty( $valores ) ) {
		delete_option( 'klevai_redirecciones' );
	} else {
		update_option( 'klevai_redirecciones', $valores, false );
	}

	return array(
		'objeto'  => 'sitio',
		'resumen' => sprintf( /* translators: %s: the old address whose redirect was removed. */ __( 'Redirect removed for /%s', 'klevai-conector' ), $origen ),
		'antes'   => $antes,
	);
}

/**
 * Deshacer: deja la opción de redirecciones como estaba.
 *
 * @param mixed $antes Foto de la opción antes de aplicar (o null).
 * @param array $datos Datos de la acción.
 * @return bool|WP_Error
 */
function klevai_redirecciones_deshacer( $antes, $datos ) {
	unset( $datos );

	$resultado = klevai_opcion_restaurar( 'klevai_redirecciones', $antes );
	if ( is_wp_error( $resultado ) ) {
		return $resultado;
	}

	return true;
}

/**
 * Registra las acciones de esta funcionalidad.
 */
add_action( 'klevai_acciones', 'klevai_redirecciones_registrar_acciones' );
function klevai_redirecciones_registrar_acciones() {
	klevai_registrar_accion(
		'redireccion.poner',
		array(
			'campos'   => array(
				'origen'  => array(
					'tipo'        => 'texto',
					'obligatorio' => true,
					'max'         => 300,
				),
				'destino' => array(
					'tipo'        => 'texto',
					'obligatorio' => true,
					'max'         => 500,
				),
				'codigo'  => array(
					'tipo'    => 'lista',
					'valores' => array( 301, 302 ),
				),
			),
			'aplicar'  => 'klevai_redirecciones_poner',
			'deshacer' => 'klevai_redirecciones_deshacer',
		)
	);

	klevai_registrar_accion(
		'redireccion.quitar',
		array(
			'campos'   => array(
				'origen' => array(
					'tipo'        => 'texto',
					'obligatorio' => true,
					'max'         => 300,
				),
			),
			'aplicar'  => 'klevai_redirecciones_quitar',
			'deshacer' => 'klevai_redirecciones_deshacer',
		)
	);
}

/**
 * Ruta pedida por el visitante, normalizada como los orígenes.
 *
 * @return string
 */
function klevai_redirecciones_ruta_pedida() {
	if ( ! isset( $_SERVER['REQUEST_URI'] ) ) {
		return '';
	}

	$uri  = esc_url_raw( wp_unslash( $_SERVER['REQUEST_URI'] ) );
	$ruta = wp_parse_url( $uri, PHP_URL_PATH );

	if ( ! is_string( $ruta ) || '' === $ruta ) {
		return '';
	}

	$base = wp_parse_url( home_url( '/' ), PHP_URL_PATH );

	if ( is_string( $base ) && '' !== $base ) {
		$base = '/' . trim( $base, '/' );

		if ( '/' !== $base && 0 === strpos( $ruta, $base ) ) {
			$ruta = substr( $ruta, strlen( $base ) );

			if ( '' === $ruta || '/' !== substr( $ruta, 0, 1 ) ) {
				$ruta = '/' . $ruta;
			}
		}
	}

	return trim( strtolower( $ruta ), '/' );
}

/**
 * Query string del visitante, para conservarla en el destino.
 *
 * @return string
 */
function klevai_redirecciones_query_pedida() {
	if ( ! isset( $_SERVER['QUERY_STRING'] ) ) {
		return '';
	}

	$cadena = wp_unslash( $_SERVER['QUERY_STRING'] ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Each parameter is sanitized below.

	if ( ! is_string( $cadena ) || '' === $cadena ) {
		return '';
	}

	$parametros = array();
	wp_parse_str( $cadena, $parametros );

	$limpios = array();

	foreach ( $parametros as $clave => $valor ) {
		if ( is_array( $valor ) ) {
			continue;
		}

		$limpios[ (string) $clave ] = sanitize_text_field( (string) $valor );
	}

	return http_build_query( $limpios );
}

/**
 * Aplica la redirección cuando el visitante pide una dirección con cambio.
 */
add_action( 'template_redirect', 'klevai_redirecciones_aplicar', 1 );
function klevai_redirecciones_aplicar() {
	$redirecciones = klevai_redirecciones_guardadas_una_vez();

	if ( ! is_array( $redirecciones ) || empty( $redirecciones ) ) {
		return;
	}

	$metodo = 'GET';
	if ( isset( $_SERVER['REQUEST_METHOD'] ) ) {
		$metodo = strtoupper( sanitize_text_field( wp_unslash( $_SERVER['REQUEST_METHOD'] ) ) );
	}

	if ( 'GET' !== $metodo && 'HEAD' !== $metodo ) {
		return;
	}

	$ruta = klevai_redirecciones_ruta_pedida();

	if ( '' === $ruta ) {
		return;
	}

	if ( ! is_404() && ! array_key_exists( $ruta, $redirecciones ) ) {
		return;
	}

	if ( ! array_key_exists( $ruta, $redirecciones ) ) {
		return;
	}

	$entrada = $redirecciones[ $ruta ];
	$destino = isset( $entrada['destino'] ) ? (string) $entrada['destino'] : '';

	if ( '' === $destino ) {
		return;
	}

	$codigo = isset( $entrada['codigo'] ) ? (int) $entrada['codigo'] : 301;
	if ( 301 !== $codigo && 302 !== $codigo ) {
		$codigo = 301;
	}

	$query = klevai_redirecciones_query_pedida();

	if ( '' !== $query ) {
		$destino .= ( false === strpos( $destino, '?' ) ? '?' : '&' ) . $query;
	}

	wp_safe_redirect( $destino, $codigo, 'klevAI' );
	exit;
}
