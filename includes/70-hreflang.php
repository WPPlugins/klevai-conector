<?php
if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/**
 * hreflang: enlaza las páginas del mismo contenido escritas en varios idiomas.
 */

/**
 * Lee la opción una sola vez por petición.
 *
 * @param bool $recargar Forzar la relectura (solo justo después de escribir).
 * @return array
 */
function klevai_hreflang_leer( $recargar = false ) {
    static $grupos = null;
    if ( null === $grupos || $recargar ) {
        $guardado = get_option( 'klevai_hreflang', array() );
        $grupos   = is_array( $guardado ) ? $guardado : array();
    }
    return $grupos;
}

/**
 * Comprueba que un id es un contenido válido y publicado.
 *
 * @param int $post_id Id del contenido.
 * @return bool
 */
function klevai_hreflang_post_ok( $post_id ) {
    if ( ! klevai_post_valido( $post_id ) ) {
        return false;
    }
    return 'publish' === get_post_status( $post_id );
}

/**
 * Valida la lista de páginas de un grupo.
 *
 * @param mixed $paginas Lista o JSON con la lista.
 * @return array|WP_Error
 */
function klevai_hreflang_validar_paginas( $paginas ) {
    if ( is_string( $paginas ) ) {
        $decodificado = json_decode( $paginas, true );
        if ( JSON_ERROR_NONE !== json_last_error() ) {
            return new WP_Error( 'klevai_hreflang_json', __( 'The list of pages is not valid.', 'klevai-conector' ) );
        }
        $paginas = $decodificado;
    }
    if ( ! is_array( $paginas ) ) {
        return new WP_Error( 'klevai_hreflang_paginas', __( 'You need to choose the pages of the group.', 'klevai-conector' ) );
    }

    $paginas = array_values( $paginas );
    $total   = count( $paginas );
    if ( $total < 2 || $total > 20 ) {
        return new WP_Error( 'klevai_hreflang_paginas', __( 'A group needs between 2 and 20 pages.', 'klevai-conector' ) );
    }

    $limpias        = array();
    $vistos_id      = array();
    $vistos_idioma  = array();
    foreach ( $paginas as $pagina ) {
        if ( ! is_array( $pagina ) ) {
            return new WP_Error( 'klevai_hreflang_pagina', __( 'One of the pages is not valid.', 'klevai-conector' ) );
        }
        $post_id = isset( $pagina['post_id'] ) ? (int) $pagina['post_id'] : 0;
        $idioma  = isset( $pagina['idioma'] ) ? trim( (string) $pagina['idioma'] ) : '';

        if ( $post_id <= 0 || ! klevai_hreflang_post_ok( $post_id ) ) {
            return new WP_Error( 'klevai_hreflang_post', __( 'One of the pages does not exist or is not published.', 'klevai-conector' ) );
        }
        if ( ! preg_match( '/^[a-z]{2}(-[A-Z]{2})?$/', $idioma ) ) {
            /* translators: %s: language code. */
            return new WP_Error( 'klevai_hreflang_idioma', sprintf( __( 'The language code %s is not valid.', 'klevai-conector' ), $idioma ) );
        }
        if ( isset( $vistos_id[ $post_id ] ) ) {
            return new WP_Error( 'klevai_hreflang_post_repetido', __( 'The same page cannot appear twice in a group.', 'klevai-conector' ) );
        }
        if ( isset( $vistos_idioma[ $idioma ] ) ) {
            return new WP_Error( 'klevai_hreflang_idioma_repetido', __( 'The same language cannot appear twice in a group.', 'klevai-conector' ) );
        }

        $vistos_id[ $post_id ]     = true;
        $vistos_idioma[ $idioma ]  = true;
        $limpias[]                 = array( 'post_id' => $post_id, 'idioma' => $idioma );
    }

    return $limpias;
}

/**
 * Valida y normaliza los datos de un grupo.
 *
 * @param mixed $datos Datos recibidos.
 * @return array|WP_Error
 */
function klevai_hreflang_normalizar_grupo( $datos ) {
    if ( ! is_array( $datos ) ) {
        return new WP_Error( 'klevai_hreflang_datos', __( 'The data of the group is not valid.', 'klevai-conector' ) );
    }

    $clave = isset( $datos['clave'] ) ? trim( strtolower( (string) $datos['clave'] ) ) : '';
    if ( '' === $clave || strlen( $clave ) > 40 || ! preg_match( '/^[a-z0-9-]+$/', $clave ) ) {
        return new WP_Error( 'klevai_hreflang_clave', __( 'The group name can only use letters, numbers and hyphens, up to 40 characters.', 'klevai-conector' ) );
    }

    $paginas = isset( $datos['paginas'] ) ? $datos['paginas'] : array();
    $limpias = klevai_hreflang_validar_paginas( $paginas );
    if ( is_wp_error( $limpias ) ) {
        return $limpias;
    }

    $ids = array();
    foreach ( $limpias as $pagina ) {
        $ids[ $pagina['post_id'] ] = true;
    }

    $x_default = isset( $datos['x_default'] ) ? (int) $datos['x_default'] : 0;
    if ( $x_default > 0 && ! isset( $ids[ $x_default ] ) ) {
        return new WP_Error( 'klevai_hreflang_xdefault', __( 'The default page has to be one of the pages of the group.', 'klevai-conector' ) );
    }

    // Un contenido no puede estar en dos grupos a la vez.
    $grupos = klevai_hreflang_leer();
    foreach ( $grupos as $otra_clave => $grupo ) {
        if ( $otra_clave === $clave || empty( $grupo['paginas'] ) || ! is_array( $grupo['paginas'] ) ) {
            continue;
        }
        foreach ( $grupo['paginas'] as $pagina ) {
            if ( isset( $ids[ (int) $pagina['post_id'] ] ) ) {
                return new WP_Error(
                    'klevai_hreflang_conflicto',
                    /* translators: %s: page title. */
                    sprintf( __( 'The page "%s" already belongs to another group of languages.', 'klevai-conector' ), get_the_title( (int) $pagina['post_id'] ) ),
                    array( 'status' => 409 )
                );
            }
        }
    }

    return array(
        'clave'     => $clave,
        'paginas'   => $limpias,
        'x_default' => $x_default,
    );
}

/**
 * Busca el grupo al que pertenece un contenido.
 *
 * @param int $post_id Id del contenido.
 * @return array
 */
function klevai_hreflang_grupo_de_post( $post_id ) {
    $post_id = (int) $post_id;
    $grupos  = klevai_hreflang_leer();
    foreach ( $grupos as $grupo ) {
        if ( empty( $grupo['paginas'] ) || ! is_array( $grupo['paginas'] ) ) {
            continue;
        }
        foreach ( $grupo['paginas'] as $pagina ) {
            if ( isset( $pagina['post_id'] ) && (int) $pagina['post_id'] === $post_id ) {
                return $grupo;
            }
        }
    }
    return array();
}

/**
 * Pinta los enlaces hreflang en el head.
 *
 * @return void
 */
function klevai_hreflang_pintar() {
    if ( ! is_singular() ) {
        return;
    }
    $post_id = (int) get_queried_object_id();
    if ( $post_id <= 0 ) {
        return;
    }
    $grupo = klevai_hreflang_grupo_de_post( $post_id );
    if ( empty( $grupo ) ) {
        return;
    }

    // Si Polylang ya gobierna esta página, sus enlaces mandan (ver más abajo).
    if ( function_exists( 'pll_get_post_language' ) && pll_get_post_language( $post_id ) ) {
        return;
    }
    // Lo mismo con WPML.
    if ( defined( 'ICL_SITEPRESS_VERSION' ) && apply_filters( 'wpml_element_has_translations', null, $post_id, 'page' ) ) { // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WPML's own filter.
        return;
    }

    foreach ( $grupo['paginas'] as $pagina ) {
        $url = get_permalink( $pagina['post_id'] );
        if ( ! $url ) {
            continue;
        }
        printf(
            '<link rel="alternate" hreflang="%s" href="%s" />' . "\n",
            esc_attr( $pagina['idioma'] ),
            esc_url( $url )
        );
    }

    if ( ! empty( $grupo['x_default'] ) ) {
        $url = get_permalink( $grupo['x_default'] );
        if ( $url ) {
            printf(
                '<link rel="alternate" hreflang="x-default" href="%s" />' . "\n",
                esc_url( $url )
            );
        }
    }
}
add_action( 'wp_head', 'klevai_hreflang_pintar' );

/**
 * Añade a la lista de Polylang los idiomas de nuestro grupo que le falten.
 *
 * Polylang entrega y espera un array asociativo «código de idioma => url».
 *
 * @param array $atributos Lista asociativa de idioma y url de Polylang.
 * @return array
 */
function klevai_hreflang_polylang_atributos( $atributos ) {
    if ( ! is_array( $atributos ) ) {
        return $atributos;
    }
    $post_id = (int) get_queried_object_id();
    if ( $post_id <= 0 ) {
        return $atributos;
    }
    $grupo = klevai_hreflang_grupo_de_post( $post_id );
    if ( empty( $grupo ) ) {
        return $atributos;
    }

    // Polylang entrega un array asociativo «código de idioma => url»; guardamos
    // solo las dos primeras letras para no repetir el mismo idioma (es-ES / es).
    $idiomas = array();
    foreach ( $atributos as $codigo => $url ) {
        $idiomas[ strtolower( substr( (string) $codigo, 0, 2 ) ) ] = true;
    }

    foreach ( $grupo['paginas'] as $pagina ) {
        $corto = strtolower( substr( $pagina['idioma'], 0, 2 ) );
        if ( isset( $idiomas[ $corto ] ) ) {
            continue;
        }
        $url = get_permalink( $pagina['post_id'] );
        if ( ! $url ) {
            continue;
        }
        $atributos[ $pagina['idioma'] ] = esc_url_raw( $url );
        $idiomas[ $corto ] = true;
    }

    if ( ! empty( $grupo['x_default'] ) && ! array_key_exists( 'x-default', $atributos ) ) {
        $url = get_permalink( $grupo['x_default'] );
        if ( $url ) {
            $atributos['x-default'] = esc_url_raw( $url );
        }
    }

    return $atributos;
}
add_filter( 'pll_rel_hreflang_attributes', 'klevai_hreflang_polylang_atributos' );

/**
 * Guarda un grupo.
 *
 * @param array $datos Datos del grupo.
 * @return array|WP_Error
 */
function klevai_hreflang_grupo_aplicar( $datos ) {
    $grupo = klevai_hreflang_normalizar_grupo( $datos );
    if ( is_wp_error( $grupo ) ) {
        return $grupo;
    }

    $antes  = klevai_opcion_foto( 'klevai_hreflang' );
    $grupos = klevai_hreflang_leer();
    $grupos[ $grupo['clave'] ] = array(
        'paginas'   => $grupo['paginas'],
        'x_default' => $grupo['x_default'],
    );
    update_option( 'klevai_hreflang', $grupos, false );
    klevai_hreflang_leer( true );

    /* translators: 1: group name, 2: number of pages. */
    $resumen = sprintf( __( 'Languages linked in group %1$s (%2$d pages).', 'klevai-conector' ), $grupo['clave'], count( $grupo['paginas'] ) );

    return array(
        'objeto'  => 'hreflang:' . $grupo['clave'],
        'resumen' => $resumen,
        'antes'   => $antes,
    );
}

/**
 * Deshace el guardado de un grupo.
 *
 * @param mixed $antes Foto previa de la opción.
 * @param array $datos Datos del grupo.
 * @return bool
 */
function klevai_hreflang_grupo_deshacer( $antes, $datos ) {
    klevai_opcion_restaurar( 'klevai_hreflang', $antes );
    klevai_hreflang_leer( true );
    return true;
}

/**
 * Quita un grupo.
 *
 * @param array $datos Datos de la acción.
 * @return array|WP_Error
 */
function klevai_hreflang_quitar_aplicar( $datos ) {
    $clave = isset( $datos['clave'] ) ? trim( strtolower( (string) $datos['clave'] ) ) : '';
    if ( '' === $clave ) {
        return new WP_Error( 'klevai_hreflang_clave', __( 'The group name is required.', 'klevai-conector' ) );
    }

    $grupos = klevai_hreflang_leer();
    if ( ! isset( $grupos[ $clave ] ) ) {
        return new WP_Error( 'klevai_hreflang_no_existe', __( 'That group of languages does not exist.', 'klevai-conector' ) );
    }

    $antes = klevai_opcion_foto( 'klevai_hreflang' );
    unset( $grupos[ $clave ] );
    update_option( 'klevai_hreflang', $grupos, false );
    klevai_hreflang_leer( true );

    return array(
        'objeto'  => 'hreflang:' . $clave,
        'resumen' => __( 'Group of languages removed.', 'klevai-conector' ),
        'antes'   => $antes,
    );
}

/**
 * Deshace el borrado de un grupo.
 *
 * @param mixed $antes Foto previa de la opción.
 * @param array $datos Datos de la acción.
 * @return bool
 */
function klevai_hreflang_quitar_deshacer( $antes, $datos ) {
    klevai_opcion_restaurar( 'klevai_hreflang', $antes );
    klevai_hreflang_leer( true );
    return true;
}

/**
 * Registra las acciones del módulo.
 *
 * @return void
 */
function klevai_hreflang_acciones() {
    klevai_registrar_accion(
        'hreflang.grupo',
        array(
            'campos'   => array(
                'clave'     => array( 'tipo' => 'texto', 'obligatorio' => true ),
                'paginas'   => array( 'tipo' => 'json', 'obligatorio' => true ),
                'x_default' => array( 'tipo' => 'entero', 'obligatorio' => false ),
            ),
            'aplicar'  => 'klevai_hreflang_grupo_aplicar',
            'deshacer' => 'klevai_hreflang_grupo_deshacer',
        )
    );

    klevai_registrar_accion(
        'hreflang.quitar',
        array(
            'campos'   => array(
                'clave' => array( 'tipo' => 'texto', 'obligatorio' => true ),
            ),
            'aplicar'  => 'klevai_hreflang_quitar_aplicar',
            'deshacer' => 'klevai_hreflang_quitar_deshacer',
        )
    );
}
add_action( 'klevai_acciones', 'klevai_hreflang_acciones' );
