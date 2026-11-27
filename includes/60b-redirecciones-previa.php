<?php
/**
 * Redirects (Alejandra 2.4): previews of redirect actions.
 *
 * @package klevai-conector
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * One line of a preview.
 *
 * @param string     $origen Origin path.
 * @param array|null $antes  Entry before.
 * @param array|null $despues Entry after.
 * @return array
 */
function klevai_redirecciones_linea_previa( $origen, $antes, $despues ) {
	$texto = function ( $e ) {
		if ( null === $e ) {
			return '';
		}
		return 410 === (int) $e['codigo'] ? '410' : (int) $e['codigo'] . ' → ' . $e['destino'];
	};

	return array(
		'objeto'  => 'redireccion:' . $origen,
		'campo'   => 'destino',
		'antes'   => $texto( $antes ),
		'despues' => $texto( $despues ),
	);
}

function klevai_redirecciones_previsualizar_poner( $datos ) {
	$lista = klevai_redirecciones_preparar( $datos );
	if ( is_wp_error( $lista ) ) {
		return $lista;
	}
	$avisos = array();
	if ( url_to_postid( home_url( '/' . $lista['origen'] . '/' ) ) ) {
		/* translators: %s: address */
		$avisos[] = sprintf( __( '/%s is a live page of the site: visitors will no longer see it.', 'klevai-conector' ), $lista['origen'] );
	}
	if ( null !== $lista['anterior'] ) {
		$avisos[] = __( 'This address already had a redirect: it will be replaced.', 'klevai-conector' );
	}
	$cambios = array( klevai_redirecciones_linea_previa( $lista['origen'], $lista['anterior'], $lista['entrada'] ) );
	if ( $cambios[0]['antes'] === $cambios[0]['despues'] ) {
		$cambios = array();
	}

	return array(
		'resumen' => '/' . $lista['origen'],
		'cambios' => $cambios,
		'avisos'  => $avisos,
	);
}

function klevai_redirecciones_previsualizar_quitar( $datos ) {
	$origen = klevai_redirecciones_normalizar_origen( isset( $datos['origen'] ) ? $datos['origen'] : '' );
	if ( is_wp_error( $origen ) ) {
		return $origen;
	}
	$valores = klevai_redirecciones_guardadas();
	if ( ! isset( $valores[ $origen ] ) ) {
		return new WP_Error( 'klevai_no_existe', __( 'That redirect was not there.', 'klevai-conector' ), array( 'status' => 404 ) );
	}

	return array(
		'resumen' => '/' . $origen,
		'cambios' => array( klevai_redirecciones_linea_previa( $origen, $valores[ $origen ], null ) ),
		'avisos'  => array(),
	);
}

