<?php
/**
 * Registro de cambios en una tabla propia (sin el tope de 200 entradas de la opción antigua).
 *
 * Cada entrada guarda quién, cuándo, qué acción, sobre qué objeto, los datos, el «antes» y el
 * «después» (lo que dejó klevAI, para que deshacer pueda comprobar que nadie lo ha cambiado) y la
 * tanda a la que pertenece (para deshacer un lote entero). Si la tabla no se puede crear, se sigue
 * usando la opción `klevai_registro` como hasta la 1.8.0, con un tope mayor.
 */
if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

define( 'KLEVAI_REGISTRO_DB', 1 );
define( 'KLEVAI_REGISTRO_TOPE_OPCION', 1000 );

function klevai_registro_tabla() {
    global $wpdb;

    return isset( $wpdb ) && is_object( $wpdb ) ? $wpdb->prefix . 'klevai_registro' : '';
}

/**
 * True si la tabla existe y está al día. Se crea (y se pasa a ella lo que había en la opción) la primera vez.
 */
function klevai_registro_tabla_lista() {
    static $lista = null;

    if ( null !== $lista ) {
        return $lista;
    }

    $tabla = klevai_registro_tabla();
    if ( '' === $tabla ) {
        $lista = false;
        return $lista;
    }

    if ( (int) get_option( 'klevai_registro_db', 0 ) >= KLEVAI_REGISTRO_DB ) {
        $lista = true;
        return $lista;
    }

    $lista = klevai_registro_crear_tabla();

    return $lista;
}

function klevai_registro_crear_tabla() {
    global $wpdb;

    $tabla = klevai_registro_tabla();
    if ( ! file_exists( ABSPATH . 'wp-admin/includes/upgrade.php' ) ) {
        return false;
    }
    require_once ABSPATH . 'wp-admin/includes/upgrade.php';

    $juego = $wpdb->get_charset_collate();
    dbDelta( "CREATE TABLE {$tabla} (
        id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
        fecha datetime NOT NULL,
        accion varchar(64) NOT NULL,
        objeto varchar(191) NOT NULL DEFAULT '',
        resumen text NOT NULL,
        datos longtext NOT NULL,
        antes longtext NOT NULL,
        despues longtext NOT NULL,
        usuario varchar(60) NOT NULL DEFAULT '',
        tanda varchar(40) NOT NULL DEFAULT '',
        deshecho tinyint(1) NOT NULL DEFAULT 0,
        PRIMARY KEY  (id),
        KEY tanda (tanda),
        KEY objeto (objeto)
    ) {$juego};" );

    // phpcs:ignore WordPress.DB.DirectDatabaseQuery
    $existe = $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $tabla ) );
    if ( $existe !== $tabla ) {
        return false;
    }

    // Lo que había en la opción pasa a la tabla con SU MISMO id: klevAI guarda esos ids para deshacer.
    $viejo = get_option( 'klevai_registro', array() );
    if ( is_array( $viejo ) ) {
        foreach ( $viejo as $entrada ) {
            klevai_registro_insertar_tabla( $entrada, true );
        }
    }
    // Los ids nuevos siguen después del último que se dio, aunque ya no esté en la opción: un id viejo
    // nunca puede acabar apuntando a otro cambio.
    $siguiente = (int) get_option( 'klevai_registro_ultimo', 0 ) + 1;
    if ( $siguiente > 1 ) {
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.DirectDatabaseQuery.SchemaChange, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
        $wpdb->query( $wpdb->prepare( "ALTER TABLE {$tabla} AUTO_INCREMENT = %d", $siguiente ) );
    }
    update_option( 'klevai_registro_db', KLEVAI_REGISTRO_DB, false );
    delete_option( 'klevai_registro' );

    return true;
}

function klevai_registro_insertar_tabla( $entrada, $con_id = false ) {
    global $wpdb;

    $fila = array(
        'fecha'    => isset( $entrada['fecha'] ) ? gmdate( 'Y-m-d H:i:s', strtotime( (string) $entrada['fecha'] ) ) : gmdate( 'Y-m-d H:i:s' ),
        'accion'   => isset( $entrada['accion'] ) ? (string) $entrada['accion'] : '',
        'objeto'   => isset( $entrada['objeto'] ) ? (string) $entrada['objeto'] : '',
        'resumen'  => isset( $entrada['resumen'] ) ? (string) $entrada['resumen'] : '',
        'datos'    => wp_json_encode( isset( $entrada['datos'] ) ? $entrada['datos'] : array() ),
        'antes'    => wp_json_encode( isset( $entrada['antes'] ) ? $entrada['antes'] : array() ),
        'despues'  => wp_json_encode( isset( $entrada['despues'] ) ? $entrada['despues'] : array() ),
        'usuario'  => isset( $entrada['usuario'] ) ? (string) $entrada['usuario'] : '',
        'tanda'    => isset( $entrada['tanda'] ) ? (string) $entrada['tanda'] : '',
        'deshecho' => empty( $entrada['deshecho'] ) ? 0 : 1,
    );
    if ( $con_id && ! empty( $entrada['id'] ) ) {
        $fila['id'] = absint( $entrada['id'] );
    }

    // phpcs:ignore WordPress.DB.DirectDatabaseQuery
    $ok = $wpdb->insert( klevai_registro_tabla(), $fila );

    return $ok ? (int) $wpdb->insert_id : 0;
}

function klevai_registro_fila_a_entrada( $fila ) {
    $json = function ( $texto ) {
        $valor = json_decode( (string) $texto, true );
        return is_array( $valor ) ? $valor : array();
    };

    return array(
        'id'       => (int) $fila['id'],
        'fecha'    => gmdate( 'c', strtotime( $fila['fecha'] . ' UTC' ) ),
        'accion'   => $fila['accion'],
        'objeto'   => $fila['objeto'],
        'resumen'  => $fila['resumen'],
        'datos'    => $json( $fila['datos'] ),
        'antes'    => $json( $fila['antes'] ),
        'despues'  => $json( $fila['despues'] ),
        'usuario'  => $fila['usuario'],
        'tanda'    => $fila['tanda'],
        'deshecho' => (bool) $fila['deshecho'],
    );
}

/**
 * Guarda una entrada. Devuelve su id (0 si no se pudo guardar).
 */
function klevai_registro_escribir( $entrada ) {
    if ( klevai_registro_tabla_lista() ) {
        return klevai_registro_insertar_tabla( $entrada );
    }

    $ultimo = (int) get_option( 'klevai_registro_ultimo', 0 ) + 1;
    update_option( 'klevai_registro_ultimo', $ultimo, false );
    $entrada['id'] = $ultimo;

    $registro = get_option( 'klevai_registro', array() );
    if ( ! is_array( $registro ) ) {
        $registro = array();
    }
    $registro[] = $entrada;
    if ( count( $registro ) > KLEVAI_REGISTRO_TOPE_OPCION ) {
        $registro = array_slice( $registro, count( $registro ) - KLEVAI_REGISTRO_TOPE_OPCION );
    }
    update_option( 'klevai_registro', $registro, false );

    return $ultimo;
}

/**
 * Lee entradas: por id, por tanda o las últimas. Siempre de la más nueva a la más vieja.
 *
 * @param array $filtro id, tanda, limite (1-500), desde_id (para paginar: solo ids menores).
 */
function klevai_registro_leer( $filtro ) {
    $id     = isset( $filtro['id'] ) ? absint( $filtro['id'] ) : 0;
    $tanda  = isset( $filtro['tanda'] ) ? (string) $filtro['tanda'] : '';
    $limite = isset( $filtro['limite'] ) ? max( 1, min( 500, absint( $filtro['limite'] ) ) ) : 50;
    $antes  = isset( $filtro['desde_id'] ) ? absint( $filtro['desde_id'] ) : 0;

    if ( klevai_registro_tabla_lista() ) {
        global $wpdb;
        $tabla = klevai_registro_tabla();
        // phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
        if ( $id ) {
            $filas = $wpdb->get_results( $wpdb->prepare( "SELECT * FROM {$tabla} WHERE id = %d", $id ), ARRAY_A );
        } elseif ( '' !== $tanda ) {
            $filas = $wpdb->get_results( $wpdb->prepare( "SELECT * FROM {$tabla} WHERE tanda = %s ORDER BY id DESC LIMIT %d", $tanda, 5000 ), ARRAY_A );
        } elseif ( $antes ) {
            $filas = $wpdb->get_results( $wpdb->prepare( "SELECT * FROM {$tabla} WHERE id < %d ORDER BY id DESC LIMIT %d", $antes, $limite ), ARRAY_A );
        } else {
            $filas = $wpdb->get_results( $wpdb->prepare( "SELECT * FROM {$tabla} ORDER BY id DESC LIMIT %d", $limite ), ARRAY_A );
        }
        // phpcs:enable

        return array_map( 'klevai_registro_fila_a_entrada', is_array( $filas ) ? $filas : array() );
    }

    $registro = get_option( 'klevai_registro', array() );
    $registro = is_array( $registro ) ? array_reverse( $registro ) : array();
    $salida   = array();
    foreach ( $registro as $entrada ) {
        $eid = isset( $entrada['id'] ) ? (int) $entrada['id'] : 0;
        if ( $id && $eid !== $id ) {
            continue;
        }
        if ( '' !== $tanda && ( ! isset( $entrada['tanda'] ) || $entrada['tanda'] !== $tanda ) ) {
            continue;
        }
        if ( $antes && $eid >= $antes ) {
            continue;
        }
        $salida[] = $entrada;
        if ( ! $id && '' === $tanda && count( $salida ) >= $limite ) {
            break;
        }
    }

    return $salida;
}

function klevai_registro_poner_deshecho( $id ) {
    $id = absint( $id );

    if ( klevai_registro_tabla_lista() ) {
        global $wpdb;
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery
        return false !== $wpdb->update( klevai_registro_tabla(), array( 'deshecho' => 1 ), array( 'id' => $id ) );
    }

    $registro = get_option( 'klevai_registro', array() );
    if ( ! is_array( $registro ) ) {
        return false;
    }
    foreach ( $registro as $indice => $entrada ) {
        if ( isset( $entrada['id'] ) && (int) $entrada['id'] === $id ) {
            $registro[ $indice ]['deshecho'] = true;
            update_option( 'klevai_registro', $registro, false );
            return true;
        }
    }

    return false;
}
