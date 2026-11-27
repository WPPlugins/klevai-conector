<?php
/**
 * Comentarios (petición de Alejandra 3.10): ver los que esperan moderación y pasarlos a spam,
 * aprobarlos o devolverlos a pendiente. Nunca se borra un comentario; deshacer devuelve su estado.
 *
 * @package klevai-conector
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** Estado de klevAI → estado de WordPress. */
function klevai_comentario_estados() {
	return array( 'spam' => 'spam', 'aprobar' => 'approve', 'pendiente' => 'hold' );
}

/** Estado actual con los mismos nombres que usa wp_set_comment_status. */
function klevai_comentario_estado_actual( $id ) {
	$estado = wp_get_comment_status( $id );
	$mapa   = array( 'approved' => 'approve', 'unapproved' => 'hold', 'spam' => 'spam', 'trash' => 'trash' );

	return isset( $mapa[ $estado ] ) ? $mapa[ $estado ] : '';
}

function klevai_comentario_comprobar( $datos ) {
	$id = isset( $datos['comentario_id'] ) ? absint( $datos['comentario_id'] ) : 0;
	if ( ! $id || ! get_comment( $id ) ) {
		return new WP_Error( 'klevai_comentario', __( 'Comment not found.', 'klevai-conector' ), array( 'status' => 404 ) );
	}
	if ( 'trash' === klevai_comentario_estado_actual( $id ) ) {
		return new WP_Error( 'klevai_comentario', __( 'The comment is in the trash: restore it in WordPress first.', 'klevai-conector' ), array( 'status' => 409 ) );
	}

	return $id;
}

function klevai_comentario_previsualizar( $datos ) {
	$id = klevai_comentario_comprobar( $datos );
	if ( is_wp_error( $id ) ) {
		return $id;
	}
	$estados = klevai_comentario_estados();
	$antes   = klevai_comentario_estado_actual( $id );
	$despues = $estados[ $datos['estado'] ];

	return array( 'cambios' => $antes === $despues ? array() : array( array( 'objeto' => 'comentario:' . $id, 'campo' => 'estado', 'antes' => $antes, 'despues' => $despues ) ) );
}

function klevai_comentario_aplicar( $datos ) {
	$id = klevai_comentario_comprobar( $datos );
	if ( is_wp_error( $id ) ) {
		return $id;
	}
	$estados = klevai_comentario_estados();
	$antes   = klevai_comentario_estado_actual( $id );
	$despues = $estados[ $datos['estado'] ];
	if ( $antes === $despues ) {
		return array( 'sin_cambios' => true );
	}
	if ( ! wp_set_comment_status( $id, $despues ) ) {
		return new WP_Error( 'klevai_comentario', __( 'Could not change the comment status.', 'klevai-conector' ), array( 'status' => 500 ) );
	}

	$comentario = get_comment( $id );

	return array(
		// La página del comentario: así solo se vacía la caché de esa página.
		'objeto'  => 'post:' . (int) $comentario->comment_post_ID,
		/* translators: %s: new status */
		'resumen' => sprintf( __( 'Comment marked as %s.', 'klevai-conector' ), $datos['estado'] ),
		'antes'   => array( 'comentario_id' => $id, 'estado' => $antes ),
		'despues' => array( 'estado' => $despues ),
	);
}

function klevai_comentario_deshacer( $antes, $datos, $despues = array() ) {
	$id = isset( $antes['comentario_id'] ) ? absint( $antes['comentario_id'] ) : 0;
	if ( ! $id || ! get_comment( $id ) ) {
		return new WP_Error( 'klevai_comentario', __( 'Comment not found.', 'klevai-conector' ), array( 'status' => 404 ) );
	}
	if ( ! empty( $despues['estado'] ) && klevai_comentario_estado_actual( $id ) !== $despues['estado'] ) {
		return klevai_error_cambiado_despues( array( 'estado' ) );
	}

	return wp_set_comment_status( $id, $antes['estado'] ) ? true : new WP_Error( 'klevai_comentario', __( 'Could not change the comment status.', 'klevai-conector' ), array( 'status' => 500 ) );
}

/**
 * GET /comentarios?estado=pendiente|spam&pagina=1: 20 por página, sin correo ni IP de quien comenta.
 */
function klevai_rest_comentarios( $request ) {
	$estado = 'spam' === $request->get_param( 'estado' ) ? 'spam' : 'hold';
	$pagina = max( 1, absint( $request->get_param( 'pagina' ) ) );
	$lista  = get_comments( array( 'status' => $estado, 'number' => 20, 'offset' => ( $pagina - 1 ) * 20, 'orderby' => 'comment_date_gmt', 'order' => 'DESC' ) );
	$salida = array();
	foreach ( $lista as $c ) {
		$salida[] = array(
			'id'      => (int) $c->comment_ID,
			'fecha'   => $c->comment_date_gmt,
			'autor'   => $c->comment_author,
			'web'     => $c->comment_author_url,
			'texto'   => wp_html_excerpt( wp_strip_all_tags( $c->comment_content ), 500, '…' ),
			'post_id' => (int) $c->comment_post_ID,
			'pagina'  => (string) get_permalink( $c->comment_post_ID ),
		);
	}

	return array( 'estado' => $estado, 'pagina' => $pagina, 'comentarios' => $salida );
}

add_action( 'rest_api_init', 'klevai_comentarios_rest' );
function klevai_comentarios_rest() {
	register_rest_route( 'klevai/v1', '/comentarios', array(
		'methods'             => 'GET',
		'callback'            => 'klevai_rest_comentarios',
		'permission_callback' => 'klevai_puede_gestionar',
	) );
}

add_action( 'klevai_acciones', 'klevai_comentarios_registrar' );
function klevai_comentarios_registrar() {
	klevai_registrar_accion( 'comentarios.estado', array(
		'campos'        => array(
			'comentario_id' => array( 'tipo' => 'entero', 'obligatorio' => true ),
			'estado'        => array( 'tipo' => 'lista', 'obligatorio' => true, 'valores' => array( 'spam', 'aprobar', 'pendiente' ) ),
		),
		'previsualizar' => 'klevai_comentario_previsualizar',
		'aplicar'       => 'klevai_comentario_aplicar',
		'deshacer'      => 'klevai_comentario_deshacer',
	) );
}
