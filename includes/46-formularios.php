<?php
/**
 * Form contacts collection.
 *
 * @package klevai-conector
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

function klevai_formularios_registrar_tipo() {
    register_post_type(
        'klevai_contacto',
        array(
            'labels' => array(
                'name'          => __( 'Form contacts', 'klevai-conector' ),
                'singular_name' => __( 'Form contact', 'klevai-conector' ),
            ),
            'public'              => false,
            'show_ui'             => false,
            'show_in_menu'        => false,
            'show_in_admin_bar'   => false,
            'show_in_nav_menus'   => false,
            'show_in_rest'        => false,
            'exclude_from_search' => true,
            'has_archive'         => false,
            'rewrite'             => false,
            'supports'            => false,
        )
    );
}
add_action( 'init', 'klevai_formularios_registrar_tipo' );

function klevai_formularios_es_clave_prohibida( $clave ) {
    $clave_texto = strtolower( (string) $clave );
    $prohibidos  = array(
        'password',
        'pass',
        'pwd',
        'contraseña',
        'clave',
        'credit',
        'card',
        'cvv',
        'cvc',
        'cvc2',
        'tarjeta',
        'iban',
        'account_number',
        'billing',
        'card_number',
        'cardnum',
        'file',
        'adjunto',
        'archivo',
        'upload',
    );

    foreach ( $prohibidos as $prohibido ) {
        if ( false !== strpos( $clave_texto, $prohibido ) ) {
            return true;
        }
    }

    return false;
}

function klevai_formularios_recortar( $texto ) {
    if ( function_exists( 'mb_strlen' ) && function_exists( 'mb_substr' ) ) {
        if ( mb_strlen( $texto ) > 2000 ) {
            return mb_substr( $texto, 0, 2000 );
        }
        return $texto;
    }

    if ( strlen( $texto ) > 2000 ) {
        return substr( $texto, 0, 2000 );
    }

    return $texto;
}

function klevai_formularios_sanear_campos( $campos ) {
    if ( ! is_array( $campos ) ) {
        return array();
    }

    $salida = array();

    foreach ( $campos as $clave => $valor ) {
        if ( is_string( $clave ) && 0 === strpos( $clave, '_' ) ) {
            continue;
        }

        if ( ! is_scalar( $valor ) ) {
            continue;
        }

        if ( count( $salida ) >= 40 ) {
            break;
        }

        if ( klevai_formularios_es_clave_prohibida( $clave ) ) {
            continue;
        }

        $texto = (string) $valor;
        $texto = klevai_formularios_recortar( $texto );

        $clave_texto = strtolower( (string) $clave );
        if ( preg_match( '/mail|correo|email/i', $clave_texto ) ) {
            $valor_saneado = sanitize_email( $texto );
            if ( empty( $valor_saneado ) ) {
                $valor_saneado = sanitize_text_field( $texto );
            }
        } else {
            $valor_saneado = sanitize_text_field( $texto );
        }

        $clave_segura            = is_numeric( $clave ) ? (string) $clave : sanitize_text_field( (string) $clave );
        $salida[ $clave_segura ] = $valor_saneado;
    }

    return $salida;
}

function klevai_formularios_extraer_utm( $url ) {
    $utm = array();

    if ( ! $url ) {
        return $utm;
    }

    $partes = wp_parse_url( $url );
    if ( empty( $partes['query'] ) ) {
        return $utm;
    }

    wp_parse_str( $partes['query'], $parametros );

    foreach ( $parametros as $clave => $valor ) {
        $clave_texto = strtolower( (string) $clave );
        if ( 0 === strpos( $clave_texto, 'utm_' ) || 'gclid' === $clave_texto || 'fbclid' === $clave_texto ) {
            $utm[ sanitize_text_field( (string) $clave ) ] = sanitize_text_field( (string) $valor );
        }
    }

    return $utm;
}

function klevai_formularios_patrones_campo() {
    return array(
        'nombre'   => array( 'name', 'nombre', 'full_name', 'fullname', 'first_name', 'firstname', 'last_name', 'lastname' ),
        'telefono' => array( 'phone', 'tel', 'telefono', 'telephone', 'mobile', 'celular', 'movil' ),
        'email'    => array( 'mail', 'correo', 'email', 'e-mail', 'correo_electronico' ),
        'mensaje'  => array( 'message', 'mensaje', 'comentario', 'comment', 'consulta', 'nota' ),
    );
}

function klevai_formularios_aplanar_valor( $valor ) {
    if ( is_array( $valor ) ) {
        $partes = array();
        foreach ( $valor as $v ) {
            $partes[] = klevai_formularios_aplanar_valor( $v );
        }
        return trim( implode( ' ', $partes ) );
    }

    return (string) $valor;
}

function klevai_formularios_clave_segura( $nombre, $tipo = '' ) {
    $clave = trim( (string) $nombre );
    if ( '' === $clave ) {
        $clave = trim( (string) $tipo );
    }
    if ( '' === $clave ) {
        return '';
    }

    $tipo_texto = strtolower( (string) $tipo );
    $clave_min  = strtolower( $clave );

    if ( false !== strpos( $tipo_texto, 'email' ) || false !== strpos( $tipo_texto, 'mail' ) ) {
        if ( false === strpos( $clave_min, 'email' ) &&
             false === strpos( $clave_min, 'mail' ) &&
             false === strpos( $clave_min, 'correo' ) ) {
            return 'email';
        }
    }

    if ( false !== strpos( $tipo_texto, 'tel' ) || false !== strpos( $tipo_texto, 'phone' ) ) {
        if ( false === strpos( $clave_min, 'tel' ) &&
             false === strpos( $clave_min, 'phone' ) &&
             false === strpos( $clave_min, 'telefono' ) &&
             false === strpos( $clave_min, 'movil' ) &&
             false === strpos( $clave_min, 'móvil' ) ) {
            return 'telefono';
        }
    }

    return $clave;
}

function klevai_formularios_campos_wpforms( $fields ) {
    $campos = array();

    if ( ! is_array( $fields ) ) {
        return $campos;
    }

    foreach ( $fields as $campo ) {
        if ( ! is_array( $campo ) ) {
            continue;
        }

        $nombre = isset( $campo['name'] ) ? $campo['name'] : '';
        $valor  = isset( $campo['value'] ) ? $campo['value'] : '';
        $tipo   = isset( $campo['type'] ) ? (string) $campo['type'] : '';

        $clave = klevai_formularios_clave_segura( $nombre, $tipo );
        if ( '' === $clave ) {
            $clave = 'campo_' . ( count( $campos ) + 1 );
        }

        $campos[ $clave ] = klevai_formularios_aplanar_valor( $valor );
    }

    return $campos;
}

function klevai_formularios_campos_gform( $entry, $form ) {
    $campos = array();

    if ( ! is_array( $entry ) ) {
        return $campos;
    }

    $campos_form = isset( $form['fields'] ) && is_array( $form['fields'] ) ? $form['fields'] : array();

    foreach ( $campos_form as $campo ) {
        if ( ! is_object( $campo ) ) {
            continue;
        }

        $id    = isset( $campo->id ) ? (string) $campo->id : '';
        $label = isset( $campo->label ) ? $campo->label : '';
        $tipo  = isset( $campo->type ) ? $campo->type : '';
        $valor = '';

        if ( isset( $campo->inputs ) && is_array( $campo->inputs ) ) {
            $partes = array();
            foreach ( $campo->inputs as $input ) {
                $input_id = isset( $input['id'] ) ? (string) $input['id'] : '';
                if ( '' === $input_id ) {
                    continue;
                }

                $parte = function_exists( 'rgar' )
                    ? rgar( $entry, $input_id )
                    : ( isset( $entry[ $input_id ] ) ? $entry[ $input_id ] : '' );

                $partes[] = klevai_formularios_aplanar_valor( $parte );
            }
            $valor = trim( implode( ' ', $partes ) );
        } elseif ( '' !== $id ) {
            $parte = function_exists( 'rgar' )
                ? rgar( $entry, $id )
                : ( isset( $entry[ $id ] ) ? $entry[ $id ] : '' );

            $valor = klevai_formularios_aplanar_valor( $parte );
        }

        $clave = klevai_formularios_clave_segura( $label, $tipo );
        if ( '' === $clave ) {
            $clave = 'campo_' . $id;
        }

        $campos[ $clave ] = $valor;
    }

    return $campos;
}

function klevai_formularios_campos_elementor( $record ) {
    $campos = array();

    if ( ! is_object( $record ) || ! method_exists( $record, 'get' ) ) {
        return $campos;
    }

    $fields = $record->get( 'fields' );
    if ( ! is_array( $fields ) ) {
        return $campos;
    }

    foreach ( $fields as $id => $field ) {
        if ( is_array( $field ) && isset( $field['value'] ) ) {
            $titulo = isset( $field['title'] ) ? $field['title'] : ( isset( $field['label'] ) ? $field['label'] : '' );
            if ( '' === $titulo ) {
                $titulo = $id;
            }

            $tipo  = isset( $field['type'] ) ? (string) $field['type'] : '';
            $clave = klevai_formularios_clave_segura( $titulo, $tipo );
            if ( '' === $clave ) {
                $clave = 'campo_' . $id;
            }

            $campos[ $clave ] = klevai_formularios_aplanar_valor( $field['value'] );
        } elseif ( is_scalar( $field ) ) {
            $titulo = is_numeric( $id ) ? 'campo_' . $id : $id;
            $clave  = klevai_formularios_clave_segura( $titulo, '' );
            $campos[ $clave ] = klevai_formularios_aplanar_valor( $field );
        }
    }

    return $campos;
}

function klevai_formularios_campos_fluentform( $form_data ) {
    $campos = array();

    if ( ! is_array( $form_data ) ) {
        return $campos;
    }

    foreach ( $form_data as $clave => $valor ) {
        if ( ! is_string( $clave ) || '' === $clave ) {
            continue;
        }

        $clave_segura = klevai_formularios_clave_segura( $clave, '' );
        $campos[ $clave_segura ] = klevai_formularios_aplanar_valor( $valor );
    }

    return $campos;
}

function klevai_formularios_buscar_campo( $campos, $patrones ) {
    foreach ( $campos as $clave => $valor ) {
        $clave_texto = strtolower( (string) $clave );

        foreach ( $patrones as $patron ) {
            if ( false !== strpos( $clave_texto, $patron ) ) {
                return is_string( $valor ) ? $valor : '';
            }
        }
    }

    return '';
}

function klevai_formularios_es_campo_principal( $clave, $patrones ) {
    $clave_texto = strtolower( (string) $clave );

    foreach ( $patrones as $patron ) {
        if ( false !== strpos( $clave_texto, $patron ) ) {
            return true;
        }
    }

    return false;
}

function klevai_formularios_enviar_webhook( $formulario, $pagina, $campos ) {
    $webhook = get_option( 'klevai_formularios_webhook' );

    if ( ! is_string( $webhook ) || '' === $webhook ) {
        return;
    }

    $patrones = klevai_formularios_patrones_campo();
    $nombre   = klevai_formularios_buscar_campo( $campos, $patrones['nombre'] );
    $telefono = klevai_formularios_buscar_campo( $campos, $patrones['telefono'] );
    $email    = klevai_formularios_buscar_campo( $campos, $patrones['email'] );
    $mensaje  = klevai_formularios_buscar_campo( $campos, $patrones['mensaje'] );

    $patrones_principales = array_merge(
        $patrones['nombre'],
        $patrones['telefono'],
        $patrones['email'],
        $patrones['mensaje']
    );

    $extras = array();

    foreach ( $campos as $clave => $valor ) {
        if ( count( $extras ) >= 15 ) {
            break;
        }

        if ( klevai_formularios_es_campo_principal( $clave, $patrones_principales ) ) {
            continue;
        }

        $extras[ sanitize_text_field( (string) $clave ) ] = is_string( $valor ) ? $valor : '';
    }

    $cuerpo = array(
        'nombre'     => $nombre,
        'telefono'   => $telefono,
        'email'      => $email,
        'mensaje'    => $mensaje,
        'origen'     => 'wordpress',
        'formulario' => sanitize_text_field( $formulario ),
        'pagina'     => $pagina,
    );

    if ( ! empty( $extras ) ) {
        $cuerpo = array_merge( $cuerpo, $extras );
    }

    wp_remote_post(
        $webhook,
        array(
            'timeout'  => 5,
            'blocking' => false,
            'headers'  => array( 'content-type' => 'application/json' ),
            'body'     => wp_json_encode( $cuerpo ),
        )
    );
}

function klevai_formularios_guardar( $formulario, $origen, $campos_raw ) {
    if ( '1' !== get_option( 'klevai_formularios' ) ) {
        return;
    }

    $pagina      = wp_get_referer();
    $pagina_seg  = $pagina ? esc_url_raw( $pagina ) : '';
    $utm         = klevai_formularios_extraer_utm( $pagina );
    $campos      = klevai_formularios_sanear_campos( $campos_raw );

    $post_id = wp_insert_post(
        array(
            'post_type'    => 'klevai_contacto',
            'post_status'  => 'private',
            'post_title'   => sanitize_text_field( $formulario ),
            'post_content' => wp_json_encode( $campos ),
        )
    );

    if ( ! $post_id || is_wp_error( $post_id ) ) {
        return;
    }

    update_post_meta( $post_id, '_klevai_origen', sanitize_key( $origen ) );
    update_post_meta( $post_id, '_klevai_pagina', $pagina_seg );

    if ( ! empty( $utm ) ) {
        update_post_meta( $post_id, '_klevai_utm', wp_json_encode( $utm ) );
    }

    klevai_formularios_enviar_webhook( $formulario, $pagina_seg, $campos );
}

// Contact Form 7
function klevai_formularios_cf7( $contact_form ) {
    if ( '1' !== get_option( 'klevai_formularios' ) ) {
        return;
    }

    $submission = WPCF7_Submission::get_instance();
    if ( ! $submission ) {
        return;
    }

    $formulario = $contact_form->title();
    $campos     = $submission->get_posted_data();

    klevai_formularios_guardar( $formulario, 'cf7', $campos );
}
add_action( 'wpcf7_mail_sent', 'klevai_formularios_cf7', 10, 1 );

// WPForms
function klevai_formularios_wpforms( $fields, $entry, $form_data, $entry_id ) {
    if ( '1' !== get_option( 'klevai_formularios' ) ) {
        return;
    }

    $formulario = isset( $form_data['settings']['form_title'] )
        ? $form_data['settings']['form_title']
        : __( 'WPForms form', 'klevai-conector' );

    $campos = klevai_formularios_campos_wpforms( $fields );

    klevai_formularios_guardar( $formulario, 'wpforms', $campos );
}
add_action( 'wpforms_process_complete', 'klevai_formularios_wpforms', 10, 4 );

// Gravity Forms
function klevai_formularios_gform( $entry, $form ) {
    if ( '1' !== get_option( 'klevai_formularios' ) ) {
        return;
    }

    $formulario = isset( $form['title'] )
        ? $form['title']
        : __( 'Gravity Forms form', 'klevai-conector' );

    $campos = klevai_formularios_campos_gform( $entry, $form );

    klevai_formularios_guardar( $formulario, 'gform', $campos );
}
add_action( 'gform_after_submission', 'klevai_formularios_gform', 10, 2 );

// Elementor Pro
function klevai_formularios_elementor( $record, $handler ) {
    if ( '1' !== get_option( 'klevai_formularios' ) ) {
        return;
    }

    $campos_result = klevai_formularios_campos_elementor( $record );

    klevai_formularios_guardar(
        __( 'Elementor Pro form', 'klevai-conector' ),
        'elementor',
        $campos_result
    );
}
add_action( 'elementor_pro/forms/new_record', 'klevai_formularios_elementor', 10, 2 );

// Fluent Forms
function klevai_formularios_fluentform( $entry_id, $form_data, $form ) {
    if ( '1' !== get_option( 'klevai_formularios' ) ) {
        return;
    }

    if ( is_object( $form ) && isset( $form->title ) ) {
        $formulario = $form->title;
    } elseif ( is_array( $form_data ) && isset( $form_data['form_title'] ) ) {
        $formulario = $form_data['form_title'];
    } else {
        $formulario = __( 'Fluent Forms form', 'klevai-conector' );
    }

    $campos = klevai_formularios_campos_fluentform( $form_data );

    klevai_formularios_guardar( $formulario, 'fluentform', $campos );
}
add_action( 'fluentform/submission_inserted', 'klevai_formularios_fluentform', 10, 3 );

// Ninja Forms
function klevai_formularios_ninja( $form_data ) {
    if ( '1' !== get_option( 'klevai_formularios' ) ) {
        return;
    }

    $campos = array();

    if ( isset( $form_data['fields'] ) && is_array( $form_data['fields'] ) ) {
        foreach ( $form_data['fields'] as $field ) {
            if ( is_array( $field ) && isset( $field['key'], $field['value'] ) ) {
                $campos[ $field['key'] ] = $field['value'];
            }
        }
    }

    $formulario = isset( $form_data['settings']['title'] )
        ? $form_data['settings']['title']
        : __( 'Ninja Forms form', 'klevai-conector' );

    klevai_formularios_guardar( $formulario, 'ninja', $campos );
}
add_action( 'ninja_forms_after_submission', 'klevai_formularios_ninja', 10, 1 );

function klevai_formularios_programar_limpieza() {
    if ( ! wp_next_scheduled( 'klevai_contactos_limpiar' ) ) {
        wp_schedule_event( time() + DAY_IN_SECONDS, 'daily', 'klevai_contactos_limpiar' );
    }
}

function klevai_formularios_cancelar_limpieza() {
    wp_clear_scheduled_hook( 'klevai_contactos_limpiar' );
}

function klevai_formularios_limpiar() {
    if ( '1' !== get_option( 'klevai_formularios' ) ) {
        return;
    }

    $limite = time() - ( 30 * DAY_IN_SECONDS );

    $ids = get_posts(
        array(
            'post_type'   => 'klevai_contacto',
            'post_status' => 'private',
            'numberposts' => -1,
            'fields'      => 'ids',
            'date_query'  => array(
                array(
                    'before'    => gmdate( 'Y-m-d H:i:s', $limite ),
                    'inclusive' => false,
                ),
            ),
        )
    );

    foreach ( $ids as $id ) {
        wp_delete_post( $id, true );
    }
}
add_action( 'klevai_contactos_limpiar', 'klevai_formularios_limpiar' );

function klevai_formularios_estado( $estado ) {
    $detectados = array();

    if ( defined( 'WPCF7_VERSION' ) || class_exists( 'WPCF7_ContactForm' ) ) {
        $detectados[] = 'cf7';
    }

    if ( defined( 'WPFORMS_VERSION' ) || class_exists( 'WPForms_Lite' ) || class_exists( 'WPForms' ) ) {
        $detectados[] = 'wpforms';
    }

    if ( class_exists( 'GFForms' ) ) {
        $detectados[] = 'gform';
    }

    if ( defined( 'ELEMENTOR_PRO_VERSION' ) || class_exists( '\ElementorPro\Plugin' ) ) {
        $detectados[] = 'elementor';
    }

    if ( defined( 'FLUENTFORM_VERSION' ) || defined( 'FLUENTFORM_PLUGIN_VERSION' ) || class_exists( '\FluentForm\App\Modules\Form\Form' ) ) {
        $detectados[] = 'fluentform';
    }

    if ( defined( 'NF_VERSION' ) || class_exists( 'Ninja_Forms' ) ) {
        $detectados[] = 'ninja';
    }

    sort( $detectados );

    $estado['formularios'] = array(
        'activo'  => '1' === get_option( 'klevai_formularios' ),
        'plugins' => $detectados,
        'webhook' => (bool) get_option( 'klevai_formularios_webhook' ),
    );

    return $estado;
}
add_filter( 'klevai_estado', 'klevai_formularios_estado' );

function klevai_formularios_contacto_a_objeto( $post_id ) {
    $post = get_post( $post_id );
    if ( ! $post ) {
        return null;
    }

    $campos = json_decode( $post->post_content, true );
    if ( ! is_array( $campos ) ) {
        $campos = array();
    }

    $utm_raw = get_post_meta( $post_id, '_klevai_utm', true );
    $utm     = json_decode( $utm_raw, true );
    if ( ! is_array( $utm ) ) {
        $utm = array();
    }

    return array(
        'id'          => (int) $post_id,
        'fecha'       => get_post_datetime( $post_id )->format( 'c' ),
        'origen'      => get_post_meta( $post_id, '_klevai_origen', true ) ?: '',
        'formulario'  => $post->post_title,
        'pagina'      => get_post_meta( $post_id, '_klevai_pagina', true ) ?: '',
        'utm'         => $utm,
        'campos'      => $campos,
    );
}

function klevai_formularios_rest_contactos( $request ) {
    global $wpdb;

    $desde  = max( 0, absint( $request->get_param( 'desde' ) ) );
    $limite = min( 200, max( 1, absint( $request->get_param( 'limite' ) ?: 100 ) ) );

    $args = array(
        'post_type'      => 'klevai_contacto',
        'post_status'    => 'private',
        'posts_per_page' => $limite,
        'no_found_rows'  => true,
        'orderby'        => 'ID',
        'order'          => 'ASC',
    );

    $donde = null;

    if ( $desde > 0 ) {
        $donde = function ( $where ) use ( $desde, $wpdb ) {
            $where .= $wpdb->prepare( ' AND ' . $wpdb->posts . '.ID > %d', $desde );
            return $where;
        };
        add_filter( 'posts_where', $donde );
    }

    $consulta = new WP_Query( $args );

    if ( $donde ) {
        remove_filter( 'posts_where', $donde );
    }

    $salida = array();

    foreach ( $consulta->posts as $post ) {
        $contacto = klevai_formularios_contacto_a_objeto( $post->ID );
        if ( $contacto ) {
            $salida[] = $contacto;
        }
    }

    return rest_ensure_response( $salida );
}

function klevai_formularios_registrar_rutas() {
    register_rest_route(
        'klevai/v1',
        '/contactos',
        array(
            'methods'             => 'GET',
            'callback'            => 'klevai_formularios_rest_contactos',
            'permission_callback' => 'klevai_puede_gestionar',
        )
    );
}
add_action( 'rest_api_init', 'klevai_formularios_registrar_rutas' );

function klevai_formularios_activar( $datos ) {
    $webhook = isset( $datos['webhook'] ) ? trim( (string) $datos['webhook'] ) : '';

    if ( '' !== $webhook && 0 !== strpos( $webhook, 'https://app.klevai.es/l/' ) ) {
        return new WP_Error(
            'klevai_webhook_invalido',
            __( 'Webhook URL must start with https://app.klevai.es/l/', 'klevai-conector' ),
            array( 'status' => 400 )
        );
    }

    $webhook_anterior = get_option( 'klevai_formularios_webhook', '' );
    $antes_activo     = get_option( 'klevai_formularios', false );

    update_option( 'klevai_formularios', '1', false );

    if ( '' !== $webhook ) {
        update_option( 'klevai_formularios_webhook', esc_url_raw( $webhook ), false );
    } else {
        delete_option( 'klevai_formularios_webhook' );
    }

    klevai_formularios_programar_limpieza();

    return array(
        'resumen' => __( 'Forms turned on.', 'klevai-conector' ),
        'antes'   => array(
            'activo'  => $antes_activo,
            'webhook' => $webhook_anterior,
        ),
        'objeto'  => 'klevai_formularios',
    );
}

function klevai_formularios_activar_deshacer( $antes, $datos ) {
    if ( is_array( $antes ) && array_key_exists( 'activo', $antes ) ) {
        $antes_activo  = $antes['activo'];
        $antes_webhook = isset( $antes['webhook'] ) ? $antes['webhook'] : '';
    } else {
        $antes_activo  = $antes;
        $antes_webhook = '';
    }

    if ( $antes_activo ) {
        update_option( 'klevai_formularios', $antes_activo, false );
        klevai_formularios_programar_limpieza();
    } else {
        delete_option( 'klevai_formularios' );
        klevai_formularios_cancelar_limpieza();
    }

    if ( '' !== $antes_webhook ) {
        update_option( 'klevai_formularios_webhook', $antes_webhook, false );
    } else {
        delete_option( 'klevai_formularios_webhook' );
    }

    return true;
}

function klevai_formularios_desactivar( $datos ) {
    $antes_activo  = get_option( 'klevai_formularios', false );
    $antes_webhook = get_option( 'klevai_formularios_webhook', '' );

    delete_option( 'klevai_formularios' );
    delete_option( 'klevai_formularios_webhook' );
    klevai_formularios_cancelar_limpieza();

    return array(
        'resumen' => __( 'Forms turned off.', 'klevai-conector' ),
        'antes'   => array(
            'activo'  => $antes_activo,
            'webhook' => $antes_webhook,
        ),
        'objeto'  => 'klevai_formularios',
    );
}

function klevai_formularios_desactivar_deshacer( $antes, $datos ) {
    if ( is_array( $antes ) && array_key_exists( 'activo', $antes ) ) {
        $antes_activo  = $antes['activo'];
        $antes_webhook = isset( $antes['webhook'] ) ? $antes['webhook'] : '';
    } else {
        $antes_activo  = $antes;
        $antes_webhook = '';
    }

    if ( $antes_activo ) {
        update_option( 'klevai_formularios', '1', false );
        klevai_formularios_programar_limpieza();
    } else {
        delete_option( 'klevai_formularios' );
        klevai_formularios_cancelar_limpieza();
    }

    if ( '' !== $antes_webhook ) {
        update_option( 'klevai_formularios_webhook', $antes_webhook, false );
    } else {
        delete_option( 'klevai_formularios_webhook' );
    }

    return true;
}

function klevai_formularios_registrar_acciones() {
    klevai_registrar_accion(
        'formularios.activar',
        array(
            'campos' => array(
                'webhook' => array(
                    'tipo' => 'texto',
                    'max'  => 300,
                ),
            ),
            'aplicar' => 'klevai_formularios_activar',
            'deshacer' => 'klevai_formularios_activar_deshacer',
        )
    );

    klevai_registrar_accion(
        'formularios.desactivar',
        array(
            'campos' => array(),
            'aplicar' => 'klevai_formularios_desactivar',
            'deshacer' => 'klevai_formularios_desactivar_deshacer',
        )
    );
}
add_action( 'klevai_acciones', 'klevai_formularios_registrar_acciones' );
