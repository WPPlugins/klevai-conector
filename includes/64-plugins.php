<?php
/**
 * Activar o desactivar plugins ya instalados de una lista cerrada (petición de Alejandra 3.7): caché,
 * rendimiento, consentimiento, SEO y redirecciones. Nada de instalar, actualizar ni borrar. Nunca se
 * desactiva klevAI Conector. Deshacer devuelve el estado anterior.
 *
 * @package klevai-conector
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** Carpeta del plugin en wordpress.org → para qué sirve. Solo estos se pueden tocar. */
function klevai_plugins_permitidos() {
	return apply_filters( 'klevai_plugins_permitidos', array(
		'wp-rocket'                => 'cache',
		'litespeed-cache'          => 'cache',
		'w3-total-cache'           => 'cache',
		'wp-super-cache'           => 'cache',
		'wp-fastest-cache'         => 'cache',
		'sg-cachepress'            => 'cache',
		'wp-optimize'              => 'cache',
		'wp-cloudflare-page-cache' => 'cache',
		'breeze'                   => 'cache',
		'hummingbird-performance'  => 'cache',
		'autoptimize'              => 'rendimiento',
		'perfmatters'              => 'rendimiento',
		'flying-press'             => 'rendimiento',
		'complianz-gdpr'           => 'consentimiento',
		'cookie-law-info'          => 'consentimiento',
		'cookiebot'                => 'consentimiento',
		'cookie-notice'            => 'consentimiento',
		'wordpress-seo'            => 'seo',
		'seo-by-rank-math'         => 'seo',
		'all-in-one-seo-pack'      => 'seo',
		'wp-seopress'              => 'seo',
		'redirection'              => 'redirecciones',
		'safe-redirect-manager'    => 'redirecciones',
	) );
}

/** Fichero principal del plugin instalado con esa carpeta, o WP_Error. */
function klevai_plugins_fichero( $slug ) {
	$slug = sanitize_key( (string) $slug );
	if ( 'klevai-conector' === $slug ) {
		return new WP_Error( 'klevai_plugin', __( 'klevAI Conector cannot be turned off from klevAI.', 'klevai-conector' ), array( 'status' => 400 ) );
	}
	$permitidos = klevai_plugins_permitidos();
	if ( ! isset( $permitidos[ $slug ] ) ) {
		return new WP_Error( 'plugin_no_permitido', __( 'This plugin is not in the list klevAI can turn on or off (cache, performance, consent, SEO and redirects).', 'klevai-conector' ), array( 'status' => 400 ) );
	}
	require_once ABSPATH . 'wp-admin/includes/plugin.php';
	foreach ( array_keys( get_plugins() ) as $fichero ) {
		if ( 0 === strpos( $fichero, $slug . '/' ) ) {
			return $fichero;
		}
	}

	return new WP_Error( 'plugin_no_instalado', __( 'The plugin is not installed on this site: klevAI does not install plugins.', 'klevai-conector' ), array( 'status' => 404 ) );
}

function klevai_plugins_previsualizar( $datos ) {
	$fichero = klevai_plugins_fichero( $datos['slug'] );
	if ( is_wp_error( $fichero ) ) {
		return $fichero;
	}
	$activo = is_plugin_active( $fichero );
	$quiere = ! empty( $datos['activar'] );

	return array( 'cambios' => $activo === $quiere ? array() : array( array( 'objeto' => 'plugin:' . $datos['slug'], 'campo' => 'activo', 'antes' => $activo, 'despues' => $quiere ) ) );
}

function klevai_plugins_poner( $fichero, $activar ) {
	if ( $activar ) {
		$r = activate_plugin( $fichero );
		return is_wp_error( $r ) ? $r : true;
	}
	deactivate_plugins( $fichero );

	return true;
}

function klevai_plugins_aplicar( $datos ) {
	$fichero = klevai_plugins_fichero( $datos['slug'] );
	if ( is_wp_error( $fichero ) ) {
		return $fichero;
	}
	$activo = is_plugin_active( $fichero );
	$quiere = ! empty( $datos['activar'] );
	if ( $activo === $quiere ) {
		return array( 'sin_cambios' => true );
	}
	$hecho = klevai_plugins_poner( $fichero, $quiere );
	if ( is_wp_error( $hecho ) ) {
		/* translators: %s: reason */
		return new WP_Error( 'klevai_plugin', sprintf( __( 'WordPress could not activate the plugin: %s', 'klevai-conector' ), $hecho->get_error_message() ), array( 'status' => 500 ) );
	}

	return array(
		'objeto'  => 'sitio',
		/* translators: %s: plugin folder */
		'resumen' => sprintf( $quiere ? __( 'Plugin %s activated.', 'klevai-conector' ) : __( 'Plugin %s deactivated.', 'klevai-conector' ), $datos['slug'] ),
		'antes'   => array( 'slug' => $datos['slug'], 'activo' => $activo ),
		'despues' => array( 'activo' => $quiere ),
	);
}

function klevai_plugins_deshacer( $antes, $datos, $despues = array() ) {
	$fichero = klevai_plugins_fichero( isset( $antes['slug'] ) ? $antes['slug'] : '' );
	if ( is_wp_error( $fichero ) ) {
		return $fichero;
	}
	if ( isset( $despues['activo'] ) && is_plugin_active( $fichero ) !== (bool) $despues['activo'] ) {
		return klevai_error_cambiado_despues( array( 'activo' ) );
	}

	return klevai_plugins_poner( $fichero, ! empty( $antes['activo'] ) );
}

add_action( 'klevai_acciones', 'klevai_plugins_registrar' );
function klevai_plugins_registrar() {
	klevai_registrar_accion( 'plugins.estado', array(
		'campos'        => array(
			'slug'    => array( 'tipo' => 'texto', 'obligatorio' => true, 'max' => 80 ),
			'activar' => array( 'tipo' => 'booleano', 'obligatorio' => true ),
		),
		'previsualizar' => 'klevai_plugins_previsualizar',
		'aplicar'       => 'klevai_plugins_aplicar',
		'deshacer'      => 'klevai_plugins_deshacer',
	) );
}
