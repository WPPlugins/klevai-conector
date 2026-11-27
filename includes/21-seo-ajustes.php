<?php
/**
 * Global SEO settings (Alejandra 3.5): home title and description, title separator, organization
 * name and noindex of author and date archives, written in the settings of the SEO plugin the site
 * uses (Yoast, Rank Math, AIOSEO or SEOPress). A closed list: nothing else of the plugin is touched.
 * Preview, and undo that only puts back those keys and refuses if somebody changed them after.
 *
 * @package klevai-conector
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Where each setting lives for each plugin: option and key (AIOSEO: dotted path inside its JSON).
 */
function klevai_seo_ajustes_mapa() {
	return array(
		'yoast'    => array( 'wpseo_titles', array(
			'titulo_home'         => 'title-home-wpseo',
			'descripcion_home'    => 'metadesc-home-wpseo',
			'separador'           => 'separator',
			'nombre_organizacion' => 'company_name',
			'noindex_autores'     => 'noindex-author-wpseo',
			'noindex_fechas'      => 'noindex-archive-wpseo',
		) ),
		'rankmath' => array( 'rank-math-options-titles', array(
			'titulo_home'         => 'homepage_title',
			'descripcion_home'    => 'homepage_description',
			'separador'           => 'title_separator',
			'nombre_organizacion' => 'knowledgegraph_name',
			'noindex_autores'     => 'author_robots',
			'noindex_fechas'      => 'date_archives_robots',
		) ),
		'aioseo'   => array( 'aioseo_options', array(
			'titulo_home'         => 'searchAppearance.global.siteTitle',
			'descripcion_home'    => 'searchAppearance.global.metaDescription',
			'separador'           => 'searchAppearance.global.separator',
			'nombre_organizacion' => 'searchAppearance.global.schema.organizationName',
			'noindex_autores'     => 'searchAppearance.archives.author.advanced.robotsMeta.noindex',
			'noindex_fechas'      => 'searchAppearance.archives.date.advanced.robotsMeta.noindex',
		) ),
		'seopress' => array( 'seopress_titles_option_name', array(
			'titulo_home'         => 'seopress_titles_home_site_title',
			'descripcion_home'    => 'seopress_titles_home_site_desc',
			'separador'           => 'seopress_titles_sep',
			'noindex_autores'     => 'seopress_titles_archives_author_noindex',
			'noindex_fechas'      => 'seopress_titles_archives_date_noindex',
		) ),
	);
}

function klevai_seo_ajustes_plugin() {
	$plugin = klevai_plugin_seo();
	if ( '' === $plugin && defined( 'SEOPRESS_VERSION' ) ) {
		$plugin = 'seopress';
	}

	return $plugin;
}

/** How each plugin stores a yes/no noindex. */
function klevai_seo_ajustes_valor( $plugin, $campo, $valor ) {
	if ( 0 !== strpos( $campo, 'noindex_' ) ) {
		return (string) $valor;
	}
	if ( 'rankmath' === $plugin ) {
		return $valor ? array( 'noindex' ) : array( 'index' );
	}
	if ( 'seopress' === $plugin ) {
		return $valor ? '1' : '';
	}

	return (bool) $valor;
}

/** Reads the whole option of the plugin as an array (AIOSEO keeps JSON). */
function klevai_seo_ajustes_leer( $opcion ) {
	$v = get_option( $opcion, array() );
	if ( is_string( $v ) ) {
		$v = json_decode( $v, true );
	}

	return is_array( $v ) ? $v : array();
}

function klevai_seo_ajustes_obtener( $todo, $clave ) {
	foreach ( explode( '.', $clave ) as $parte ) {
		if ( ! is_array( $todo ) || ! array_key_exists( $parte, $todo ) ) {
			return null;
		}
		$todo = $todo[ $parte ];
	}

	return $todo;
}

function klevai_seo_ajustes_poner( &$todo, $clave, $valor ) {
	$partes = explode( '.', $clave );
	$ultima = array_pop( $partes );
	$nodo   = &$todo;
	foreach ( $partes as $parte ) {
		if ( ! isset( $nodo[ $parte ] ) || ! is_array( $nodo[ $parte ] ) ) {
			$nodo[ $parte ] = array();
		}
		$nodo = &$nodo[ $parte ];
	}
	$nodo[ $ultima ] = $valor;
}

function klevai_seo_ajustes_guardar( $plugin, $opcion, $todo ) {
	update_option( $opcion, 'aioseo' === $plugin ? wp_json_encode( $todo ) : $todo );
}

/**
 * What would change, without writing.
 *
 * @return array|WP_Error array( plugin, opcion, antes, despues ) with the plugin keys.
 */
function klevai_seo_ajustes_preparar( $datos ) {
	$plugin = klevai_seo_ajustes_plugin();
	$mapa   = klevai_seo_ajustes_mapa();
	if ( ! isset( $mapa[ $plugin ] ) ) {
		return new WP_Error( 'sin_plugin_seo', __( 'The site has no SEO plugin klevAI can set up (Yoast, Rank Math, AIOSEO or SEOPress).', 'klevai-conector' ), array( 'status' => 409 ) );
	}
	list( $opcion, $claves ) = $mapa[ $plugin ];
	$todo                    = klevai_seo_ajustes_leer( $opcion );
	$antes                   = array();
	$despues                 = array();
	$avisos                  = array();
	foreach ( $claves as $campo => $clave ) {
		if ( ! array_key_exists( $campo, $datos ) ) {
			continue;
		}
		$nuevo = klevai_seo_ajustes_valor( $plugin, $campo, $datos[ $campo ] );
		$viejo = klevai_seo_ajustes_obtener( $todo, $clave );
		if ( wp_json_encode( $viejo ) !== wp_json_encode( $nuevo ) ) {
			$antes[ $clave ]   = $viejo;
			$despues[ $clave ] = $nuevo;
		}
	}
	foreach ( array_diff( array_keys( $datos ), array_keys( $claves ) ) as $sin ) {
		/* translators: 1: setting, 2: plugin */
		$avisos[] = sprintf( __( '%1$s cannot be set in %2$s.', 'klevai-conector' ), $sin, $plugin );
	}

	return compact( 'plugin', 'opcion', 'antes', 'despues', 'avisos' );
}

function klevai_seo_ajustes_aplicar( $datos ) {
	$p = klevai_seo_ajustes_preparar( $datos );
	if ( is_wp_error( $p ) ) {
		return $p;
	}
	if ( ! $p['despues'] ) {
		return array( 'sin_cambios' => true, 'resumen' => __( 'The SEO settings are already like that.', 'klevai-conector' ) );
	}
	$todo = klevai_seo_ajustes_leer( $p['opcion'] );
	foreach ( $p['despues'] as $clave => $valor ) {
		klevai_seo_ajustes_poner( $todo, $clave, $valor );
	}
	klevai_seo_ajustes_guardar( $p['plugin'], $p['opcion'], $todo );

	return array(
		'objeto'  => 'seo:' . $p['plugin'],
		/* translators: 1: number of settings, 2: plugin */
		'resumen' => sprintf( __( '%1$d SEO settings changed in %2$s', 'klevai-conector' ), count( $p['despues'] ), $p['plugin'] ),
		'antes'   => array( 'plugin' => $p['plugin'], 'opcion' => $p['opcion'], 'claves' => $p['antes'] ),
		'despues' => $p['despues'],
	);
}

function klevai_seo_ajustes_deshacer( $antes, $datos, $despues = array() ) {
	unset( $datos );
	$mapa = klevai_seo_ajustes_mapa();
	if ( empty( $antes['plugin'] ) || ! isset( $mapa[ $antes['plugin'] ] ) || $mapa[ $antes['plugin'] ][0] !== $antes['opcion'] ) {
		return false;
	}
	$todo      = klevai_seo_ajustes_leer( $antes['opcion'] );
	$cambiadas = array();
	foreach ( (array) $despues as $clave => $valor ) {
		if ( wp_json_encode( klevai_seo_ajustes_obtener( $todo, $clave ) ) !== wp_json_encode( $valor ) ) {
			$cambiadas[] = $clave;
		}
	}
	if ( $cambiadas ) {
		return klevai_error_cambiado_despues( $cambiadas );
	}
	foreach ( (array) $antes['claves'] as $clave => $valor ) {
		klevai_seo_ajustes_poner( $todo, $clave, $valor );
	}
	klevai_seo_ajustes_guardar( $antes['plugin'], $antes['opcion'], $todo );

	return true;
}

function klevai_seo_ajustes_previsualizar( $datos ) {
	$p = klevai_seo_ajustes_preparar( $datos );
	if ( is_wp_error( $p ) ) {
		return $p;
	}
	$cambios = array();
	foreach ( $p['despues'] as $clave => $valor ) {
		$cambios[] = array( 'objeto' => 'seo:' . $p['plugin'], 'campo' => $clave, 'antes' => wp_json_encode( $p['antes'][ $clave ] ), 'despues' => wp_json_encode( $valor ) );
	}

	return array( 'resumen' => $p['plugin'], 'cambios' => $cambios, 'avisos' => $p['avisos'] );
}

add_action( 'klevai_acciones', 'klevai_seo_ajustes_registrar' );
function klevai_seo_ajustes_registrar() {
	klevai_registrar_accion( 'seo.ajustes', array(
		'campos'        => array(
			'titulo_home'         => array( 'tipo' => 'texto', 'max' => 120 ),
			'descripcion_home'    => array( 'tipo' => 'texto', 'max' => 320 ),
			'separador'           => array( 'tipo' => 'texto', 'max' => 12 ),
			'nombre_organizacion' => array( 'tipo' => 'texto', 'max' => 120 ),
			'noindex_autores'     => array( 'tipo' => 'booleano' ),
			'noindex_fechas'      => array( 'tipo' => 'booleano' ),
		),
		'aplicar'       => 'klevai_seo_ajustes_aplicar',
		'deshacer'      => 'klevai_seo_ajustes_deshacer',
		'previsualizar' => 'klevai_seo_ajustes_previsualizar',
	) );
}
