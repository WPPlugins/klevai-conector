<?php
if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
    exit;
}

$klevai_opciones = array(
    'klevai_registro',
    'klevai_registro_ultimo',
    'klevai_registro_db',
    'klevai_cloudflare',
    'klevai_conexion',
    'klevai_verificacion',
    'klevai_analytics_id',
    'klevai_schema_sitio',
    'klevai_redirecciones',
    'klevai_fragmentos',
    'klevai_hreflang',
    'klevai_indexnow',
    'klevai_indexnow_cola',
    'klevai_chat',
    'klevai_ultimo_error',
    'klevai_robots',
    'klevai_llms',
    'klevai_woo_schema',
    'klevai_conv_google_ads',
    'klevai_conv_meta',
    'klevai_formularios',
    'klevai_formularios_webhook',
    'klevai_404',
    'klevai_404_activo',
    'klevai_sugerencias',
    'klevai_cache_ultima',
    'klevai_consent',
    'klevai_vel_lcp',
    'klevai_vel_lazy',
    'klevai_vel_defer',
    'klevai_vel_emojis',
    'klevai_vel_embeds',
    'klevai_vel_jqmigrate',
);

foreach ( $klevai_opciones as $klevai_opcion ) {
    delete_option( $klevai_opcion );
}

wp_clear_scheduled_hook( 'klevai_indexnow_enviar' );
wp_clear_scheduled_hook( 'klevai_contactos_limpiar' );

// Las landings creadas por klevAI son páginas normales de la web: se conservan.
// Solo se quitan las marcas internas del plugin.
$klevai_metas = array(
    '_klevai_seo',
    '_klevai_schema',
    '_klevai_schemas',
    '_klevai_landing_ruta',
    '_klevai_landing_slug',
    '_klevai_contenido_previo',
    '_klevai_ppc',
    '_klevai_variante',
    '_klevai_relacionados',
    '_klevai_bloque_ppc',
    '_klevai_textos_previos',
);

foreach ( $klevai_metas as $klevai_meta ) {
    delete_post_meta_by_key( $klevai_meta );
}

// Título, descripción y noindex de categorías que puso klevAI cuando la web no tiene plugin de SEO.
foreach ( array( '_klevai_title', '_klevai_description', '_klevai_noindex', '_klevai_textos_previos', '_klevai_bloque_ppc' ) as $klevai_meta ) {
    delete_metadata( 'term', 0, $klevai_meta, '', true );
}

// Contactos de formularios guardados por el plugin (datos personales): se borran del todo.
$klevai_contactos = get_posts(
    array(
        'post_type'   => 'klevai_contacto',
        'post_status' => array_merge( array_keys( get_post_stati() ), array( 'trash', 'auto-draft', 'inherit' ) ),
        'numberposts' => -1,
        'fields'      => 'ids',
    )
);
foreach ( $klevai_contactos as $klevai_contacto ) {
    wp_delete_post( $klevai_contacto, true );
}

// Registro de cambios de klevAI (tabla propia desde la 1.9.0).
global $wpdb;
$klevai_tabla = $wpdb->prefix . 'klevai_registro';
// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.DirectDatabaseQuery.SchemaChange, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
$wpdb->query( "DROP TABLE IF EXISTS {$klevai_tabla}" );
