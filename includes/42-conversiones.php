<?php
/**
 * Etiquetas de conversiones de Google Ads y píxel de Meta.
 *
 * @package klevai-conector
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Comprueba si una etiqueta de conversión opcional es válida.
 *
 * @param string $etiqueta Etiqueta.
 * @return bool
 */
function klevai_conversiones_etiqueta_valida( $etiqueta ) {
	$etiqueta = trim( (string) $etiqueta );
	if ( '' === $etiqueta ) {
		return true;
	}
	return (bool) preg_match( '/^[A-Za-z0-9_\-]{1,40}$/', $etiqueta );
}

/**
 * Parse seguro de los datos de Google Ads guardados.
 *
 * @return array
 */
function klevai_conversiones_google_ads_datos() {
	$valores = get_option( 'klevai_conv_google_ads', array() );
	if ( ! is_array( $valores ) ) {
		$valores = array();
	}
	return array(
		'id'                 => isset( $valores['id'] ) ? trim( (string) $valores['id'] ) : '',
		'etiqueta_contacto'  => isset( $valores['etiqueta_contacto'] ) ? trim( (string) $valores['etiqueta_contacto'] ) : '',
		'etiqueta_llamada'   => isset( $valores['etiqueta_llamada'] ) ? trim( (string) $valores['etiqueta_llamada'] ) : '',
	);
}

/**
 * ID del píxel de Meta guardado, si lo hay.
 *
 * @return string
 */
function klevai_conversiones_meta_id_guardado() {
	return (string) get_option( 'klevai_conv_meta', '' );
}

/**
 * Acción: poner la etiqueta de conversiones de Google Ads.
 *
 * @param array $datos Datos ya validados y saneados.
 * @return array|WP_Error
 */
function klevai_conversiones_google_ads_poner( $datos ) {
	$id                = isset( $datos['id'] ) ? sanitize_text_field( trim( (string) $datos['id'] ) ) : '';
	$etiqueta_contacto = isset( $datos['etiqueta_contacto'] ) ? sanitize_text_field( trim( (string) $datos['etiqueta_contacto'] ) ) : '';
	$etiqueta_llamada  = isset( $datos['etiqueta_llamada'] ) ? sanitize_text_field( trim( (string) $datos['etiqueta_llamada'] ) ) : '';

	if ( ! preg_match( '/^AW-\d{6,12}$/', $id ) ) {
		return new WP_Error( 'klevai_conversiones_id', __( 'That Google Ads conversion ID is not valid.', 'klevai-conector' ), array( 'status' => 400 ) );
	}
	if ( ! klevai_conversiones_etiqueta_valida( $etiqueta_contacto ) || ! klevai_conversiones_etiqueta_valida( $etiqueta_llamada ) ) {
		return new WP_Error( 'klevai_conversiones_etiqueta', __( 'That conversion label is not valid.', 'klevai-conector' ), array( 'status' => 400 ) );
	}

	$antes                 = klevai_opcion_foto( 'klevai_conv_google_ads' );
	$valores               = is_array( $antes ) ? $antes : array();
	$valores['id']                 = $id;
	$valores['etiqueta_contacto']  = $etiqueta_contacto;
	$valores['etiqueta_llamada']   = $etiqueta_llamada;
	update_option( 'klevai_conv_google_ads', $valores, false );

	return array(
		'objeto'  => 'sitio',
		'resumen' => __( 'Google Ads conversion tag updated', 'klevai-conector' ),
		'antes'   => $antes,
	);
}

/**
 * Acción: quitar la etiqueta de conversiones de Google Ads.
 *
 * @param array $datos Datos ya validados y saneados.
 * @return array|WP_Error
 */
function klevai_conversiones_google_ads_quitar( $datos ) {
	unset( $datos );

	$antes = klevai_opcion_foto( 'klevai_conv_google_ads' );
	if ( ! is_array( $antes ) || empty( $antes['id'] ) ) {
		return new WP_Error( 'klevai_no_existe', __( 'That Google Ads conversion tag was not there.', 'klevai-conector' ), array( 'status' => 404 ) );
	}

	delete_option( 'klevai_conv_google_ads' );

	return array(
		'objeto'  => 'sitio',
		'resumen' => __( 'Google Ads conversion tag removed', 'klevai-conector' ),
		'antes'   => $antes,
	);
}

/**
 * Deshacer: deja la opción de Google Ads como estaba.
 *
 * @param mixed $antes Foto de la opción antes de aplicar (o null).
 * @param array $datos Datos de la acción.
 * @return bool|WP_Error
 */
function klevai_conversiones_google_ads_deshacer( $antes, $datos ) {
	unset( $datos );
	$resultado = klevai_opcion_restaurar( 'klevai_conv_google_ads', $antes );
	if ( is_wp_error( $resultado ) ) {
		return $resultado;
	}
	return true;
}

/**
 * Acción: poner el píxel de Meta.
 *
 * @param array $datos Datos ya validados y saneados.
 * @return array|WP_Error
 */
function klevai_conversiones_meta_poner( $datos ) {
	$pixel_id = isset( $datos['pixel_id'] ) ? sanitize_text_field( trim( (string) $datos['pixel_id'] ) ) : '';

	if ( ! preg_match( '/^\d{10,20}$/', $pixel_id ) ) {
		return new WP_Error( 'klevai_conversiones_pixel', __( 'That Meta pixel ID is not valid.', 'klevai-conector' ), array( 'status' => 400 ) );
	}

	$antes = klevai_opcion_foto( 'klevai_conv_meta' );
	update_option( 'klevai_conv_meta', $pixel_id, false );

	return array(
		'objeto'  => 'sitio',
		'resumen' => __( 'Meta pixel tag updated', 'klevai-conector' ),
		'antes'   => $antes,
	);
}

/**
 * Acción: quitar el píxel de Meta.
 *
 * @param array $datos Datos ya validados y saneados.
 * @return array|WP_Error
 */
function klevai_conversiones_meta_quitar( $datos ) {
	unset( $datos );

	$antes = klevai_opcion_foto( 'klevai_conv_meta' );
	if ( '' === klevai_conversiones_meta_id_guardado() ) {
		return new WP_Error( 'klevai_no_existe', __( 'That Meta pixel tag was not there.', 'klevai-conector' ), array( 'status' => 404 ) );
	}

	delete_option( 'klevai_conv_meta' );

	return array(
		'objeto'  => 'sitio',
		'resumen' => __( 'Meta pixel tag removed', 'klevai-conector' ),
		'antes'   => $antes,
	);
}

/**
 * Deshacer: deja la opción de Meta como estaba.
 *
 * @param mixed $antes Foto de la opción antes de aplicar (o null).
 * @param array $datos Datos de la acción.
 * @return bool|WP_Error
 */
function klevai_conversiones_meta_deshacer( $antes, $datos ) {
	unset( $datos );
	$resultado = klevai_opcion_restaurar( 'klevai_conv_meta', $antes );
	if ( is_wp_error( $resultado ) ) {
		return $resultado;
	}
	return true;
}

/**
 * Registra las acciones de esta funcionalidad.
 */
add_action( 'klevai_acciones', 'klevai_conversiones_registrar_acciones' );
function klevai_conversiones_registrar_acciones() {
	klevai_registrar_accion(
		'conversiones.google_ads',
		array(
			'campos'   => array(
				'id'                 => array(
					'tipo'        => 'texto',
					'obligatorio' => true,
					'max'         => 30,
				),
				'etiqueta_contacto'  => array(
					'tipo'        => 'texto',
					'obligatorio' => false,
					'max'         => 40,
				),
				'etiqueta_llamada'   => array(
					'tipo'        => 'texto',
					'obligatorio' => false,
					'max'         => 40,
				),
			),
			'aplicar'  => 'klevai_conversiones_google_ads_poner',
			'deshacer' => 'klevai_conversiones_google_ads_deshacer',
		)
	);

	klevai_registrar_accion(
		'conversiones.google_ads_quitar',
		array(
			'campos'   => array(),
			'aplicar'  => 'klevai_conversiones_google_ads_quitar',
			'deshacer' => 'klevai_conversiones_google_ads_deshacer',
		)
	);

	klevai_registrar_accion(
		'conversiones.meta',
		array(
			'campos'   => array(
				'pixel_id' => array(
					'tipo'        => 'texto',
					'obligatorio' => true,
					'max'         => 20,
				),
			),
			'aplicar'  => 'klevai_conversiones_meta_poner',
			'deshacer' => 'klevai_conversiones_meta_deshacer',
		)
	);

	klevai_registrar_accion(
		'conversiones.meta_quitar',
		array(
			'campos'   => array(),
			'aplicar'  => 'klevai_conversiones_meta_quitar',
			'deshacer' => 'klevai_conversiones_meta_deshacer',
		)
	);
}

/**
 * Añade al estado del plugin lo configurado en conversiones.
 *
 * @param array $estado Estado actual.
 * @return array
 */
add_filter( 'klevai_estado', 'klevai_conversiones_estado' );
function klevai_conversiones_estado( $estado ) {
	if ( ! is_array( $estado ) ) {
		$estado = array();
	}

	$ads = get_option( 'klevai_conv_google_ads', array() );
	if ( is_array( $ads ) && ! empty( $ads['id'] ) && preg_match( '/^AW-\d{6,12}$/', (string) $ads['id'] ) ) {
		$estado['conversiones']['google_ads'] = array(
			'id' => (string) $ads['id'],
		);
	}

	$meta = get_option( 'klevai_conv_meta', '' );
	if ( is_string( $meta ) && preg_match( '/^\d{10,20}$/', $meta ) ) {
		$estado['conversiones']['meta'] = array(
			'pixel_id' => $meta,
		);
	}

	return $estado;
}

/**
 * Encola las etiquetas base de conversiones en la parte pública.
 */
add_action( 'wp_enqueue_scripts', 'klevai_conversiones_encolar', 11 );
function klevai_conversiones_encolar() {
	if ( is_admin() || is_preview() ) {
		return;
	}

	$ads = klevai_conversiones_google_ads_datos();
	$ads_id = $ads['id'];
	$ads_valido = ( '' !== $ads_id && preg_match( '/^AW-\d{6,12}$/', $ads_id ) );

	$etiqueta_contacto = '';
	$etiqueta_llamada  = '';
	if ( $ads_valido ) {
		$etiqueta_contacto = klevai_conversiones_etiqueta_valida( $ads['etiqueta_contacto'] ) ? $ads['etiqueta_contacto'] : '';
		$etiqueta_llamada  = klevai_conversiones_etiqueta_valida( $ads['etiqueta_llamada'] ) ? $ads['etiqueta_llamada'] : '';
	}

	if ( $ads_valido ) {
		if ( wp_script_is( 'klevai-gtag', 'enqueued' ) ) {
			wp_add_inline_script(
				'klevai-gtag',
				"gtag('config', '" . esc_js( $ads_id ) . "');",
				'after'
			);
		} else {
			wp_enqueue_script(
				'klevai-gtag-ads',
				esc_url_raw( 'https://www.googletagmanager.com/gtag/js?id=' . rawurlencode( $ads_id ) ),
				array(),
				null,
				array(
					'in_footer' => false,
					'strategy'  => 'async',
				)
			);
			wp_add_inline_script(
				'klevai-gtag-ads',
				"window.dataLayer = window.dataLayer || [];\nfunction gtag(){dataLayer.push(arguments);}\ngtag('js', new Date());\ngtag('config', '" . esc_js( $ads_id ) . "');",
				'after'
			);
		}
	}

	$meta_id    = klevai_conversiones_meta_id_guardado();
	$meta_valido = ( '' !== $meta_id && preg_match( '/^\d{10,20}$/', $meta_id ) );

	if ( $meta_valido ) {
		$consentimiento_meta = '';
		// Only with the klevAI notice: with the client's own cookie plugin, that plugin decides when the pixel may load.
		if ( function_exists( 'klevai_consent_modo' ) && 'propio' === klevai_consent_modo() ) {
			$consentimiento_meta = "fbq('consent', window.klevaiConsentOtorgado ? 'grant' : 'revoke');\n";
		}
		wp_register_script( 'klevai-meta', false, array(), KLEVAI_VERSION, false );
		wp_enqueue_script( 'klevai-meta' );
		wp_add_inline_script(
			'klevai-meta',
			"!function(f,b,e,v,n,t,s){if(f.fbq)return;n=f.fbq=function(){n.callMethod?n.callMethod.apply(n,arguments):n.queue.push(arguments)};if(!f._fbq)f._fbq=n;n.push=n;n.loaded=!0;n.version='2.0';n.queue=[];t=b.createElement(e);t.async=!0;t.src=v;s=b.getElementsByTagName(e)[0];s.parentNode.insertBefore(t,s)}(window,document,'script','https://connect.facebook.net/en_US/fbevents.js');\n" . $consentimiento_meta . "fbq('init', '" . esc_js( $meta_id ) . "');\nfbq('track', 'PageView');",
			'after'
		);
	}

	$tiene_eventos = ( $ads_valido && ( '' !== $etiqueta_contacto || '' !== $etiqueta_llamada ) ) || $meta_valido;
	if ( $tiene_eventos ) {
		wp_register_script( 'klevai-conversiones-eventos', false, array(), KLEVAI_VERSION, true );
		wp_enqueue_script( 'klevai-conversiones-eventos' );
		wp_add_inline_script(
			'klevai-conversiones-eventos',
			klevai_conversiones_javascript_eventos( $ads_id, $etiqueta_contacto, $etiqueta_llamada, $meta_id ),
			'after'
		);
	}
}

/**
 * Genera el JavaScript de eventos de conversión.
 *
 * @param string $ads_id            ID de Google Ads (válido, o '').
 * @param string $etiqueta_contacto Etiqueta de contacto (válida, o '').
 * @param string $etiqueta_llamada  Etiqueta de llamada (válida, o '').
 * @param string $meta_id           ID del píxel de Meta (válido, o '').
 * @return string
 */
function klevai_conversiones_javascript_eventos( $ads_id, $etiqueta_contacto, $etiqueta_llamada, $meta_id ) {
	$lineas = array(
		'(function(){',
		"var googleId = '" . esc_js( $ads_id ) . "';",
		"var etiquetaContacto = '" . esc_js( $etiqueta_contacto ) . "';",
		"var etiquetaLlamada = '" . esc_js( $etiqueta_llamada ) . "';",
		"var metaId = '" . esc_js( $meta_id ) . "';",
		'function lanzarFormulario(formulario) {',
		'if (!formulario) return;',
		"if (formulario.getAttribute && formulario.getAttribute('data-klevai-conv')) return;",
		"if (formulario.setAttribute) formulario.setAttribute('data-klevai-conv','1');",
		"if (googleId && etiquetaContacto && typeof gtag === 'function') {",
		"gtag('event','conversion',{send_to: googleId + '/' + etiquetaContacto});",
		'}',
		"if (metaId && typeof fbq === 'function') {",
		"fbq('track', 'Lead');",
		'}',
		'}',
		'function alEnviar(evento) {',
		"var formulario = (evento && evento.target && evento.target.nodeName === 'FORM') ? evento.target : document.body;",
		'lanzarFormulario(formulario);',
		'}',
		"document.addEventListener('wpcf7mailsent', alEnviar);",
		"document.addEventListener('wpformsAjaxSubmitSuccess', alEnviar);",
		'if (window.jQuery) {',
		"jQuery(document).on('submit_success', function(evento) {",
		"var formulario = (evento && evento.target && evento.target.nodeName === 'FORM') ? evento.target : document.body;",
		'lanzarFormulario(formulario);',
		'});',
		'}',
		"document.addEventListener('submit', function(evento) {",
		'var formulario = evento.target;',
		"if (formulario && formulario.nodeName === 'FORM') {",
		"var clase = String(formulario.className || '').toLowerCase();",
		"if (clase.indexOf('wpcf7-form') !== -1 || clase.indexOf('wpforms-form') !== -1 || clase.indexOf('elementor-form') !== -1 || clase.indexOf('gform') !== -1 || clase.indexOf('fluentform') !== -1) return;",
		"var rol = String(formulario.getAttribute ? formulario.getAttribute('role') : '').toLowerCase();",
		"var action = String(formulario.getAttribute ? formulario.getAttribute('action') : '').toLowerCase();",
		"var identificador = ((formulario.id || '') + ' ' + clase + ' ' + rol).toLowerCase();",
		"if (identificador.indexOf('search') !== -1 || identificador.indexOf('comment') !== -1 || rol === 'search' || action.indexOf('wp-comments-post') !== -1) return;",
		'lanzarFormulario(formulario);',
		'}',
		'}',
		'});',
		'function procesarEnlace(url, elemento) {',
		"var enlace = String(url || '').toLowerCase();",
		"if (enlace.indexOf('tel:') !== 0 && enlace.indexOf('https://wa.me/') !== 0 && enlace.indexOf('https://api.whatsapp.com/') !== 0) return;",
		"if (elemento.getAttribute && elemento.getAttribute('data-klevai-conv')) return;",
		"if (elemento.setAttribute) elemento.setAttribute('data-klevai-conv','1');",
		"if (googleId && etiquetaLlamada && typeof gtag === 'function') {",
		"gtag('event','conversion',{send_to: googleId + '/' + etiquetaLlamada});",
		'}',
		"if (metaId && typeof fbq === 'function') {",
		"fbq('track', 'Contact');",
		'}',
		'}',
		"document.addEventListener('click', function(evento) {",
		"var elemento = evento.target && evento.target.closest ? evento.target.closest('a') : null;",
		'if (!elemento || !elemento.href) return;',
		'procesarEnlace(elemento.href, elemento);',
		'});',
		'})();',
	);

	return implode( "\n", $lineas ) . "\n";
}

/**
 * Imprime el noscript del píxel de Meta en el pie de la web pública.
 */
add_action( 'wp_footer', 'klevai_conversiones_meta_noscript', 20 );
function klevai_conversiones_meta_noscript() {
	if ( is_admin() || is_preview() ) {
		return;
	}

	// With consent mode on, nothing is sent without JavaScript (there is no way to ask first).
	if ( function_exists( 'klevai_consent_activo' ) && klevai_consent_activo() ) {
		return;
	}

	$meta_id = klevai_conversiones_meta_id_guardado();
	if ( ! preg_match( '/^\d{10,20}$/', $meta_id ) ) {
		return;
	}

	$url = add_query_arg(
		array(
			'id'       => $meta_id,
			'ev'       => 'PageView',
			'noscript' => '1',
		),
		'https://www.facebook.com/tr'
	);
	echo '<noscript><img height="1" width="1" style="display:none" alt="" src="' . esc_url( $url ) . '" /></noscript>';
}
