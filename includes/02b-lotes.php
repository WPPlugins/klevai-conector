<?php
/**
 * Lotes: una lista de elementos para la misma acción, procesada en tandas que no pasan del tiempo
 * del servidor. Devuelve cuántos van hechos, cuántos sin cambios, cuáles han fallado y por qué, y
 * desde dónde seguir si se corta. Todo lo que cambia lleva el id de la tanda en el registro
 * (se deshace entero con /deshacer y la tanda, 02-lotes.php).
 */
if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

define( 'KLEVAI_LOTE_MAX', 500 );
define( 'KLEVAI_LOTE_TANDA', 50 );
define( 'KLEVAI_LOTE_SEGUNDOS', 20 );

/**
 * Procesa un lote desde la posición $desde. Para cuando llega a $tamano elementos o a los segundos
 * máximos, y devuelve `siguiente` para seguir (null si ha terminado).
 */
function klevai_aplicar_lote( $nombre, $elementos, $desde = 0, $tanda = '', $previa = false, $tamano = KLEVAI_LOTE_TANDA ) {
    if ( ! is_array( $elementos ) || empty( $elementos ) ) {
        return new WP_Error( 'klevai_lote', __( 'The batch is empty: send a list of elements.', 'klevai-conector' ), array( 'status' => 400 ) );
    }
    $elementos = array_values( $elementos );
    if ( count( $elementos ) > KLEVAI_LOTE_MAX ) {
        /* translators: %d: maximum number of elements */
        return new WP_Error( 'klevai_lote', sprintf( __( 'A batch can have at most %d elements. Split it in several batches.', 'klevai-conector' ), KLEVAI_LOTE_MAX ), array( 'status' => 400 ) );
    }

    $acciones = klevai_acciones_registradas();
    if ( ! is_string( $nombre ) || ! isset( $acciones[ $nombre ] ) ) {
        return new WP_Error( 'klevai_accion', __( 'Unknown action.', 'klevai-conector' ), array( 'status' => 400 ) );
    }

    $desde  = max( 0, (int) $desde );
    $tamano = max( 1, min( 100, (int) $tamano ) );
    $tanda  = preg_replace( '/[^a-z0-9-]/', '', strtolower( (string) $tanda ) );
    if ( '' === $tanda ) {
        $tanda = 't-' . gmdate( 'Ymd-His' ) . '-' . strtolower( wp_generate_password( 6, false, false ) );
    }

    $inicio     = microtime( true );
    $resultados = array();
    $fallos     = array();
    $hechos     = 0;
    $iguales    = 0;
    $i          = $desde;

    klevai_tanda_actual( $previa ? '' : $tanda );
    while ( $i < count( $elementos ) && ( $i - $desde ) < $tamano ) {
        $datos     = is_array( $elementos[ $i ] ) ? $elementos[ $i ] : array();
        $resultado = klevai_aplicar_accion( $nombre, $datos, $previa );

        if ( is_wp_error( $resultado ) ) {
            $fallos[] = array(
                'indice'  => $i,
                'codigo'  => $resultado->get_error_code(),
                'mensaje' => $resultado->get_error_message(),
            );
        } else {
            $resultado['indice'] = $i;
            $resultados[]        = $resultado;
            if ( ! empty( $resultado['sin_cambios'] ) ) {
                $iguales++;
            } else {
                $hechos++;
            }
        }
        $i++;

        if ( microtime( true ) - $inicio > KLEVAI_LOTE_SEGUNDOS ) {
            break;
        }
    }
    klevai_tanda_actual( '' );

    return array(
        'ok'          => true,
        'previa'      => (bool) $previa,
        'tanda'       => $previa ? '' : $tanda,
        'total'       => count( $elementos ),
        'desde'       => $desde,
        'procesados'  => $i - $desde,
        'hechos'      => $hechos,
        'sin_cambios' => $iguales,
        'fallidos'    => count( $fallos ),
        'fallos'      => $fallos,
        'resultados'  => $resultados,
        'siguiente'   => $i < count( $elementos ) ? $i : null,
    );
}

function klevai_rest_lote( $request ) {
    return klevai_aplicar_lote(
        $request->get_param( 'accion' ),
        $request->get_param( 'elementos' ),
        absint( $request->get_param( 'desde' ) ),
        (string) $request->get_param( 'tanda' ),
        klevai_es_previa( $request->get_param( 'previa' ) ),
        $request->get_param( 'tamano' ) ? absint( $request->get_param( 'tamano' ) ) : KLEVAI_LOTE_TANDA
    );
}

add_action( 'rest_api_init', 'klevai_registrar_rest_lotes' );
function klevai_registrar_rest_lotes() {
    register_rest_route( 'klevai/v1', '/lote', array(
        'methods'             => 'POST',
        'callback'            => 'klevai_rest_lote',
        'permission_callback' => 'klevai_puede_gestionar',
        'args'                => array(
            'accion'    => array(
                'type'              => 'string',
                'required'          => true,
                'sanitize_callback' => 'sanitize_text_field',
            ),
            'elementos' => array( 'required' => true ),
            'desde'     => array( 'default' => 0 ),
            'tanda'     => array( 'default' => '' ),
            'tamano'    => array( 'default' => KLEVAI_LOTE_TANDA ),
            'previa'    => array( 'default' => false ),
        ),
    ) );
}
