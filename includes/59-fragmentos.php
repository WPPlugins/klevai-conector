<?php
/**
 * Code snippets (Alejandra 3.2): CSS, JavaScript or HTML that klevAI adds to the head, the start of
 * the body or the footer. Never PHP. JavaScript and HTML need a user who can post unfiltered HTML.
 * Also a read-only list of the code the site already has (Code Snippets and Elementor Pro custom code).
 *
 * @package klevai-conector
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

function klevai_fragmentos() {
	$v = get_option( 'klevai_fragmentos', array() );

	return is_array( $v ) ? $v : array();
}

add_action( 'klevai_acciones', 'klevai_fragmentos_registrar' );
function klevai_fragmentos_registrar() {
	$id = array( 'tipo' => 'texto', 'max' => 60, 'obligatorio' => true );
	klevai_registrar_accion( 'fragmento.poner', array(
		'campos'        => array(
			'id'     => $id,
			'nombre' => array( 'tipo' => 'texto', 'max' => 120 ),
			'tipo'   => array( 'tipo' => 'lista', 'valores' => array( 'css', 'js', 'html' ), 'obligatorio' => true ),
			'donde'  => array( 'tipo' => 'lista', 'valores' => array( 'head', 'body', 'footer' ) ),
			'codigo' => array( 'tipo' => 'codigo', 'obligatorio' => true ),
		),
		'aplicar'       => 'klevai_fragmento_poner',
		'deshacer'      => 'klevai_fragmento_deshacer',
		'previsualizar' => 'klevai_fragmento_previsualizar',
	) );
	klevai_registrar_accion( 'fragmento.quitar', array(
		'campos'        => array( 'id' => $id ),
		'aplicar'       => 'klevai_fragmento_poner',
		'deshacer'      => 'klevai_fragmento_deshacer',
		'previsualizar' => 'klevai_fragmento_previsualizar',
	) );
}

/**
 * The snippet as it would be saved (null = taken away), without writing.
 *
 * @return array|WP_Error array( id, actual, nuevo ).
 */
function klevai_fragmento_preparar( $datos ) {
	$id = sanitize_key( $datos['id'] );
	if ( '' === $id ) {
		return new WP_Error( 'klevai_dato', __( 'The snippet needs an id.', 'klevai-conector' ), array( 'status' => 400 ) );
	}
	$todos  = klevai_fragmentos();
	$actual = isset( $todos[ $id ] ) ? $todos[ $id ] : null;
	if ( ! isset( $datos['codigo'] ) ) {
		if ( null === $actual ) {
			return new WP_Error( 'klevai_no_existe', __( 'That snippet was not there.', 'klevai-conector' ), array( 'status' => 404 ) );
		}
		return array( 'id' => $id, 'actual' => $actual, 'nuevo' => null );
	}
	if ( 'css' !== $datos['tipo'] && ! current_user_can( 'unfiltered_html' ) ) {
		return new WP_Error( 'klevai_permiso', __( 'Only a user who can add unfiltered HTML can add JavaScript or HTML.', 'klevai-conector' ), array( 'status' => 403 ) );
	}
	if ( null === $actual && count( $todos ) >= 50 ) {
		return new WP_Error( 'klevai_dato', __( 'There are too many snippets already.', 'klevai-conector' ), array( 'status' => 400 ) );
	}
	$nuevo = array(
		'nombre' => isset( $datos['nombre'] ) ? $datos['nombre'] : $id,
		'tipo'   => $datos['tipo'],
		'donde'  => isset( $datos['donde'] ) ? $datos['donde'] : ( 'js' === $datos['tipo'] ? 'footer' : 'head' ),
		'codigo' => $datos['codigo'],
	);
	if ( $actual ) {
		unset( $actual['fecha'] );
	}

	return array( 'id' => $id, 'actual' => $actual, 'nuevo' => $nuevo );
}

function klevai_fragmento_poner( $datos ) {
	$p = klevai_fragmento_preparar( $datos );
	if ( is_wp_error( $p ) ) {
		return $p;
	}
	$todos = klevai_fragmentos();
	$antes = isset( $todos[ $p['id'] ] ) ? $todos[ $p['id'] ] : null;
	if ( $p['actual'] === $p['nuevo'] ) {
		return array( 'sin_cambios' => true, 'resumen' => __( 'The snippet is already like that.', 'klevai-conector' ) );
	}
	if ( null === $p['nuevo'] ) {
		unset( $todos[ $p['id'] ] );
	} else {
		$todos[ $p['id'] ] = $p['nuevo'] + array( 'fecha' => gmdate( 'c' ) );
	}
	update_option( 'klevai_fragmentos', $todos );

	return array(
		'objeto'  => 'fragmento:' . $p['id'],
		/* translators: %s: snippet id */
		'resumen' => sprintf( null === $p['nuevo'] ? __( 'Snippet %s removed', 'klevai-conector' ) : __( 'Snippet %s saved', 'klevai-conector' ), $p['id'] ),
		'antes'   => array( 'id' => $p['id'], 'fragmento' => $antes ),
		'despues' => array( 'fragmento' => isset( $todos[ $p['id'] ] ) ? $todos[ $p['id'] ] : null ),
	);
}

function klevai_fragmento_deshacer( $antes, $datos, $despues = array() ) {
	unset( $datos );
	$todos = klevai_fragmentos();
	$id    = isset( $antes['id'] ) ? (string) $antes['id'] : '';
	$ahora = isset( $todos[ $id ] ) ? $todos[ $id ] : null;
	if ( '' === $id || ( array_key_exists( 'fragmento', (array) $despues ) && wp_json_encode( $ahora ) !== wp_json_encode( $despues['fragmento'] ) ) ) {
		return klevai_error_cambiado_despues( array( 'fragmento:' . $id ) );
	}
	if ( null === $antes['fragmento'] ) {
		unset( $todos[ $id ] );
	} else {
		$todos[ $id ] = $antes['fragmento'];
	}
	update_option( 'klevai_fragmentos', $todos );

	return true;
}

function klevai_fragmento_previsualizar( $datos ) {
	$p = klevai_fragmento_preparar( $datos );
	if ( is_wp_error( $p ) ) {
		return $p;
	}
	$texto = function ( $f ) {
		return $f ? $f['tipo'] . ' (' . $f['donde'] . '): ' . $f['codigo'] : '';
	};
	$avisos = array();
	if ( $p['nuevo'] && 'css' !== $p['nuevo']['tipo'] ) {
		$avisos[] = __( 'JavaScript and HTML run on every page of the site: check it on the preview of a page before going live.', 'klevai-conector' );
	}

	return array(
		'resumen' => 'fragmento:' . $p['id'],
		'cambios' => $p['actual'] === $p['nuevo'] ? array() : array( array( 'objeto' => 'fragmento:' . $p['id'], 'campo' => 'codigo', 'antes' => $texto( $p['actual'] ), 'despues' => $texto( $p['nuevo'] ) ) ),
		'avisos'  => $avisos,
	);
}

/**
 * Prints the snippets of one place. CSS goes through the style API, the rest as written (only users
 * with unfiltered_html could save it).
 */
function klevai_fragmentos_imprimir( $donde ) {
	if ( is_admin() ) {
		return;
	}
	foreach ( klevai_fragmentos() as $id => $f ) {
		if ( $donde !== $f['donde'] ) {
			continue;
		}
		if ( 'css' === $f['tipo'] ) {
			echo '<style id="klevai-' . esc_attr( $id ) . '">' . wp_strip_all_tags( $f['codigo'] ) . "</style>\n"; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- CSS without tags.
		} elseif ( 'js' === $f['tipo'] ) {
			wp_print_inline_script_tag( $f['codigo'], array( 'id' => 'klevai-' . $id ) );
		} else {
			echo $f['codigo'] . "\n"; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- HTML saved by a user with unfiltered_html.
		}
	}
}
add_action( 'wp_head', function () {
	klevai_fragmentos_imprimir( 'head' );
}, 99 );
add_action( 'wp_body_open', function () {
	klevai_fragmentos_imprimir( 'body' );
} );
add_action( 'wp_footer', function () {
	klevai_fragmentos_imprimir( 'footer' );
}, 99 );

/**
 * GET /fragmentos: klevAI's snippets and, read only, the ones of Code Snippets and Elementor Pro.
 */
function klevai_fragmentos_leer() {
	$lista = array();
	foreach ( klevai_fragmentos() as $id => $f ) {
		$lista[] = array( 'fuente' => 'klevai', 'id' => $id, 'nombre' => $f['nombre'], 'tipo' => $f['tipo'], 'donde' => $f['donde'], 'activo' => true, 'codigo' => $f['codigo'] );
	}
	global $wpdb;
	if ( defined( 'CODE_SNIPPETS_VERSION' ) && isset( $wpdb ) ) {
		$tabla = $wpdb->prefix . 'snippets';
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$filas = $wpdb->get_results( $wpdb->prepare( "SELECT id, name, scope, active, code FROM {$tabla} ORDER BY id LIMIT %d", 200 ), ARRAY_A );
		foreach ( is_array( $filas ) ? $filas : array() as $f ) {
			$lista[] = array( 'fuente' => 'code-snippets', 'id' => (int) $f['id'], 'nombre' => $f['name'], 'tipo' => $f['scope'], 'donde' => $f['scope'], 'activo' => (bool) $f['active'], 'codigo' => substr( (string) $f['code'], 0, 2000 ) );
		}
	}
	$elementor = get_posts( array( 'post_type' => 'elementor_snippet', 'post_status' => array( 'publish', 'draft' ), 'numberposts' => 100 ) );
	foreach ( $elementor as $p ) {
		$lista[] = array( 'fuente' => 'elementor-pro', 'id' => (int) $p->ID, 'nombre' => $p->post_title, 'tipo' => 'html', 'donde' => (string) get_post_meta( $p->ID, '_elementor_location', true ), 'activo' => 'publish' === $p->post_status, 'codigo' => substr( (string) $p->post_content, 0, 2000 ) );
	}

	return array( 'fragmentos' => $lista );
}

add_action( 'rest_api_init', function () {
	register_rest_route( 'klevai/v1', '/fragmentos', array(
		'methods'             => 'GET',
		'callback'            => 'klevai_fragmentos_leer',
		'permission_callback' => 'klevai_puede_gestionar',
	) );
} );
