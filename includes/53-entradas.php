<?php
/**
 * Blog posts: create and update with SEO, featured image, categories, tags and scheduling
 * (actions entrada.crear and entrada.actualizar).
 *
 * @package klevai-conector
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Fields shared by both actions.
 *
 * @return array
 */
function klevai_entradas_campos() {
	return array(
		'titulo'          => array(
			'tipo' => 'texto',
			'max'  => 200,
		),
		'html'            => array(
			'tipo'   => 'html',
			'videos' => true,
		),
		'extracto'        => array(
			'tipo' => 'texto_largo',
			'max'  => 400,
		),
		'slug'            => array(
			'tipo' => 'texto',
			'max'  => 100,
		),
		'estado'          => array(
			'tipo'    => 'lista',
			'valores' => array( 'draft', 'publish', 'future' ),
		),
		'fecha'           => array(
			'tipo' => 'texto',
			'max'  => 40,
		),
		'categorias'      => array(
			'tipo' => 'texto_largo',
			'max'  => 600,
		),
		'categoria_ids'   => array(
			'tipo' => 'texto',
			'max'  => 100,
		),
		'etiquetas'       => array(
			'tipo' => 'texto_largo',
			'max'  => 600,
		),
		'imagen_id'       => array(
			'tipo' => 'entero',
		),
		'imagen_url'      => array(
			'tipo' => 'url',
		),
		'imagen_alt'      => array(
			'tipo' => 'texto',
			'max'  => 125,
		),
		'titulo_seo'      => array(
			'tipo' => 'texto',
			'max'  => 120,
		),
		'descripcion_seo' => array(
			'tipo' => 'texto',
			'max'  => 320,
		),
		'palabra_clave'   => array(
			'tipo' => 'texto',
			'max'  => 100,
		),
		'autor_id'        => array(
			'tipo' => 'entero',
		),
		// Images inside the text that live on other sites are copied to the media library (53c-entradas-extra.php).
		'imagenes_mediateca' => array(
			'tipo' => 'booleano',
		),
	);
}

/**
 * Author chosen for the post (a WordPress user who can write posts). 0 = the connected user, as before.
 *
 * @param array $datos Validated action data.
 * @return int|WP_Error
 */
function klevai_entradas_autor( $datos ) {
	$autor = isset( $datos['autor_id'] ) ? absint( $datos['autor_id'] ) : 0;
	if ( ! $autor ) {
		return 0;
	}

	$usuario = get_userdata( $autor );
	if ( ! $usuario || ! user_can( $usuario, 'edit_posts' ) ) {
		return new WP_Error( 'klevai_entrada', __( 'The chosen author does not exist or cannot write posts.', 'klevai-conector' ), array( 'status' => 400 ) );
	}

	if ( get_current_user_id() !== $autor && ! current_user_can( 'edit_others_posts' ) ) {
		return new WP_Error( 'klevai_entrada', __( 'You are not allowed to publish posts in the name of another user.', 'klevai-conector' ), array( 'status' => 403 ) );
	}

	return $autor;
}

/**
 * Registers entrada.crear and entrada.actualizar.
 */
function klevai_entradas_registrar() {
	$crear               = klevai_entradas_campos();
	$crear['titulo']['obligatorio'] = true;
	$crear['html']['obligatorio']   = true;

	klevai_registrar_accion( 'entrada.crear', array(
		'campos'   => $crear,
		'aplicar'       => 'klevai_entrada_crear_aplicar',
		'deshacer'      => 'klevai_entrada_crear_deshacer',
		'previsualizar' => 'klevai_entrada_crear_previsualizar',
	) );

	$actualizar = array_merge(
		array(
			'post_id' => array(
				'tipo' => 'entero',
			),
			'url'     => array(
				'tipo' => 'url',
			),
		),
		klevai_entradas_campos()
	);

	klevai_registrar_accion( 'entrada.actualizar', array(
		'campos'   => $actualizar,
		'aplicar'       => 'klevai_entrada_actualizar_aplicar',
		'deshacer'      => 'klevai_entrada_actualizar_deshacer',
		'previsualizar' => 'klevai_entrada_actualizar_previsualizar',
	) );
}
add_action( 'klevai_acciones', 'klevai_entradas_registrar' );

/**
 * Builds the wp_insert_post / wp_update_post arguments for the fields that came.
 *
 * @param array $datos Validated action data.
 * @return array|WP_Error
 */
function klevai_entradas_argumentos( $datos ) {
	$args = array();

	if ( isset( $datos['titulo'] ) ) {
		$args['post_title'] = $datos['titulo'];
	}
	if ( isset( $datos['html'] ) ) {
		$args['post_content'] = klevai_html_videos( wp_kses( $datos['html'], klevai_html_permitido_videos() ) );
	}
	if ( isset( $datos['extracto'] ) ) {
		$args['post_excerpt'] = $datos['extracto'];
	}
	if ( isset( $datos['slug'] ) && '' !== $datos['slug'] ) {
		$args['post_name'] = sanitize_title( $datos['slug'] );
	}

	$autor = klevai_entradas_autor( $datos );
	if ( is_wp_error( $autor ) ) {
		return $autor;
	}
	if ( $autor ) {
		$args['post_author'] = $autor;
	}

	$estado = isset( $datos['estado'] ) ? $datos['estado'] : '';
	$fecha  = isset( $datos['fecha'] ) ? trim( $datos['fecha'] ) : '';
	$marca  = 0;

	if ( '' !== $fecha ) {
		$marca = strtotime( $fecha );
		if ( false === $marca ) {
			return new WP_Error( 'klevai_entrada', __( 'The date is not valid. Use a format like 2026-11-03T09:00:00+01:00.', 'klevai-conector' ), array( 'status' => 400 ) );
		}
		$gmt                    = gmdate( 'Y-m-d H:i:s', $marca );
		$args['post_date_gmt']  = $gmt;
		$args['post_date']      = get_date_from_gmt( $gmt );
		$args['edit_date']      = true;
	}

	if ( 'future' === $estado && ( 0 === $marca || $marca <= time() ) ) {
		return new WP_Error( 'klevai_entrada', __( 'To schedule a post, give a date in the future.', 'klevai-conector' ), array( 'status' => 400 ) );
	}

	if ( '' !== $estado ) {
		$args['post_status'] = $estado;
	}

	return $args;
}

/**
 * Looks up (and creates when allowed) the terms named in a comma separated list.
 *
 * @param string $taxonomia Taxonomy.
 * @param string $texto     Comma separated names.
 * @return int[]
 */
function klevai_entradas_terminos( $taxonomia, $texto ) {
	$ids     = array();
	$nombres = array_filter( array_map( 'trim', explode( ',', (string) $texto ) ) );

	foreach ( array_slice( $nombres, 0, 20 ) as $nombre ) {
		$existe = term_exists( $nombre, $taxonomia );

		if ( ! $existe && current_user_can( 'manage_categories' ) ) {
			$existe = wp_insert_term( $nombre, $taxonomia );
		}

		// The term already exists with other capitals: WordPress says which one.
		if ( is_wp_error( $existe ) && $existe->get_error_data( 'term_exists' ) ) {
			$ids[] = (int) $existe->get_error_data( 'term_exists' );
			continue;
		}

		if ( is_wp_error( $existe ) || ! $existe ) {
			continue;
		}

		$ids[] = is_array( $existe ) ? (int) $existe['term_id'] : (int) $existe;
	}

	return array_values( array_unique( $ids ) );
}

/**
 * Downloads an https image into the media library.
 *
 * @param string $url     Image address.
 * @param int    $post_id Post the image is attached to.
 * @return int|WP_Error Attachment id.
 */
function klevai_entradas_descargar_imagen( $url, $post_id ) {
	if ( 0 !== strpos( $url, 'https://' ) ) {
		return new WP_Error( 'klevai_entrada', __( 'The image address must use https.', 'klevai-conector' ), array( 'status' => 400 ) );
	}

	// Only public addresses: WordPress refuses private and local hosts here.
	if ( ! wp_http_validate_url( $url ) ) {
		return new WP_Error( 'klevai_entrada', __( 'The image address is not allowed.', 'klevai-conector' ), array( 'status' => 400 ) );
	}

	require_once ABSPATH . 'wp-admin/includes/file.php';
	require_once ABSPATH . 'wp-admin/includes/media.php';
	require_once ABSPATH . 'wp-admin/includes/image.php';

	$temporal = download_url( $url, 20 );
	if ( is_wp_error( $temporal ) ) {
		return new WP_Error( 'klevai_entrada', __( 'The image could not be downloaded.', 'klevai-conector' ), array( 'status' => 400 ) );
	}

	$nombre = sanitize_file_name( wp_basename( (string) wp_parse_url( $url, PHP_URL_PATH ) ) );
	$tipo   = wp_check_filetype_and_ext( $temporal, $nombre );

	if ( empty( $tipo['type'] ) || 0 !== strpos( $tipo['type'], 'image/' ) || empty( $tipo['ext'] ) ) {
		wp_delete_file( $temporal );
		return new WP_Error( 'klevai_entrada', __( 'The downloaded file is not a valid image.', 'klevai-conector' ), array( 'status' => 400 ) );
	}

	if ( '' === $nombre || pathinfo( $nombre, PATHINFO_EXTENSION ) !== $tipo['ext'] ) {
		$nombre = 'klevai-' . wp_generate_password( 8, false ) . '.' . $tipo['ext'];
	}

	$adjunto = media_handle_sideload(
		array(
			'name'     => $nombre,
			'tmp_name' => $temporal,
		),
		$post_id
	);

	if ( is_wp_error( $adjunto ) ) {
		wp_delete_file( $temporal );
		return new WP_Error( 'klevai_entrada', __( 'The image could not be added to the media library.', 'klevai-conector' ), array( 'status' => 500 ) );
	}

	return (int) $adjunto;
}

/**
 * Applies categories, tags, featured image and SEO fields to a post. What was there before is added to
 * $antes as it goes, so a failure half way can still be rolled back.
 *
 * @param int   $post_id Post id.
 * @param array $datos   Validated action data.
 * @param array $antes   What to restore on undo (filled in here).
 * @return true|WP_Error
 */
function klevai_entradas_aplicar_extras( $post_id, $datos, &$antes ) {
	if ( isset( $datos['categorias'] ) || isset( $datos['categoria_ids'] ) ) {
		$antes['categorias'] = array_map( 'intval', wp_get_post_terms( $post_id, 'category', array( 'fields' => 'ids' ) ) );
		$ids                 = isset( $datos['categorias'] ) ? klevai_entradas_terminos( 'category', $datos['categorias'] ) : array();

		// Categories that already exist can also come by id, so the panel can reuse the one it found.
		if ( isset( $datos['categoria_ids'] ) ) {
			foreach ( array_slice( explode( ',', $datos['categoria_ids'] ), 0, 10 ) as $id_categoria ) {
				$id_categoria = absint( $id_categoria );
				if ( $id_categoria && term_exists( $id_categoria, 'category' ) ) {
					$ids[] = $id_categoria;
				}
			}
		}

		// If nothing could be resolved the post keeps the categories it had.
		if ( ! empty( $ids ) ) {
			wp_set_post_terms( $post_id, array_values( array_unique( $ids ) ), 'category' );
		}
	}

	if ( isset( $datos['etiquetas'] ) ) {
		$antes['etiquetas'] = array_map( 'intval', wp_get_post_terms( $post_id, 'post_tag', array( 'fields' => 'ids' ) ) );
		wp_set_post_terms( $post_id, klevai_entradas_terminos( 'post_tag', $datos['etiquetas'] ), 'post_tag' );
	}

	if ( isset( $datos['imagen_id'] ) || ! empty( $datos['imagen_url'] ) ) {
		$antes['imagen'] = (int) get_post_thumbnail_id( $post_id );
		$adjunto         = isset( $datos['imagen_id'] ) ? absint( $datos['imagen_id'] ) : 0;

		if ( ! $adjunto && ! empty( $datos['imagen_url'] ) ) {
			$adjunto = klevai_entradas_descargar_imagen( $datos['imagen_url'], $post_id );
			if ( is_wp_error( $adjunto ) ) {
				return $adjunto;
			}
		}

		if ( $adjunto ) {
			if ( ! wp_attachment_is_image( $adjunto ) ) {
				return new WP_Error( 'klevai_entrada', __( 'The featured image is not a valid image of the media library.', 'klevai-conector' ), array( 'status' => 400 ) );
			}
			set_post_thumbnail( $post_id, $adjunto );
			// The alternative text of an image that already has one is left alone (it may be used elsewhere).
			if ( isset( $datos['imagen_alt'] ) && '' !== $datos['imagen_alt'] && '' === (string) get_post_meta( $adjunto, '_wp_attachment_image_alt', true ) ) {
				update_post_meta( $adjunto, '_wp_attachment_image_alt', $datos['imagen_alt'] );
			}
		} else {
			delete_post_thumbnail( $post_id );
		}
	}

	$seo = array();
	if ( isset( $datos['titulo_seo'] ) ) {
		$seo['titulo'] = $datos['titulo_seo'];
	}
	if ( isset( $datos['descripcion_seo'] ) ) {
		$seo['descripcion'] = $datos['descripcion_seo'];
	}
	if ( isset( $datos['palabra_clave'] ) ) {
		$seo['palabra_clave'] = $datos['palabra_clave'];
	}

	if ( $seo ) {
		$seo['post_id'] = $post_id;
		$resultado      = klevai_seo_aplicar( $seo );
		if ( is_wp_error( $resultado ) ) {
			return $resultado;
		}
		$antes['seo'] = isset( $resultado['antes'] ) ? $resultado['antes'] : array();
	}

	return true;
}

/**
 * Permission needed for the requested status.
 *
 * @param string $estado draft, publish or future.
 * @return bool
 */
function klevai_entradas_puede( $estado ) {
	if ( 'publish' === $estado || 'future' === $estado ) {
		return current_user_can( 'publish_posts' );
	}

	return current_user_can( 'edit_posts' );
}

/**
 * Action entrada.crear.
 *
 * @param array $datos Validated action data.
 * @return array|WP_Error
 */
function klevai_entrada_crear_aplicar( $datos ) {
	$estado = isset( $datos['estado'] ) ? $datos['estado'] : 'draft';

	if ( ! klevai_entradas_puede( $estado ) ) {
		return new WP_Error( 'klevai_entrada', __( 'You are not allowed to create posts.', 'klevai-conector' ), array( 'status' => 403 ) );
	}

	$args = klevai_entradas_argumentos( $datos );
	if ( is_wp_error( $args ) ) {
		return $args;
	}

	$args['post_type']   = 'post';
	$args['post_status'] = $estado;

	// With the block editor the new post goes in blocks, not in one "Classic" block (53b-entradas-bloques.php).
	if ( isset( $args['post_content'] ) && klevai_bloques_usa_editor() ) {
		$args['post_content'] = klevai_html_a_bloques( $args['post_content'] );
	}

	$post_id = wp_insert_post( wp_slash( $args ), true );
	if ( is_wp_error( $post_id ) || ! $post_id ) {
		return new WP_Error( 'klevai_entrada', __( 'Could not create the post.', 'klevai-conector' ), array( 'status' => 500 ) );
	}

	$post_id = (int) $post_id;
	$parcial = array();
	$extras  = klevai_entradas_aplicar_extras( $post_id, $datos, $parcial );

	if ( is_wp_error( $extras ) ) {
		// Nothing half-finished is left published: the post we just made goes to the trash (never deleted for good).
		wp_trash_post( $post_id );
		return $extras;
	}

	$imagenes = ! empty( $datos['imagenes_mediateca'] ) ? klevai_entradas_subir_imagenes_cuerpo( $post_id ) : array();
	$enlace   = (string) get_permalink( $post_id );

	return array(
		'extra'   => $imagenes,
		'objeto'  => 'post:' . $post_id,
		'resumen' => sprintf(
			/* translators: 1: post title, 2: post ID. */
			__( 'Post "%1$s" created (ID %2$d).', 'klevai-conector' ),
			get_the_title( $post_id ),
			$post_id
		),
		'antes'   => array(
			'modo'    => 'creado',
			'post_id' => $post_id,
		),
		'id'      => $post_id,
		'enlace'  => $enlace,
	);
}

/**
 * Undo for entrada.crear: the post goes to the trash.
 *
 * @param array $antes State saved when applying.
 * @param array $datos Original data (unused).
 * @return bool|WP_Error
 */
function klevai_entrada_crear_deshacer( $antes, $datos ) {
	unset( $datos );

	$post_id = isset( $antes['post_id'] ) ? absint( $antes['post_id'] ) : 0;
	if ( ! $post_id ) {
		return false;
	}

	if ( ! current_user_can( 'delete_post', $post_id ) ) {
		return new WP_Error( 'klevai_entrada', __( 'You are not allowed to move this post to the trash.', 'klevai-conector' ), array( 'status' => 403 ) );
	}

	if ( ! defined( 'EMPTY_TRASH_DAYS' ) || ! EMPTY_TRASH_DAYS ) {
		return new WP_Error( 'klevai_entrada', __( 'The trash is disabled, so the post would be deleted permanently.', 'klevai-conector' ), array( 'status' => 400 ) );
	}

	if ( ! wp_trash_post( $post_id ) ) {
		return new WP_Error( 'klevai_entrada', __( 'Could not move the post to the trash.', 'klevai-conector' ), array( 'status' => 500 ) );
	}

	return true;
}

/**
 * Keeps the previous content of a post outside the change log (it can be long).
 * Only the last five are kept per post.
 *
 * @param int    $post_id   Post id.
 * @param string $contenido Content before the change.
 * @return string Token to find it again on undo.
 */
function klevai_entradas_guardar_contenido_previo( $post_id, $contenido ) {
	$guardados = get_post_meta( $post_id, '_klevai_contenido_previo', true );
	if ( ! is_array( $guardados ) ) {
		$guardados = array();
	}

	$token               = wp_generate_password( 12, false );
	$guardados[ $token ] = $contenido;

	if ( count( $guardados ) > 5 ) {
		$guardados = array_slice( $guardados, -5, null, true );
	}

	update_post_meta( $post_id, '_klevai_contenido_previo', $guardados );

	return $token;
}

/**
 * Action entrada.actualizar.
 *
 * @param array $datos Validated action data.
 * @return array|WP_Error
 */
function klevai_entrada_actualizar_aplicar( $datos ) {
	$post_id = isset( $datos['post_id'] ) ? absint( $datos['post_id'] ) : 0;
	if ( ! $post_id && ! empty( $datos['url'] ) ) {
		$post_id = url_to_postid( $datos['url'] );
	}

	if ( ! $post_id ) {
		return new WP_Error( 'klevai_entrada', __( 'The post was not found. Give its ID or its address.', 'klevai-conector' ), array( 'status' => 404 ) );
	}

	$post = klevai_post_valido( $post_id );
	if ( is_wp_error( $post ) ) {
		return $post;
	}

	if ( ! current_user_can( 'edit_post', $post_id ) ) {
		return new WP_Error( 'klevai_entrada', __( 'You are not allowed to edit this content.', 'klevai-conector' ), array( 'status' => 403 ) );
	}

	if ( isset( $datos['estado'] ) && ! klevai_entradas_puede( $datos['estado'] ) ) {
		return new WP_Error( 'klevai_entrada', __( 'You are not allowed to publish posts.', 'klevai-conector' ), array( 'status' => 403 ) );
	}

	$args = klevai_entradas_argumentos( $datos );
	if ( is_wp_error( $args ) ) {
		return $args;
	}

	$antes = array(
		'modo'    => 'actualizado',
		'post_id' => $post_id,
	);

	if ( array_intersect_key( $args, array_flip( array( 'post_title', 'post_content', 'post_excerpt', 'post_name', 'post_status', 'post_date', 'post_author' ) ) ) ) {
		$antes['campos'] = array(
			'post_title'    => $post->post_title,
			'post_excerpt'  => $post->post_excerpt,
			'post_name'     => $post->post_name,
			'post_status'   => $post->post_status,
			'post_date'     => $post->post_date,
			'post_date_gmt' => $post->post_date_gmt,
			'post_author'   => (int) $post->post_author,
		);

		if ( isset( $args['post_content'] ) ) {
			$antes['contenido'] = klevai_entradas_guardar_contenido_previo( $post_id, $post->post_content );
		}

		$args['ID'] = $post_id;
		$resultado  = wp_update_post( wp_slash( $args ), true );
		if ( is_wp_error( $resultado ) || ! $resultado ) {
			return new WP_Error( 'klevai_entrada', __( 'Could not update the post.', 'klevai-conector' ), array( 'status' => 500 ) );
		}
	}

	$extras = array();
	$fallo  = klevai_entradas_aplicar_extras( $post_id, $datos, $extras );
	if ( is_wp_error( $fallo ) ) {
		// A step failed after others were done: everything is put back, so the post is not left half changed.
		klevai_entrada_actualizar_deshacer( array_merge( $antes, $extras ), array() );
		return $fallo;
	}

	$imagenes = ! empty( $datos['imagenes_mediateca'] ) ? klevai_entradas_subir_imagenes_cuerpo( $post_id ) : array();

	return array(
		'extra'   => $imagenes,
		'objeto'  => 'post:' . $post_id,
		'resumen' => sprintf(
			/* translators: 1: post title, 2: post ID. */
			__( 'Post "%1$s" updated (ID %2$d).', 'klevai-conector' ),
			get_the_title( $post_id ),
			$post_id
		),
		'antes'   => array_merge( $antes, $extras ),
		'id'      => $post_id,
		'enlace'  => (string) get_permalink( $post_id ),
	);
}

/**
 * Undo for entrada.actualizar: puts back what was there.
 *
 * @param array $antes State saved when applying.
 * @param array $datos Original data (unused).
 * @return bool|WP_Error
 */
function klevai_entrada_actualizar_deshacer( $antes, $datos ) {
	unset( $datos );

	$post_id = isset( $antes['post_id'] ) ? absint( $antes['post_id'] ) : 0;
	if ( ! $post_id ) {
		return false;
	}

	if ( ! current_user_can( 'edit_post', $post_id ) ) {
		return new WP_Error( 'klevai_entrada', __( 'You are not allowed to edit this content.', 'klevai-conector' ), array( 'status' => 403 ) );
	}

	if ( isset( $antes['campos'] ) && is_array( $antes['campos'] ) ) {
		$restaurar              = $antes['campos'];
		$restaurar['ID']        = $post_id;
		$restaurar['edit_date'] = true;

		if ( isset( $antes['contenido'] ) ) {
			$guardados = get_post_meta( $post_id, '_klevai_contenido_previo', true );
			if ( ! is_array( $guardados ) || ! isset( $guardados[ $antes['contenido'] ] ) ) {
				return new WP_Error( 'klevai_entrada', __( 'The previous content is no longer available.', 'klevai-conector' ), array( 'status' => 410 ) );
			}
			$restaurar['post_content'] = $guardados[ $antes['contenido'] ];
			unset( $guardados[ $antes['contenido'] ] );
			update_post_meta( $post_id, '_klevai_contenido_previo', $guardados );
		}

		$resultado = wp_update_post( wp_slash( $restaurar ), true );
		if ( is_wp_error( $resultado ) || ! $resultado ) {
			return new WP_Error( 'klevai_entrada', __( 'Could not restore the post.', 'klevai-conector' ), array( 'status' => 500 ) );
		}
	}

	if ( isset( $antes['categorias'] ) ) {
		wp_set_post_terms( $post_id, array_map( 'intval', (array) $antes['categorias'] ), 'category' );
	}

	if ( isset( $antes['etiquetas'] ) ) {
		wp_set_post_terms( $post_id, array_map( 'intval', (array) $antes['etiquetas'] ), 'post_tag' );
	}

	if ( array_key_exists( 'imagen', $antes ) ) {
		if ( absint( $antes['imagen'] ) ) {
			set_post_thumbnail( $post_id, absint( $antes['imagen'] ) );
		} else {
			delete_post_thumbnail( $post_id );
		}
	}

	if ( isset( $antes['seo'] ) && is_array( $antes['seo'] ) ) {
		$resultado = klevai_seo_deshacer( $antes['seo'], array( 'post_id' => $post_id ) );
		if ( is_wp_error( $resultado ) ) {
			return $resultado;
		}
	}

	return true;
}
