<?php
/**
 * Cabecera y pie de Elementor Pro en el idioma de cada página.
 *
 * Añade páginas y entradas a las condiciones de visualización de las plantillas
 * de cabecera y pie, para que cada idioma muestre su propia cabecera y su pie.
 * No se toca el contenido de las plantillas, solo sus condiciones.
 *
 * @package klevai-conector
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Comprueba que Elementor Pro está activo.
 *
 * @return true|WP_Error
 */
function klevai_elementor_activo() {
	if ( ! defined( 'ELEMENTOR_PRO_VERSION' ) ) {
		return new WP_Error( 'klevai_elementor', __( 'Elementor Pro is not active.', 'klevai-conector' ), array( 'status' => 409 ) );
	}

	return true;
}

/**
 * Busca una plantilla de cabecera o pie de Elementor.
 *
 * @param int $plantilla_id Id del post de la plantilla.
 * @return WP_Post|WP_Error
 */
function klevai_elementor_plantilla( $plantilla_id ) {
	$plantilla_id = absint( $plantilla_id );

	if ( ! $plantilla_id ) {
		return new WP_Error( 'klevai_elementor', __( 'A template is required.', 'klevai-conector' ), array( 'status' => 400 ) );
	}

	$plantilla = get_post( $plantilla_id );
	if ( ! $plantilla instanceof WP_Post || 'elementor_library' !== $plantilla->post_type ) {
		return new WP_Error( 'klevai_elementor', __( 'That template was not found.', 'klevai-conector' ), array( 'status' => 400 ) );
	}

	$tipo = (string) get_post_meta( $plantilla_id, '_elementor_template_type', true );
	if ( ! in_array( $tipo, array( 'header', 'footer' ), true ) ) {
		return new WP_Error( 'klevai_elementor', __( 'Only header and footer templates can be changed.', 'klevai-conector' ), array( 'status' => 400 ) );
	}

	return $plantilla;
}

/**
 * Saca una lista de ids de post de lo que llegue (lista JSON o mapa).
 *
 * El núcleo limpia los campos «json» dejando solo claves con nombre, así que
 * aquí se aceptan tanto una lista de ids como un objeto cuyos valores (o cuyas
 * claves) sean los ids.
 *
 * @param mixed $valor Valor recibido.
 * @return array Lista de ids positivos, sin repetir.
 */
function klevai_elementor_ids( $valor ) {
	if ( is_string( $valor ) ) {
		$decodificado = json_decode( $valor, true );
		$valor        = is_array( $decodificado ) ? $decodificado : array();
	}

	if ( ! is_array( $valor ) ) {
		return array();
	}

	$ids = array();
	foreach ( $valor as $clave => $contenido ) {
		$id = 0;

		if ( is_int( $contenido ) || is_float( $contenido ) ) {
			$id = (int) $contenido;
		} elseif ( is_string( $contenido ) && preg_match( '/^\d+$/', trim( $contenido ) ) ) {
			$id = (int) $contenido;
		} elseif ( is_bool( $contenido ) || null === $contenido ) {
			$id = (int) $clave;
		}

		if ( $id > 0 ) {
			$ids[ $id ] = $id;
		}
	}

	return array_values( $ids );
}

/**
 * Regenera la caché de condiciones de Elementor Pro. Si falla, se apunta y se sigue.
 */
function klevai_elementor_regenerar_cache() {
	if ( ! defined( 'ELEMENTOR_PRO_VERSION' ) || ! class_exists( '\ElementorPro\Modules\ThemeBuilder\Module' ) ) {
		return;
	}

	try {
		\ElementorPro\Modules\ThemeBuilder\Module::instance()->get_conditions_manager()->get_cache()->regenerate();
	} catch ( \Throwable $e ) {
		update_option(
			'klevai_ultimo_error',
			array(
				'donde'   => 'elementor_regenerar_cache',
				'mensaje' => $e->getMessage(),
				'fecha'   => gmdate( 'c' ),
			),
			false
		);
	}
}

/**
 * Acción: añadir y quitar páginas de las condiciones de una plantilla.
 *
 * @param array $datos Datos ya validados y saneados.
 * @return array|WP_Error
 */
function klevai_elementor_condiciones_aplicar( $datos ) {
	$activo = klevai_elementor_activo();
	if ( is_wp_error( $activo ) ) {
		return $activo;
	}

	$plantilla_id = isset( $datos['plantilla_id'] ) ? absint( $datos['plantilla_id'] ) : 0;
	$plantilla    = klevai_elementor_plantilla( $plantilla_id );
	if ( is_wp_error( $plantilla ) ) {
		return $plantilla;
	}

	$anadir = klevai_elementor_ids( isset( $datos['anadir'] ) ? $datos['anadir'] : array() );
	$quitar = klevai_elementor_ids( isset( $datos['quitar'] ) ? $datos['quitar'] : array() );

	if ( count( $anadir ) > 50 || count( $quitar ) > 50 ) {
		return new WP_Error( 'klevai_elementor', __( 'Too many pages in one change.', 'klevai-conector' ), array( 'status' => 400 ) );
	}

	if ( empty( $anadir ) && empty( $quitar ) ) {
		return new WP_Error( 'klevai_elementor', __( 'Add or remove at least one page.', 'klevai-conector' ), array( 'status' => 400 ) );
	}

	$antes       = klevai_meta_foto( $plantilla_id, array( '_elementor_conditions' ) );
	$condiciones = get_post_meta( $plantilla_id, '_elementor_conditions', true );
	$nuevas      = array();

	if ( is_array( $condiciones ) ) {
		foreach ( $condiciones as $condicion ) {
			if ( is_string( $condicion ) && '' !== $condicion ) {
				$nuevas[ $condicion ] = $condicion;
			}
		}
	}

	$sumados  = 0;
	$restados = 0;

	foreach ( $anadir as $post_id ) {
		$publicacion = klevai_post_valido( $post_id );
		if ( is_wp_error( $publicacion ) ) {
			return $publicacion;
		}

		$condicion = 'include/singular/' . $publicacion->post_type . '/' . absint( $post_id );
		if ( ! isset( $nuevas[ $condicion ] ) ) {
			$nuevas[ $condicion ] = $condicion;
			$sumados++;
		}
	}

	foreach ( $quitar as $post_id ) {
		$publicacion = klevai_post_valido( $post_id );
		if ( is_wp_error( $publicacion ) ) {
			return $publicacion;
		}

		$condicion = 'include/singular/' . $publicacion->post_type . '/' . absint( $post_id );
		if ( isset( $nuevas[ $condicion ] ) ) {
			unset( $nuevas[ $condicion ] );
			$restados++;
		}
	}

	update_post_meta( $plantilla_id, '_elementor_conditions', array_values( $nuevas ) );
	klevai_elementor_regenerar_cache();

	return array(
		'objeto'  => 'elementor_library',
		'resumen' => sprintf(
			/* translators: 1: template name, 2: number of pages added, 3: number of pages removed. */
			__( 'Display conditions updated on template "%1$s": +%2$d, -%3$d', 'klevai-conector' ),
			get_the_title( $plantilla ),
			$sumados,
			$restados
		),
		'antes'   => $antes,
	);
}

/**
 * Deshacer: deja las condiciones de la plantilla como estaban.
 *
 * @param mixed $antes Foto de las metas antes de aplicar.
 * @param array $datos Datos de la acción.
 * @return true|WP_Error
 */
function klevai_elementor_condiciones_deshacer( $antes, $datos ) {
	$plantilla_id = isset( $datos['plantilla_id'] ) ? absint( $datos['plantilla_id'] ) : 0;
	if ( ! $plantilla_id ) {
		return new WP_Error( 'klevai_elementor', __( 'A template is required.', 'klevai-conector' ), array( 'status' => 400 ) );
	}

	$resultado = klevai_meta_restaurar( $plantilla_id, $antes );
	if ( ! $resultado ) {
		return new WP_Error( 'klevai_elementor', __( 'Could not restore the template.', 'klevai-conector' ), array( 'status' => 500 ) );
	}

	klevai_elementor_regenerar_cache();

	return true;
}

/**
 * Registra las acciones de esta funcionalidad.
 */
add_action( 'klevai_acciones', 'klevai_elementor_registrar_acciones' );
function klevai_elementor_registrar_acciones() {
	klevai_registrar_accion(
		'elementor.condiciones',
		array(
			'campos'   => array(
				'plantilla_id' => array(
					'tipo'        => 'entero',
					'obligatorio' => true,
				),
				'anadir'       => array(
					'tipo'        => 'json',
					'obligatorio' => true,
				),
				'quitar'       => array(
					'tipo'        => 'json',
					'obligatorio' => false,
				),
			),
			'aplicar'  => 'klevai_elementor_condiciones_aplicar',
			'deshacer' => 'klevai_elementor_condiciones_deshacer',
		)
	);
}

/**
 * Lista las plantillas de cabecera y pie con sus condiciones.
 *
 * @return array|WP_Error
 */
function klevai_elementor_rest_plantillas() {
	$activo = klevai_elementor_activo();
	if ( is_wp_error( $activo ) ) {
		return $activo;
	}

	$consulta = new WP_Query(
		array(
			'post_type'      => 'elementor_library',
			'post_status'    => 'publish',
			'posts_per_page' => 100,
			'no_found_rows'  => true,
			'orderby'        => 'title',
			'order'          => 'ASC',
			'meta_query'     => array( // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- Admin-only list, max 100 templates.
				array(
					'key'     => '_elementor_template_type',
					'value'   => array( 'header', 'footer' ),
					'compare' => 'IN',
				),
			),
		)
	);

	$plantillas = array();

	if ( $consulta instanceof WP_Query && is_array( $consulta->posts ) ) {
		foreach ( $consulta->posts as $plantilla ) {
			$condiciones = get_post_meta( $plantilla->ID, '_elementor_conditions', true );

			$plantillas[] = array(
				'id'          => (int) $plantilla->ID,
				'titulo'      => sanitize_text_field( get_the_title( $plantilla ) ),
				'tipo'        => (string) get_post_meta( $plantilla->ID, '_elementor_template_type', true ),
				'condiciones' => is_array( $condiciones ) ? array_values( array_filter( $condiciones, 'is_string' ) ) : array(),
			);
		}
	}

	return $plantillas;
}

/**
 * Registra las rutas REST de esta funcionalidad.
 */
add_action( 'rest_api_init', 'klevai_elementor_registrar_rest' );
function klevai_elementor_registrar_rest() {
	register_rest_route(
		'klevai/v1',
		'/elementor/plantillas',
		array(
			'methods'             => 'GET',
			'callback'            => 'klevai_elementor_rest_plantillas',
			'permission_callback' => 'klevai_puede_gestionar',
		)
	);
}
