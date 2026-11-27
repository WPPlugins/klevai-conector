<?php
/**
 * Redirects, part 2 (Alejandra 2.4): every redirect of the site (klevAI, the Redirection plugin and
 * Yoast Premium) to find chains and the action that points klevAI's chained redirects straight to the
 * end.
 *
 * @package klevai-conector
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Every plain redirect of the site, read only: klevAI's own, Yoast Premium's and the Redirection
 * plugin's (regular expressions are left out). Same shape as klevai_redirecciones_guardadas() plus
 * «fuente». When two plugins redirect the same address, klevAI's goes first (it runs first).
 *
 * @return array Origin path => array( destino, codigo, fuente ).
 */
function klevai_redirecciones_todas() {
	$todas = array();
	foreach ( klevai_redirecciones_guardadas() as $origen => $entrada ) {
		$entrada['fuente']        = 'klevai';
		$todas[ (string) $origen ] = $entrada;
	}

	$anadir = function ( $origen, $destino, $codigo, $fuente ) use ( &$todas ) {
		$origen = klevai_redirecciones_ruta_destino( '/' . ltrim( (string) $origen, '/' ) );
		if ( '' === $origen || isset( $todas[ $origen ] ) ) {
			return;
		}
		$codigo           = (int) $codigo;
		$todas[ $origen ] = array(
			'destino' => in_array( $codigo, array( 410, 451 ), true ) ? '' : (string) $destino,
			'codigo'  => $codigo ? $codigo : 301,
			'fuente'  => $fuente,
		);
	};

	$yoast = get_option( 'wpseo-premium-redirects-base', array() );
	if ( is_array( $yoast ) ) {
		foreach ( $yoast as $clave => $r ) {
			if ( ! is_array( $r ) || ( isset( $r['format'] ) && 'plain' !== $r['format'] ) ) {
				continue;
			}
			$origen = isset( $r['origin'] ) ? $r['origin'] : ( is_string( $clave ) ? $clave : '' );
			$anadir( $origen, isset( $r['url'] ) ? $r['url'] : '', isset( $r['type'] ) ? $r['type'] : 301, 'yoast' );
		}
	}

	if ( defined( 'REDIRECTION_VERSION' ) ) {
		global $wpdb;
		$tabla = $wpdb->prefix . 'redirection_items';
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$filas = $wpdb->get_results( $wpdb->prepare( "SELECT url, action_data, action_code FROM {$tabla} WHERE status = %s AND regex = %d LIMIT %d", 'enabled', 0, 3000 ), ARRAY_A );
		foreach ( is_array( $filas ) ? $filas : array() as $fila ) {
			$destino = (string) $fila['action_data'];
			if ( 0 === strpos( $destino, 'a:' ) || 0 === strpos( $destino, '{' ) ) {
				continue; // Destinos por usuario, navegador o referente: no son una redirección sencilla.
			}
			$anadir( $fila['url'], $destino, $fila['action_code'], 'redirection' );
		}
	}

	return $todas;
}

/**
 * Where a redirect ends, following the others. Null if it is a loop or never ends.
 *
 * @param string $origen Origin path.
 * @param array  $todas  klevai_redirecciones_todas().
 * @return array|null array( destino, codigo, saltos ).
 */
function klevai_redirecciones_final( $origen, $todas ) {
	$vistos = array( $origen => true );
	$actual = $todas[ $origen ];
	$saltos = 1;

	while ( '' !== $actual['destino'] ) {
		$ruta = klevai_redirecciones_ruta_destino( $actual['destino'] );
		if ( '' === $ruta || ! isset( $todas[ $ruta ] ) ) {
			break;
		}
		if ( isset( $vistos[ $ruta ] ) || $saltos >= 20 ) {
			return null;
		}
		$vistos[ $ruta ] = true;
		$actual          = $todas[ $ruta ];
		$saltos++;
	}

	return array(
		'destino' => $actual['destino'],
		'codigo'  => '' === $actual['destino'] ? 410 : (int) $todas[ $origen ]['codigo'],
		'saltos'  => $saltos,
	);
}

/**
 * The changes that would fix the chains: each of klevAI's redirects that goes through another one
 * points straight to the end. Loops and other plugins' redirects are only reported.
 *
 * @param array $datos Validated data (origenes: optional comma list).
 * @return array array( cambios: origin => new entry, avisos ).
 */
function klevai_redirecciones_plan_cadenas( $datos ) {
	$todas  = klevai_redirecciones_todas();
	$solo   = array();
	foreach ( explode( ',', isset( $datos['origenes'] ) ? (string) $datos['origenes'] : '' ) as $uno ) {
		$uno = klevai_redirecciones_ruta_destino( '/' . ltrim( trim( $uno ), '/' ) );
		if ( '' !== $uno ) {
			$solo[] = $uno;
		}
	}
	$plan   = array();
	$avisos = array();

	foreach ( $todas as $origen => $entrada ) {
		$origen = (string) $origen;
		if ( 'klevai' !== $entrada['fuente'] || ( $solo && ! in_array( $origen, $solo, true ) ) ) {
			continue;
		}
		$final = klevai_redirecciones_final( $origen, $todas );
		if ( null === $final ) {
			/* translators: %s: address */
			$avisos[] = sprintf( __( '/%s is part of a redirect loop: fix it by hand.', 'klevai-conector' ), $origen );
			continue;
		}
		if ( $final['saltos'] < 2 ) {
			continue;
		}
		$nueva            = $entrada;
		$nueva['destino'] = $final['destino'];
		$nueva['codigo']  = $final['codigo'];
		$nueva['fecha']   = gmdate( 'c' );
		unset( $nueva['fuente'] );
		$plan[ $origen ] = $nueva;
	}

	foreach ( $todas as $origen => $entrada ) {
		if ( 'klevai' !== $entrada['fuente'] && null !== ( $final = klevai_redirecciones_final( (string) $origen, $todas ) ) && $final['saltos'] > 1 ) {
			/* translators: 1: address, 2: plugin */
			$avisos[] = sprintf( __( '/%1$s is a chain in %2$s: klevAI does not change redirects of other plugins.', 'klevai-conector' ), $origen, $entrada['fuente'] );
		}
	}

	return array(
		'cambios' => $plan,
		'avisos'  => array_slice( $avisos, 0, 50 ),
	);
}

/**
 * Action redireccion.corregir_cadenas.
 *
 * @param array $datos Validated data.
 * @return array
 */
function klevai_redirecciones_corregir_cadenas( $datos ) {
	$plan = klevai_redirecciones_plan_cadenas( $datos );
	if ( empty( $plan['cambios'] ) ) {
		return array(
			'sin_cambios' => true,
			'resumen'     => __( 'No redirect chains of klevAI to fix.', 'klevai-conector' ),
		);
	}

	$antes = klevai_redirecciones_escribir( $plan['cambios'] );

	return array(
		'objeto'  => 'redirecciones',
		/* translators: %d: number of redirects */
		'resumen' => sprintf( __( '%d chained redirects now go straight to the end', 'klevai-conector' ), count( $plan['cambios'] ) ),
		'antes'   => array( 'entradas' => $antes ),
		'despues' => array( 'entradas' => $plan['cambios'] ),
	);
}

function klevai_redirecciones_previsualizar_cadenas( $datos ) {
	$plan    = klevai_redirecciones_plan_cadenas( $datos );
	$valores = klevai_redirecciones_guardadas();
	$cambios = array();
	foreach ( $plan['cambios'] as $origen => $nueva ) {
		$cambios[] = klevai_redirecciones_linea_previa( $origen, $valores[ $origen ], $nueva );
	}

	return array(
		/* translators: %d: number of redirects */
		'resumen' => sprintf( __( '%d chained redirects would go straight to the end', 'klevai-conector' ), count( $cambios ) ),
		'cambios' => $cambios,
		'avisos'  => $plan['avisos'],
	);
}

add_action( 'klevai_acciones', 'klevai_redirecciones_registrar_cadenas' );
function klevai_redirecciones_registrar_cadenas() {
	klevai_registrar_accion(
		'redireccion.corregir_cadenas',
		array(
			'campos'        => array(
				'origenes' => array(
					'tipo' => 'texto_largo',
					'max'  => 5000,
				),
			),
			'aplicar'       => 'klevai_redirecciones_corregir_cadenas',
			'deshacer'      => 'klevai_redirecciones_deshacer',
			'previsualizar' => 'klevai_redirecciones_previsualizar_cadenas',
		)
	);
}
