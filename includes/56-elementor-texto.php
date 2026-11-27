<?php
/**
 * Textos de Elementor (petición de Alejandra 3.1; base: propuesta #15239).
 *
 * El texto de una página, entrada o plantilla de Elementor vive en la meta _elementor_data (JSON),
 * no en post_content. Se cambian solo los textos pedidos dentro de los ajustes de los widgets (título,
 * editor de texto, botón, preguntas frecuentes…), sin tocar el resto del JSON:
 * - varios cambios en una llamada; cada uno en todas sus apariciones o solo en la número N;
 * - páginas, entradas, productos, tipos propios y plantillas (cabecera, pie, entrada individual), también en borrador;
 * - después: CSS SOLO de esa página y su caché (nunca la caché global de Elementor);
 * - deshacer devuelve solo esos textos y se niega si alguien los cambió después.
 *
 * @package klevai-conector
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Calcula, sin escribir, los cambios de texto: lista de { ruta, widget, anterior, nuevo, contexto }.
 * «aparicion» = 'todas' o el número (1, 2…) contando en el orden de la página.
 */
function klevai_elementor_calcular_textos( $json, $cambios ) {
	$resultado = array();
	$avisos    = array();
	foreach ( $cambios as $n => $cambio ) {
		$buscar    = isset( $cambio['buscar'] ) ? (string) $cambio['buscar'] : '';
		$poner     = isset( $cambio['poner'] ) ? (string) $cambio['poner'] : '';
		$aparicion = isset( $cambio['aparicion'] ) ? (string) $cambio['aparicion'] : '1';
		if ( '' === $buscar ) {
			return klevai_elementor_error( 'klevai_dato', __( 'The text to replace cannot be empty.', 'klevai-conector' ) );
		}
		// Los editores de texto guardan HTML: «&» puede estar como «&amp;».
		$formas = array_unique( array( $buscar, esc_html( $buscar ) ) );
		$todas  = array();
		foreach ( klevai_elementor_textos( $json ) as $texto ) {
			foreach ( $formas as $forma ) {
				$veces = substr_count( $texto['valor'], $forma );
				for ( $i = 0; $i < $veces; $i++ ) {
					$todas[] = array_merge( $texto, array( 'forma' => $forma, 'indice' => $i ) );
				}
			}
		}
		if ( ! $todas ) {
			/* translators: %s: text */
			return klevai_elementor_error( 'texto_no_esta', sprintf( __( 'The text "%s" is not on the page.', 'klevai-conector' ), $buscar ) );
		}
		if ( 'todas' !== $aparicion ) {
			$num = max( 1, (int) $aparicion );
			if ( $num > count( $todas ) ) {
				/* translators: %1$s: text, %2$d: times */
				return klevai_elementor_error( 'aparicion', sprintf( __( 'The text "%1$s" appears %2$d time(s) only.', 'klevai-conector' ), $buscar, count( $todas ) ) );
			}
			if ( count( $todas ) > 1 && ! isset( $cambio['aparicion'] ) ) {
				/* translators: %1$s: text, %2$d: times */
				$avisos[] = sprintf( __( 'The text "%1$s" appears %2$d times: only the first is changed. Use aparicion "todas" or a number.', 'klevai-conector' ), $buscar, count( $todas ) );
			}
			$todas = array( $todas[ $num - 1 ] );
		}
		foreach ( $todas as $hit ) {
			$clave    = wp_json_encode( $hit['ruta'] );
			$anterior = isset( $resultado[ $clave ] ) ? $resultado[ $clave ]['nuevo'] : $hit['valor'];
			$forma    = $hit['forma'];
			$valor    = $forma === $buscar ? $poner : esc_html( $poner );
			// Solo la aparición elegida dentro de ese texto.
			$pos = -1;
			for ( $i = 0; $i <= $hit['indice']; $i++ ) {
				$pos = strpos( $anterior, $forma, $pos + 1 );
			}
			if ( false === $pos ) {
				continue;
			}
			$nuevo = 'todas' === $aparicion ? str_replace( $forma, $valor, $anterior ) : substr_replace( $anterior, $valor, $pos, strlen( $forma ) );
			$resultado[ $clave ] = array(
				'ruta'     => $hit['ruta'],
				'widget'   => $hit['widget'],
				'anterior' => isset( $resultado[ $clave ] ) ? $resultado[ $clave ]['anterior'] : $hit['valor'],
				'nuevo'    => $nuevo,
				'contexto' => wp_html_excerpt( wp_strip_all_tags( $hit['valor'] ), 160, '…' ),
			);
		}
	}

	return array( 'cambios' => array_values( $resultado ), 'avisos' => $avisos );
}

function klevai_elementor_texto_previsualizar( $datos ) {
	$pagina = klevai_elementor_cargar( $datos );
	if ( is_wp_error( $pagina ) ) {
		return $pagina;
	}
	$calculo = klevai_elementor_calcular_textos( $pagina[1], $datos['cambios'] );
	if ( is_wp_error( $calculo ) ) {
		return $calculo;
	}
	$lista = array();
	foreach ( $calculo['cambios'] as $c ) {
		$lista[] = array( 'objeto' => 'post:' . $pagina[0], 'campo' => $c['widget'], 'contexto' => $c['contexto'], 'antes' => $c['anterior'], 'despues' => $c['nuevo'] );
	}

	return array( 'cambios' => $lista, 'avisos' => $calculo['avisos'], 'resumen' => get_the_title( $pagina[0] ) );
}

function klevai_elementor_texto_aplicar( $datos ) {
	$pagina = klevai_elementor_cargar( $datos );
	if ( is_wp_error( $pagina ) ) {
		return $pagina;
	}
	list( $post_id, $json ) = $pagina;
	$calculo = klevai_elementor_calcular_textos( $json, $datos['cambios'] );
	if ( is_wp_error( $calculo ) ) {
		return $calculo;
	}
	$hechos = $calculo['cambios'];
	if ( ! $hechos ) {
		return array( 'sin_cambios' => true );
	}
	$guardado = klevai_elementor_guardar( $post_id, $json, $hechos );
	if ( is_wp_error( $guardado ) ) {
		return $guardado;
	}
	$antes   = array( 'post_id' => $post_id, 'textos' => array() );
	$despues = array();
	foreach ( $hechos as $c ) {
		$antes['textos'][] = array( 'ruta' => $c['ruta'], 'anterior' => $c['anterior'] );
		$despues[]         = array( 'ruta' => $c['ruta'], 'nuevo' => $c['nuevo'] );
	}

	return array(
		// Una plantilla sale en muchas páginas: con «plantilla:» se vacía la caché de página de toda la web.
		'objeto'  => ( 'elementor_library' === get_post_type( $post_id ) ? 'plantilla:' : 'post:' ) . $post_id,
		/* translators: %1$d: number of texts, %2$s: page title */
		'resumen' => sprintf( __( '%1$d Elementor text(s) changed on "%2$s".', 'klevai-conector' ), count( $hechos ), get_the_title( $post_id ) ),
		'antes'   => $antes,
		'despues' => array( 'textos' => $despues ),
	);
}

/**
 * Deshacer: solo los textos que cambió klevAI, y solo si siguen como los dejó (si no, no toca nada).
 */
function klevai_elementor_texto_deshacer( $antes, $datos, $despues = array() ) {
	$pagina = klevai_elementor_cargar( array( 'post_id' => isset( $antes['post_id'] ) ? $antes['post_id'] : 0 ) );
	if ( is_wp_error( $pagina ) ) {
		return $pagina;
	}
	list( $post_id, $json ) = $pagina;
	$nuevos  = isset( $despues['textos'] ) ? $despues['textos'] : array();
	$cambios = array();
	foreach ( $nuevos as $i => $d ) {
		if ( klevai_elementor_leer( $json, $d['ruta'] ) !== $d['nuevo'] ) {
			return klevai_error_cambiado_despues( array( 'elementor' ) );
		}
		$cambios[] = array( 'ruta' => $d['ruta'], 'nuevo' => $antes['textos'][ $i ]['anterior'] );
	}

	return klevai_elementor_guardar( $post_id, $json, $cambios );
}

add_action( 'klevai_acciones', 'klevai_elementor_texto_registrar' );
function klevai_elementor_texto_registrar() {
	klevai_registrar_accion( 'elementor.texto', array(
		'campos'        => array(
			'url'     => array( 'tipo' => 'url' ),
			'post_id' => array( 'tipo' => 'entero' ),
			'cambios' => array( 'tipo' => 'lista_objetos', 'obligatorio' => true, 'max' => 50 ),
		),
		'previsualizar' => 'klevai_elementor_texto_previsualizar',
		'aplicar'       => 'klevai_elementor_texto_aplicar',
		'deshacer'      => 'klevai_elementor_texto_deshacer',
	) );
}
