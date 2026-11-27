<?php
/**
 * klevAI internal links inside posts and pages.
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/**
 * Pure helper: inserts the first valid appearance of $texto as an internal
 * link in $html. It never touches links, headings, HTML attributes, block
 * comments such as <!-- wp:paragraph --> or shortcodes.
 *
 * @param string $html  Current post HTML.
 * @param string $texto Text to turn into a link.
 * @param string $url   Already-validated internal URL.
 * @return string HTML with the link added, or the original HTML when not found.
 */
function klevai_enlaces_insertar( $html, $texto, $url ) {
    $html  = (string) $html;
    $texto = (string) $texto;
    $url   = (string) $url;

    if ( '' === $texto ) {
        return $html;
    }

    $tokens = preg_split( '/(<[^>]+>)/', $html, -1, PREG_SPLIT_DELIM_CAPTURE );
    if ( false === $tokens ) {
        return $html;
    }

    $url_seguro = htmlspecialchars( $url, ENT_QUOTES );
    $patron     = '#(?<![\p{L}\p{N}_])' . preg_quote( $texto, '#' ) . '(?![\p{L}\p{N}_])#iu';

    $dentro_a     = 0;
    $dentro_h     = 0;
    $en_shortcode = false;
    $encontrado   = false;

    for ( $i = 0, $total = count( $tokens ); $i < $total; ++$i ) {
        $token = $tokens[ $i ];

        if ( '' === $token ) {
            continue;
        }

        // Los tokens que empiezan por "<" son etiquetas o comentarios HTML.
        if ( '<' === $token[0] ) {
            // Los comentarios de bloque de WordPress (<!-- wp:... -->) se ignoran.
            if ( 0 === strpos( $token, '<!--' ) ) {
                continue;
            }

            if ( preg_match( '#^<\s*(\/?)\s*([a-zA-Z][a-zA-Z0-9]*)#', $token, $m ) ) {
                $nombre    = strtolower( $m[2] );
                $es_cierre = ( '/' === $m[1] );

                if ( ! $es_cierre ) {
                    if ( 'a' === $nombre ) {
                        ++$dentro_a;
                    } elseif ( in_array( $nombre, array( 'h1', 'h2', 'h3', 'h4', 'h5', 'h6' ), true ) ) {
                        ++$dentro_h;
                    }
                } else {
                    if ( 'a' === $nombre ) {
                        $dentro_a = max( 0, $dentro_a - 1 );
                    } elseif ( in_array( $nombre, array( 'h1', 'h2', 'h3', 'h4', 'h5', 'h6' ), true ) ) {
                        $dentro_h = max( 0, $dentro_h - 1 );
                    }
                }
            }

            continue;
        }

        // Token de texto libre.
        $long       = strlen( $token );
        $pos        = 0;
        $fragmento  = '';

        while ( $pos < $long ) {
            $char = $token[ $pos ];

            if ( ! $en_shortcode && '[' === $char ) {
                $en_shortcode = true;
                $fragmento   .= $char;
                ++$pos;
                continue;
            }

            if ( $en_shortcode && ']' === $char ) {
                $en_shortcode = false;
                $fragmento   .= $char;
                ++$pos;
                continue;
            }

            if ( $en_shortcode ) {
                $fragmento .= $char;
                ++$pos;
                continue;
            }

            if ( $dentro_a > 0 || $dentro_h > 0 ) {
                $fragmento .= $char;
                ++$pos;
                continue;
            }

            $resto    = substr( $token, $pos );
            $coincide = preg_match( $patron, $resto, $m, PREG_OFFSET_CAPTURE );

            if ( $coincide && 0 === $m[0][1] ) {
                $texto_coincide = $m[0][0];
                $fragmento     .= '<a href="' . $url_seguro . '">' . $texto_coincide . '</a>';
                $pos           += strlen( $texto_coincide );
                $fragmento     .= substr( $token, $pos );
                $tokens[ $i ]   = $fragmento;
                $encontrado     = true;
                break;
            }

            $fragmento .= $char;
            ++$pos;
        }

        if ( $encontrado ) {
            break;
        }
    }

    return implode( '', $tokens );
}

/**
 * Returns the already-normalized URLs contained in href attributes of the HTML.
 *
 * @param string $html Post content.
 * @return array Existing internal URLs, without trailing slashes.
 */
function klevai_enlaces_urls_existentes( $html ) {
    $html = (string) $html;
    $urls = array();

    if ( preg_match_all( '/<a\b[^>]*\bhref\s*=\s*(["\'])(.*?)\1/is', $html, $coincidencias ) ) {
        foreach ( $coincidencias[2] as $href ) {
            $href_decodificado = html_entity_decode( $href, ENT_QUOTES );
            $url               = esc_url_raw( $href_decodificado );
            if ( $url ) {
                $urls[] = untrailingslashit( $url );
            }
        }
    }

    return array_values( array_unique( $urls ) );
}

/**
 * Action "enlaces.internos": adds internal links to existing text in a post/page.
 *
 * @param array $campos Sanitized fields for the action.
 * @return array|WP_Error
 */
function klevai_enlaces_aplicar( $campos ) {
    $post_id = isset( $campos['post_id'] ) ? absint( $campos['post_id'] ) : 0;
    $post    = $post_id ? klevai_post_valido( $post_id ) : false;

    if ( is_wp_error( $post ) ) {
        return $post;
    }

    if ( ! $post ) {
        return new WP_Error( 'post_invalido', __( 'The post is not valid.', 'klevai-conector' ), array( 'status' => 400 ) );
    }

    $elementor = klevai_rechazar_si_elementor( $post_id );
    if ( $elementor ) {
        return $elementor;
    }

    $enlaces = isset( $campos['enlaces'] ) && is_array( $campos['enlaces'] ) ? $campos['enlaces'] : array();

    if ( count( $enlaces ) < 1 || count( $enlaces ) > 10 ) {
        return new WP_Error( 'enlaces_invalidos', __( 'You must send between 1 and 10 links.', 'klevai-conector' ), array( 'status' => 400 ) );
    }

    $host                  = strtolower( wp_parse_url( home_url(), PHP_URL_HOST ) );
    $post_url              = get_permalink( $post_id );
    $post_url_normalizado  = '';

    if ( is_string( $post_url ) && '' !== $post_url ) {
        $post_url_normalizado = untrailingslashit( $post_url );
    }

    $contenido           = $post->post_content;
    $hrefs_existentes    = klevai_enlaces_urls_existentes( $contenido );
    $usadas_normalizadas = array();
    $enlaces_validos     = array();
    $anadidos            = 0;
    $no_encontrados      = 0;

    foreach ( $enlaces as $enlace ) {
        $texto     = isset( $enlace['texto'] ) ? sanitize_text_field( $enlace['texto'] ) : '';
        $url_cruda = isset( $enlace['url'] ) ? esc_url_raw( $enlace['url'] ) : '';

        if ( '' === $texto || '' === $url_cruda ) {
            continue;
        }

        if ( function_exists( 'mb_substr' ) ) {
            $texto = mb_substr( $texto, 0, 80 );
        } else {
            $texto = substr( $texto, 0, 80 );
        }

        $host_url = strtolower( wp_parse_url( $url_cruda, PHP_URL_HOST ) );
        if ( ! $host_url || $host_url !== $host ) {
            continue; // Solo enlaces internos.
        }

        $url_normalizada = untrailingslashit( $url_cruda );

        if ( '' !== $post_url_normalizado && $url_normalizada === $post_url_normalizado ) {
            continue; // No se enlaza a la propia entrada.
        }

        if ( in_array( $url_normalizada, $hrefs_existentes, true ) || in_array( $url_normalizada, $usadas_normalizadas, true ) ) {
            continue; // Ya existe un enlace a esa URL.
        }

        $usadas_normalizadas[] = $url_normalizada;
        $enlaces_validos[]     = array(
            'texto' => $texto,
            'url'   => $url_cruda,
        );
    }

    $nuevo_contenido = $contenido;

    foreach ( $enlaces_validos as $datos_enlace ) {
        $texto = $datos_enlace['texto'];
        $url   = $datos_enlace['url'];

        $candidato = klevai_enlaces_insertar( $nuevo_contenido, $texto, $url );

        if ( $candidato !== $nuevo_contenido ) {
            $nuevo_contenido = $candidato;
            ++$anadidos;
        } else {
            ++$no_encontrados;
        }
    }

    if ( 0 === $anadidos ) {
        return new WP_Error( 'sin_enlaces', __( 'No internal links could be added.', 'klevai-conector' ), array( 'status' => 400 ) );
    }

    $antes = array(
        'post_id'      => $post_id,
        'post_content' => $contenido,
    );

    $actualizado = wp_update_post( wp_slash( array(
        'ID'           => $post_id,
        'post_content' => $nuevo_contenido,
    ) ), true );

    if ( is_wp_error( $actualizado ) ) {
        return $actualizado;
    }

    $resumen = sprintf(
        /* translators: 1: number of links added, 2: number of texts not found in the post. */
        _n(
            '%1$d link added, %2$d not found',
            '%1$d links added, %2$d not found',
            $anadidos,
            'klevai-conector'
        ),
        $anadidos,
        $no_encontrados
    );

    return array(
        'resumen' => $resumen,
        'antes'   => $antes,
        'objeto'  => 'post:' . $post_id,
    );
}

/**
 * Undo for "enlaces.internos": restores the previous post content.
 *
 * @param array $antes Data saved by the applying action.
 * @return bool
 */
function klevai_enlaces_deshacer( $antes, $datos ) {
    if ( empty( $antes['post_id'] ) || ! isset( $antes['post_content'] ) || ! is_string( $antes['post_content'] ) ) {
        return false;
    }

    $post_id = absint( $antes['post_id'] );
    $post    = $post_id ? klevai_post_valido( $post_id ) : false;

    if ( is_wp_error( $post ) || ! $post ) {
        return false;
    }

    $actualizado = wp_update_post( wp_slash( array(
        'ID'           => $post_id,
        'post_content' => $antes['post_content'],
    ) ), true );

    return ! is_wp_error( $actualizado );
}

function klevai_enlaces_registrar() {
    klevai_registrar_accion( 'enlaces.internos', array(
        'campos'   => array(
            'post_id' => array( 'tipo' => 'entero', 'obligatorio' => true ),
            'enlaces' => array( 'tipo' => 'lista_objetos', 'obligatorio' => true ),
        ),
        'aplicar'  => 'klevai_enlaces_aplicar',
        'deshacer' => 'klevai_enlaces_deshacer',
    ) );
}
add_action( 'klevai_acciones', 'klevai_enlaces_registrar' );
