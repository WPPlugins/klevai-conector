<?php
/**
 * Alternative text for images (action imagenes.alt).
 *
 * @package klevai-conector
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Registers the imagenes.alt action.
 */
function klevai_imagenes_registrar() {
	klevai_registrar_accion( 'imagenes.alt', array(
		'campos'   => array(
			'imagenes' => array(
				'tipo' => 'lista_objetos',
			),
		),
		'aplicar'  => 'klevai_imagenes_alt_aplicar',
		'deshacer' => 'klevai_imagenes_alt_deshacer',
	) );
}

/**
 * Sets the alternative text of the given attachments.
 *
 * @param array $datos Validated action data.
 * @return array|WP_Error
 */
function klevai_imagenes_alt_aplicar( $datos ) {
	$lista = isset( $datos['imagenes'] ) && is_array( $datos['imagenes'] ) ? $datos['imagenes'] : array();

	if ( count( $lista ) < 1 || count( $lista ) > 50 ) {
		return new WP_Error( 'klevai_imagenes', __( 'Between 1 and 50 images are required.', 'klevai-conector' ), array( 'status' => 400 ) );
	}

	$antes  = array();
	$hechas = 0;

	foreach ( $lista as $elemento ) {
		if ( ! is_array( $elemento ) ) {
			continue;
		}

		$id = isset( $elemento['id'] ) ? absint( $elemento['id'] ) : 0;

		$alt = isset( $elemento['alt'] ) && is_string( $elemento['alt'] ) ? sanitize_text_field( wp_unslash( $elemento['alt'] ) ) : '';
		if ( function_exists( 'mb_substr' ) ) {
			$alt = mb_substr( $alt, 0, 125 );
		} else {
			$alt = substr( $alt, 0, 125 );
		}

		if ( $id < 1 || '' === $alt ) {
			continue;
		}

		$adjunto = get_post( $id );
		if ( ! $adjunto instanceof WP_Post || 'attachment' !== $adjunto->post_type || ! wp_attachment_is_image( $id ) ) {
			continue;
		}

		$previo       = get_post_meta( $id, '_wp_attachment_image_alt', true );
		$antes[ $id ] = is_string( $previo ) ? $previo : '';

		update_post_meta( $id, '_wp_attachment_image_alt', $alt );
		$hechas++;
	}

	if ( 0 === $hechas ) {
		return new WP_Error( 'klevai_imagenes', __( 'No valid image was found to update.', 'klevai-conector' ), array( 'status' => 400 ) );
	}

	return array(
		'objeto'  => 'imagenes',
		'resumen' => sprintf(
			/* translators: %d: number of images whose alternative text was set. */
			__( 'Alternative text set on %d images', 'klevai-conector' ),
			$hechas
		),
		'antes'   => $antes,
	);
}

/**
 * Undoes imagenes.alt.
 *
 * @param array $antes Snapshot of the previous values.
 * @param array $datos Original action data.
 * @return bool|WP_Error
 */
function klevai_imagenes_alt_deshacer( $antes, $datos ) {
	if ( ! is_array( $antes ) ) {
		return new WP_Error( 'klevai_imagenes', __( 'Nothing to undo.', 'klevai-conector' ), array( 'status' => 400 ) );
	}

	foreach ( $antes as $id => $valor ) {
		$id = absint( $id );
		if ( ! $id ) {
			continue;
		}

		if ( '' === $valor || null === $valor ) {
			delete_post_meta( $id, '_wp_attachment_image_alt' );
		} else {
			update_post_meta( $id, '_wp_attachment_image_alt', $valor );
		}
	}

	return true;
}

add_action( 'klevai_acciones', 'klevai_imagenes_registrar' );
