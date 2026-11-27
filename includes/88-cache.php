<?php
/**
 * Vacía la caché del sitio después de cada cambio de klevAI.
 *
 * @package klevai-conector
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/**
 * Lista los plugins de caché detectados en el sitio.
 *
 * @return array
 */
function klevai_cache_detectados() {
    $detectados = array();

    if ( function_exists( 'rocket_clean_domain' ) || function_exists( 'rocket_clean_post' ) ) {
        $detectados[] = 'wp-rocket';
    }
    if ( false !== has_action( 'litespeed_purge_all' ) || false !== has_action( 'litespeed_purge_post' ) ) {
        $detectados[] = 'litespeed-cache';
    }
    if ( function_exists( 'w3tc_flush_all' ) || function_exists( 'w3tc_flush_post' ) ) {
        $detectados[] = 'w3-total-cache';
    }
    if ( function_exists( 'wp_cache_clear_cache' ) || function_exists( 'wpsc_delete_post_cache' ) ) {
        $detectados[] = 'wp-super-cache';
    }
    if ( false !== has_action( 'wpfc_clear_all_cache' ) || false !== has_action( 'wpfc_clear_post_cache_by_id' ) ) {
        $detectados[] = 'wp-fastest-cache';
    }
    if ( function_exists( 'sg_cachepress_purge_cache' ) ) {
        $detectados[] = 'siteground-optimizer';
    }
    if ( false !== has_action( 'cloudflare_purge_everything' ) || false !== has_action( 'cloudflare_purge_by_url' ) ) {
        $detectados[] = 'cloudflare';
    }
    if ( false !== has_action( 'breeze_clear_all_cache' ) ) {
        $detectados[] = 'breeze';
    }
    if ( false !== has_action( 'wphb_clear_page_cache' ) ) {
        $detectados[] = 'hummingbird';
    }
    if ( class_exists( 'autoptimizeCache' ) ) {
        $detectados[] = 'autoptimize';
    }
    if ( false !== has_action( 'swcfpc_purge_cache' ) ) {
        $detectados[] = 'super-page-cache';
    }
    if ( function_exists( 'WP_Optimize' ) || class_exists( 'WPO_Page_Cache' ) ) {
        $detectados[] = 'wp-optimize';
    }
    if ( function_exists( 'klevai_cloudflare_configurado' ) && klevai_cloudflare_configurado() ) {
        $detectados[] = 'cloudflare-klevai';
    }
    return $detectados;
}

/**
 * Apunta el fallo de un plugin de caché sin romper el cambio de klevAI.
 *
 * @param string     $plugin Nombre del plugin de caché.
 * @param \Throwable $e      Error producido.
 */
function klevai_cache_apuntar_error( $plugin, $e ) {
    update_option(
        'klevai_ultimo_error',
        array(
            'donde'   => 'cache_' . sanitize_key( (string) $plugin ),
            'mensaje' => $e->getMessage(),
            'fecha'   => gmdate( 'c' ),
        ),
        false
    );
}

/**
 * Vacía la caché de la página tocada o de todo el sitio tras un cambio de klevAI.
 *
 * @param string $nombre Acción aplicada.
 * @param array  $datos  Datos de la acción.
 */
function klevai_cache_vaciar( $nombre, $datos ) {
    $datos  = is_array( $datos ) ? $datos : array();
    $nombre = (string) $nombre;

    // Acciones que no cambian lo que se ve en la web: no hay nada que vaciar.
    if ( 0 === strpos( $nombre, 'indexnow.' )
        || 0 === strpos( $nombre, 'formularios.' )
        || 0 === strpos( $nombre, 'errores404.' )
        || 0 === strpos( $nombre, 'cache.' )
        || 'panel.sugerencias' === $nombre ) {
        return;
    }

    $post_id = isset( $datos['post_id'] ) ? absint( $datos['post_id'] ) : 0;
    // Página de Elementor: primero su CSS (solo el suyo), después su caché de página.
    if ( $post_id && function_exists( 'klevai_es_elementor' ) && klevai_es_elementor( $post_id ) ) {
        klevai_elementor_css_regenerar( $post_id );
    }
    $hecho = klevai_cache_purgar( $post_id, $post_id <= 0 );

    update_option(
        'klevai_cache_ultima',
        array(
            'fecha'    => gmdate( 'c' ),
            'accion'   => sanitize_text_field( (string) $nombre ),
            'post_id'  => $post_id,
            'vaciadas' => $hecho['vaciadas'],
            'fallos'   => $hecho['fallos'],
        ),
        false
    );
}

/**
 * Vacía la caché de página de un contenido ($todo = false) o de toda la web, en todos los plugins
 * detectados. Devuelve qué se ha vaciado y qué ha fallado. Nunca toca la caché global de Elementor.
 */
function klevai_cache_purgar( $post_id, $todo ) {
    $post_id  = absint( $post_id );
    $todo     = (bool) $todo;
    $vaciadas = array();
    $fallos   = array();

    // WP Rocket.
    try {
        if ( $todo && function_exists( 'rocket_clean_domain' ) ) {
            rocket_clean_domain();
            $vaciadas[] = 'wp-rocket';
        } elseif ( ! $todo && function_exists( 'rocket_clean_post' ) ) {
            rocket_clean_post( $post_id );
            $vaciadas[] = 'wp-rocket';
        }
    } catch ( \Throwable $e ) {
        $fallos[] = 'wp-rocket';
        klevai_cache_apuntar_error( 'wp-rocket', $e );
    }

    // LiteSpeed Cache.
    try {
        if ( $todo && false !== has_action( 'litespeed_purge_all' ) ) {
            do_action( 'litespeed_purge_all' );
            $vaciadas[] = 'litespeed-cache';
        } elseif ( ! $todo && false !== has_action( 'litespeed_purge_post' ) ) {
            do_action( 'litespeed_purge_post', $post_id );
            $vaciadas[] = 'litespeed-cache';
        }
    } catch ( \Throwable $e ) {
        $fallos[] = 'litespeed-cache';
        klevai_cache_apuntar_error( 'litespeed-cache', $e );
    }

    // W3 Total Cache.
    try {
        if ( $todo && function_exists( 'w3tc_flush_all' ) ) {
            w3tc_flush_all();
            $vaciadas[] = 'w3-total-cache';
        } elseif ( ! $todo && function_exists( 'w3tc_flush_post' ) ) {
            w3tc_flush_post( $post_id );
            $vaciadas[] = 'w3-total-cache';
        }
    } catch ( \Throwable $e ) {
        $fallos[] = 'w3-total-cache';
        klevai_cache_apuntar_error( 'w3-total-cache', $e );
    }

    // WP Super Cache.
    try {
        if ( $todo && function_exists( 'wp_cache_clear_cache' ) ) {
            wp_cache_clear_cache();
            $vaciadas[] = 'wp-super-cache';
        } elseif ( ! $todo && function_exists( 'wpsc_delete_post_cache' ) ) {
            wpsc_delete_post_cache( $post_id );
            $vaciadas[] = 'wp-super-cache';
        }
    } catch ( \Throwable $e ) {
        $fallos[] = 'wp-super-cache';
        klevai_cache_apuntar_error( 'wp-super-cache', $e );
    }

    // WP Fastest Cache.
    try {
        if ( $todo && false !== has_action( 'wpfc_clear_all_cache' ) ) {
            do_action( 'wpfc_clear_all_cache' );
            $vaciadas[] = 'wp-fastest-cache';
        } elseif ( ! $todo && false !== has_action( 'wpfc_clear_post_cache_by_id' ) ) {
            do_action( 'wpfc_clear_post_cache_by_id', false, $post_id );
            $vaciadas[] = 'wp-fastest-cache';
        }
    } catch ( \Throwable $e ) {
        $fallos[] = 'wp-fastest-cache';
        klevai_cache_apuntar_error( 'wp-fastest-cache', $e );
    }

    // SiteGround Optimizer.
    try {
        if ( function_exists( 'sg_cachepress_purge_cache' ) ) {
            if ( $todo ) {
                sg_cachepress_purge_cache();
            } else {
                sg_cachepress_purge_cache( get_permalink( $post_id ) );
            }
            $vaciadas[] = 'siteground-optimizer';
        }
    } catch ( \Throwable $e ) {
        $fallos[] = 'siteground-optimizer';
        klevai_cache_apuntar_error( 'siteground-optimizer', $e );
    }

    // Cloudflare (plugin oficial).
    try {
        if ( $todo && false !== has_action( 'cloudflare_purge_everything' ) ) {
            do_action( 'cloudflare_purge_everything' );
            $vaciadas[] = 'cloudflare';
        } elseif ( ! $todo && false !== has_action( 'cloudflare_purge_by_url' ) ) {
            do_action( 'cloudflare_purge_by_url', get_permalink( $post_id ) );
            $vaciadas[] = 'cloudflare';
        }
    } catch ( \Throwable $e ) {
        $fallos[] = 'cloudflare';
        klevai_cache_apuntar_error( 'cloudflare', $e );
    }

    // Super Page Cache (WP Cloudflare Super Page Cache).
    try {
        if ( false !== has_action( 'swcfpc_purge_cache' ) ) {
            if ( $todo ) {
                do_action( 'swcfpc_purge_cache' );
            } else {
                do_action( 'swcfpc_purge_cache', array( get_permalink( $post_id ) ) );
            }
            $vaciadas[] = 'super-page-cache';
        }
    } catch ( \Throwable $e ) {
        $fallos[] = 'super-page-cache';
        klevai_cache_apuntar_error( 'super-page-cache', $e );
    }

    // WP-Optimize.
    try {
        if ( $todo && function_exists( 'WP_Optimize' ) && is_object( WP_Optimize()->get_page_cache() ) ) {
            WP_Optimize()->get_page_cache()->purge();
            $vaciadas[] = 'wp-optimize';
        } elseif ( ! $todo && class_exists( 'WPO_Page_Cache' ) && method_exists( 'WPO_Page_Cache', 'delete_single_post_cache' ) ) {
            WPO_Page_Cache::delete_single_post_cache( $post_id );
            $vaciadas[] = 'wp-optimize';
        }
    } catch ( \Throwable $e ) {
        $fallos[] = 'wp-optimize';
        klevai_cache_apuntar_error( 'wp-optimize', $e );
    }

    // Cloudflare con la clave guardada en klevAI (si la web no tiene el plugin de Cloudflare).
    if ( function_exists( 'klevai_cloudflare_purgar' ) && klevai_cloudflare_configurado() ) {
        $cf = klevai_cloudflare_purgar( $todo ? array() : array( get_permalink( $post_id ) ), $todo );
        if ( true === $cf ) {
            $vaciadas[] = 'cloudflare-klevai';
        } else {
            $fallos[] = 'cloudflare-klevai';
        }
    }

    // Breeze.
    try {
        if ( false !== has_action( 'breeze_clear_all_cache' ) ) {
            do_action( 'breeze_clear_all_cache' );
            $vaciadas[] = 'breeze';
        }
    } catch ( \Throwable $e ) {
        $fallos[] = 'breeze';
        klevai_cache_apuntar_error( 'breeze', $e );
    }

    // Hummingbird.
    try {
        if ( false !== has_action( 'wphb_clear_page_cache' ) ) {
            if ( $todo ) {
                do_action( 'wphb_clear_page_cache' );
            } else {
                do_action( 'wphb_clear_page_cache', $post_id );
            }
            $vaciadas[] = 'hummingbird';
        }
    } catch ( \Throwable $e ) {
        $fallos[] = 'hummingbird';
        klevai_cache_apuntar_error( 'hummingbird', $e );
    }

    // Autoptimize: su caché de CSS y JavaScript es de todo el sitio.
    try {
        if ( class_exists( 'autoptimizeCache' ) && method_exists( 'autoptimizeCache', 'clearall' ) ) {
            autoptimizeCache::clearall();
            $vaciadas[] = 'autoptimize';
        }
    } catch ( \Throwable $e ) {
        $fallos[] = 'autoptimize';
        klevai_cache_apuntar_error( 'autoptimize', $e );
    }

    // Caché general de WordPress: solo al vaciar todo el sitio.
    if ( $todo ) {
        try {
            if ( function_exists( 'wp_cache_flush' ) ) {
                wp_cache_flush();
                $vaciadas[] = 'wordpress';
            }
        } catch ( \Throwable $e ) {
            $fallos[] = 'wordpress';
            klevai_cache_apuntar_error( 'wordpress', $e );
        }
    }

    // Caché de objetos de WordPress: solo la entrada tocada.
    if ( ! $todo ) {
        try {
            clean_post_cache( $post_id );
        } catch ( \Throwable $e ) {
            $fallos[] = 'wordpress';
            klevai_cache_apuntar_error( 'wordpress', $e );
        }
    }

    return array(
        'vaciadas' => array_values( array_unique( $vaciadas ) ),
        'fallos'   => array_values( array_unique( $fallos ) ),
    );
}

// Vacía la caché cada vez que klevAI cambia algo (y también al deshacer).
add_action( 'klevai_accion_aplicada', 'klevai_cache_vaciar', 10, 2 );

/**
 * Añade la lista de cachés detectados al estado que lee klevAI.
 */
function klevai_cache_estado( $estado ) {
    if ( ! is_array( $estado ) ) {
        return $estado;
    }

    $estado['cache'] = klevai_cache_detectados();

    return $estado;
}
add_filter( 'klevai_estado', 'klevai_cache_estado' );
