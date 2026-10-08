<?php
/**
 * Registro de páginas que devuelven error 404.
 *
 * @package klevai-conector
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Máximo de rutas 404 almacenadas.
 */
function klevai_404_max() {
	return 300;
}

/**
 * Comprueba si una ruta es ruido (peticiones de robots o archivos estáticos).
 *
 * @param string $ruta Ruta ya saneada.
 * @return bool
 */
function klevai_404_es_ruido( $ruta ) {
	$ruta = strtolower( $ruta );

	$sufijos = array( '.php', '.env', '.git', '.sql', '.zip', '.bak' );
	foreach ( $sufijos as $sufijo ) {
		if ( substr( $ruta, -strlen( $sufijo ) ) === $sufijo ) {
			return true;
		}
	}

	$estaticos = array( '.js', '.css', '.map', '.png', '.jpg', '.jpeg', '.gif', '.svg', '.webp', '.ico', '.woff', '.woff2' );
	foreach ( $estaticos as $extension ) {
		if ( substr( $ruta, -strlen( $extension ) ) === $extension ) {
			return true;
		}
	}

	$fragmentos = array( 'wp-login', 'xmlrpc', '/wp-admin', '/wp-content/plugins', '/cgi-bin' );
	foreach ( $fragmentos as $fragmento ) {
		if ( false !== strpos( $ruta, $fragmento ) ) {
			return true;
		}
	}

	return false;
}

/**
 * Dominio del referer, sin la ruta ni parámetros.
 *
 * @return string
 */
function klevai_404_dominio_referer() {
	if ( ! isset( $_SERVER['HTTP_REFERER'] ) ) {
		return '';
	}

	$referer = esc_url_raw( wp_unslash( $_SERVER['HTTP_REFERER'] ) );

	if ( ! is_string( $referer ) || '' === $referer ) {
		return '';
	}

	$host = wp_parse_url( $referer, PHP_URL_HOST );

	if ( ! is_string( $host ) || '' === $host ) {
		return '';
	}

	return sanitize_text_field( $host );
}

/**
 * Guarda una visita nueva a una ruta 404.
 *
 * @param string $ruta Ruta saneada.
 * @return void
 */
function klevai_404_guardar( $ruta ) {
	$ahora   = gmdate( 'c' );
	$referer = klevai_404_dominio_referer();
	$lista   = get_option( 'klevai_404', array() );

	if ( ! is_array( $lista ) ) {
		$lista = array();
	}

	if ( isset( $lista[ $ruta ] ) ) {
		$entrada = is_array( $lista[ $ruta ] ) ? $lista[ $ruta ] : array();
		$veces   = isset( $entrada['veces'] ) ? (int) $entrada['veces'] + 1 : 1;
		$primera = isset( $entrada['primera'] ) ? (string) $entrada['primera'] : $ahora;
		$desde   = isset( $entrada['desde'] ) && is_array( $entrada['desde'] ) ? $entrada['desde'] : array();

		if ( '' !== $referer ) {
			$desde_min = array_map( 'strtolower', $desde );

			if ( ! in_array( strtolower( $referer ), $desde_min, true ) && count( $desde ) < 5 ) {
				$desde[] = $referer;
			}
		}

		$lista[ $ruta ] = array(
			'veces'   => $veces,
			'primera' => $primera,
			'ultima'  => $ahora,
			'desde'   => $desde,
		);
	} else {
		if ( count( $lista ) >= klevai_404_max() ) {
			$ruta_a_quitar = null;
			$menor_veces   = null;
			$menor_ultima  = null;

			foreach ( $lista as $clave => $entrada ) {
				$veces  = isset( $entrada['veces'] ) ? (int) $entrada['veces'] : 0;
				$ultima = isset( $entrada['ultima'] ) ? (string) $entrada['ultima'] : '';

				if ( null === $ruta_a_quitar || $veces < $menor_veces || ( $veces === $menor_veces && $ultima < $menor_ultima ) ) {
					$ruta_a_quitar = $clave;
					$menor_veces   = $veces;
					$menor_ultima  = $ultima;
				}
			}

			if ( null !== $ruta_a_quitar ) {
				unset( $lista[ $ruta_a_quitar ] );
			}
		}

		$desde = array();

		if ( '' !== $referer ) {
			$desde[] = $referer;
		}

		$lista[ $ruta ] = array(
			'veces'   => 1,
			'primera' => $ahora,
			'ultima'  => $ahora,
			'desde'   => $desde,
		);
	}

	update_option( 'klevai_404', $lista, false );
}

/**
 * Registra la ruta 404 solicitada cuando corresponde.
 */
add_action( 'template_redirect', 'klevai_404_registrar', 20 );
function klevai_404_registrar() {
	if ( is_admin() || ! is_404() ) {
		return;
	}

	if ( ! get_option( 'klevai_404_activo', false ) ) {
		return;
	}

	if ( ! isset( $_SERVER['REQUEST_URI'] ) ) {
		return;
	}

	$uri = sanitize_text_field( wp_unslash( $_SERVER['REQUEST_URI'] ) );

	if ( ! is_string( $uri ) || '' === $uri ) {
		return;
	}

	$ruta = wp_parse_url( $uri, PHP_URL_PATH );

	if ( ! is_string( $ruta ) || '' === $ruta ) {
		return;
	}

	$ruta = sanitize_text_field( $ruta );
	$ruta = mb_substr( $ruta, 0, 300 );

	if ( '' === $ruta || klevai_404_es_ruido( $ruta ) ) {
		return;
	}

	// No apuntar rutas que ya tienen una redirección definida.
	$ruta_redireccion = trim( strtolower( $ruta ), '/' );
	$redirecciones    = klevai_redirecciones_guardadas_una_vez();

	if ( '' !== $ruta_redireccion && is_array( $redirecciones ) && array_key_exists( $ruta_redireccion, $redirecciones ) ) {
		return;
	}

	// Escribir como mucho una vez por ruta cada 10 minutos.
	$llave_transient = 'klevai_404_throttle_' . md5( $ruta );

	if ( get_transient( $llave_transient ) ) {
		return;
	}

	set_transient( $llave_transient, 1, 10 * MINUTE_IN_SECONDS );

	klevai_404_guardar( $ruta );
}

/**
 * Acción: activar el registro de errores 404.
 *
 * @return array
 */
function klevai_404_activar_aplicar() {
	$antes = klevai_opcion_foto( 'klevai_404_activo' );
	update_option( 'klevai_404_activo', 1, false );

	return array(
		'objeto'  => 'sitio',
		'resumen' => __( '404 tracking is now on', 'klevai-conector' ),
		'antes'   => $antes,
	);
}

/**
 * Deshacer: devuelve la opción de activación a su valor anterior.
 *
 * @param mixed $antes Valor anterior.
 * @param array $datos Datos de la acción.
 * @return bool|WP_Error
 */
function klevai_404_activar_deshacer( $antes, $datos ) {
	unset( $datos );

	$resultado = klevai_opcion_restaurar( 'klevai_404_activo', $antes );
	if ( is_wp_error( $resultado ) ) {
		return $resultado;
	}

	return true;
}

/**
 * Acción: desactivar el registro de errores 404.
 *
 * @return array
 */
function klevai_404_desactivar_aplicar() {
	$antes = klevai_opcion_foto( 'klevai_404_activo' );
	update_option( 'klevai_404_activo', 0, false );

	return array(
		'objeto'  => 'sitio',
		'resumen' => __( '404 tracking is now off', 'klevai-conector' ),
		'antes'   => $antes,
	);
}

/**
 * Deshacer: devuelve la opción de desactivación a su valor anterior.
 *
 * @param mixed $antes Valor anterior.
 * @param array $datos Datos de la acción.
 * @return bool|WP_Error
 */
function klevai_404_desactivar_deshacer( $antes, $datos ) {
	unset( $datos );

	$resultado = klevai_opcion_restaurar( 'klevai_404_activo', $antes );
	if ( is_wp_error( $resultado ) ) {
		return $resultado;
	}

	return true;
}

/**
 * Registra las acciones de errores 404 para el registro de cambios.
 */
add_action( 'klevai_acciones', 'klevai_404_registrar_acciones' );
function klevai_404_registrar_acciones() {
	klevai_registrar_accion(
		'errores404.activar',
		array(
			'campos'   => array(),
			'aplicar'  => 'klevai_404_activar_aplicar',
			'deshacer' => 'klevai_404_activar_deshacer',
		)
	);

	klevai_registrar_accion(
		'errores404.desactivar',
		array(
			'campos'   => array(),
			'aplicar'  => 'klevai_404_desactivar_aplicar',
			'deshacer' => 'klevai_404_desactivar_deshacer',
		)
	);
}

/**
 * Devuelve la lista de errores 404 registrados.
 *
 * @param WP_REST_Request $request Petición REST.
 * @return WP_REST_Response
 */
function klevai_404_rest_listar( $request ) {
	$orden  = sanitize_text_field( $request->get_param( 'orden' ) );
	$limite = absint( $request->get_param( 'limite' ) );
	$limite = $limite > 0 ? min( 300, $limite ) : 100;

	$lista = get_option( 'klevai_404', array() );

	if ( ! is_array( $lista ) ) {
		$lista = array();
	}

	$salida = array();

	foreach ( $lista as $ruta => $entrada ) {
		$item = is_array( $entrada ) ? $entrada : array();
		$item['ruta'] = (string) $ruta;
		$salida[] = $item;
	}

	if ( 'recientes' === $orden ) {
		usort(
			$salida,
			static function ( $a, $b ) {
				$ultima_a = isset( $a['ultima'] ) ? (string) $a['ultima'] : '';
				$ultima_b = isset( $b['ultima'] ) ? (string) $b['ultima'] : '';
				return strcmp( $ultima_b, $ultima_a );
			}
		);
	} else {
		usort(
			$salida,
			static function ( $a, $b ) {
				$veces_a = isset( $a['veces'] ) ? (int) $a['veces'] : 0;
				$veces_b = isset( $b['veces'] ) ? (int) $b['veces'] : 0;
				return $veces_b <=> $veces_a;
			}
		);
	}

	$salida = array_slice( $salida, 0, $limite );

	return rest_ensure_response( $salida );
}

/**
 * Quita de la lista las rutas que klevAI ya ha redirigido.
 *
 * @param WP_REST_Request $request Petición REST.
 * @return WP_REST_Response|WP_Error
 */
function klevai_404_rest_limpiar( $request ) {
	$rutas = $request->get_param( 'rutas' );

	if ( ! is_array( $rutas ) ) {
		return new WP_Error( 'klevai_404_invalid', __( 'The routes list is required.', 'klevai-conector' ), array( 'status' => 400 ) );
	}

	$lista = get_option( 'klevai_404', array() );

	if ( ! is_array( $lista ) ) {
		$lista = array();
	}

	$quitadas = 0;

	foreach ( $rutas as $ruta ) {
		$ruta = sanitize_text_field( wp_unslash( (string) $ruta ) );
		$ruta = mb_substr( $ruta, 0, 300 );

		if ( isset( $lista[ $ruta ] ) ) {
			unset( $lista[ $ruta ] );
			$quitadas++;
		}
	}

	if ( $quitadas > 0 ) {
		update_option( 'klevai_404', $lista, false );
	}

	return rest_ensure_response( array( 'quitadas' => $quitadas ) );
}

/**
 * Registra las rutas REST del módulo.
 */
add_action( 'rest_api_init', 'klevai_404_registrar_rutas' );
function klevai_404_registrar_rutas() {
	register_rest_route(
		'klevai/v1',
		'/errores-404',
		array(
			'methods'             => WP_REST_Server::READABLE,
			'callback'            => 'klevai_404_rest_listar',
			'permission_callback' => 'klevai_puede_gestionar',
		)
	);

	register_rest_route(
		'klevai/v1',
		'/errores-404/limpiar',
		array(
			'methods'             => WP_REST_Server::CREATABLE,
			'callback'            => 'klevai_404_rest_limpiar',
			'permission_callback' => 'klevai_puede_gestionar',
		)
	);
}

/**
 * Añade el estado de 404 al informe general del plugin.
 */
add_filter( 'klevai_estado', 'klevai_404_estado' );
function klevai_404_estado( $estado ) {
	if ( ! is_array( $estado ) ) {
		$estado = array();
	}

	$rutas = get_option( 'klevai_404', array() );

	$estado['errores404'] = array(
		'activo' => (bool) get_option( 'klevai_404_activo', false ),
		'rutas'  => is_array( $rutas ) ? count( $rutas ) : 0,
	);

	return $estado;
}
