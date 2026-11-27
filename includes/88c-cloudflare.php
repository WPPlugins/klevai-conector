<?php
/**
 * Cloudflare con clave propia (petición de Alejandra 2.5): si la web no tiene el plugin de Cloudflare,
 * klevAI guarda la zona y un token que solo pueda purgar caché, y lo usa al vaciar la caché.
 *
 * @package klevai-conector
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

function klevai_cloudflare_configurado() {
    $cf = get_option( 'klevai_cloudflare', array() );

    return is_array( $cf ) && ! empty( $cf['zona'] ) && ! empty( $cf['token'] );
}

/**
 * Purga Cloudflare por URL (hasta 30 por llamada) o todo. True o WP_Error.
 */
function klevai_cloudflare_purgar( $urls, $todo = false ) {
    $cf = get_option( 'klevai_cloudflare', array() );
    if ( ! klevai_cloudflare_configurado() ) {
        return new WP_Error( 'cloudflare', __( 'Cloudflare is not configured in klevAI.', 'klevai-conector' ) );
    }
    $cuerpo = $todo ? array( 'purge_everything' => true ) : array( 'files' => array_slice( array_values( array_filter( (array) $urls ) ), 0, 30 ) );
    if ( ! $todo && empty( $cuerpo['files'] ) ) {
        return true;
    }
    $respuesta = wp_remote_post(
        'https://api.cloudflare.com/client/v4/zones/' . rawurlencode( $cf['zona'] ) . '/purge_cache',
        array(
            'timeout' => 10,
            'headers' => array( 'Authorization' => 'Bearer ' . $cf['token'], 'Content-Type' => 'application/json' ),
            'body'    => wp_json_encode( $cuerpo ),
        )
    );
    if ( is_wp_error( $respuesta ) ) {
        return $respuesta;
    }
    $json = json_decode( (string) wp_remote_retrieve_body( $respuesta ), true );
    if ( 200 !== (int) wp_remote_retrieve_response_code( $respuesta ) || empty( $json['success'] ) ) {
        return new WP_Error( 'cloudflare', __( 'Cloudflare did not accept the purge: check the zone and that the token can purge cache.', 'klevai-conector' ) );
    }

    return true;
}

/**
 * cache.cloudflare: guarda la zona y un token que solo pueda purgar caché. Se comprueba antes de guardar.
 */
function klevai_cache_cloudflare_aplicar( $datos ) {
    // El registro guarda «antes» en claro: el token anterior nunca se copia ahí (solo la zona y que existía).
    $foto  = klevai_opcion_foto( 'klevai_cloudflare' );
    $antes = array( 'klevai_cloudflare' => is_array( $foto ) ? array( 'zona' => isset( $foto['zona'] ) ? (string) $foto['zona'] : '', 'token' => '***' ) : null );
    if ( ! empty( $datos['quitar'] ) ) {
        delete_option( 'klevai_cloudflare' );
        return array( 'objeto' => 'sitio', 'resumen' => __( 'Cloudflare key removed from klevAI.', 'klevai-conector' ), 'antes' => $antes );
    }
    if ( empty( $datos['zona'] ) || empty( $datos['token'] ) || ! preg_match( '/^[a-f0-9]{32}$/', $datos['zona'] ) ) {
        return new WP_Error( 'cloudflare', __( 'Send the Cloudflare zone id (32 characters) and a token that can purge cache.', 'klevai-conector' ), array( 'status' => 400 ) );
    }
    $prueba = wp_remote_get( 'https://api.cloudflare.com/client/v4/user/tokens/verify', array( 'timeout' => 10, 'headers' => array( 'Authorization' => 'Bearer ' . $datos['token'] ) ) );
    $json   = is_wp_error( $prueba ) ? array() : json_decode( (string) wp_remote_retrieve_body( $prueba ), true );
    if ( empty( $json['success'] ) ) {
        return new WP_Error( 'cloudflare', __( 'Cloudflare does not accept this token. Nothing has been saved.', 'klevai-conector' ), array( 'status' => 400 ) );
    }
    update_option( 'klevai_cloudflare', array( 'zona' => $datos['zona'], 'token' => $datos['token'] ), false );

    return array( 'objeto' => 'sitio', 'resumen' => __( 'Cloudflare connected to empty the cache.', 'klevai-conector' ), 'antes' => $antes );
}

function klevai_cache_cloudflare_previsualizar( $datos ) {
    $ya = klevai_cloudflare_configurado();

    return array( 'cambios' => array( array( 'objeto' => 'sitio', 'campo' => 'cloudflare', 'antes' => $ya ? 'configured' : '', 'despues' => empty( $datos['quitar'] ) ? 'configured' : '' ) ) );
}

function klevai_cache_cloudflare_deshacer( $antes ) {
    $previo = isset( $antes['klevai_cloudflare'] ) ? $antes['klevai_cloudflare'] : null;
    if ( is_array( $previo ) ) {
        // El token anterior no se guardó (es secreto): no se puede restaurar, hay que enviarlo otra vez.
        return new WP_Error( 'cloudflare', __( 'The previous Cloudflare token is not stored for security. Send the key again to restore it.', 'klevai-conector' ), array( 'status' => 409 ) );
    }

    return klevai_opcion_restaurar( 'klevai_cloudflare', null );
}

add_action( 'klevai_acciones', 'klevai_cloudflare_registrar' );
function klevai_cloudflare_registrar() {
    klevai_registrar_accion( 'cache.cloudflare', array(
        'campos'        => array(
            'zona'   => array( 'tipo' => 'texto', 'max' => 32 ),
            'token'  => array( 'tipo' => 'texto', 'max' => 200 ),
            'quitar' => array( 'tipo' => 'booleano' ),
        ),
        'secretos'      => array( 'token' ),
        'previsualizar' => 'klevai_cache_cloudflare_previsualizar',
        'aplicar'       => 'klevai_cache_cloudflare_aplicar',
        'deshacer'      => 'klevai_cache_cloudflare_deshacer',
    ) );
}
