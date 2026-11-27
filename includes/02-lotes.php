<?php
/**
 * Vista previa, lotes por tandas y deshacer seguro.
 *
 * - Vista previa: con los mismos datos que la acción real, dice qué cambiaría (antes y después) y
 *   qué avisos hay. No escribe en la web ni en el registro.
 * - Deshacer por tanda: todos los cambios de un lote (02b-lotes.php) de una vez.
 * - Deshacer seguro: solo devuelve lo que cambió klevAI y se niega si alguien lo ha cambiado después.
 */
if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

function klevai_es_previa( $valor ) {
    return true === $valor || 1 === $valor || '1' === $valor || 'true' === $valor;
}

/**
 * Vista previa de una acción ya validada. Cada acción la da con su función `previsualizar`, que
 * devuelve array( 'cambios' => [ { objeto, campo, antes, despues } ], 'avisos' => [ texto ], 'resumen' ).
 */
function klevai_previsualizar_accion( $nombre, $def, $validados ) {
    // Sin vista previa propia: simulacro que no escribe (02c-previa-general.php), salvo que la acción diga que no se puede.
    if ( ( ! isset( $def['previsualizar'] ) || ! is_callable( $def['previsualizar'] ) ) && empty( $def['sin_previa'] ) && function_exists( 'klevai_previa_simulada' ) && isset( $def['aplicar'] ) && is_callable( $def['aplicar'] ) ) {
        $def['previsualizar'] = function ( $validados ) use ( $nombre, $def ) {
            return klevai_previa_simulada( $nombre, $def, $validados );
        };
    }
    if ( ! isset( $def['previsualizar'] ) || ! is_callable( $def['previsualizar'] ) ) {
        return new WP_Error(
            'sin_vista_previa',
            /* translators: %s: action name */
            sprintf( __( 'The action %s has no preview yet. Nothing has been changed.', 'klevai-conector' ), $nombre ),
            array( 'status' => 400 )
        );
    }

    $vista = call_user_func( $def['previsualizar'], $validados );
    if ( is_wp_error( $vista ) ) {
        return $vista;
    }

    $cambios = isset( $vista['cambios'] ) && is_array( $vista['cambios'] ) ? array_values( $vista['cambios'] ) : array();

    return array(
        'ok'          => true,
        'previa'      => true,
        'sin_cambios' => empty( $cambios ),
        'resumen'     => isset( $vista['resumen'] ) ? sanitize_text_field( (string) $vista['resumen'] ) : '',
        'cambios'     => $cambios,
        'avisos'      => isset( $vista['avisos'] ) && is_array( $vista['avisos'] ) ? array_values( array_map( 'strval', $vista['avisos'] ) ) : array(),
    );
}

/**
 * Deshace todos los cambios de una tanda, del más nuevo al más viejo. Los que alguien cambió
 * después no se tocan: se devuelven en `fallos` con el motivo.
 */
function klevai_deshacer_tanda( $tanda ) {
    $tanda    = (string) $tanda;
    $entradas = klevai_registro_leer( array( 'tanda' => $tanda ) );
    if ( empty( $entradas ) ) {
        return new WP_Error( 'klevai_registro', __( 'No changes found for this batch.', 'klevai-conector' ), array( 'status' => 404 ) );
    }

    $deshechos = 0;
    $fallos    = array();
    foreach ( $entradas as $entrada ) {
        if ( ! empty( $entrada['deshecho'] ) || 'deshacer' === $entrada['accion'] ) {
            continue;
        }
        $resultado = klevai_deshacer( $entrada['id'] );
        if ( is_wp_error( $resultado ) ) {
            $fallos[] = array(
                'registro_id' => (int) $entrada['id'],
                'objeto'      => $entrada['objeto'],
                'codigo'      => $resultado->get_error_code(),
                'mensaje'     => $resultado->get_error_message(),
            );
        } else {
            $deshechos++;
        }
    }

    return array(
        'ok'        => empty( $fallos ),
        'tanda'     => $tanda,
        'deshechos' => $deshechos,
        'fallidos'  => count( $fallos ),
        'fallos'    => $fallos,
    );
}

/**
 * Compara lo que hay ahora con lo que dejó klevAI. Devuelve las claves que alguien ha cambiado después.
 */
function klevai_claves_cambiadas( $actual, $despues ) {
    $cambiadas = array();
    foreach ( (array) $despues as $clave => $valor ) {
        $ahora = isset( $actual[ $clave ] ) ? $actual[ $clave ] : null;
        if ( (string) wp_json_encode( $ahora ) !== (string) wp_json_encode( $valor ) ) {
            $cambiadas[] = (string) $clave;
        }
    }

    return $cambiadas;
}

function klevai_error_cambiado_despues( $claves ) {
    return new WP_Error(
        'cambiado_despues',
        /* translators: %s: list of fields */
        sprintf( __( 'Not undone: someone changed %s after klevAI. Nothing has been touched.', 'klevai-conector' ), implode( ', ', $claves ) ),
        array( 'status' => 409, 'campos' => $claves )
    );
}

/**
 * Deshace metas de un contenido solo si siguen como las dejó klevAI. Con `$despues` vacío (cambios
 * guardados antes de la 1.9.0) restaura como antes.
 */
function klevai_meta_deshacer_seguro( $post_id, $antes, $despues ) {
    if ( ! empty( $despues ) ) {
        $cambiadas = klevai_claves_cambiadas( klevai_meta_foto( $post_id, array_keys( $despues ) ), $despues );
        if ( $cambiadas ) {
            return klevai_error_cambiado_despues( $cambiadas );
        }
    }

    return klevai_meta_restaurar( $post_id, $antes );
}

/**
 * Lo mismo para metas de un término (categoría, etiqueta, taxonomía).
 */
function klevai_term_meta_deshacer_seguro( $term_id, $antes, $despues ) {
    $term_id = absint( $term_id );
    if ( ! empty( $despues ) ) {
        $actual = array();
        foreach ( array_keys( $despues ) as $clave ) {
            $valores          = get_term_meta( $term_id, $clave, false );
            $actual[ $clave ] = ( is_array( $valores ) && count( $valores ) > 0 ) ? $valores[0] : null;
        }
        $cambiadas = klevai_claves_cambiadas( $actual, $despues );
        if ( $cambiadas ) {
            return klevai_error_cambiado_despues( $cambiadas );
        }
    }
    foreach ( (array) $antes as $clave => $valor ) {
        if ( null === $valor ) {
            delete_term_meta( $term_id, $clave );
        } else {
            update_term_meta( $term_id, $clave, $valor );
        }
    }

    return true;
}
