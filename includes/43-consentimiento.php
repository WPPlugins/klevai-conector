<?php
/**
 * Consent Mode v2 sencillo para las etiquetas de Google y Meta.
 *
 * @package klevai-conector
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Modo de consentimiento guardado: off, propio o externo.
 *
 * @return string
 */
function klevai_consent_modo() {
	$valor = get_option( 'klevai_consent', array() );
	$modo  = ( is_array( $valor ) && isset( $valor['modo'] ) ) ? (string) $valor['modo'] : 'off';

	return in_array( $modo, array( 'propio', 'externo' ), true ) ? $modo : 'off';
}

/**
 * Indica si el consentimiento esta activo (propio o externo).
 *
 * @return bool
 */
function klevai_consent_activo() {
	return 'off' !== klevai_consent_modo();
}

/**
 * Detecta un plugin de cookies conocido en la web.
 *
 * @return string Slug del plugin de cookies o cadena vacia.
 */
function klevai_consent_detectar_cmp() {
	$activos = (array) get_option( 'active_plugins', array() );
	$texto   = strtolower( implode( ' ', array_map( 'strval', $activos ) ) );

	$conocidos = array(
		'complianz'     => array( defined( 'cmplz_version' ), 'complianz' ),
		'cookieyes'     => array( defined( 'CLI_VERSION' ), 'cookie-law-info' ),
		'cookiebot'     => array( class_exists( 'Cookiebot_WP' ), 'cookiebot' ),
		'borlabs'       => array( defined( 'BORLABS_COOKIE_VERSION' ), 'borlabs-cookie' ),
		'real-cookie'   => array( defined( 'RCB_ROOT_SLUG' ), 'real-cookie-banner' ),
		'iubenda'       => array( class_exists( 'iubenda' ), 'iubenda' ),
		'cookie-notice' => array( class_exists( 'Cookie_Notice' ), 'cookie-notice' ),
	);

	foreach ( $conocidos as $slug => $pistas ) {
		if ( $pistas[0] || false !== strpos( $texto, $pistas[1] ) ) {
			return $slug;
		}
	}

	return '';
}

/**
 * Accion: elegir como se gestiona el consentimiento.
 *
 * @param array $datos Datos ya validados y saneados.
 * @return array|WP_Error
 */
function klevai_consent_configurar( $datos ) {
	$modo = isset( $datos['modo'] ) ? (string) $datos['modo'] : 'off';
	if ( ! in_array( $modo, array( 'off', 'propio', 'externo' ), true ) ) {
		return new WP_Error( 'klevai_consent', __( 'That consent mode is not valid.', 'klevai-conector' ), array( 'status' => 400 ) );
	}

	$antes = klevai_opcion_foto( 'klevai_consent' );

	if ( 'off' === $modo ) {
		delete_option( 'klevai_consent' );
	} else {
		update_option( 'klevai_consent', array( 'modo' => $modo ), false );
	}

	return array(
		'objeto'  => 'sitio',
		'resumen' => 'off' === $modo ? __( 'Consent mode off', 'klevai-conector' ) : __( 'Consent mode on', 'klevai-conector' ),
		'antes'   => is_array( $antes ) ? $antes : array(),
	);
}

/**
 * Deshacer: deja la opcion de consentimiento como estaba.
 *
 * @param mixed $antes Foto de la opcion antes de aplicar.
 * @param array $datos Datos de la accion.
 * @return bool|WP_Error
 */
function klevai_consent_deshacer( $antes, $datos ) {
	unset( $datos );

	return klevai_opcion_restaurar( 'klevai_consent', ( is_array( $antes ) && ! empty( $antes ) ) ? $antes : null );
}

add_action( 'klevai_acciones', 'klevai_consent_registrar_acciones' );
function klevai_consent_registrar_acciones() {
	klevai_registrar_accion(
		'consentimiento.configurar',
		array(
			'campos'   => array(
				'modo' => array(
					'tipo'        => 'lista',
					'valores'     => array( 'off', 'propio', 'externo' ),
					'obligatorio' => true,
				),
			),
			'aplicar'  => 'klevai_consent_configurar',
			'deshacer' => 'klevai_consent_deshacer',
		)
	);
}

/**
 * Dice al panel como esta el consentimiento.
 *
 * @param array $estado Estado actual.
 * @return array
 */
add_filter( 'klevai_estado', 'klevai_consent_estado' );
function klevai_consent_estado( $estado ) {
	if ( ! is_array( $estado ) ) {
		$estado = array();
	}

	$estado['consentimiento'] = array(
		'modo' => klevai_consent_modo(),
		'cmp'  => klevai_consent_detectar_cmp(),
	);

	return $estado;
}

/**
 * Indica si esta pagina debe llevar el consentimiento (web publica, no editor).
 *
 * @return bool
 */
function klevai_consent_pagina_valida() {
	if ( is_admin() || is_preview() || ! klevai_consent_activo() ) {
		return false;
	}

	if ( isset( $_GET['elementor-preview'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Only detects the editor, nothing is saved.
		return false;
	}

	return true;
}

/**
 * Pone el consentimiento por defecto en denegado antes de cargar las etiquetas de Google y Meta.
 */
add_action( 'wp_enqueue_scripts', 'klevai_consent_encolar_defecto', 1 );
function klevai_consent_encolar_defecto() {
	if ( ! klevai_consent_pagina_valida() ) {
		return;
	}

	$js  = "window.dataLayer = window.dataLayer || [];\nfunction gtag(){dataLayer.push(arguments);}\n";
	$js .= "gtag('consent','default',{ad_storage:'denied',ad_user_data:'denied',ad_personal_data:'denied',analytics_storage:'denied',wait_for_update:500});\n";
	$js .= "window.klevaiConsentOtorgado = false;\n";
	$js .= "try { if (window.localStorage && window.localStorage.getItem('klevai_consent') === 'granted') {\n";
	$js .= "gtag('consent','update',{ad_storage:'granted',ad_user_data:'granted',ad_personal_data:'granted',analytics_storage:'granted'});\n";
	$js .= "window.klevaiConsentOtorgado = true;\n";
	$js .= "} } catch (e) {}\n";

	wp_register_script( 'klevai-consent', false, array(), KLEVAI_VERSION, false );
	wp_enqueue_script( 'klevai-consent' );
	wp_add_inline_script( 'klevai-consent', $js );
}

/**
 * Banner minimo propio (solo en modo propio): guarda la eleccion en el navegador, sin cookies.
 */
add_action( 'wp_enqueue_scripts', 'klevai_consent_encolar_banner', 12 );
function klevai_consent_encolar_banner() {
	if ( ! klevai_consent_pagina_valida() || 'propio' !== klevai_consent_modo() ) {
		return;
	}

	$css  = '#klevai-consent{position:fixed;left:0;right:0;bottom:0;z-index:99999;display:flex;flex-wrap:wrap;gap:12px;align-items:center;justify-content:center;padding:14px 16px;background:#16181d;color:#fff;font:14px/1.4 system-ui,sans-serif}';
	$css .= '#klevai-consent p{margin:0;max-width:640px}';
	$css .= '#klevai-consent button{padding:8px 16px;border:1px solid #fff;border-radius:6px;background:transparent;color:#fff;font:inherit;cursor:pointer}';
	$css .= '#klevai-consent button[data-klevai-consent="granted"]{background:#fff;color:#16181d}';

	wp_register_style( 'klevai-consent-banner', false, array(), KLEVAI_VERSION );
	wp_enqueue_style( 'klevai-consent-banner' );
	wp_add_inline_style( 'klevai-consent-banner', $css );

	$texto   = wp_json_encode( __( 'We use cookies to measure visits and the results of our ads. Do you accept?', 'klevai-conector' ) );
	$aceptar = wp_json_encode( __( 'Accept', 'klevai-conector' ) );
	$rechaza = wp_json_encode( __( 'Reject', 'klevai-conector' ) );
	$etiqueta = wp_json_encode( __( 'Cookie notice', 'klevai-conector' ) );

	$js  = "(function(){\n";
	// Visitors can change their mind: a link to #klevai-consent shows the notice again.
	$js .= "var reabrir = (window.location.hash === '#klevai-consent');\n";
	$js .= "try { if (reabrir && window.localStorage) { window.localStorage.removeItem('klevai_consent'); } else if (window.localStorage && window.localStorage.getItem('klevai_consent')) return; } catch (e) {}\n";
	$js .= "var caja = document.createElement('div');\n";
	$js .= "caja.id = 'klevai-consent'; caja.setAttribute('role','dialog'); caja.setAttribute('aria-label'," . $etiqueta . ");\n";
	$js .= "var p = document.createElement('p'); p.textContent = " . $texto . "; caja.appendChild(p);\n";
	$js .= "function boton(texto, valor){ var b = document.createElement('button'); b.type = 'button'; b.textContent = texto; b.setAttribute('data-klevai-consent', valor);\n";
	$js .= "b.addEventListener('click', function(){ elegir(valor); }); caja.appendChild(b); }\n";
	$js .= "function elegir(valor){ try { window.localStorage.setItem('klevai_consent', valor); } catch (e) {}\n";
	$js .= "if (valor === 'granted') { window.klevaiConsentOtorgado = true; if (typeof gtag === 'function') { gtag('consent','update',{ad_storage:'granted',ad_user_data:'granted',ad_personal_data:'granted',analytics_storage:'granted'}); } if (typeof fbq === 'function') { fbq('consent','grant'); } }\n";
	$js .= "if (caja.parentNode) { caja.parentNode.removeChild(caja); } }\n";
	$js .= "boton(" . $rechaza . ", 'denied'); boton(" . $aceptar . ", 'granted');\n";
	$js .= "document.body.appendChild(caja);\n";
	$js .= "})();\n";

	wp_register_script( 'klevai-consent-banner', false, array(), KLEVAI_VERSION, true );
	wp_enqueue_script( 'klevai-consent-banner' );
	wp_add_inline_script( 'klevai-consent-banner', $js );
}
