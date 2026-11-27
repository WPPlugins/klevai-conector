<?php
/**
 * Vaciar la caché a demanda (petición de Alejandra 2.5): de una página, de una lista o de toda la
 * web, aunque el cambio no lo haya hecho klevAI. Para Elementor, primero se regenera el CSS de esa
 * página y luego se vacía su caché, en ese orden; nunca la caché global de Elementor (dejó sin
 * estilos la web de Psicología Dana). Cloudflare con clave propia: 88c-cloudflare.php.
 *
 * @package klevai-conector
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/**
 * Regenera el CSS de Elementor SOLO de ese contenido (página o plantilla).
 */
function klevai_elementor_css_regenerar( $post_id ) {
    if ( ! class_exists( '\Elementor\Core\Files\CSS\Post' ) ) {
        return new WP_Error( 'elementor', __( 'Elementor is not active.', 'klevai-conector' ) );
    }
    try {
        $css = \Elementor\Core\Files\CSS\Post::create( absint( $post_id ) );
        $css->update();
    } catch ( \Throwable $e ) {
        return new WP_Error( 'elementor', $e->getMessage() );
    }

    return true;
}

function klevai_es_elementor( $post_id ) {
    return 'builder' === get_post_meta( absint( $post_id ), '_elementor_edit_mode', true );
}

/**
 * Lista de lo que se va a vaciar: ids de contenido (de ids o de URLs) y URLs sueltas (archivos, etc.).
 */
function klevai_cache_objetivos( $datos ) {
    $ids    = array();
    $sueltas = array();
    foreach ( isset( $datos['post_ids'] ) ? $datos['post_ids'] : array() as $id ) {
        if ( absint( $id ) ) {
            $ids[] = absint( $id );
        }
    }
    foreach ( isset( $datos['urls'] ) ? $datos['urls'] : array() as $url ) {
        $url = esc_url_raw( $url );
        if ( ! preg_match( '#^https?://#i', $url ) ) {
            continue;
        }
        $id = url_to_postid( $url );
        if ( ! $id && untrailingslashit( strtok( $url, '?#' ) ) === untrailingslashit( home_url( '/' ) ) ) {
            $id = (int) get_option( 'page_on_front' );
        }
        if ( $id ) {
            $ids[] = (int) $id;
        } else {
            $sueltas[] = $url;
        }
    }

    return array( 'ids' => array_values( array_unique( $ids ) ), 'urls' => array_values( array_unique( $sueltas ) ) );
}

function klevai_cache_vaciar_comprobar( $datos ) {
    if ( ! empty( $datos['todo'] ) ) {
        if ( empty( $datos['confirmar_todo'] ) ) {
            return new WP_Error( 'klevai_cache', __( 'Emptying the cache of the whole site needs confirmar_todo: true.', 'klevai-conector' ), array( 'status' => 400 ) );
        }
        return array( 'ids' => array(), 'urls' => array() );
    }
    $objetivos = klevai_cache_objetivos( $datos );
    if ( empty( $objetivos['ids'] ) && empty( $objetivos['urls'] ) ) {
        return new WP_Error( 'klevai_cache', __( 'Say which pages to empty (post_ids or urls) or todo: true.', 'klevai-conector' ), array( 'status' => 400 ) );
    }

    return $objetivos;
}

function klevai_cache_vaciar_previsualizar( $datos ) {
    $objetivos = klevai_cache_vaciar_comprobar( $datos );
    if ( is_wp_error( $objetivos ) ) {
        return $objetivos;
    }
    $cambios = array();
    if ( ! empty( $datos['todo'] ) ) {
        $cambios[] = array( 'objeto' => 'sitio', 'campo' => 'cache', 'antes' => '', 'despues' => implode( ', ', klevai_cache_detectados() ) );
    }
    foreach ( $objetivos['ids'] as $id ) {
        $que = klevai_es_elementor( $id ) ? 'elementor_css + cache' : 'cache';
        $cambios[] = array( 'objeto' => 'post:' . $id, 'url' => (string) get_permalink( $id ), 'campo' => $que, 'antes' => '', 'despues' => implode( ', ', klevai_cache_detectados() ) );
    }
    foreach ( $objetivos['urls'] as $url ) {
        $cambios[] = array( 'objeto' => 'url', 'url' => $url, 'campo' => 'cache', 'antes' => '', 'despues' => 'cloudflare' );
    }
    $avisos = array();
    if ( ! klevai_cache_detectados() ) {
        $avisos[] = __( 'No cache plugin detected on this site.', 'klevai-conector' );
    }

    return array( 'cambios' => $cambios, 'avisos' => $avisos );
}

/**
 * cache.vaciar: primero el CSS de Elementor de cada página, luego su caché de página.
 */
function klevai_cache_vaciar_aplicar( $datos ) {
    $objetivos = klevai_cache_vaciar_comprobar( $datos );
    if ( is_wp_error( $objetivos ) ) {
        return $objetivos;
    }

    if ( ! empty( $datos['todo'] ) ) {
        $hecho = klevai_cache_purgar( 0, true );
        return array(
            'objeto'  => 'sitio',
            /* translators: %s: caches emptied */
            'resumen' => sprintf( __( 'Cache emptied for the whole site: %s', 'klevai-conector' ), implode( ', ', $hecho['vaciadas'] ) ),
            'extra'   => array( 'sitio' => $hecho ),
        );
    }

    $css     = ! isset( $datos['elementor_css'] ) || ! empty( $datos['elementor_css'] );
    $detalle = array();
    foreach ( $objetivos['ids'] as $id ) {
        $uno = array( 'post_id' => $id, 'url' => (string) get_permalink( $id ) );
        if ( $css && klevai_es_elementor( $id ) ) {
            $r                    = klevai_elementor_css_regenerar( $id );
            $uno['elementor_css'] = true === $r ? 'ok' : $r->get_error_message();
        }
        $uno       = array_merge( $uno, klevai_cache_purgar( $id, false ) );
        $detalle[] = $uno;
    }
    if ( $objetivos['urls'] ) {
        $cf        = function_exists( 'klevai_cloudflare_configurado' ) && klevai_cloudflare_configurado() ? klevai_cloudflare_purgar( $objetivos['urls'] ) : new WP_Error( 'cloudflare', __( 'Not a WordPress page and Cloudflare is not configured: nothing to empty.', 'klevai-conector' ) );
        $detalle[] = array( 'urls' => $objetivos['urls'], 'cloudflare' => true === $cf ? 'ok' : $cf->get_error_message() );
    }

    return array(
        'objeto'  => 1 === count( $objetivos['ids'] ) ? 'post:' . $objetivos['ids'][0] : 'sitio',
        /* translators: %d: number of pages */
        'resumen' => sprintf( __( 'Cache emptied for %d page(s).', 'klevai-conector' ), count( $objetivos['ids'] ) + count( $objetivos['urls'] ) ),
        'extra'   => array( 'paginas' => $detalle ),
    );
}

add_action( 'klevai_acciones', 'klevai_cache_demanda_registrar' );
function klevai_cache_demanda_registrar() {
    klevai_registrar_accion( 'cache.vaciar', array(
        'campos'        => array(
            'post_ids'       => array( 'tipo' => 'lista_valores', 'max' => 100 ),
            'urls'           => array( 'tipo' => 'lista_valores', 'max' => 100 ),
            'todo'           => array( 'tipo' => 'booleano' ),
            'confirmar_todo' => array( 'tipo' => 'booleano' ),
            'elementor_css'  => array( 'tipo' => 'booleano' ),
        ),
        'previsualizar' => 'klevai_cache_vaciar_previsualizar',
        'aplicar'       => 'klevai_cache_vaciar_aplicar',
    ) );
}
