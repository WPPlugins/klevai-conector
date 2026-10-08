<?php
if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

add_filter( 'klevai_estado', 'klevai_indexnow_estado' );
add_action( 'template_redirect', 'klevai_indexnow_servir_clave', 1 );
add_action( 'transition_post_status', 'klevai_indexnow_transicion_post', 10, 3 );
add_action( 'klevai_indexnow_enviar', 'klevai_indexnow_enviar' );
add_action( 'klevai_acciones', 'klevai_indexnow_registrar_acciones' );

function klevai_sitemap_url() {
    if ( defined( 'WPSEO_VERSION' ) ) {
        return home_url( '/sitemap_index.xml' );
    }

    if ( defined( 'RANK_MATH_VERSION' ) ) {
        return home_url( '/sitemap_index.xml' );
    }

    if ( defined( 'AIOSEO_VERSION' ) ) {
        return home_url( '/sitemap.xml' );
    }

    $sitemap = get_sitemap_url( 'index' );

    return is_string( $sitemap ) ? $sitemap : '';
}

function klevai_indexnow_estado( $estado ) {
    $estado['sitemap'] = klevai_sitemap_url();

    return $estado;
}

function klevai_indexnow_registrar_acciones() {
    klevai_registrar_accion( 'indexnow.activar', array(
        'campos'   => array(),
        'aplicar'  => 'klevai_indexnow_aplicar_activar',
        'deshacer' => 'klevai_indexnow_deshacer_activar',
    ) );

    klevai_registrar_accion( 'indexnow.desactivar', array(
        'campos'   => array(),
        'aplicar'  => 'klevai_indexnow_aplicar_desactivar',
        'deshacer' => 'klevai_indexnow_deshacer_desactivar',
    ) );

    klevai_registrar_accion( 'indexnow.enviar', array(
        'campos'   => array(
            'urls' => array(
                'tipo'        => 'texto_largo',
                'max'         => 10000,
                'obligatorio' => true,
            ),
        ),
        'aplicar'  => 'klevai_indexnow_aplicar_enviar',
        'deshacer' => 'klevai_indexnow_deshacer_enviar',
    ) );
}

function klevai_indexnow_aplicar_activar( $datos ) {
    if ( class_exists( 'RankMath\\Instant_Indexing\\Instant_Indexing' ) || class_exists( 'Yoast\\WP\\SEO\\Integrations\\Third_Party\\Indexnow' ) ) {
        return new WP_Error( 'klevai_indexnow', __( 'IndexNow is already handled by your SEO plugin.', 'klevai-conector' ), array( 'status' => 409 ) );
    }

    $antes  = klevai_opcion_foto( 'klevai_indexnow' );
    $actual = is_array( $antes ) ? $antes : array();
    $clave  = isset( $actual['clave'] ) && is_string( $actual['clave'] ) ? $actual['clave'] : '';

    if ( '' === $clave ) {
        $clave = strtolower( wp_generate_password( 32, false, false ) );
    }

    update_option( 'klevai_indexnow', array(
        'clave'  => $clave,
        'activo' => true,
    ), false );

    return array(
        'objeto'  => 'sitio',
        'resumen' => __( 'IndexNow activated.', 'klevai-conector' ),
        'antes'   => $antes,
    );
}

function klevai_indexnow_deshacer_activar( $antes, $datos ) {
    klevai_opcion_restaurar( 'klevai_indexnow', $antes );

    return true;
}

function klevai_indexnow_aplicar_desactivar( $datos ) {
    $antes  = klevai_opcion_foto( 'klevai_indexnow' );
    $actual = is_array( $antes ) ? $antes : array();
    $clave  = isset( $actual['clave'] ) && is_string( $actual['clave'] ) ? $actual['clave'] : '';

    update_option( 'klevai_indexnow', array(
        'clave'  => $clave,
        'activo' => false,
    ), false );

    return array(
        'objeto'  => 'sitio',
        'resumen' => __( 'IndexNow deactivated.', 'klevai-conector' ),
        'antes'   => $antes,
    );
}

function klevai_indexnow_deshacer_desactivar( $antes, $datos ) {
    klevai_opcion_restaurar( 'klevai_indexnow', $antes );

    return true;
}

function klevai_indexnow_aplicar_enviar( $datos ) {
    $urls_crudo = isset( $datos['urls'] ) ? $datos['urls'] : '';

    if ( is_string( $urls_crudo ) ) {
        $urls = json_decode( $urls_crudo, true );

        if ( ! is_array( $urls ) ) {
            return new WP_Error( 'klevai_indexnow', __( 'Invalid URL list.', 'klevai-conector' ), array( 'status' => 400 ) );
        }
    } elseif ( is_array( $urls_crudo ) ) {
        $urls = $urls_crudo;
    } else {
        return new WP_Error( 'klevai_indexnow', __( 'Invalid URL list.', 'klevai-conector' ), array( 'status' => 400 ) );
    }

    $urls = array_values( $urls );
    $urls = array_filter( $urls, 'is_string' );
    $urls = array_values( $urls );

    if ( empty( $urls ) ) {
        return new WP_Error( 'klevai_indexnow', __( 'At least one URL is required.', 'klevai-conector' ), array( 'status' => 400 ) );
    }

    if ( count( $urls ) > 100 ) {
        return new WP_Error( 'klevai_indexnow', __( 'Too many URLs (maximum 100).', 'klevai-conector' ), array( 'status' => 400 ) );
    }

    $host_sitio = wp_parse_url( home_url(), PHP_URL_HOST );

    foreach ( $urls as $url ) {
        $url = esc_url_raw( $url );

        if ( ! $url || 0 !== strpos( $url, 'https://' ) ) {
            return new WP_Error( 'klevai_indexnow', __( 'All URLs must be HTTPS and from the same host as this site.', 'klevai-conector' ), array( 'status' => 400 ) );
        }

        $host_url = wp_parse_url( $url, PHP_URL_HOST );

        if ( false === $host_url || $host_url !== $host_sitio ) {
            return new WP_Error( 'klevai_indexnow', __( 'All URLs must be HTTPS and from the same host as this site.', 'klevai-conector' ), array( 'status' => 400 ) );
        }
    }

    klevai_indexnow_encolar( $urls );
    klevai_indexnow_programar_envio();

    $numero = count( $urls );
    $resumen = sprintf(
        /* translators: %d: number of URLs queued. */
        __( '%d URL(s) queued for IndexNow.', 'klevai-conector' ),
        $numero
    );

    return array(
        'objeto'  => 'sitio',
        'resumen' => $resumen,
        'antes'   => array(),
    );
}

function klevai_indexnow_deshacer_enviar( $antes, $datos ) {
    return new WP_Error( 'klevai_indexnow', __( 'Search engines cannot be un-notified.', 'klevai-conector' ), array( 'status' => 400 ) );
}

function klevai_indexnow_encolar( $urls ) {
    $cola = get_option( 'klevai_indexnow_cola', array() );

    if ( ! is_array( $cola ) ) {
        $cola = array();
    }

    $host_sitio = wp_parse_url( home_url(), PHP_URL_HOST );

    foreach ( (array) $urls as $url ) {
        $url = esc_url_raw( (string) $url );

        if ( ! $url || 0 !== strpos( $url, 'https://' ) ) {
            continue;
        }

        $host_url = wp_parse_url( $url, PHP_URL_HOST );

        if ( $host_url !== $host_sitio ) {
            continue;
        }

        if ( ! in_array( $url, $cola, true ) ) {
            $cola[] = $url;
        }

        if ( count( $cola ) >= 100 ) {
            break;
        }
    }

    update_option( 'klevai_indexnow_cola', array_slice( $cola, 0, 100 ), false );
}

function klevai_indexnow_programar_envio() {
    if ( ! wp_next_scheduled( 'klevai_indexnow_enviar' ) ) {
        wp_schedule_single_event( time() + 60, 'klevai_indexnow_enviar' );
    }
}

function klevai_indexnow_enviar() {
    $opcion = get_option( 'klevai_indexnow', array() );

    if ( ! is_array( $opcion ) || empty( $opcion['activo'] ) || empty( $opcion['clave'] ) ) {
        return;
    }

    $cola = get_option( 'klevai_indexnow_cola', array() );

    if ( ! is_array( $cola ) || empty( $cola ) ) {
        return;
    }

    $clave        = (string) $opcion['clave'];
    $host         = wp_parse_url( home_url(), PHP_URL_HOST );
    $key_location = home_url( '/' . $clave . '.txt' );

    $cuerpo = wp_json_encode( array(
        'host'        => $host,
        'key'         => $clave,
        'keyLocation' => $key_location,
        'urlList'     => array_values( $cola ),
    ) );

    $respuesta = wp_remote_post( 'https://api.indexnow.org/indexnow', array(
        'timeout' => 10,
        'headers' => array(
            'Content-Type' => 'application/json; charset=utf-8',
        ),
        'body' => $cuerpo,
    ) );

    if ( is_wp_error( $respuesta ) ) {
        update_option(
            'klevai_ultimo_error',
            array(
                'donde'   => 'klevai_indexnow_enviar',
                'mensaje' => sanitize_text_field( wp_unslash( (string) $respuesta->get_error_code() ) ),
                'fecha'   => gmdate( 'c' ),
            ),
            false
        );

        return;
    }

    $codigo = (int) wp_remote_retrieve_response_code( $respuesta );

    if ( $codigo < 200 || $codigo >= 300 ) {
        update_option(
            'klevai_ultimo_error',
            array(
                'donde'   => 'klevai_indexnow_enviar',
                'mensaje' => sanitize_text_field( (string) $codigo ),
                'fecha'   => gmdate( 'c' ),
            ),
            false
        );

        return;
    }

    delete_option( 'klevai_indexnow_cola' );
}

function klevai_indexnow_servir_clave() {
    $opcion = get_option( 'klevai_indexnow', array() );

    if ( ! is_array( $opcion ) || empty( $opcion['activo'] ) || empty( $opcion['clave'] ) ) {
        return;
    }

    $clave = (string) $opcion['clave'];

    if ( '' === $clave ) {
        return;
    }

    $request_uri = isset( $_SERVER['REQUEST_URI'] ) ? esc_url_raw( wp_unslash( $_SERVER['REQUEST_URI'] ) ) : '';
    $path        = wp_parse_url( $request_uri, PHP_URL_PATH );
    $path        = is_string( $path ) ? $path : '';

    if ( wp_parse_url( home_url( '/' . $clave . '.txt' ), PHP_URL_PATH ) === $path ) {
        status_header( 200 );
        header( 'Content-Type: text/plain; charset=utf-8' );
        echo esc_html( $clave );
        exit;
    }
}

function klevai_indexnow_transicion_post( $nuevo_estado, $viejo_estado, $post ) {
    if ( ! $post instanceof WP_Post ) {
        return;
    }

    if ( ! in_array( $post->post_type, array( 'post', 'page' ), true ) ) {
        return;
    }

    if ( wp_is_post_revision( $post ) || ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) ) {
        return;
    }

    if ( 'publish' !== $nuevo_estado ) {
        return;
    }

    $opcion = get_option( 'klevai_indexnow', array() );

    if ( ! is_array( $opcion ) || empty( $opcion['activo'] ) ) {
        return;
    }

    $noindex    = false;
    $klevai_seo = get_post_meta( $post->ID, '_klevai_seo', true );

    if ( is_array( $klevai_seo ) && ! empty( $klevai_seo['noindex'] ) ) {
        $noindex = true;
    }

    // Noindex puesto con Yoast o Rank Math (las landings de klevAI lo llevan así).
    if ( '1' === (string) get_post_meta( $post->ID, '_yoast_wpseo_meta-robots-noindex', true ) ) {
        $noindex = true;
    }
    $klevai_robots = get_post_meta( $post->ID, 'rank_math_robots', true );
    if ( is_array( $klevai_robots ) && in_array( 'noindex', $klevai_robots, true ) ) {
        $noindex = true;
    }

    if ( $noindex ) {
        return;
    }

    $url = get_permalink( $post->ID );

    if ( ! is_string( $url ) || '' === $url ) {
        return;
    }

    klevai_indexnow_encolar( array( $url ) );
    klevai_indexnow_programar_envio();
}
