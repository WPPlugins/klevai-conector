<?php
/**
 * Subir imágenes a la mediateca (petición de Alejandra 3.3): por dirección https (Drive, otra web…) o
 * enviando el archivo en base64, con nombre de archivo, alt, título y leyenda; opcional pasar a WebP y
 * limitar el ancho. Solo imágenes y como mucho 10 MB. Deshacer la manda a la papelera solo si no se usa.
 *
 * @package klevai-conector
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'KLEVAI_IMAGEN_MAX', 10 * 1024 * 1024 );

/** Nombre final del archivo: el pedido (limpio) o el de la dirección, con la extensión real. */
function klevai_imagen_nombre( $datos, $ext = '' ) {
	$nombre = ! empty( $datos['nombre_archivo'] ) ? (string) $datos['nombre_archivo'] : '';
	if ( '' === $nombre && ! empty( $datos['url'] ) ) {
		$nombre = wp_basename( (string) wp_parse_url( $datos['url'], PHP_URL_PATH ) );
	}
	$nombre = sanitize_file_name( remove_accents( pathinfo( $nombre, PATHINFO_FILENAME ) ) );
	if ( '' === $nombre ) {
		$nombre = 'imagen-' . gmdate( 'Ymd-His' );
	}

	return $ext ? $nombre . '.' . $ext : $nombre;
}

function klevai_imagen_comprobar( $datos ) {
	if ( empty( $datos['url'] ) && empty( $datos['base64'] ) ) {
		return new WP_Error( 'klevai_imagen', __( 'Send the image address (url) or the file (base64).', 'klevai-conector' ), array( 'status' => 400 ) );
	}
	if ( ! empty( $datos['url'] ) && ( 0 !== strpos( $datos['url'], 'https://' ) || ! wp_http_validate_url( $datos['url'] ) ) ) {
		return new WP_Error( 'klevai_imagen', __( 'The image address must be public and use https.', 'klevai-conector' ), array( 'status' => 400 ) );
	}
	if ( ! empty( $datos['base64'] ) && strlen( $datos['base64'] ) > KLEVAI_IMAGEN_MAX * 4 / 3 + 4 ) {
		return new WP_Error( 'klevai_imagen', __( 'The image is larger than 10 MB.', 'klevai-conector' ), array( 'status' => 400 ) );
	}

	return true;
}

/** Deja la imagen en un archivo temporal. Devuelve la ruta o WP_Error. */
function klevai_imagen_temporal( $datos ) {
	require_once ABSPATH . 'wp-admin/includes/file.php';
	if ( ! empty( $datos['base64'] ) ) {
		$crudo = base64_decode( preg_replace( '#^data:[^,]+,#', '', (string) $datos['base64'] ), true );
		if ( false === $crudo || '' === $crudo ) {
			return new WP_Error( 'klevai_imagen', __( 'The file is not valid base64.', 'klevai-conector' ), array( 'status' => 400 ) );
		}
		$temporal = wp_tempnam( 'klevai-imagen' );
		file_put_contents( $temporal, $crudo ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents
	} else {
		$temporal = download_url( $datos['url'], 20 );
		if ( is_wp_error( $temporal ) ) {
			/* translators: %s: reason */
			return new WP_Error( 'klevai_imagen', sprintf( __( 'The image could not be downloaded: %s', 'klevai-conector' ), $temporal->get_error_message() ), array( 'status' => 400 ) );
		}
	}
	if ( filesize( $temporal ) > KLEVAI_IMAGEN_MAX ) {
		wp_delete_file( $temporal );
		return new WP_Error( 'klevai_imagen', __( 'The image is larger than 10 MB.', 'klevai-conector' ), array( 'status' => 400 ) );
	}

	return $temporal;
}

function klevai_imagen_subir_previsualizar( $datos ) {
	$ok = klevai_imagen_comprobar( $datos );
	if ( is_wp_error( $ok ) ) {
		return $ok;
	}
	$avisos = array();
	if ( empty( $datos['alt'] ) ) {
		$avisos[] = __( 'The image has no alternative text (alt).', 'klevai-conector' );
	}

	return array(
		'cambios' => array( array( 'objeto' => 'mediateca', 'campo' => 'imagen', 'antes' => '', 'despues' => klevai_imagen_nombre( $datos, ! empty( $datos['webp'] ) ? 'webp' : '' ) ) ),
		'avisos'  => $avisos,
	);
}

/**
 * imagenes.subir: la sube, le pone alt, título y leyenda, y devuelve su id y su dirección.
 */
function klevai_imagen_subir_aplicar( $datos ) {
	$ok = klevai_imagen_comprobar( $datos );
	if ( is_wp_error( $ok ) ) {
		return $ok;
	}
	$temporal = klevai_imagen_temporal( $datos );
	if ( is_wp_error( $temporal ) ) {
		return $temporal;
	}
	require_once ABSPATH . 'wp-admin/includes/media.php';
	require_once ABSPATH . 'wp-admin/includes/image.php';

	// Solo imágenes, por su contenido real (no por la extensión que diga el nombre).
	$tipo = wp_get_image_mime( $temporal );
	$exts = array( 'image/jpeg' => 'jpg', 'image/png' => 'png', 'image/gif' => 'gif', 'image/webp' => 'webp', 'image/avif' => 'avif' );
	if ( ! $tipo || ! isset( $exts[ $tipo ] ) ) {
		wp_delete_file( $temporal );
		return new WP_Error( 'klevai_imagen', __( 'The file is not an image (JPG, PNG, GIF, WebP or AVIF).', 'klevai-conector' ), array( 'status' => 400 ) );
	}
	$ext = $exts[ $tipo ];

	// WebP y ancho máximo, si se piden y el servidor sabe hacerlo.
	$ancho = isset( $datos['ancho_max'] ) ? absint( $datos['ancho_max'] ) : 0;
	if ( ! empty( $datos['webp'] ) || $ancho ) {
		$editor = wp_get_image_editor( $temporal );
		if ( ! is_wp_error( $editor ) ) {
			if ( $ancho ) {
				$editor->resize( $ancho, null, false );
			}
			$destino = ! empty( $datos['webp'] ) && $editor->supports_mime_type( 'image/webp' ) ? 'image/webp' : $tipo;
			$hecho   = $editor->save( $temporal . '.' . $exts[ $destino ], $destino );
			if ( ! is_wp_error( $hecho ) ) {
				wp_delete_file( $temporal );
				$temporal = $hecho['path'];
				$ext      = $exts[ $destino ];
			}
		}
	}

	$adjunto = media_handle_sideload( array( 'name' => klevai_imagen_nombre( $datos, $ext ), 'tmp_name' => $temporal ), 0, isset( $datos['titulo'] ) ? $datos['titulo'] : null );
	if ( is_wp_error( $adjunto ) ) {
		wp_delete_file( $temporal );
		/* translators: %s: reason */
		return new WP_Error( 'klevai_imagen', sprintf( __( 'The image could not be added to the media library: %s', 'klevai-conector' ), $adjunto->get_error_message() ), array( 'status' => 500 ) );
	}
	$adjunto = (int) $adjunto;
	if ( isset( $datos['alt'] ) ) {
		update_post_meta( $adjunto, '_wp_attachment_image_alt', $datos['alt'] );
	}
	if ( isset( $datos['leyenda'] ) ) {
		wp_update_post( array( 'ID' => $adjunto, 'post_excerpt' => $datos['leyenda'] ) );
	}
	$direccion = (string) wp_get_attachment_url( $adjunto );

	return array(
		'objeto'  => 'post:' . $adjunto,
		/* translators: %s: file name */
		'resumen' => sprintf( __( 'Image "%s" added to the media library.', 'klevai-conector' ), wp_basename( $direccion ) ),
		'antes'   => array( 'adjunto' => $adjunto ),
		'id'      => $adjunto,
		'enlace'  => $direccion,
	);
}

/**
 * Deshacer: a la papelera solo si no se usa (ni como destacada ni en ningún contenido). Nunca se borra del todo.
 */
function klevai_imagen_subir_deshacer( $antes ) {
	$id = isset( $antes['adjunto'] ) ? absint( $antes['adjunto'] ) : 0;
	if ( ! $id || 'attachment' !== get_post_type( $id ) ) {
		return new WP_Error( 'klevai_imagen', __( 'The image is no longer in the media library.', 'klevai-conector' ), array( 'status' => 404 ) );
	}
	$archivo = wp_basename( (string) wp_get_attachment_url( $id ) );
	$destaca = get_posts( array( 'post_type' => 'any', 'numberposts' => 1, 'fields' => 'ids', 'meta_key' => '_thumbnail_id', 'meta_value' => $id ) );
	$en_uso  = get_posts( array( 'post_type' => 'any', 'numberposts' => 1, 'fields' => 'ids', 's' => $archivo ) );
	if ( $destaca || $en_uso ) {
		return new WP_Error( 'imagen_en_uso', __( 'The image is used on the site: it is kept. Remove it from those pages first.', 'klevai-conector' ), array( 'status' => 409 ) );
	}
	if ( ! defined( 'MEDIA_TRASH' ) || ! MEDIA_TRASH ) {
		return new WP_Error( 'sin_papelera', __( 'The media trash is disabled on this site, so the image would be deleted for good: it is kept.', 'klevai-conector' ), array( 'status' => 409 ) );
	}

	return wp_trash_post( $id ) ? true : new WP_Error( 'klevai_imagen', __( 'Could not move the image to the trash.', 'klevai-conector' ), array( 'status' => 500 ) );
}

add_action( 'klevai_acciones', 'klevai_imagen_subir_registrar' );
function klevai_imagen_subir_registrar() {
	klevai_registrar_accion( 'imagenes.subir', array(
		'campos'        => array(
			'url'            => array( 'tipo' => 'url' ),
			'base64'         => array( 'tipo' => 'texto_largo', 'max' => 14000000 ),
			'nombre_archivo' => array( 'tipo' => 'texto', 'max' => 120 ),
			'alt'            => array( 'tipo' => 'texto', 'max' => 250 ),
			'titulo'         => array( 'tipo' => 'texto', 'max' => 200 ),
			'leyenda'        => array( 'tipo' => 'texto', 'max' => 500 ),
			'webp'           => array( 'tipo' => 'booleano' ),
			'ancho_max'      => array( 'tipo' => 'entero' ),
		),
		'secretos'      => array( 'base64' ),
		'previsualizar' => 'klevai_imagen_subir_previsualizar',
		'aplicar'       => 'klevai_imagen_subir_aplicar',
		'deshacer'      => 'klevai_imagen_subir_deshacer',
	) );
}
