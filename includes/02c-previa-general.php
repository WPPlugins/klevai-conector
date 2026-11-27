<?php
/**
 * Preview for the actions that have no preview of their own (Alejandra 2.9): the action runs in a
 * dry run where every write is caught and noted instead of being done. Options, post, term and user
 * meta are answered as if saved; creating or updating posts, terms or comments, deleting options,
 * trashing and calls to other sites stop the dry run (nothing is written) and the preview says so.
 *
 * @package klevai-conector
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Klevai_Simulacro_Parado extends Exception {
}

/** What the dry run noted: array of cambios and the step where it stopped (if any). */
function klevai_simulacro_notas( $nota = null, $reiniciar = false ) {
	static $notas = array();
	if ( $reiniciar ) {
		$notas = array();
	}
	if ( null !== $nota ) {
		$notas[] = $nota;
	}

	return $notas;
}

function klevai_simulacro_valor( $v ) {
	$texto = is_scalar( $v ) || null === $v ? (string) $v : (string) wp_json_encode( $v );

	return strlen( $texto ) > 2000 ? substr( $texto, 0, 2000 ) . '…' : $texto;
}

function klevai_simulacro_opcion( $valor, $nombre, $viejo ) {
	if ( wp_json_encode( $valor ) !== wp_json_encode( $viejo ) ) {
		klevai_simulacro_notas( array( 'objeto' => 'opcion:' . $nombre, 'campo' => $nombre, 'antes' => klevai_simulacro_valor( false === $viejo ? '' : $viejo ), 'despues' => klevai_simulacro_valor( $valor ) ) );
	}

	return $viejo; // Same as before: WordPress does not write.
}

function klevai_simulacro_meta( $tipo, $id, $clave, $valor, $borrar = false ) {
	$antes = get_metadata( $tipo, $id, $clave, true );
	if ( $borrar || wp_json_encode( $antes ) !== wp_json_encode( $valor ) ) {
		klevai_simulacro_notas( array( 'objeto' => $tipo . ':' . $id, 'campo' => $clave, 'antes' => klevai_simulacro_valor( $antes ), 'despues' => $borrar ? '' : klevai_simulacro_valor( $valor ) ) );
	}

	return true; // Short-circuit: the meta is not written.
}

function klevai_simulacro_parar( $que ) {
	throw new Klevai_Simulacro_Parado( $que ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- internal, never shown as HTML.
}

/**
 * Runs the action of $def without writing and turns what it tried to write into a preview.
 */
function klevai_previa_simulada( $nombre, $def, $validados ) {
	$filtros = array(
		array( 'pre_update_option', 'klevai_simulacro_opcion', 3 ),
		array( 'update_post_metadata', function ( $n, $id, $k, $v ) { return klevai_simulacro_meta( 'post', $id, $k, $v ); }, 4 ),
		array( 'add_post_metadata', function ( $n, $id, $k, $v ) { return klevai_simulacro_meta( 'post', $id, $k, $v ); }, 4 ),
		array( 'delete_post_metadata', function ( $n, $id, $k ) { return klevai_simulacro_meta( 'post', $id, $k, null, true ); }, 3 ),
		array( 'update_term_metadata', function ( $n, $id, $k, $v ) { return klevai_simulacro_meta( 'term', $id, $k, $v ); }, 4 ),
		array( 'add_term_metadata', function ( $n, $id, $k, $v ) { return klevai_simulacro_meta( 'term', $id, $k, $v ); }, 4 ),
		array( 'delete_term_metadata', function ( $n, $id, $k ) { return klevai_simulacro_meta( 'term', $id, $k, null, true ); }, 3 ),
		array( 'update_user_metadata', function ( $n, $id, $k, $v ) { return klevai_simulacro_meta( 'user', $id, $k, $v ); }, 4 ),
		array( 'wp_insert_post_data', function () { klevai_simulacro_parar( 'post' ); }, 1 ),
		array( 'pre_trash_post', function () { klevai_simulacro_parar( 'trash' ); }, 1 ),
		array( 'pre_delete_post', function () { klevai_simulacro_parar( 'delete' ); }, 1 ),
		array( 'pre_insert_term', function () { klevai_simulacro_parar( 'term' ); }, 1 ),
		array( 'wp_update_term_data', function () { klevai_simulacro_parar( 'term' ); }, 1 ),
		array( 'pre_comment_approved', function () { klevai_simulacro_parar( 'comment' ); }, 1 ),
		array( 'pre_http_request', function () { klevai_simulacro_parar( 'http' ); }, 1 ),
	);
	$acciones = array( 'add_option', 'delete_option', 'pre_post_update', 'edit_terms' );

	klevai_simulacro_notas( null, true );
	foreach ( $filtros as $f ) {
		add_filter( $f[0], $f[1], PHP_INT_MAX, $f[2] );
	}
	foreach ( $acciones as $a ) {
		add_action( $a, 'klevai_simulacro_parar', PHP_INT_MIN, 1 );
	}

	global $wp_current_filter;
	$pila      = is_array( $wp_current_filter ) ? $wp_current_filter : array();
	$parado    = '';
	$resultado = null;
	try {
		$resultado = call_user_func( $def['aplicar'], $validados );
	} catch ( Klevai_Simulacro_Parado $e ) {
		$parado = $e->getMessage();
	} finally {
		$wp_current_filter = $pila; // phpcs:ignore WordPress.WP.GlobalVariablesOverride -- the stopped hook did not pop itself.
		foreach ( $filtros as $f ) {
			remove_filter( $f[0], $f[1], PHP_INT_MAX );
		}
		foreach ( $acciones as $a ) {
			remove_action( $a, 'klevai_simulacro_parar', PHP_INT_MIN );
		}
	}

	if ( is_wp_error( $resultado ) ) {
		return $resultado;
	}
	$avisos = array( __( 'Simulated preview: the action ran without writing anything.', 'klevai-conector' ) );
	if ( '' !== $parado ) {
		/* translators: %s: kind of change (post, term, http…) */
		$avisos[] = sprintf( __( 'The preview stopped before a change it cannot simulate (%s): what comes after is not shown.', 'klevai-conector' ), $parado );
	}

	return array(
		'resumen' => is_array( $resultado ) && isset( $resultado['resumen'] ) ? (string) $resultado['resumen'] : $nombre,
		'cambios' => klevai_simulacro_notas(),
		'avisos'  => $avisos,
	);
}
