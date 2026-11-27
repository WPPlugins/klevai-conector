<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Registers pagina.texto and pagina.borrador actions.
 */
add_action( 'klevai_acciones', 'klevai_paginas_registrar_accion' );
function klevai_paginas_registrar_accion() {
	klevai_registrar_accion( 'pagina.texto', array(
		'campos' => array(
			'url' => array(
				'tipo'        => 'texto',
				'obligatorio' => true,
			),
			'buscar' => array(
				'tipo'        => 'texto',
				'obligatorio' => true,
				'max'         => 2000,
			),
			'poner' => array(
				'tipo'        => 'texto',
				'obligatorio' => true,
				'max'         => 4000,
			),
		),
		'aplicar'  => 'klevai_pagina_texto_aplicar',
		'deshacer' => 'klevai_pagina_texto_deshacer',
	) );

	klevai_registrar_accion( 'pagina.borrador', array(
		'campos' => array(
			'titulo' => array(
				'tipo'        => 'texto',
				'obligatorio' => true,
				'max'         => 120,
			),
			'html' => array(
				'tipo'        => 'html',
				'obligatorio' => true,
			),
		),
		'aplicar'  => 'klevai_pagina_borrador_aplicar',
		'deshacer' => 'klevai_pagina_borrador_deshacer',
	) );
}

/**
 * Changes text that appears exactly once on a published page or post.
 *
 * @param array $datos Validated action data.
 * @return array|WP_Error
 */
function klevai_pagina_texto_aplicar( $datos ) {
	$url    = isset( $datos['url'] ) ? $datos['url'] : '';
	$buscar = isset( $datos['buscar'] ) ? $datos['buscar'] : '';
	$poner  = isset( $datos['poner'] ) ? $datos['poner'] : '';

	$post_id = url_to_postid( $url );

	if ( ! $post_id ) {
		return new WP_Error( 'klevai_pagina', __( 'The URL does not point to any published page or post.', 'klevai-conector' ), array( 'status' => 404 ) );
	}

	$post = get_post( $post_id );
	if ( ! $post instanceof WP_Post || ! in_array( $post->post_type, array( 'page', 'post' ), true ) || 'publish' !== $post->post_status ) {
		return new WP_Error( 'klevai_pagina', __( 'The URL does not point to a published page or post.', 'klevai-conector' ), array( 'status' => 404 ) );
	}

	if ( ! current_user_can( 'edit_post', $post_id ) ) {
		return new WP_Error( 'klevai_pagina', __( 'You are not allowed to edit this content.', 'klevai-conector' ), array( 'status' => 403 ) );
	}

	$elementor = klevai_rechazar_si_elementor( $post_id );
	if ( $elementor ) {
		return $elementor;
	}

	$contenido_actual = $post->post_content;
	if ( '' === $buscar ) {
		return new WP_Error( 'klevai_pagina', __( 'The text to replace cannot be empty.', 'klevai-conector' ), array( 'status' => 400 ) );
	}

	if ( 1 !== substr_count( $contenido_actual, $buscar ) ) {
		return new WP_Error( 'klevai_pagina', __( 'The text does not appear or appears more than once.', 'klevai-conector' ), array( 'status' => 400 ) );
	}

	$poner = wp_kses_post( $poner );

	$contenido_nuevo = str_replace( $buscar, $poner, $contenido_actual );

	$actualizado = wp_update_post( wp_slash( array(
		'ID'           => $post_id,
		'post_content' => $contenido_nuevo,
	) ) );

	if ( is_wp_error( $actualizado ) || 0 === $actualizado ) {
		return new WP_Error( 'klevai_pagina', __( 'Could not update the page content.', 'klevai-conector' ), array( 'status' => 500 ) );
	}

	return array(
		'objeto'  => 'post:' . $post_id,
		'resumen' => sprintf(
			/* translators: %s: post title. */
			__( 'Text updated on "%s".', 'klevai-conector' ),
			get_the_title( $post_id )
		),
		'antes'   => array(
			'modo'               => 'actualizado',
			'post_id'            => $post_id,
			'contenido_anterior' => $contenido_actual,
		),
	);
}

/**
 * Restores the previous content after pagina.texto.
 *
 * @param array $antes Previous state saved by the apply callback.
 * @param array $datos  Original validated data (unused).
 * @return bool|WP_Error
 */
function klevai_pagina_texto_deshacer( $antes, $datos ) {
	if ( ! is_array( $antes ) ) {
		return false;
	}

	$post_id   = isset( $antes['post_id'] ) ? absint( $antes['post_id'] ) : 0;
	$contenido_anterior = isset( $antes['contenido_anterior'] ) ? $antes['contenido_anterior'] : '';

	if ( ! $post_id ) {
		return false;
	}

	if ( ! current_user_can( 'edit_post', $post_id ) ) {
		return new WP_Error( 'klevai_pagina', __( 'You are not allowed to edit this content.', 'klevai-conector' ), array( 'status' => 403 ) );
	}

	$actualizado = wp_update_post( wp_slash( array(
		'ID'           => $post_id,
		'post_content' => $contenido_anterior,
	) ) );

	if ( is_wp_error( $actualizado ) || 0 === $actualizado ) {
		return new WP_Error( 'klevai_pagina', __( 'Could not restore the previous page content.', 'klevai-conector' ), array( 'status' => 500 ) );
	}

	return true;
}

/**
 * Creates a draft page from the web designer's request.
 *
 * @param array $datos Validated action data.
 * @return array|WP_Error
 */
function klevai_pagina_borrador_aplicar( $datos ) {
	if ( ! current_user_can( 'edit_pages' ) ) {
		return new WP_Error( 'klevai_pagina', __( 'You are not allowed to create page drafts.', 'klevai-conector' ), array( 'status' => 403 ) );
	}

	$titulo = isset( $datos['titulo'] ) ? $datos['titulo'] : '';
	$html   = isset( $datos['html'] ) ? $datos['html'] : '';

	$html = wp_kses( $html, klevai_html_permitido() );

	$post_id = wp_insert_post( wp_slash( array(
		'post_type'    => 'page',
		'post_status'  => 'draft',
		'post_title'   => $titulo,
		'post_content' => $html,
	) ) );

	if ( is_wp_error( $post_id ) || 0 === $post_id ) {
		return new WP_Error( 'klevai_pagina', __( 'Could not create the draft page.', 'klevai-conector' ), array( 'status' => 500 ) );
	}

	$post_id = (int) $post_id;
	$enlace  = get_edit_post_link( $post_id, 'raw' );
	$enlace  = is_string( $enlace ) ? $enlace : '';

	$resumen = sprintf(
		/* translators: 1: draft page title, 2: page ID, 3: edit link. */
		__( 'Draft page "%1$s" created (ID %2$s). Edit: %3$s', 'klevai-conector' ),
		$titulo,
		$post_id,
		$enlace
	);

	return array(
		'objeto'  => 'post:' . $post_id,
		'resumen' => $resumen,
		'antes'   => array(
			'modo'     => 'creado',
			'post_id'  => $post_id,
		),
		'id'      => $post_id,
		'enlace'  => $enlace,
	);
}

/**
 * Moves the draft created by pagina.borrador to the trash.
 *
 * @param array $antes Previous state saved by the apply callback.
 * @param array $datos  Original validated data (unused).
 * @return bool|WP_Error
 */
function klevai_pagina_borrador_deshacer( $antes, $datos ) {
	if ( ! is_array( $antes ) ) {
		return false;
	}

	$post_id = isset( $antes['post_id'] ) ? absint( $antes['post_id'] ) : 0;
	if ( ! $post_id ) {
		return false;
	}

	if ( ! current_user_can( 'edit_pages' ) ) {
		return new WP_Error( 'klevai_pagina', __( 'You are not allowed to move this draft to the trash.', 'klevai-conector' ), array( 'status' => 403 ) );
	}

	if ( ! defined( 'EMPTY_TRASH_DAYS' ) || ! EMPTY_TRASH_DAYS ) {
		return new WP_Error( 'klevai_pagina', __( 'The trash is disabled, so the draft would be deleted permanently.', 'klevai-conector' ), array( 'status' => 400 ) );
	}

	$trash = wp_trash_post( $post_id );
	if ( ! $trash ) {
		return new WP_Error( 'klevai_pagina', __( 'Could not move the draft page to the trash.', 'klevai-conector' ), array( 'status' => 500 ) );
	}

	return true;
}
