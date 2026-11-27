<?php
if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/**
 * Devuelve las acciones registradas una única vez por petición.
 */
function klevai_acciones_registradas() {
    static $cargadas = false;

    if ( ! $cargadas ) {
        $GLOBALS['klevai_acciones'] = array();
        do_action( 'klevai_acciones' );
        $cargadas = true;
    }

    return isset( $GLOBALS['klevai_acciones'] ) && is_array( $GLOBALS['klevai_acciones'] )
        ? $GLOBALS['klevai_acciones']
        : array();
}

/**
 * Registra una acción de la lista cerrada del plugin.
 */
function klevai_registrar_accion( $nombre, $def ) {
    if ( ! is_string( $nombre ) || '' === $nombre ) {
        return;
    }

    $GLOBALS['klevai_acciones'][ $nombre ] = is_array( $def ) ? $def : array();
}

/**
 * Tanda en curso: las entradas que se guardan mientras dura un lote llevan su id para poder deshacerlo entero.
 */
function klevai_tanda_actual( $tanda = null ) {
    static $actual = '';

    if ( null !== $tanda ) {
        $actual = (string) $tanda;
    }

    return $actual;
}

/**
 * Guarda una entrada nueva en el registro de cambios (01-registro.php decide dónde).
 *
 * @param array $despues Lo que dejó klevAI, para que deshacer compruebe que nadie lo ha cambiado después.
 */
function klevai_registro_guardar( $accion, $objeto, $resumen, $datos, $antes, $deshecho = false, $despues = array() ) {
    $usuario = wp_get_current_user();
    $login   = isset( $usuario->user_login ) ? (string) $usuario->user_login : '';

    return klevai_registro_escribir( array(
        'fecha'    => gmdate( 'c' ),
        'accion'   => $accion,
        'objeto'   => $objeto,
        'resumen'  => $resumen,
        'datos'    => $datos,
        'antes'    => $antes,
        'despues'  => is_array( $despues ) ? $despues : array(),
        'usuario'  => $login,
        'tanda'    => klevai_tanda_actual(),
        'deshecho' => (bool) $deshecho,
    ) );
}

/**
 * Busca una entrada del registro.
 */
function klevai_registro_buscar( $id ) {
    $filas = klevai_registro_leer( array( 'id' => absint( $id ) ) );

    return empty( $filas ) ? null : $filas[0];
}

/**
 * Marca una entrada como deshecha.
 */
function klevai_registro_marcar_deshecho( $id ) {
    return klevai_registro_poner_deshecho( $id );
}

/**
 * Lista las últimas entradas, de la más nueva a la más vieja, sin el «antes» ni el «después».
 */
function klevai_registro_listar( $limite = 50, $tanda = '', $desde_id = 0 ) {
    $salida = array();
    foreach ( klevai_registro_leer( array( 'limite' => $limite, 'tanda' => $tanda, 'desde_id' => $desde_id ) ) as $entrada ) {
        unset( $entrada['antes'], $entrada['despues'] );
        $salida[] = $entrada;
    }

    return $salida;
}

/**
 * Limpia un valor JSON según el contrato del núcleo.
 */
function klevai_limpiar_json( $valor, $nivel = 0 ) {
    if ( $nivel > 6 ) {
        return new WP_Error( 'klevai_json', __( 'JSON nesting is too deep.', 'klevai-conector' ), array( 'status' => 400 ) );
    }

    if ( is_string( $valor ) ) {
        $decodificado = json_decode( $valor, true );
        if ( ! is_array( $decodificado ) ) {
            return new WP_Error( 'klevai_json', __( 'Invalid JSON.', 'klevai-conector' ), array( 'status' => 400 ) );
        }
        $valor = $decodificado;
    }

    if ( ! is_array( $valor ) ) {
        return new WP_Error( 'klevai_json', __( 'JSON must be an object.', 'klevai-conector' ), array( 'status' => 400 ) );
    }

    $limpio = array();

    foreach ( $valor as $clave => $contenido ) {
        // Las listas (claves 0, 1, 2…) también valen: FAQPage, BreadcrumbList, Menu o HowTo las usan.
        if ( ! is_int( $clave ) && ( ! is_string( $clave ) || ! preg_match( '/^[@A-Za-z0-9_]{1,60}$/', $clave ) ) ) {
            continue;
        }

        if ( is_array( $contenido ) ) {
            $contenido_limpio = klevai_limpiar_json( $contenido, $nivel + 1 );
            if ( is_wp_error( $contenido_limpio ) ) {
                return $contenido_limpio;
            }
            $limpio[ $clave ] = $contenido_limpio;
            continue;
        }

        if ( is_string( $contenido ) ) {
            if ( preg_match( '#^https?://#i', $contenido ) ) {
                $limpio[ $clave ] = esc_url_raw( $contenido );
            } else {
                $limpio[ $clave ] = sanitize_text_field( wp_unslash( $contenido ) );
            }
            continue;
        }

        if ( is_int( $contenido ) || is_float( $contenido ) || is_bool( $contenido ) ) {
            $limpio[ $clave ] = $contenido;
        }
    }

    if ( $limpio && array_keys( $limpio ) === array_filter( array_keys( $limpio ), 'is_int' ) ) {
        $limpio = array_values( $limpio );
    }

    $json = wp_json_encode( $limpio );
    if ( ! is_string( $json ) || strlen( $json ) > 60000 ) {
        return new WP_Error( 'klevai_json', __( 'JSON result is too large.', 'klevai-conector' ), array( 'status' => 400 ) );
    }

    return $limpio;
}

/**
 * Devuelve la lista de etiquetas HTML permitidas para los campos tipo html.
 */
function klevai_html_permitido() {
    $permitido = wp_kses_allowed_html( 'post' );

    if ( ! is_array( $permitido ) ) {
        $permitido = array();
    }

    unset( $permitido['script'] );
    unset( $permitido['iframe'] );

    $permitido['style'] = array();

    $permitido['form'] = array(
        'action' => true,
        'method' => true,
        'class'  => true,
        'id'     => true,
        'data-*' => true,
    );

    $permitido['input'] = array(
        'type'        => true,
        'name'        => true,
        'value'       => true,
        'placeholder' => true,
        'required'    => true,
        'class'       => true,
        'id'          => true,
        'autocomplete'=> true,
        'inputmode'   => true,
        'pattern'     => true,
        'maxlength'   => true,
        'checked'     => true,
        'data-*'      => true,
    );

    $permitido['select'] = array(
        'data-*' => true,
    );

    $permitido['option'] = array(
        'value'    => true,
        'selected' => true,
        'data-*'   => true,
    );

    $permitido['textarea'] = array(
        'name'        => true,
        'rows'        => true,
        'placeholder' => true,
        'required'    => true,
        'class'       => true,
        'id'          => true,
        'data-*'      => true,
    );

    $permitido['label'] = array(
        'for'    => true,
        'class'  => true,
        'data-*' => true,
    );

    $permitido['button'] = array(
        'type'   => true,
        'class'  => true,
        'id'     => true,
        'data-*' => true,
    );

    $permitido['section'] = array();
    $permitido['header']  = array();
    $permitido['footer']  = array();
    $permitido['main']    = array();

    $att_svg = array(
        'class'       => true,
        'style'       => true,
        'width'       => true,
        'height'      => true,
        'viewbox'     => true,
        'fill'        => true,
        'xmlns'       => true,
        'aria-hidden' => true,
        'role'        => true,
        'focusable'   => true,
    );

    $att_dibujo = array(
        'd'               => true,
        'cx'              => true,
        'cy'              => true,
        'r'               => true,
        'rx'              => true,
        'ry'              => true,
        'x'               => true,
        'y'               => true,
        'width'           => true,
        'height'          => true,
        'fill'            => true,
        'stroke'          => true,
        'stroke-width'    => true,
        'stroke-linecap'  => true,
        'stroke-linejoin' => true,
        'transform'       => true,
        'points'          => true,
    );

    $permitido['svg']    = $att_svg;
    $permitido['path']   = $att_dibujo;
    $permitido['circle'] = $att_dibujo;
    $permitido['rect']   = $att_dibujo;
    $permitido['g']      = $att_dibujo;

    return $permitido;
}

/**
 * Same as klevai_html_permitido() plus the iframe tag, only so klevai_html_videos() can look at it.
 * Never use it without passing the result through klevai_html_videos().
 *
 * @return array
 */
function klevai_html_permitido_videos() {
    $permitido           = klevai_html_permitido();
    $permitido['iframe'] = array(
        'src'   => true,
        'title' => true,
    );

    return $permitido;
}

/**
 * Player address of an embedded video, only from YouTube or Vimeo. Anything else gives ''.
 *
 * @param string $src Address found in the iframe.
 * @return string
 */
function klevai_video_src( $src ) {
    $src = trim( html_entity_decode( (string) $src, ENT_QUOTES, 'UTF-8' ) );

    if ( preg_match( '#^https://(?:www\.)?(?:youtube\.com|youtube-nocookie\.com)/embed/([A-Za-z0-9_-]{11})(?:[?\#].*)?$#', $src, $m ) ) {
        return 'https://www.youtube-nocookie.com/embed/' . $m[1];
    }

    if ( preg_match( '#^https://player\.vimeo\.com/video/([0-9]{1,12})(?:\?(.*))?$#', $src, $m ) ) {
        $url = 'https://player.vimeo.com/video/' . $m[1];
        if ( isset( $m[2] ) && preg_match( '#(?:^|&)h=([a-f0-9]{6,20})(?:&|$)#', $m[2], $h ) ) {
            $url .= '?h=' . $h[1];
        }
        return $url;
    }

    return '';
}

/**
 * Keeps only YouTube and Vimeo iframes and writes them again with fixed, safe attributes
 * (sandbox, lazy loading, no other attributes). Every other iframe is removed.
 *
 * @param string $html HTML already filtered with klevai_html_permitido_videos().
 * @return string
 */
function klevai_html_videos( $html ) {
    return (string) preg_replace_callback( '#<iframe\b([^>]*)>(?:.*?</iframe>)?#is', 'klevai_html_video_iframe', (string) $html );
}

/**
 * @param array $m Match of klevai_html_videos().
 * @return string
 */
function klevai_html_video_iframe( $m ) {
    $src = preg_match( '#\ssrc\s*=\s*(["\'])(.*?)\1#is', ' ' . $m[1], $s ) ? klevai_video_src( $s[2] ) : '';
    if ( '' === $src ) {
        return '';
    }

    $titulo = preg_match( '#\stitle\s*=\s*(["\'])(.*?)\1#is', ' ' . $m[1], $t ) ? trim( wp_strip_all_tags( html_entity_decode( $t[2], ENT_QUOTES, 'UTF-8' ) ) ) : '';
    if ( '' === $titulo ) {
        $titulo = 'Video';
    }

    return '<iframe src="' . esc_url( $src ) . '" title="' . esc_attr( $titulo ) . '" width="560" height="315" loading="lazy"'
        . ' referrerpolicy="strict-origin-when-cross-origin" allow="encrypted-media; picture-in-picture; fullscreen" allowfullscreen'
        . ' sandbox="allow-scripts allow-same-origin allow-presentation allow-popups"></iframe>';
}

/**
 * Sanea una lista de objetos sencillos (p. ej. imágenes con id y alt).
 *
 * Cada elemento es un array de clave => valor; las claves se pasan por sanitize_key y los
 * valores (texto, número o booleano) por sanitize_text_field. Lo que no es así se descarta.
 *
 * @param mixed $valor Valor recibido.
 * @param int   $max   Máximo de elementos.
 * @return array|WP_Error
 */
function klevai_limpiar_lista_objetos( $valor, $max = 100 ) {
    if ( ! is_array( $valor ) ) {
        return new WP_Error( 'klevai_dato', __( 'A list is required.', 'klevai-conector' ), array( 'status' => 400 ) );
    }

    $max = $max > 0 ? $max : 100;
    if ( count( $valor ) > $max ) {
        return new WP_Error( 'klevai_dato', __( 'The list is too long.', 'klevai-conector' ), array( 'status' => 400 ) );
    }

    $limpia = array();
    foreach ( $valor as $elemento ) {
        if ( ! is_array( $elemento ) ) {
            continue;
        }
        $objeto = array();
        foreach ( $elemento as $clave => $dato ) {
            $clave = sanitize_key( (string) $clave );
            if ( '' === $clave || count( $objeto ) >= 30 ) {
                continue;
            }
            if ( is_bool( $dato ) || is_int( $dato ) || is_float( $dato ) ) {
                $objeto[ $clave ] = $dato;
            } elseif ( is_string( $dato ) ) {
                $objeto[ $clave ] = sanitize_text_field( wp_unslash( $dato ) );
            }
        }
        if ( ! empty( $objeto ) ) {
            $limpia[] = $objeto;
        }
    }

    return $limpia;
}

/**
 * Valida y sanea los datos en función de la definición de una acción.
 */
function klevai_validar_datos( $def, $datos ) {
    if ( ! is_array( $datos ) ) {
        $datos = array();
    }

    $def_campos = isset( $def['campos'] ) && is_array( $def['campos'] ) ? $def['campos'] : array();
    $limpios    = array();

    foreach ( $def_campos as $campo => $reglas ) {
        if ( ! is_array( $reglas ) ) {
            $reglas = array();
        }

        $tipo        = isset( $reglas['tipo'] ) ? $reglas['tipo'] : 'texto';
        $obligatorio = ! empty( $reglas['obligatorio'] );

        if ( ! array_key_exists( $campo, $datos ) ) {
            if ( $obligatorio ) {
                return new WP_Error( 'klevai_dato', sprintf( /* translators: %s: field name. */ __( 'Missing required field: %s.', 'klevai-conector' ), $campo ), array( 'status' => 400 ) );
            }
            continue;
        }

        $valor = $datos[ $campo ];

        if ( $obligatorio && ( null === $valor || '' === $valor ) ) {
            return new WP_Error( 'klevai_dato', sprintf( /* translators: %s: field name. */ __( 'Missing required field: %s.', 'klevai-conector' ), $campo ), array( 'status' => 400 ) );
        }

        if ( is_string( $valor ) ) {
            $valor = wp_unslash( $valor );
        }

        switch ( $tipo ) {
            case 'texto':
                $max = isset( $reglas['max'] ) ? absint( $reglas['max'] ) : 300;
                $valor = sanitize_text_field( $valor );
                if ( function_exists( 'mb_substr' ) ) {
                    $valor = mb_substr( $valor, 0, $max );
                } else {
                    $valor = substr( $valor, 0, $max );
                }
                break;
            case 'texto_largo':
                $max = isset( $reglas['max'] ) ? absint( $reglas['max'] ) : 2000;
                $valor = sanitize_textarea_field( $valor );
                if ( function_exists( 'mb_substr' ) ) {
                    $valor = mb_substr( $valor, 0, $max );
                } else {
                    $valor = substr( $valor, 0, $max );
                }
                break;
            case 'url':
                $valor = is_string( $valor ) ? esc_url_raw( $valor ) : '';
                if ( '' === $valor || ! preg_match( '#^https?://#i', $valor ) ) {
                    return new WP_Error( 'klevai_dato', __( 'A valid URL is required.', 'klevai-conector' ), array( 'status' => 400 ) );
                }
                break;
            case 'entero':
                $valor = absint( $valor );
                break;
            case 'booleano':
                $valor = rest_sanitize_boolean( $valor );
                break;
            case 'lista':
                $valores = isset( $reglas['valores'] ) && is_array( $reglas['valores'] ) ? $reglas['valores'] : array();
                if ( ! in_array( $valor, $valores, true ) ) {
                    return new WP_Error( 'klevai_dato', __( 'Invalid list value.', 'klevai-conector' ), array( 'status' => 400 ) );
                }
                break;
            case 'codigo':
                // CSS, JS or HTML exactly as written (fragmentos, 59-fragmentos.php). Never PHP.
                $max = isset( $reglas['max'] ) ? absint( $reglas['max'] ) : 20000;
                if ( ! is_string( $valor ) || strlen( $valor ) > $max || preg_match( '/<\?(php|=)?/i', $valor ) ) {
                    return new WP_Error( 'klevai_dato', __( 'The code is too long or contains PHP.', 'klevai-conector' ), array( 'status' => 400 ) );
                }
                break;
            case 'json':
                $valor = klevai_limpiar_json( $valor );
                if ( is_wp_error( $valor ) ) {
                    return $valor;
                }
                break;
            case 'lista_valores':
                // Lista simple de textos, URLs o números (sin objetos), como mucho «max» elementos.
                $max = isset( $reglas['max'] ) ? absint( $reglas['max'] ) : 100;
                if ( ! is_array( $valor ) || count( $valor ) > $max ) {
                    /* translators: %1$s: field, %2$d: maximum */
                    return new WP_Error( 'klevai_dato', sprintf( __( 'The field %1$s must be a list of at most %2$d values.', 'klevai-conector' ), $campo, $max ), array( 'status' => 400 ) );
                }
                $lista = array();
                foreach ( $valor as $uno ) {
                    if ( is_int( $uno ) || is_string( $uno ) ) {
                        $lista[] = sanitize_text_field( wp_unslash( (string) $uno ) );
                    }
                }
                $valor = array_values( array_filter( $lista, 'strlen' ) );
                break;
            case 'lista_objetos':
                $valor = klevai_limpiar_lista_objetos( $valor, isset( $reglas['max'] ) ? absint( $reglas['max'] ) : 100 );
                if ( is_wp_error( $valor ) ) {
                    return $valor;
                }
                break;
            case 'html':
                // 'videos' => true (blog posts): YouTube and Vimeo players are kept, rebuilt as a safe iframe.
                $videos = ! empty( $reglas['videos'] );
                $valor  = is_string( $valor ) ? wp_kses( $valor, $videos ? klevai_html_permitido_videos() : klevai_html_permitido() ) : '';
                if ( $videos ) {
                    $valor = klevai_html_videos( $valor );
                }
                if ( '' === $valor || strlen( $valor ) > 300000 ) {
                    return new WP_Error( 'klevai_dato', __( 'HTML is invalid or too large.', 'klevai-conector' ), array( 'status' => 400 ) );
                }
                $valor = preg_replace_callback( '#<form\b[^>]*>#is', function ( $coincidencias ) {
                    $formulario = $coincidencias[0];
                    if ( preg_match( '#\saction\s*=\s*["\']([^"\']+)["\']#i', $formulario, $accion ) ) {
                        if ( ! preg_match( '#^https://[^/]+\.klevai\.site/enviar$#i', $accion[1] ) ) {
                            $formulario = preg_replace( '#\saction\s*=\s*["\'][^"\']*["\']#i', '', $formulario );
                        }
                    }
                    return $formulario;
                }, $valor );
                break;
            default:
                return new WP_Error( 'klevai_dato', __( 'Unknown field type.', 'klevai-conector' ), array( 'status' => 400 ) );
        }

        $limpios[ $campo ] = $valor;
    }

    return $limpios;
}

/**
 * Aplica una acción y la guarda en el registro.
 */
function klevai_aplicar_accion( $nombre, $datos, $previa = false ) {
    $acciones = klevai_acciones_registradas();

    if ( ! is_string( $nombre ) || ! isset( $acciones[ $nombre ] ) ) {
        return new WP_Error( 'klevai_accion', __( 'Unknown action.', 'klevai-conector' ), array( 'status' => 400 ) );
    }

    $def       = $acciones[ $nombre ];
    $validados = klevai_validar_datos( $def, $datos );

    if ( is_wp_error( $validados ) ) {
        return $validados;
    }

    if ( $previa ) {
        return klevai_previsualizar_accion( $nombre, $def, $validados );
    }

    if ( ! isset( $def['aplicar'] ) || ! is_callable( $def['aplicar'] ) ) {
        return new WP_Error( 'klevai_accion', __( 'Action is not available.', 'klevai-conector' ), array( 'status' => 400 ) );
    }

    $resultado = call_user_func( $def['aplicar'], $validados );

    if ( is_wp_error( $resultado ) ) {
        return $resultado;
    }

    // Nada que cambiar: no se apunta en el registro ni se vacía la caché.
    if ( is_array( $resultado ) && ! empty( $resultado['sin_cambios'] ) ) {
        return array(
            'ok'          => true,
            'sin_cambios' => true,
            'resumen'     => isset( $resultado['resumen'] ) ? sanitize_text_field( (string) $resultado['resumen'] ) : __( 'Nothing to change.', 'klevai-conector' ),
        );
    }

    if ( ! is_array( $resultado ) || ! isset( $resultado['resumen'] ) ) {
        return new WP_Error( 'klevai_accion', __( 'Invalid action result.', 'klevai-conector' ), array( 'status' => 500 ) );
    }

    $resumen = sanitize_text_field( wp_unslash( (string) $resultado['resumen'] ) );
    $objeto  = isset( $resultado['objeto'] ) ? sanitize_text_field( wp_unslash( (string) $resultado['objeto'] ) ) : 'sitio';
    $antes   = isset( $resultado['antes'] ) && is_array( $resultado['antes'] ) ? $resultado['antes'] : array();
    $despues = isset( $resultado['despues'] ) && is_array( $resultado['despues'] ) ? $resultado['despues'] : array();

    // The text of a post can be long and the log keeps 200 entries in one option: only its size is kept.
    $para_registro = $validados;
    // Claves y tokens nunca van al registro.
    foreach ( isset( $def['secretos'] ) && is_array( $def['secretos'] ) ? $def['secretos'] : array() as $secreto ) {
        if ( isset( $para_registro[ $secreto ] ) ) {
            $para_registro[ $secreto ] = '***';
        }
    }
    if ( 0 === strpos( $nombre, 'entrada.' ) && isset( $para_registro['html'] ) ) {
        $para_registro['html'] = strlen( (string) $para_registro['html'] ) . ' bytes';
    }

    $registro_id = klevai_registro_guardar( $nombre, $objeto, $resumen, $para_registro, $antes, false, $despues );
    if ( ! $registro_id ) {
        // Se ha escrito en la web pero no en el registro: se dice, para que nadie crea que se puede deshacer.
        return new WP_Error( 'klevai_registro', __( 'The change was made but could not be saved in the log, so it cannot be undone from klevAI.', 'klevai-conector' ), array( 'status' => 500 ) );
    }

    // La caché se vacía solo de la página tocada: si la acción llegó por URL, se le pasa el id resuelto.
    $para_cache = $validados;
    if ( empty( $para_cache['post_id'] ) && preg_match( '/^post:(\d+)$/', $objeto, $m ) ) {
        $para_cache['post_id'] = (int) $m[1];
    }
    do_action( 'klevai_accion_aplicada', $nombre, $para_cache );

    $respuesta = array(
        'ok'          => true,
        'registro_id' => $registro_id,
        'resumen'     => $resumen,
    );

    // Las acciones que crean algo (una entrada, por ejemplo) devuelven su id y su enlace para que el panel pueda seguir trabajando con él.
    if ( isset( $resultado['id'] ) ) {
        $respuesta['id'] = absint( $resultado['id'] );
    }
    if ( isset( $resultado['enlace'] ) && is_string( $resultado['enlace'] ) ) {
        $respuesta['enlace'] = esc_url_raw( $resultado['enlace'] );
    }
    if ( isset( $resultado['extra'] ) && is_array( $resultado['extra'] ) ) {
        $respuesta['extra'] = $resultado['extra'];
    }

    return $respuesta;
}

/**
 * Deshace una acción registrada.
 */
function klevai_deshacer( $id ) {
    $id      = absint( $id );
    $entrada = klevai_registro_buscar( $id );

    if ( null === $entrada ) {
        return new WP_Error( 'klevai_registro', __( 'Log entry not found.', 'klevai-conector' ), array( 'status' => 404 ) );
    }

    if ( ! empty( $entrada['deshecho'] ) ) {
        return new WP_Error( 'klevai_registro', __( 'Action has already been undone.', 'klevai-conector' ), array( 'status' => 409 ) );
    }

    $acciones = klevai_acciones_registradas();
    $nombre   = isset( $entrada['accion'] ) ? $entrada['accion'] : '';

    if ( '' === $nombre || ! isset( $acciones[ $nombre ] ) || ! isset( $acciones[ $nombre ]['deshacer'] ) || ! is_callable( $acciones[ $nombre ]['deshacer'] ) ) {
        return new WP_Error( 'klevai_accion', __( 'Action cannot be undone.', 'klevai-conector' ), array( 'status' => 400 ) );
    }

    $datos = isset( $entrada['datos'] ) && is_array( $entrada['datos'] ) ? $entrada['datos'] : array();
    $antes = isset( $entrada['antes'] ) && is_array( $entrada['antes'] ) ? $entrada['antes'] : array();

    $despues = isset( $entrada['despues'] ) && is_array( $entrada['despues'] ) ? $entrada['despues'] : array();

    $resultado = call_user_func( $acciones[ $nombre ]['deshacer'], $antes, $datos, $despues );

    if ( is_wp_error( $resultado ) ) {
        return $resultado;
    }

    if ( true !== $resultado ) {
        return new WP_Error( 'klevai_accion', __( 'Could not undo the action.', 'klevai-conector' ), array( 'status' => 500 ) );
    }

    klevai_registro_marcar_deshecho( $id );

    do_action( 'klevai_accion_aplicada', $nombre, $datos );

    $objeto  = isset( $entrada['objeto'] ) ? $entrada['objeto'] : 'sitio';
    $resumen = sanitize_text_field( wp_unslash( (string) $entrada['resumen'] ) );
    $nueva_id = klevai_registro_guardar( 'deshacer', $objeto, __( 'Undone: ', 'klevai-conector' ) . $resumen, array(), array() );

    return array(
        'ok'          => true,
        'registro_id' => $nueva_id,
        'resumen'     => __( 'Undone: ', 'klevai-conector' ) . $resumen,
    );
}

/**
 * Detecta el plugin SEO activo.
 */
function klevai_plugin_seo() {
    if ( defined( 'WPSEO_VERSION' ) ) {
        return 'yoast';
    }
    if ( defined( 'RANK_MATH_VERSION' ) ) {
        return 'rankmath';
    }
    if ( defined( 'AIOSEO_VERSION' ) ) {
        return 'aioseo';
    }
    if ( defined( 'SEOPRESS_VERSION' ) ) {
        return 'seopress';
    }

    return '';
}

/**
 * Tipos de contenido editables por klevAI.
 */
function klevai_tipos_editables() {
    return apply_filters( 'klevai_tipos_editables', array( 'post', 'page' ) );
}

/**
 * Valida que existe un post o page publicado o en borrador.
 */
function klevai_post_valido( $post_id ) {
    $post_id = absint( $post_id );
    $post    = get_post( $post_id );

    if ( ! $post instanceof WP_Post ) {
        return new WP_Error( 'klevai_post', __( 'Post not found.', 'klevai-conector' ), array( 'status' => 404 ) );
    }

    if ( ! in_array( $post->post_type, klevai_tipos_editables(), true ) ) {
        return new WP_Error( 'klevai_post', __( 'Invalid post type.', 'klevai-conector' ), array( 'status' => 404 ) );
    }

    if ( ! in_array( $post->post_status, array( 'publish', 'draft', 'future', 'pending' ), true ) ) {
        return new WP_Error( 'klevai_post', __( 'Post is not editable.', 'klevai-conector' ), array( 'status' => 404 ) );
    }

    return $post;
}

/**
 * Rechaza las páginas hechas con Elementor: su texto vive en _elementor_data y
 * cambiar post_content no se vería. Devuelve null si el contenido se puede tocar.
 *
 * @param int $post_id Id del contenido.
 * @return WP_Error|null Error de código estable «elementor», o null.
 */
function klevai_rechazar_si_elementor( $post_id ) {
    if ( 'builder' === get_post_meta( absint( $post_id ), '_elementor_edit_mode', true ) ) {
        return new WP_Error( 'elementor', __( 'The page is built with Elementor: klevAI cannot change its text.', 'klevai-conector' ), array( 'status' => 400 ) );
    }

    return null;
}

/**
 * Devuelve una foto de metas de post y la restaura.
 */
function klevai_meta_foto( $post_id, $claves ) {
    $post_id = absint( $post_id );
    $foto    = array();

    if ( ! is_array( $claves ) ) {
        $claves = array();
    }

    foreach ( $claves as $clave ) {
        $valores = get_post_meta( $post_id, $clave, false );
        $foto[ $clave ] = ( is_array( $valores ) && count( $valores ) > 0 ) ? $valores[0] : null;
    }

    return $foto;
}

function klevai_meta_restaurar( $post_id, $foto ) {
    $post_id = absint( $post_id );

    if ( ! is_array( $foto ) ) {
        return false;
    }

    foreach ( $foto as $clave => $valor ) {
        if ( null === $valor ) {
            delete_post_meta( $post_id, $clave );
        } else {
            update_post_meta( $post_id, $clave, $valor );
        }
    }

    return true;
}

/**
 * Devuelve una foto de option y la restaura.
 */
function klevai_opcion_foto( $nombre ) {
    return get_option( $nombre, null );
}

function klevai_opcion_restaurar( $nombre, $valor ) {
    if ( null === $valor ) {
        delete_option( $nombre );
    } else {
        update_option( $nombre, $valor, false );
    }

    return true;
}

/**
 * Permiso único de las rutas REST de klevAI.
 */
function klevai_puede_gestionar() {
    return (bool) current_user_can( 'manage_options' );
}

/**
 * Callbacks REST.
 */
function klevai_rest_estado() {
    return apply_filters( 'klevai_estado', array(
        'ok'        => true,
        'version'   => KLEVAI_VERSION,
        'wordpress' => get_bloginfo( 'version' ),
        'php'       => PHP_VERSION,
        'seo'       => klevai_plugin_seo(),
        'acciones'  => array_keys( klevai_acciones_registradas() ),
        'idioma'    => get_locale(),
    ) );
}

function klevai_rest_accion( $request ) {
    $nombre = $request->get_param( 'accion' );
    $datos  = $request->get_param( 'datos' );

    if ( ! is_array( $datos ) ) {
        $datos = array();
    }

    return klevai_aplicar_accion( $nombre, $datos, klevai_es_previa( $request->get_param( 'previa' ) ) );
}

function klevai_rest_registro( $request = null ) {
    if ( ! $request ) {
        return klevai_registro_listar( 50 );
    }
    $limite = $request->get_param( 'limite' );

    return klevai_registro_listar(
        $limite ? absint( $limite ) : 50,
        sanitize_text_field( (string) $request->get_param( 'tanda' ) ),
        absint( $request->get_param( 'desde_id' ) )
    );
}

function klevai_rest_deshacer( $request ) {
    $tanda = sanitize_text_field( (string) $request->get_param( 'tanda' ) );
    if ( '' !== $tanda ) {
        return klevai_deshacer_tanda( $tanda );
    }

    $id = absint( $request->get_param( 'id' ) );
    if ( ! $id ) {
        return new WP_Error( 'klevai_registro', __( 'Say which change to undo (id) or which batch (tanda).', 'klevai-conector' ), array( 'status' => 400 ) );
    }

    return klevai_deshacer( $id );
}

function klevai_rest_conexion_guardar( $request ) {
    $cuenta = sanitize_text_field( wp_unslash( (string) $request->get_param( 'cuenta' ) ) );

    if ( '' === $cuenta || strlen( $cuenta ) > 120 ) {
        return new WP_Error( 'klevai_conexion', __( 'A valid account is required.', 'klevai-conector' ), array( 'status' => 400 ) );
    }

    $usuario = wp_get_current_user();
    $login   = isset( $usuario->user_login ) ? (string) $usuario->user_login : '';

    update_option(
        'klevai_conexion',
        array(
            'cuenta'  => $cuenta,
            'fecha'   => gmdate( 'c' ),
            'usuario' => $login,
        ),
        false
    );

    return array( 'ok' => true );
}

function klevai_rest_conexion_borrar() {
    delete_option( 'klevai_conexion' );

    return array( 'ok' => true );
}

/**
 * Registra las rutas REST del núcleo.
 */
add_action( 'rest_api_init', 'klevai_registrar_rest_nucleo' );
function klevai_registrar_rest_nucleo() {
    register_rest_route( 'klevai/v1', '/estado', array(
        'methods'             => 'GET',
        'callback'            => 'klevai_rest_estado',
        'permission_callback' => 'klevai_puede_gestionar',
    ) );

    register_rest_route( 'klevai/v1', '/accion', array(
        'methods'             => 'POST',
        'callback'            => 'klevai_rest_accion',
        'permission_callback' => 'klevai_puede_gestionar',
        'args'                => array(
            'accion' => array(
                'type'              => 'string',
                'required'          => true,
                'sanitize_callback' => 'sanitize_text_field',
            ),
            'datos' => array(
                'default' => array(),
            ),
            'previa' => array(
                'default' => false,
            ),
        ),
    ) );

    register_rest_route( 'klevai/v1', '/registro', array(
        'methods'             => 'GET',
        'callback'            => 'klevai_rest_registro',
        'permission_callback' => 'klevai_puede_gestionar',
    ) );

    register_rest_route( 'klevai/v1', '/deshacer', array(
        'methods'             => 'POST',
        'callback'            => 'klevai_rest_deshacer',
        'permission_callback' => 'klevai_puede_gestionar',
        'args'                => array(
            'id' => array(
                'type'              => 'integer',
                'default'           => 0,
                'sanitize_callback' => 'absint',
            ),
            'tanda' => array(
                'type'              => 'string',
                'default'           => '',
                'sanitize_callback' => 'sanitize_text_field',
            ),
        ),
    ) );

    register_rest_route( 'klevai/v1', '/conexion', array(
        array(
            'methods'             => 'POST',
            'callback'            => 'klevai_rest_conexion_guardar',
            'permission_callback' => 'klevai_puede_gestionar',
            'args'                => array(
                'cuenta' => array(
                    'type'              => 'string',
                    'required'          => true,
                    'sanitize_callback' => 'sanitize_text_field',
                ),
            ),
        ),
        array(
            'methods'             => 'DELETE',
            'callback'            => 'klevai_rest_conexion_borrar',
            'permission_callback' => 'klevai_puede_gestionar',
        ),
    ) );
}
