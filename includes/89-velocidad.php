<?php
/**
 * Módulo de velocidad: imagen principal primero (LCP), imágenes perezosas y
 * scripts sin bloquear (defer).
 *
 * Partes 1, 2 y 3 de 3. (1) Se adelanta la imagen principal de la página (la
 * primera del contenido o la imagen destacada) para que el navegador la
 * descargue antes: se le quita la carga diferida y se añade un
 * <link rel="preload">. (2) El resto de imágenes se cargan solo cuando el
 * visitante llega a ellas (loading="lazy" y decoding="async"). (3) Los scripts
 * del front se cargan sin bloquear (defer), menos los que tienen que ir en un
 * orden concreto y los que no se pueden aplazar.
 * Todo ocurre en la parte pública de la web; el editor, los avisos internos,
 * los feeds y la API no se tocan.
 *
 * @package klevAI_Conector
 */

// Sin WordPress no se hace nada (el plugin carga este fichero al arrancar).
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * ¿Está activada la mejora de imagen principal primero?
 *
 * @return bool
 */
function klevai_vel_lcp_activa() {
	return (bool) get_option( 'klevai_vel_lcp', true );
}

/**
 * ¿Está activada la mejora de imágenes perezosas (el resto de imágenes se
 * cargan solo cuando el visitante llega a ellas)?
 *
 * @return bool
 */
function klevai_vel_lazy_activa() {
	return (bool) get_option( 'klevai_vel_lazy', true );
}

/**
 * ¿Está activada la mejora de scripts sin bloquear (defer)? Los scripts del
 * front se cargan sin frenar el resto de la página. Va APAGADA por defecto:
 * aplazar scripts puede romper temas o plugins que esperan un orden concreto,
 * así que se enciende solo en las webs donde se ha comprobado (opción
 * klevai_vel_defer = 1).
 *
 * @return bool
 */
function klevai_vel_defer_activa() {
	return (bool) get_option( 'klevai_vel_defer', false );
}

/**
 * ¿Estamos en una pantalla que NO hay que tocar (avisos internos, AJAX, feeds,
 * API, Elementor en modo edición)?
 *
 * @return bool
 */
function klevai_vel_es_excluida() {
	if ( function_exists( 'wp_doing_ajax' ) && wp_doing_ajax() ) {
		return true;
	}
	if ( defined( 'REST_REQUEST' ) && REST_REQUEST ) {
		return true;
	}
	if ( is_feed() ) {
		return true;
	}
	// Elementor en modo edición: el HTML que se pinta es el del editor.
	if ( class_exists( '\Elementor\Plugin' ) && isset( \Elementor\Plugin::$instance ) ) {
		$elementor = \Elementor\Plugin::$instance;
		if ( isset( $elementor->editor ) && $elementor->editor->is_edit_mode() ) {
			return true;
		}
		// El iframe del editor se pinta en modo vista previa.
		if ( isset( $elementor->preview ) && $elementor->preview->is_preview_mode() ) {
			return true;
		}
	}
	return false;
}

/**
 * Arranca el buffer de salida cuando se va a pintar la web pública.
 *
 * @return void
 */
function klevai_vel_arrancar() {
	// Solo en la web que ve el visitante, con alguna de las mejoras activada.
	if ( ! is_admin() && ! klevai_vel_es_excluida() && ( klevai_vel_lcp_activa() || klevai_vel_lazy_activa() ) ) {
		ob_start( 'klevai_vel_procesar_html' );
	}
}
add_action( 'template_redirect', 'klevai_vel_arrancar' );

/**
 * Recibe el HTML ya montado y devuelve el HTML mejorado.
 *
 * Si algo falla, apunta el motivo y devuelve el HTML tal cual: esta mejora
 * nunca puede dejar la página en blanco.
 *
 * @param string $html HTML de la página.
 * @return string
 */
function klevai_vel_procesar_html( $html ) {
	if ( ! is_string( $html ) || '' === $html ) {
		return $html;
	}

	try {
		// 1) Adelantar la imagen principal (solo si esa mejora está activada).
		if ( klevai_vel_lcp_activa() ) {
			$html = klevai_vel_mejorar_lcp( $html );
		}
		// 2) El resto de imágenes se cargan en diferido (si está activada).
		if ( klevai_vel_lazy_activa() ) {
			$html = klevai_vel_imagenes_perezosas( $html );
		}
		return $html;
	} catch ( \Throwable $e ) {
		klevai_vel_apuntar_error( 'lcp', $e );
		return $html;
	}
}

/**
 * Adelanta la imagen principal: quita su carga diferida, la marca como
 * prioritaria y añade el preload en el <head>.
 *
 * @param string $html HTML de la página.
 * @return string
 */
function klevai_vel_mejorar_lcp( $html ) {
	$url    = '';
	$srcset = '';
	$sizes  = '';

	// 1) Buscar dentro del contenido, excluyendo cabecera, navegación y pie.
	$contenido = klevai_vel_contenido( $html );
	$pos_imagen = preg_match( '/<img\b[^>]*>/i', $contenido, $imagen, PREG_OFFSET_CAPTURE ) ? $imagen[0][1] : PHP_INT_MAX;
	$pos_fondo = PHP_INT_MAX;
	$fondo = klevai_vel_fondo_elementor( $contenido, $pos_fondo );

	// 2) El fondo de la primera sección gana si aparece antes que la imagen.
	if ( '' !== $fondo && $pos_fondo < $pos_imagen ) {
		$url = $fondo;
	} else {
		$html = klevai_vel_primera_imagen( $html, $url, $srcset, $sizes );
	}

	// 3) Sin nada que precargar, dejamos el HTML tal cual.
	if ( '' === $url ) {
		return $html;
	}

	return klevai_vel_insertar_preload( $html, $url, $srcset, $sizes );
}

/**
 * Marca como perezosas (lazy) las imágenes que NO son la principal: la primera
 * de la página y la ya priorizada como LCP (fetchpriority="high") no se tocan,
 * porque esas tienen que salir cuanto antes. Al resto se les pone
 * loading="lazy" y decoding="async" solo si no los llevan ya, para no pisar lo
 * que decida el tema.
 *
 * @param string $html HTML de la página.
 * @return string HTML con las imágenes secundarias en carga diferida.
 */
function klevai_vel_imagenes_perezosas( $html ) {
	$vistas = 0;

	// Los bloques de JavaScript se devuelven intactos antes de contar imágenes.
	$resultado = preg_replace_callback( '/<script\b[^>]*>.*?<\/script\s*>|<img\b[^>]*>/is', function ( $coincidencia ) use ( &$vistas ) {
		if ( preg_match( '/^<script\b/i', $coincidencia[0] ) ) {
			return $coincidencia[0];
		}
		$vistas++;
		$etiqueta = $coincidencia[0];

		// La primera imagen de la página es la principal: no se carga en diferido.
		if ( 1 === $vistas ) {
			return $etiqueta;
		}

		// Tampoco se toca la imagen que ya se ha marcado como prioritaria (LCP).
		if ( preg_match( '/\sfetchpriority\s*=\s*(?:"high"|\'high\'|high(?=[\s>]))/i', $etiqueta ) ) {
			return $etiqueta;
		}

		$anadir = '';

		// Carga diferida: la imagen se descarga cuando el visitante llega a ella.
		if ( ! preg_match( '/\sloading\s*=/i', $etiqueta ) ) {
			$anadir .= ' loading="lazy"';
		}

		// Decodificar sin bloquear el resto de la página.
		if ( ! preg_match( '/\sdecoding\s*=/i', $etiqueta ) ) {
			$anadir .= ' decoding="async"';
		}

		if ( '' === $anadir ) {
			return $etiqueta;
		}

		return preg_replace( '/^<img\b/i', '<img' . $anadir, $etiqueta, 1 );
	}, $html );
	// PCRE devuelve null al agotar sus límites; conservamos la página y apuntamos el motivo.
	if ( null === $resultado ) {
		klevai_vel_apuntar_error( 'lazy', new \RuntimeException( preg_last_error_msg() ) );
		return $html;
	}
	return $resultado;
}

/**
 * Procesa la PRIMERA etiqueta <img> del contenido: le quita loading="lazy", le
 * pone fetchpriority="high" y decoding="async", y devuelve su URL y sus
 * atributos srcset/sizes.
 *
 * @param string $html    HTML de la página.
 * @param string $url     Se rellena con la URL de la imagen principal.
 * @param string $srcset  Se rellena con su atributo srcset (si lo tiene).
 * @param string $sizes   Se rellena con su atributo sizes (si lo tiene).
 * @return string HTML con la primera imagen ya prioritaria.
 */
function klevai_vel_primera_imagen( $html, &$url, &$srcset, &$sizes ) {
	if ( ! preg_match( '/<img\b[^>]*>/i', klevai_vel_contenido( $html ), $coincidencia, PREG_OFFSET_CAPTURE ) ) {
		return $html;
	}

	$etiqueta = $coincidencia[0][0];
	$posicion = $coincidencia[0][1];

	$url    = klevai_vel_atributo( $etiqueta, 'src' );
	$srcset = klevai_vel_atributo( $etiqueta, 'srcset' );
	$sizes  = klevai_vel_atributo( $etiqueta, 'sizes' );

	// Algunos temas dejan la imagen real en data-src.
	if ( '' === $url ) {
		$url = klevai_vel_atributo( $etiqueta, 'data-src' );
	}
	if ( '' === $url ) {
		return $html;
	}

	$nueva = $etiqueta;

	// Quitar la carga diferida (la imagen principal tiene que salir ya).
	$nueva = preg_replace( '/\sloading\s*=\s*(?:"lazy"|\'lazy\'|lazy(?=\s|>))/i', '', $nueva );

	// Marcar la descarga como prioritaria.
	if ( preg_match( '/\sfetchpriority\s*=/i', $nueva ) ) {
		$nueva = preg_replace( '/\sfetchpriority\s*=\s*(?:"[^"]*"|\'[^\']*\'|[^\s>]+)/i', ' fetchpriority="high"', $nueva, 1 );
	} else {
		$nueva = preg_replace( '/^<img\b/i', '<img fetchpriority="high"', $nueva, 1 );
	}

	// Decodificarla sin bloquear el resto de la página.
	if ( preg_match( '/\sdecoding\s*=/i', $nueva ) ) {
		$nueva = preg_replace( '/\sdecoding\s*=\s*(?:"[^"]*"|\'[^\']*\'|[^\s>]+)/i', ' decoding="async"', $nueva, 1 );
	} else {
		$nueva = preg_replace( '/^<img\b/i', '<img decoding="async"', $nueva, 1 );
	}

	return substr_replace( $html, $nueva, $posicion, strlen( $etiqueta ) );
}

/**
 * Lee el valor de un atributo dentro de una etiqueta HTML.
 *
 * @param string $etiqueta Etiqueta (p. ej. <img …>).
 * @param string $nombre   Nombre del atributo (p. ej. src).
 * @return string Valor sin espacios, o '' si no está.
 */
function klevai_vel_atributo( $etiqueta, $nombre ) {
	// El atributo tiene que ir detrás de un espacio, para no confundir "src"
	// con "data-src".
	$patron = '/(?<=\s)' . preg_quote( $nombre, '/' ) . '\s*=\s*(?:"([^"]*)"|\'([^\']*)\'|([^\s>]+))/is';
	if ( preg_match( $patron, $etiqueta, $coincidencia, PREG_UNMATCHED_AS_NULL ) ) {
		return trim( $coincidencia[1] ?? $coincidencia[2] ?? $coincidencia[3] );
	}
	return '';
}

/**
 * Busca la URL de un fondo de Elementor (background-image: url(…)) en el HTML.
 *
 * @param string $html HTML de la página.
 * @return string URL del fondo, o '' si no hay.
 */
function klevai_vel_fondo_elementor( $html, &$posicion = null ) {
	// Solo el estilo en línea de la primera sección o contenedor de Elementor.
	if ( ! preg_match_all( '/<(?:section|div)\b[^>]*>/i', $html, $etiquetas, PREG_OFFSET_CAPTURE ) ) {
		return '';
	}
	foreach ( $etiquetas[0] as $etiqueta ) {
		$clases = klevai_vel_atributo( $etiqueta[0], 'class' );
		if ( ! preg_match( '/(?:^|\s)(?:elementor-section|e-con)(?:\s|$)/', $clases ) ) {
			continue;
		}
		$estilo = html_entity_decode( klevai_vel_atributo( $etiqueta[0], 'style' ), ENT_QUOTES, 'UTF-8' );
		if ( ! preg_match( '/background-image\s*:\s*url\(\s*(["\']?)([^)"\']+)\1\s*\)/i', $estilo, $coincidencia ) ) {
			return '';
		}
		$url = trim( $coincidencia[2] );
		// Solo direcciones normales de internet, nunca data: ni javascript:.
		if ( preg_match( '#^(https?:)?//#i', $url ) ) {
			$posicion = $etiqueta[1];
			return $url;
		}
		return '';
	}
	return '';
}

/**
 * Aísla el contenido conservando posiciones para modificar el HTML original.
 */
function klevai_vel_contenido( $html ) {
	// Los temas suelen delimitar el contenido con main, role o entry-content.
	$inicio = 0;
	$fin = strlen( $html );
	if ( preg_match( '/<main\b[^>]*>|<[^>]+\srole=["\']main["\'][^>]*>|<[^>]+\sclass=["\'][^"\']*\bentry-content\b[^"\']*["\'][^>]*>/i', $html, $zona, PREG_OFFSET_CAPTURE ) ) {
		$inicio = $zona[0][1] + strlen( $zona[0][0] );
		if ( preg_match( '/<main\b/i', $zona[0][0] ) && false !== stripos( $html, '</main>', $inicio ) ) {
			$fin = stripos( $html, '</main>', $inicio );
		}
	}
	$contenido = str_repeat( ' ', $inicio ) . substr( $html, $inicio, $fin - $inicio );
	// Sin main también evitamos elegir el logo o imágenes de menús y pie.
	return preg_replace_callback( '/<(head|header|nav|footer|script|style)\b[^>]*>.*?<\/\1\s*>/is', function ( $m ) {
		return str_repeat( ' ', strlen( $m[0] ) );
	}, $contenido );
}

/**
 * Añade el <link rel="preload"> de la imagen principal al <head>.
 *
 * @param string $html   HTML de la página.
 * @param string $url    URL de la imagen principal.
 * @param string $srcset Atributo srcset de la imagen (si lo tiene).
 * @param string $sizes  Atributo sizes de la imagen (si lo tiene).
 * @return string
 */
function klevai_vel_insertar_preload( $html, $url, $srcset, $sizes ) {
	$url_limpia = esc_url( $url );
	if ( '' === $url_limpia ) {
		return $html;
	}

	$enlace = '<link rel="preload" as="image" href="' . $url_limpia . '"';
	if ( '' !== $srcset ) {
		$enlace .= ' imagesrcset="' . esc_attr( $srcset ) . '"';
	}
	if ( '' !== $sizes ) {
		$enlace .= ' imagesizes="' . esc_attr( $sizes ) . '"';
	}
	$enlace .= ' fetchpriority="high">';

	$posicion = stripos( $html, '</head>' );
	if ( false === $posicion ) {
		// Sin <head> conocido, el preload va delante de todo.
		return $enlace . $html;
	}
	return substr_replace( $html, $enlace, $posicion, 0 );
}

/**
 * Apunta el motivo de un fallo para poder verlo en el panel.
 *
 * @param string    $contexto Qué se estaba haciendo (p. ej. lcp).
 * @param Throwable $e        Error ocurrido.
 * @return void
 */
function klevai_vel_apuntar_error( $contexto, $e ) {
	update_option( 'klevai_ultimo_error', 'velocidad ' . $contexto . ': ' . $e->getMessage() );
}

/**
 * Arranca la mejora de scripts sin bloquear en la web pública.
 *
 * @return void
 */
function klevai_vel_arrancar_defer() {
	// Solo en la web que ve el visitante y con la mejora activada. Se usa la
	// misma exclusión que en las partes 1 y 2 (avisos internos, editor, vista
	// previa de Elementor, feeds y API), no basta con is_admin().
	if ( ! klevai_vel_es_excluida() && klevai_vel_defer_activa() ) {
		add_filter( 'script_loader_tag', 'klevai_vel_defer_scripts', 10, 2 );
	}
}
add_action( 'template_redirect', 'klevai_vel_arrancar_defer' );

/**
 * Añade defer a los scripts del front para que no bloqueen la carga de la
 * página. No se tocan los que tienen que ejecutarse en un orden concreto
 * (jQuery), los que van dentro de la página (en línea, sin src) ni los que ya
 * llevan async, defer o type="module". El tema puede ampliar la lista de
 * exclusión con el filtro klevai_vel_defer_excluir.
 *
 * @param string $tag    Etiqueta <script> tal como la va a pintar WordPress.
 * @param string $handle Nombre con el que está registrado el script.
 * @return string
 */
function klevai_vel_defer_scripts( $tag, $handle ) {
	// Solo en la parte pública: los avisos internos no se tocan, ni el editor,
	// ni la vista previa de Elementor, ni los feeds, ni la API.
	if ( klevai_vel_es_excluida() ) {
		return $tag;
	}

	if ( ! is_string( $tag ) || '' === $tag ) {
		return $tag;
	}

	// Un script que ya se carga sin bloquear se deja igual.
	if ( preg_match( '/\s(?:async|defer)(?=[\s>])/i', $tag ) || preg_match( '/type\s*=\s*["\']module["\']/i', $tag ) ) {
		return $tag;
	}

	// Lista de exclusión: jQuery tiene que ir en orden y los scripts en línea
	// no se pueden aplazar. El tema puede ampliarla con el filtro.
	$excluir = apply_filters( 'klevai_vel_defer_excluir', array( 'jquery-core', 'jquery-migrate', 'inline' ) );
	if ( ! is_array( $excluir ) ) {
		$excluir = array( 'jquery-core', 'jquery-migrate', 'inline' );
	}
	foreach ( $excluir as $patron ) {
		$patron = (string) $patron;
		if ( '' !== $patron && false !== stripos( (string) $handle, $patron ) ) {
			return $tag;
		}
	}

	// Los scripts en línea (sin src) se ejecutan dentro de la página: no se aplazan.
	if ( ! preg_match( '/<script\b[^>]*\ssrc\s*=/i', $tag ) ) {
		return $tag;
	}

	// Un script que lleva código pegado justo DESPUÉS
	// (wp_add_inline_script( …, 'after' ), como el de wp-i18n o el de algunos
	// plugins) no se puede aplazar: con defer ese código correría antes que su
	// propio script y rompería la web. Si WordPress tiene datos «after» para
	// este script, se deja tal cual.
	if ( function_exists( 'wp_scripts' ) ) {
		$wp_scripts = wp_scripts();
		if ( is_object( $wp_scripts ) && method_exists( $wp_scripts, 'get_data' ) ) {
			$despues = $wp_scripts->get_data( $handle, 'after' );
			if ( ! empty( $despues ) ) {
				return $tag;
			}
		}
	}

	// Añadir defer a la etiqueta, sin duplicarlo.
	return preg_replace( '/<script\b/i', '<script defer', $tag, 1 );
}

/**
 * Dice al panel qué mejoras de velocidad están activas.
 *
 * @param array $estado Estado que ya traen otros módulos.
 * @return array
 */
function klevai_vel_estado( $estado ) {
	if ( ! is_array( $estado ) ) {
		$estado = array();
	}
	$estado['klevai_vel_lcp']   = klevai_vel_lcp_activa();
	$estado['klevai_vel_lazy']  = klevai_vel_lazy_activa();
	$estado['klevai_vel_defer'] = klevai_vel_defer_activa();
	$estado['klevai_vel_emojis']    = klevai_vel_emojis_activa();
	$estado['klevai_vel_embeds']    = klevai_vel_embeds_activa();
	$estado['klevai_vel_jqmigrate'] = klevai_vel_jqmigrate_activa();
	return $estado;
}
add_filter( 'klevai_estado', 'klevai_vel_estado' );

/**
 * Speed options klevAI can switch, with the option that stores each one.
 *
 * @return array
 */
function klevai_vel_opciones() {
	return array(
		'lcp'       => 'klevai_vel_lcp',
		'lazy'      => 'klevai_vel_lazy',
		'defer'     => 'klevai_vel_defer',
		'emojis'    => 'klevai_vel_emojis',
		'embeds'    => 'klevai_vel_embeds',
		'jqmigrate' => 'klevai_vel_jqmigrate',
	);
}

/**
 * Is the emoji cleanup on? Off by default so existing sites do not change.
 *
 * @return bool
 */
function klevai_vel_emojis_activa() {
	return (bool) get_option( 'klevai_vel_emojis', false );
}

/**
 * Is the embeds cleanup on? Off by default.
 *
 * @return bool
 */
function klevai_vel_embeds_activa() {
	return (bool) get_option( 'klevai_vel_embeds', false );
}

/**
 * Is the jQuery Migrate cleanup on? Off by default.
 *
 * @return bool
 */
function klevai_vel_jqmigrate_activa() {
	return (bool) get_option( 'klevai_vel_jqmigrate', false );
}

/**
 * Registers the velocidad.ajustar action.
 */
add_action( 'klevai_acciones', 'klevai_vel_registrar_acciones' );
function klevai_vel_registrar_acciones() {
	$campos = array();
	foreach ( array_keys( klevai_vel_opciones() ) as $clave ) {
		$campos[ $clave ] = array(
			'tipo'        => 'booleano',
			'obligatorio' => false,
		);
	}

	klevai_registrar_accion(
		'velocidad.ajustar',
		array(
			'campos'   => $campos,
			'aplicar'  => 'klevai_vel_ajustar_aplicar',
			'deshacer' => 'klevai_vel_ajustar_deshacer',
		)
	);
}

/**
 * Action: switch speed and cleanup options on or off.
 *
 * @param array $datos Validated action data.
 * @return array|WP_Error
 */
function klevai_vel_ajustar_aplicar( $datos ) {
	$antes   = array();
	$nuevos  = array();
	$nombres = array();

	foreach ( klevai_vel_opciones() as $clave => $opcion ) {
		if ( ! is_array( $datos ) || ! array_key_exists( $clave, $datos ) ) {
			continue;
		}
		$antes[ $opcion ]  = klevai_opcion_foto( $opcion );
		$nuevos[ $opcion ] = $datos[ $clave ] ? 1 : 0;
		$nombres[]         = $clave;
	}

	if ( empty( $nuevos ) ) {
		return new WP_Error( 'klevai_velocidad', __( 'At least one speed option is required.', 'klevai-conector' ), array( 'status' => 400 ) );
	}

	foreach ( $nuevos as $opcion => $valor ) {
		update_option( $opcion, $valor, false );
	}

	return array(
		'objeto'  => 'sitio',
		'resumen' => sprintf(
			/* translators: %s: comma separated list of speed options. */
			__( 'Speed settings updated: %s', 'klevai-conector' ),
			implode( ', ', $nombres )
		),
		'antes'   => $antes,
	);
}

/**
 * Undo: puts the touched speed options back as they were.
 *
 * @param mixed $antes Photo of the options before applying.
 * @param array $datos Action data.
 * @return bool|WP_Error
 */
function klevai_vel_ajustar_deshacer( $antes, $datos ) {
	unset( $datos );

	if ( ! is_array( $antes ) ) {
		return false;
	}

	$permitidas = array_values( klevai_vel_opciones() );
	foreach ( $antes as $opcion => $valor ) {
		if ( ! in_array( $opcion, $permitidas, true ) ) {
			continue;
		}
		klevai_opcion_restaurar( $opcion, $valor );
	}

	return true;
}

/**
 * Starts the public-site cleanup chosen by the owner.
 */
add_action( 'init', 'klevai_vel_limpieza_arrancar', 1 );
function klevai_vel_limpieza_arrancar() {
	if ( is_admin() ) {
		return;
	}

	if ( klevai_vel_emojis_activa() ) {
		remove_action( 'wp_head', 'print_emoji_detection_script', 7 );
		remove_action( 'wp_print_styles', 'print_emoji_styles' );
		remove_action( 'embed_head', 'print_emoji_detection_script' );
		remove_filter( 'the_content_feed', 'wp_staticize_emoji' );
		remove_filter( 'comment_text_rss', 'wp_staticize_emoji' );
		remove_filter( 'wp_mail', 'wp_staticize_emoji_for_email' );
		add_filter( 'emoji_svg_url', '__return_false' );
	}

	if ( klevai_vel_embeds_activa() ) {
		// Only the discovery links and the embed script go; oEmbed of your own content keeps working.
		remove_action( 'wp_head', 'wp_oembed_add_discovery_links' );
		remove_action( 'wp_head', 'wp_oembed_add_host_js' );
		add_action( 'wp_enqueue_scripts', 'klevai_vel_quitar_wp_embed', 100 );
		add_action( 'wp_footer', 'klevai_vel_quitar_wp_embed', 1 );
	}

}

// Hooked when the file loads, so it also works if another plugin created the scripts registry earlier.
add_action( 'wp_default_scripts', 'klevai_vel_quitar_jqmigrate' );

/**
 * Drops the wp-embed script on the public site.
 */
function klevai_vel_quitar_wp_embed() {
	if ( is_admin() || klevai_vel_es_excluida() ) {
		return;
	}
	wp_deregister_script( 'wp-embed' );
}

/**
 * Removes jquery-migrate from the dependencies of jquery on the public site.
 *
 * @param WP_Scripts $scripts Scripts registry.
 */
function klevai_vel_quitar_jqmigrate( $scripts ) {
	if ( is_admin() || ! klevai_vel_jqmigrate_activa() || ! isset( $scripts->registered['jquery'] ) ) {
		return;
	}
	$jquery = $scripts->registered['jquery'];
	if ( ! empty( $jquery->deps ) ) {
		$jquery->deps = array_values( array_diff( $jquery->deps, array( 'jquery-migrate' ) ) );
	}
}
