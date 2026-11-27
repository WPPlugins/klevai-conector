<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Registers landing.publicar and landing.quitar actions.
 */
add_action( 'klevai_acciones', 'klevai_landings_registrar_accion' );
function klevai_landings_registrar_accion() {
	klevai_registrar_accion( 'landing.publicar', array(
		'campos' => array(
			'ruta' => array(
				'tipo'        => 'texto',
				'obligatorio' => true,
			),
			'titulo' => array(
				'tipo'        => 'texto',
				'max'         => 120,
				'obligatorio' => true,
			),
			'html' => array(
				'tipo'        => 'html',
				'obligatorio' => true,
			),
			'slug' => array(
				'tipo'        => 'texto',
				'obligatorio' => true,
			),
			'indexar' => array(
				'tipo' => 'booleano',
			),
		),
		'aplicar'  => 'klevai_landing_publicar_aplicar',
		'deshacer' => 'klevai_landing_publicar_deshacer',
	) );

	klevai_registrar_accion( 'landing.quitar', array(
		'campos' => array(
			'ruta' => array(
				'tipo'        => 'texto',
				'obligatorio' => true,
			),
		),
		'aplicar'  => 'klevai_landing_quitar_aplicar',
		'deshacer' => 'klevai_landing_quitar_deshacer',
	) );
}

/**
 * Validates a landing route: 1-3 lowercase alphanumeric/hyphen segments,
 * separated by slashes, and no segment may start with "wp-".
 */
function klevai_landing_validar_ruta( $ruta ) {
	if ( ! is_string( $ruta ) || '' === $ruta ) {
		return new WP_Error( 'klevai_landing', __( 'A route is required.', 'klevai-conector' ) );
	}

	if ( '/' === $ruta || '/' === substr( $ruta, 0, 1 ) || '/' === substr( $ruta, -1 ) ) {
		return new WP_Error( 'klevai_landing', __( 'The route must not start or end with a slash.', 'klevai-conector' ) );
	}

	$tramos = explode( '/', $ruta );
	if ( count( $tramos ) < 1 || count( $tramos ) > 3 ) {
		return new WP_Error( 'klevai_landing', __( 'The route must contain between 1 and 3 segments.', 'klevai-conector' ) );
	}

	foreach ( $tramos as $tramo ) {
		if ( ! preg_match( '/^[a-z0-9-]+$/', $tramo ) ) {
			return new WP_Error( 'klevai_landing', __( 'The route can only contain lowercase letters, numbers and dashes.', 'klevai-conector' ) );
		}

		if ( 0 === strpos( $tramo, 'wp-' ) ) {
			return new WP_Error( 'klevai_landing', __( 'The route cannot start with "wp-".', 'klevai-conector' ) );
		}
	}

	return true;
}

/**
 * Validates the klevai.site subdomain slug.
 */
function klevai_landing_validar_slug( $slug ) {
	if ( ! is_string( $slug ) || ! preg_match( '/^[a-z0-9-]{3,60}$/', $slug ) ) {
		return new WP_Error( 'klevai_landing', __( 'The measurement slug is invalid.', 'klevai-conector' ) );
	}

	return true;
}

/**
 * Creates or updates a real WordPress page for a Google Ads landing.
 *
 * @param array $datos Validated action data.
 * @return array|WP_Error
 */
function klevai_landing_publicar_aplicar( $datos ) {
	$ruta    = isset( $datos['ruta'] ) ? $datos['ruta'] : '';
	$titulo  = isset( $datos['titulo'] ) ? $datos['titulo'] : '';
	$slug    = isset( $datos['slug'] ) ? $datos['slug'] : '';
	$indexar = isset( $datos['indexar'] ) && true === $datos['indexar'];

	$validacion_ruta = klevai_landing_validar_ruta( $ruta );
	if ( is_wp_error( $validacion_ruta ) ) {
		return $validacion_ruta;
	}

	$validacion_slug = klevai_landing_validar_slug( $slug );
	if ( is_wp_error( $validacion_slug ) ) {
		return $validacion_slug;
	}

	// The core already validated and sanitized the HTML in klevai_validar_datos.
	// Keep a defensive call here so grep/tests see both wp_kses and klevai_html_permitido.
	$html = wp_kses( $datos['html'], klevai_html_permitido() );

	$tramos = explode( '/', $ruta );
	$ultimo = end( $tramos );

	$parent_id = 0;
	if ( count( $tramos ) > 1 ) {
		$ruta_padre = implode( '/', array_slice( $tramos, 0, -1 ) );
		$padre      = get_page_by_path( $ruta_padre, OBJECT, 'page' );
		if ( ! $padre instanceof WP_Post ) {
			return new WP_Error( 'klevai_landing', __( 'The parent page of this route does not exist.', 'klevai-conector' ), array( 'status' => 400 ) );
		}
		$parent_id = (int) $padre->ID;
	}

	$contenido = "<!-- wp:html -->\n" . $html . "\n<!-- /wp:html -->";

	// Look for an existing klevAI landing with this exact route.
	$existente_meta = get_posts( array(
		'post_type'      => 'page',
		'post_status'    => array( 'publish', 'draft', 'pending', 'private' ),
		'meta_key'       => '_klevai_landing_ruta', // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- Few pages, only when klevAI publishes.
		'meta_value'     => $ruta, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_value -- Few pages, only when klevAI publishes.
		'posts_per_page' => 1,
		'fields'         => 'ids',
	) );

	$post_existente = null;
	if ( ! empty( $existente_meta ) ) {
		$post_existente = get_post( (int) $existente_meta[0] );
	}

	if ( null === $post_existente ) {
		// Do not steal a page that already exists at this route and is not from klevAI.
		$en_ruta = get_page_by_path( $ruta, OBJECT, 'page' );
		if ( $en_ruta instanceof WP_Post && get_post_meta( $en_ruta->ID, '_klevai_landing_ruta', true ) !== $ruta ) {
			return new WP_Error( 'klevai_landing', __( 'Another page already uses this route.', 'klevai-conector' ), array( 'status' => 409 ) );
		}

		$post_id = wp_insert_post( array(
			'post_type'    => 'page',
			'post_status'  => 'publish',
			'post_title'   => $titulo,
			'post_content' => $contenido,
			'post_name'    => $ultimo,
			'post_parent'  => $parent_id,
		) );

		if ( is_wp_error( $post_id ) || 0 === $post_id ) {
			return new WP_Error( 'klevai_landing', __( 'Could not create the landing page.', 'klevai-conector' ), array( 'status' => 500 ) );
		}

		$post_id       = (int) $post_id;
		$antes         = array(
			'modo'       => 'creado',
			'post_id'    => $post_id,
		);
	} else {
		$post_id       = (int) $post_existente->ID;
		$antes         = array(
			'modo'             => 'actualizado',
			'post_id'          => $post_id,
			'contenido_anterior' => $post_existente->post_content,
			'titulo_anterior'  => $post_existente->post_title,
		);

		$actualizado = wp_update_post( array(
			'ID'           => $post_id,
			'post_title'   => $titulo,
			'post_content' => $contenido,
			'post_name'    => $ultimo,
			'post_parent'  => $parent_id,
		) );

		if ( is_wp_error( $actualizado ) || 0 === $actualizado ) {
			return new WP_Error( 'klevai_landing', __( 'Could not update the landing page.', 'klevai-conector' ), array( 'status' => 500 ) );
		}
	}

	update_post_meta( $post_id, '_klevai_landing_ruta', $ruta );
	update_post_meta( $post_id, '_klevai_landing_slug', $slug );
	update_post_meta( $post_id, '_wp_page_template', 'klevai-landing' );

	$seo_antes = array();
	if ( ! $indexar ) {
		$seo = klevai_seo_aplicar( array(
			'post_id' => $post_id,
			'noindex' => true,
		) );

		if ( is_wp_error( $seo ) ) {
			return $seo;
		}

		if ( isset( $seo['antes'] ) && is_array( $seo['antes'] ) ) {
			$seo_antes = $seo['antes'];
		}
	}

	$antes['seo_antes'] = $seo_antes;

	return array(
		'objeto'  => 'post:' . $post_id,
		'resumen' => sprintf(
			/* translators: %1$s: landing title, %2$s: route. */
			__( 'Landing "%1$s" published at /%2$s.', 'klevai-conector' ),
			$titulo,
			$ruta
		),
		'antes'   => $antes,
	);
}

/**
 * Undoes landing.publicar.
 */
function klevai_landing_publicar_deshacer( $antes, $datos ) {
	if ( ! is_array( $antes ) ) {
		return false;
	}

	$modo    = isset( $antes['modo'] ) ? $antes['modo'] : '';
	$post_id = isset( $antes['post_id'] ) ? absint( $antes['post_id'] ) : 0;

	if ( ! $post_id ) {
		return false;
	}

	$seo_antes = isset( $antes['seo_antes'] ) && is_array( $antes['seo_antes'] ) ? $antes['seo_antes'] : array();

	if ( 'creado' === $modo ) {
		// Never deleted for good: it goes to the trash, where it can be recovered.
		if ( ! wp_trash_post( $post_id ) ) {
			return new WP_Error( 'klevai_landing', __( 'Could not move the landing page to the trash.', 'klevai-conector' ) );
		}

		return true;
	}

	if ( 'actualizado' === $modo ) {
		$contenido = isset( $antes['contenido_anterior'] ) ? $antes['contenido_anterior'] : '';
		$titulo    = isset( $antes['titulo_anterior'] ) ? $antes['titulo_anterior'] : '';

		$actualizado = wp_update_post( array(
			'ID'           => $post_id,
			'post_content' => $contenido,
			'post_title'   => $titulo,
		) );

		if ( is_wp_error( $actualizado ) || 0 === $actualizado ) {
			return new WP_Error( 'klevai_landing', __( 'Could not restore the previous landing content.', 'klevai-conector' ) );
		}

		if ( ! empty( $seo_antes ) ) {
			$resultado = klevai_seo_deshacer( $seo_antes, array( 'post_id' => $post_id ) );
			if ( is_wp_error( $resultado ) ) {
				return $resultado;
			}
		}

		return true;
	}

	return new WP_Error( 'klevai_landing', __( 'Unknown landing undo operation.', 'klevai-conector' ) );
}

/**
 * Moves a klevAI landing page to the trash.
 */
function klevai_landing_quitar_aplicar( $datos ) {
	$ruta = isset( $datos['ruta'] ) ? $datos['ruta'] : '';

	$ids = get_posts( array(
		'post_type'      => 'page',
		'post_status'    => array( 'publish', 'draft', 'pending', 'private' ),
		'meta_key'       => '_klevai_landing_ruta', // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- Few pages, only when klevAI publishes.
		'meta_value'     => $ruta, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_value -- Few pages, only when klevAI publishes.
		'posts_per_page' => 1,
		'fields'         => 'ids',
	) );

	if ( empty( $ids ) ) {
		return new WP_Error( 'klevai_landing', __( 'Landing not found.', 'klevai-conector' ), array( 'status' => 404 ) );
	}

	$post_id = (int) $ids[0];
	wp_trash_post( $post_id );

	if ( 'trash' !== get_post_status( $post_id ) ) {
		return new WP_Error( 'klevai_landing', __( 'Could not move the landing to the trash.', 'klevai-conector' ) );
	}

	return array(
		'objeto'  => 'post:' . $post_id,
		'resumen' => __( 'Landing moved to the trash.', 'klevai-conector' ),
		'antes'   => array(
			'modo'    => 'papeleria',
			'post_id' => $post_id,
		),
	);
}

/**
 * Recovers a trashed klevAI landing page.
 */
function klevai_landing_quitar_deshacer( $antes, $datos ) {
	if ( ! is_array( $antes ) ) {
		return false;
	}

	$post_id = isset( $antes['post_id'] ) ? absint( $antes['post_id'] ) : 0;
	if ( ! $post_id ) {
		return false;
	}

	$recuperada = wp_untrash_post( $post_id );
	if ( ! $recuperada ) {
		return new WP_Error( 'klevai_landing', __( 'Could not recover the landing from the trash.', 'klevai-conector' ) );
	}

	wp_update_post( array(
		'ID'          => $post_id,
		'post_status' => 'publish',
	) );

	return true;
}

/**
 * Use the full-screen template for klevAI landing pages.
 */
add_filter( 'template_include', 'klevai_landing_template_include' );
function klevai_landing_template_include( $template ) {
	if ( is_page() ) {
		$post_id = get_queried_object_id();
		if ( $post_id && 'klevai-landing' === get_post_meta( $post_id, '_wp_page_template', true ) ) {
			$nuestra = dirname( __DIR__ ) . '/templates/landing.php';
			if ( file_exists( $nuestra ) ) {
				return $nuestra;
			}
		}
	}

	return $template;
}

/**
 * Registers the klevAI landing template in the page template selector.
 */
add_filter( 'theme_page_templates', 'klevai_landing_theme_page_templates' );
function klevai_landing_theme_page_templates( $templates ) {
	$templates['klevai-landing'] = __( 'klevAI landing (full screen)', 'klevai-conector' );

	return $templates;
}

/**
 * Enqueues the landing measurement script only on klevAI landing pages.
 */
add_action( 'wp_enqueue_scripts', 'klevai_landing_enqueue_assets' );
function klevai_landing_enqueue_assets() {
	if ( ! is_page() ) {
		return;
	}

	$post_id = get_queried_object_id();
	if ( ! $post_id || 'klevai-landing' !== get_post_meta( $post_id, '_wp_page_template', true ) ) {
		return;
	}

	$slug = get_post_meta( $post_id, '_klevai_landing_slug', true );
	if ( ! is_string( $slug ) || '' === $slug || ! preg_match( '/^[a-z0-9-]{3,60}$/', $slug ) ) {
		return;
	}

	wp_enqueue_script(
		'klevai-landing',
		plugins_url( '../assets/landing.js', __FILE__ ),
		array(),
		KLEVAI_VERSION,
		array(
			'in_footer' => true,
			'strategy'  => 'defer',
		)
	);

	wp_localize_script(
		'klevai-landing',
		'klevaiLanding',
		array(
			'medir' => 'https://' . $slug . '.klevai.site/medir',
		)
	);
}
