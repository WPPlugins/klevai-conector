<?php
/**
 * Chat de klevAI en la web del cliente.
 *
 * @package klevai-conector
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Estado guardado del chat.
 *
 * @return array
 */
function klevai_chat_estado() {
	$valor = get_option( 'klevai_chat', array() );

	return is_array( $valor ) ? $valor : array();
}

/**
 * Comprueba que la dirección del chat es la que da el panel de klevAI.
 *
 * @param string $src Dirección del script.
 * @return bool
 */
function klevai_chat_src_valido( $src ) {
	return (bool) preg_match( '#^https://app\.klevai\.es/w/chat/[A-Za-z0-9_-]{1,64}/[A-Za-z0-9_-]{8,128}\.js$#', (string) $src );
}

/**
 * Indica si la página que se está viendo es una landing de klevAI.
 *
 * @return bool
 */
function klevai_chat_es_landing() {
	if ( ! is_singular() ) {
		return false;
	}

	$plantilla = get_page_template_slug( get_queried_object_id() );

	return ( 'klevai-landing' === $plantilla );
}

/**
 * Acción: poner el chat de klevAI en la web.
 *
 * @param array $datos Datos ya validados y saneados.
 * @return array|WP_Error
 */
function klevai_chat_activar( $datos ) {
	$src = isset( $datos['src'] ) ? (string) $datos['src'] : '';

	if ( ! klevai_chat_src_valido( $src ) ) {
		return new WP_Error( 'klevai_chat', __( 'That chat address is not valid.', 'klevai-conector' ), array( 'status' => 400 ) );
	}

	$antes = klevai_opcion_foto( 'klevai_chat' );

	update_option(
		'klevai_chat',
		array(
			'src'    => $src,
			'activo' => true,
		),
		false
	);

	return array(
		'objeto'  => 'sitio',
		'resumen' => __( 'Chat added to the site', 'klevai-conector' ),
		'antes'   => $antes,
	);
}

/**
 * Acción: quitar el chat de klevAI de la web.
 *
 * @param array $datos Datos ya validados y saneados.
 * @return array|WP_Error
 */
function klevai_chat_desactivar( $datos ) {
	unset( $datos );

	$antes = klevai_opcion_foto( 'klevai_chat' );

	if ( ! is_array( $antes ) || empty( $antes['src'] ) ) {
		return new WP_Error( 'klevai_chat', __( 'The chat was not active.', 'klevai-conector' ), array( 'status' => 404 ) );
	}

	delete_option( 'klevai_chat' );

	return array(
		'objeto'  => 'sitio',
		'resumen' => __( 'Chat removed from the site', 'klevai-conector' ),
		'antes'   => $antes,
	);
}

/**
 * Deshacer: deja la opción del chat como estaba.
 *
 * @param mixed $antes Foto de la opción antes de aplicar (o null).
 * @param array $datos Datos de la acción.
 * @return bool|WP_Error
 */
function klevai_chat_deshacer( $antes, $datos ) {
	unset( $datos );

	$resultado = klevai_opcion_restaurar( 'klevai_chat', $antes );
	if ( is_wp_error( $resultado ) ) {
		return $resultado;
	}

	return true;
}

/**
 * Registra las acciones de esta funcionalidad.
 */
add_action( 'klevai_acciones', 'klevai_chat_registrar_acciones' );

/**
 * Añade al estado del conector si el chat de klevAI está puesto en la web (lo lee el panel).
 *
 * @param array $estado Estado del conector.
 * @return array
 */
function klevai_chat_estado_conector( $estado ) {
	$chat            = klevai_chat_estado();
	$estado['chat'] = array(
		'activo' => ! empty( $chat['activo'] ) && klevai_chat_src_valido( isset( $chat['src'] ) ? (string) $chat['src'] : '' ),
	);

	return $estado;
}
add_filter( 'klevai_estado', 'klevai_chat_estado_conector' );
function klevai_chat_registrar_acciones() {
	klevai_registrar_accion(
		'chat.activar',
		array(
			'campos'   => array(
				'src' => array(
					'tipo'        => 'url',
					'obligatorio' => true,
				),
			),
			'aplicar'  => 'klevai_chat_activar',
			'deshacer' => 'klevai_chat_deshacer',
		)
	);

	klevai_registrar_accion(
		'chat.desactivar',
		array(
			'campos'   => array(),
			'aplicar'  => 'klevai_chat_desactivar',
			'deshacer' => 'klevai_chat_deshacer',
		)
	);
}

/**
 * Pone el script del chat en la web pública, nunca en el escritorio.
 */
add_action( 'wp_enqueue_scripts', 'klevai_chat_encolar' );
function klevai_chat_encolar() {
	if ( is_admin() || klevai_chat_es_landing() ) {
		return;
	}

	$estado = klevai_chat_estado();
	if ( empty( $estado['activo'] ) || empty( $estado['src'] ) ) {
		return;
	}

	if ( ! klevai_chat_src_valido( $estado['src'] ) ) {
		return;
	}

	wp_enqueue_script(
		'klevai-chat',
		$estado['src'],
		array(),
		KLEVAI_VERSION,
		array(
			'in_footer' => true,
			'strategy'  => 'defer',
		)
	);
}
