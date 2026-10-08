<?php

if (!defined('ABSPATH')) {
    exit;
}

function klevai_archivos_registrar_acciones() {
    klevai_registrar_accion('robots.reglas', array(
        'campos' => array(
            'bots_ia' => array('tipo' => 'booleano'),
            'sitemap' => array('tipo' => 'url'),
            'extra' => array('tipo' => 'texto_largo', 'max' => 2000),
        ),
        'aplicar' => 'klevai_robots_reglas_aplicar',
        'deshacer' => 'klevai_robots_reglas_deshacer',
    ));

    klevai_registrar_accion('robots.quitar', array(
        'campos' => array(),
        'aplicar' => 'klevai_robots_quitar_aplicar',
        'deshacer' => 'klevai_robots_quitar_deshacer',
    ));

    klevai_registrar_accion('llms.publicar', array(
        'campos' => array(
            'texto' => array('tipo' => 'texto_largo', 'obligatorio' => true, 'max' => 20000),
        ),
        'aplicar' => 'klevai_llms_publicar_aplicar',
        'deshacer' => 'klevai_llms_publicar_deshacer',
    ));

    klevai_registrar_accion('llms.quitar', array(
        'campos' => array(),
        'aplicar' => 'klevai_llms_quitar_aplicar',
        'deshacer' => 'klevai_llms_quitar_deshacer',
    ));
}
add_action('klevai_acciones', 'klevai_archivos_registrar_acciones');

function klevai_robots_reglas_aplicar($datos = array()) {
    if (file_exists(trailingslashit(ABSPATH) . 'robots.txt')) {
        return new WP_Error(
            'klevai_robots_fisico',
            __('Your site has a physical robots.txt file, so it cannot be changed from WordPress.', 'klevai-conector'),
            array('status' => 409)
        );
    }

    $antes = get_option('klevai_robots', null);

    $bots_ia = !empty($datos['bots_ia']);
    $sitemap = isset($datos['sitemap']) ? esc_url_raw($datos['sitemap']) : '';
    $extra = isset($datos['extra']) ? sanitize_textarea_field($datos['extra']) : '';

    if (function_exists('mb_strlen')) {
        if (mb_strlen($extra, 'UTF-8') > 2000) {
            $extra = mb_substr($extra, 0, 2000, 'UTF-8');
        }
    } elseif (strlen($extra) > 2000) {
        $extra = substr($extra, 0, 2000);
    }

    update_option('klevai_robots', array(
        'bots_ia' => $bots_ia,
        'sitemap' => $sitemap,
        'extra' => $extra,
    ));

    return array(
        'objeto' => 'sitio',
        'antes' => $antes,
        'resumen' => 'robots.txt updated',
    );
}

function klevai_robots_reglas_deshacer($antes, $datos = array()) {
    if (null === $antes || array() === $antes) {
        delete_option('klevai_robots');
    } else {
        update_option('klevai_robots', $antes);
    }
    return true;
}

function klevai_robots_quitar_aplicar() {
    $antes = get_option('klevai_robots', null);
    delete_option('klevai_robots');

    return array(
        'objeto' => 'sitio',
        'antes' => $antes,
        'resumen' => 'robots.txt rules removed',
    );
}

function klevai_robots_quitar_deshacer($antes, $datos = array()) {
    if (null === $antes || array() === $antes) {
        delete_option('klevai_robots');
    } else {
        update_option('klevai_robots', $antes);
    }
    return true;
}

function klevai_robots_anadir_reglas($output) {
    if (get_option('blog_public') !== '1') {
        return $output;
    }

    $opciones = get_option('klevai_robots', array());
    if (!is_array($opciones)) {
        $opciones = array();
    }

    if (!empty($opciones['bots_ia'])) {
        $bots = array('GPTBot', 'OAI-SearchBot', 'ChatGPT-User', 'Google-Extended', 'PerplexityBot', 'ClaudeBot');
        foreach ($bots as $bot) {
            $output .= "\n\nUser-agent: " . $bot . "\nAllow: /";
        }
    }

    if (!empty($opciones['sitemap'])) {
        $linea = 'Sitemap: ' . $opciones['sitemap'];
        if (false === strpos($output, $linea)) {
            $output .= "\n\n" . $linea;
        }
    }

    if (!empty($opciones['extra'])) {
        $output .= "\n\n" . $opciones['extra'];
    }

    return $output;
}
add_filter('robots_txt', 'klevai_robots_anadir_reglas', 20);

function klevai_llms_asegurar_regla() {
    $reglas = get_option('rewrite_rules');
    if (!is_array($reglas)) {
        $reglas = array();
    }

    $tiene = false;
    foreach ($reglas as $clave => $valor) {
        if (false !== strpos($clave, 'llms\.txt')) {
            $tiene = true;
            break;
        }
    }

    if (!$tiene) {
        flush_rewrite_rules(false);
    }
}

function klevai_llms_reglas_rewrite() {
    add_rewrite_rule('^llms\.txt$', 'index.php?klevai_llms=1', 'top');
}
add_action('init', 'klevai_llms_reglas_rewrite');

function klevai_llms_query_vars($vars) {
    $vars[] = 'klevai_llms';
    return $vars;
}
add_filter('query_vars', 'klevai_llms_query_vars');

function klevai_llms_template_redirect() {
    if (get_query_var('klevai_llms')) {
        $texto = get_option('klevai_llms', '');
        if (is_string( $texto ) && '' !== trim( $texto )) {
            status_header(200);
            header('Content-Type: text/plain; charset=utf-8');
            // Texto plano (text/plain): no es HTML, así que no se escapa como HTML.
            echo wp_strip_all_tags($texto); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
            exit;
        }
        status_header(404);
        nocache_headers();
    }
}
add_action('template_redirect', 'klevai_llms_template_redirect');

function klevai_llms_redirect_canonical($redirect_url, $requested_url) {
    if (get_query_var('klevai_llms')) {
        return false;
    }
    return $redirect_url;
}
add_filter('redirect_canonical', 'klevai_llms_redirect_canonical', 10, 2);

function klevai_llms_publicar_aplicar($datos = array()) {
    $antes = get_option('klevai_llms', null);

    $texto = isset($datos['texto']) ? sanitize_textarea_field($datos['texto']) : '';
    if (function_exists('mb_strlen')) {
        if (mb_strlen($texto, 'UTF-8') > 20000) {
            $texto = mb_substr($texto, 0, 20000, 'UTF-8');
        }
    } elseif (strlen($texto) > 20000) {
        $texto = substr($texto, 0, 20000);
    }

    if ('' === $texto) {
        return new WP_Error('klevai_llms_vacio', __('The llms.txt text cannot be empty.', 'klevai-conector'), array('status' => 400));
    }

    update_option('klevai_llms', $texto);
    klevai_llms_asegurar_regla();

    $antes_guardar = ( is_string( $antes ) && '' !== trim( $antes ) ) ? array( 'texto' => $antes ) : array();

    return array(
        'objeto' => 'sitio',
        'antes' => $antes_guardar,
        'resumen' => 'llms.txt published',
    );
}

function klevai_llms_publicar_deshacer($antes, $datos = array()) {
    if (null === $antes || array() === $antes) {
        delete_option('klevai_llms');
    } else {
        $texto_anterior = isset($antes['texto']) && is_string($antes['texto']) ? $antes['texto'] : '';
        if ('' !== $texto_anterior) {
            update_option('klevai_llms', $texto_anterior);
        } else {
            delete_option('klevai_llms');
        }
    }
    klevai_llms_asegurar_regla();
    return true;
}

function klevai_llms_quitar_aplicar() {
    $antes = get_option('klevai_llms', null);
    delete_option('klevai_llms');
    klevai_llms_asegurar_regla();

    $antes_guardar = ( is_string( $antes ) && '' !== trim( $antes ) ) ? array( 'texto' => $antes ) : array();

    return array(
        'objeto' => 'sitio',
        'antes' => $antes_guardar,
        'resumen' => 'llms.txt removed',
    );
}

function klevai_llms_quitar_deshacer($antes, $datos = array()) {
    if (null === $antes || array() === $antes) {
        delete_option('klevai_llms');
    } else {
        $texto_anterior = isset($antes['texto']) && is_string($antes['texto']) ? $antes['texto'] : '';
        if ('' !== $texto_anterior) {
            update_option('klevai_llms', $texto_anterior);
        } else {
            delete_option('klevai_llms');
        }
    }
    klevai_llms_asegurar_regla();
    return true;
}
