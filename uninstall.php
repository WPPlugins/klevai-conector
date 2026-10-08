<?php
if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
    exit;
}

$klevai_opciones = array(
    'klevai_registro',
    'klevai_registro_ultimo',
    'klevai_conexion',
    'klevai_verificacion',
    'klevai_schema_sitio',
    'klevai_redirecciones',
    'klevai_hreflang',
    'klevai_indexnow',
    'klevai_indexnow_cola',
    'klevai_chat',
    'klevai_ultimo_error',
);

foreach ( $klevai_opciones as $klevai_opcion ) {
    delete_option( $klevai_opcion );
}

wp_clear_scheduled_hook( 'klevai_indexnow_enviar' );

// Las landings creadas por klevAI son páginas normales de la web: se conservan.
// Solo se quitan las marcas internas del plugin.
$klevai_metas = array(
    '_klevai_seo',
    '_klevai_schema',
    '_klevai_schemas',
    '_klevai_landing_ruta',
    '_klevai_landing_slug',
);

foreach ( $klevai_metas as $klevai_meta ) {
    delete_post_meta_by_key( $klevai_meta );
}
