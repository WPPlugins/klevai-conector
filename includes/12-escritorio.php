<?php
/**
 * Caja del Escritorio de WordPress de klevAI.
 *
 * @package klevai-conector
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

add_action( 'wp_dashboard_setup', 'klevai_escritorio_widget' );
function klevai_escritorio_widget() {
	if ( ! current_user_can( 'manage_options' ) ) {
		return;
	}

	wp_add_dashboard_widget(
		'klevai_resumen',
		'klevAI',
		'klevai_escritorio_widget_html'
	);
}

function klevai_escritorio_widget_html() {
	$estado = function_exists( 'klevai_estado_conexion' ) ? klevai_estado_conexion() : array( 'conectado' => false );
	$resumen = function_exists( 'klevai_resumen_mes' ) ? klevai_resumen_mes() : array( 'total' => 0, 'grupos' => array() );
	$ajustes_url = admin_url( 'options-general.php?page=klevai-conector' );

	if ( empty( $estado['conectado'] ) ) {
		echo '<p>' . esc_html__( 'Connect your site with klevAI', 'klevai-conector' ) . '</p>';
	} else {
		echo '<p class="klevai-dash-total">' . esc_html( $resumen['total'] ) . '</p>';
		echo '<p class="klevai-dash-sub">' . esc_html__( 'improvements in the last 30 days', 'klevai-conector' ) . '</p>';

		$grupos = array_slice( $resumen['grupos'], 0, 3 );
		if ( ! empty( $grupos ) ) {
			echo '<ul class="klevai-dash-lista">';
			foreach ( $grupos as $grupo ) {
				echo '<li><strong>' . esc_html( $grupo['cuenta'] ) . '</strong> ' . esc_html( $grupo['nombre'] ) . '</li>';
			}
			echo '</ul>';
		}
	}

	echo '<p><a href="' . esc_url( $ajustes_url ) . '">' . esc_html__( 'Open Settings', 'klevai-conector' ) . '</a></p>';
}
