<?php
/**
 * Pantalla de ajustes, estado de la conexión y registro de cambios.
 *
 * @package klevai-conector
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! defined( 'KLEVAI_URL_CONEXIONES' ) ) {
	define( 'KLEVAI_URL_CONEXIONES', 'https://app.klevai.es/#/conexiones' );
}

add_action( 'admin_menu', 'klevai_administracion_menu' );
function klevai_administracion_menu() {
	add_options_page(
		'klevAI',
		'klevAI',
		'manage_options',
		'klevai-conector',
		'klevai_pagina_ajustes'
	);
}

add_filter( 'plugin_action_links_' . plugin_basename( KLEVAI_ARCHIVO ), 'klevai_plugin_enlace_ajustes' );
function klevai_plugin_enlace_ajustes( $enlaces ) {
	if ( ! is_array( $enlaces ) ) {
		$enlaces = array();
	}

	array_unshift(
		$enlaces,
		'<a href="' . esc_url( admin_url( 'options-general.php?page=klevai-conector' ) ) . '">' . esc_html__( 'Settings', 'klevai-conector' ) . '</a>'
	);

	return $enlaces;
}

add_action( 'admin_enqueue_scripts', 'klevai_ajustes_encolar_css' );
function klevai_ajustes_encolar_css( $hook ) {
	if ( 'settings_page_klevai-conector' !== $hook && 'index.php' !== $hook ) {
		return;
	}

	wp_enqueue_style(
		'klevai-admin',
		plugin_dir_url( KLEVAI_ARCHIVO ) . 'assets/admin.css',
		array(),
		KLEVAI_VERSION
	);
}

/**
 * Estado de la conexión con klevAI.
 *
 * @return array
 */
function klevai_estado_conexion() {
	$estado = array(
		'conectado'  => false,
		'usuario'    => '',
		'creada'     => null,
		'ultimo_uso' => null,
		'cuenta'     => '',
	);

	$opcion = get_option( 'klevai_conexion', array() );
	if ( is_array( $opcion ) && isset( $opcion['cuenta'] ) ) {
		$estado['cuenta'] = sanitize_text_field( wp_unslash( (string) $opcion['cuenta'] ) );
	}

	if ( ! class_exists( 'WP_Application_Passwords' ) ) {
		return $estado;
	}

	$usuarios = get_users(
		array(
			'role'   => 'administrator',
			'fields' => array( 'ID', 'user_login' ),
		)
	);

	foreach ( $usuarios as $usuario ) {
		$passwords = WP_Application_Passwords::get_user_application_passwords( $usuario->ID );

		if ( ! is_array( $passwords ) ) {
			continue;
		}

		foreach ( $passwords as $password ) {
			$password = (array) $password;

			if ( ! isset( $password['app_id'] ) || KLEVAI_APP_ID !== $password['app_id'] ) {
				continue;
			}

			$estado['conectado'] = true;
			$estado['usuario']   = sanitize_text_field( wp_unslash( (string) $usuario->user_login ) );
			$estado['creada']    = isset( $password['created'] ) ? absint( $password['created'] ) : null;

			if ( isset( $password['last_used'] ) ) {
				$estado['ultimo_uso'] = absint( $password['last_used'] );
			}

			return $estado;
		}
	}

	return $estado;
}

/**
 * Formatea una fecha con el formato del sitio.
 *
 * @param int|null $timestamp Marca de tiempo Unix.
 * @return string
 */
function klevai_momento_conexion( $timestamp ) {
	if ( null === $timestamp ) {
		return '';
	}

	return wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), (int) $timestamp );
}

/**
 * Agrupa una acción en uno de los bloques del resumen mensual.
 *
 * @param string $accion Nombre interno de la acción.
 * @return string Grupo del resumen.
 */
function klevai_grupo_accion( $accion ) {
	if ( in_array( $accion, array( 'seo.meta', 'seo.termino', 'enlaces.internos' ), true ) ) {
		return 'seo';
	}

	if ( 'imagenes.alt' === $accion ) {
		return 'imagenes';
	}

	if ( 0 === strpos( $accion, 'schema.' ) || 0 === strpos( $accion, 'woo.schema.' ) ) {
		return 'schema';
	}

	if ( 0 === strpos( $accion, 'redireccion.' ) ) {
		return 'redirecciones';
	}

	if ( 0 === strpos( $accion, 'landing.' ) ) {
		return 'landing';
	}

	return 'otros';
}

/**
 * Resumen de los últimos 30 días, agrupado por tipo de mejora.
 *
 * @return array{total:int, grupos:array<int,array{nombre:string, cuenta:int}>}
 */
function klevai_resumen_mes() {
	$entradas = function_exists( 'klevai_registro_listar' ) ? klevai_registro_listar( 200 ) : array();
	$limite   = time() - 30 * 24 * 60 * 60;

	$grupos = array(
		'seo'           => array(
			'nombre' => __( 'SEO pages improved', 'klevai-conector' ),
			'cuenta' => 0,
		),
		'imagenes'      => array(
			'nombre' => __( 'Images described', 'klevai-conector' ),
			'cuenta' => 0,
		),
		'schema'        => array(
			'nombre' => __( 'Structured data', 'klevai-conector' ),
			'cuenta' => 0,
		),
		'redirecciones' => array(
			'nombre' => __( 'Redirects', 'klevai-conector' ),
			'cuenta' => 0,
		),
		'landing'       => array(
			'nombre' => __( 'Landing pages', 'klevai-conector' ),
			'cuenta' => 0,
		),
		'otros'         => array(
			'nombre' => __( 'Other improvements', 'klevai-conector' ),
			'cuenta' => 0,
		),
	);

	$total = 0;

	foreach ( $entradas as $entrada ) {
		if ( ! is_array( $entrada ) ) {
			continue;
		}

		if ( ! empty( $entrada['deshecho'] ) ) {
			continue;
		}

		if ( 'deshacer' === $entrada['accion'] ) {
			continue;
		}

		$fecha = isset( $entrada['fecha'] ) ? strtotime( $entrada['fecha'] ) : time();
		if ( false === $fecha ) {
			$fecha = time();
		}

		if ( $fecha < $limite ) {
			continue;
		}

		$accion = isset( $entrada['accion'] ) ? $entrada['accion'] : '';
		$clave  = klevai_grupo_accion( $accion );

		$total++;
		$grupos[ $clave ]['cuenta']++;
	}

	$resultado = array(
		'total'  => $total,
		'grupos' => array(),
	);

	foreach ( $grupos as $grupo ) {
		if ( $grupo['cuenta'] > 0 ) {
			$resultado['grupos'][] = array(
				'nombre' => $grupo['nombre'],
				'cuenta' => $grupo['cuenta'],
			);
		}
	}

	return $resultado;
}

/**
 * Nombre en inglés llano para las acciones registradas.
 *
 * @param string $accion Nombre interno de la acción.
 * @return string Nombre para mostrar en la interfaz.
 */
function klevai_nombre_accion( $accion ) {
	$nombres = array(
		'seo.meta'                    => __( 'SEO title and description', 'klevai-conector' ),
		'seo.termino'                 => __( 'Category SEO', 'klevai-conector' ),
		'imagenes.alt'                => __( 'Image descriptions', 'klevai-conector' ),
		'verificacion.poner'          => __( 'Search engine verification', 'klevai-conector' ),
		'verificacion.quitar'         => __( 'Verification removed', 'klevai-conector' ),
		'analytics.poner'             => __( 'Google Analytics tag', 'klevai-conector' ),
		'analytics.quitar'            => __( 'Google Analytics tag removed', 'klevai-conector' ),
		'schema.post'                 => __( 'Structured data on a page', 'klevai-conector' ),
		'schema.post_quitar'          => __( 'Structured data removed', 'klevai-conector' ),
		'schema.sitio'                => __( 'Business structured data', 'klevai-conector' ),
		'schema.sitio_quitar'         => __( 'Business structured data removed', 'klevai-conector' ),
		'woo.schema.activar'          => __( 'Product structured data', 'klevai-conector' ),
		'woo.schema.desactivar'       => __( 'Product structured data off', 'klevai-conector' ),
		'redireccion.poner'           => __( 'Redirect', 'klevai-conector' ),
		'redireccion.quitar'          => __( 'Redirect removed', 'klevai-conector' ),
		'landing.publicar'            => __( 'Landing page published', 'klevai-conector' ),
		'landing.quitar'              => __( 'Landing page removed', 'klevai-conector' ),
		'hreflang.grupo'              => __( 'Language versions linked', 'klevai-conector' ),
		'hreflang.quitar'             => __( 'Language links removed', 'klevai-conector' ),
		'indexnow.activar'            => __( 'IndexNow on', 'klevai-conector' ),
		'indexnow.desactivar'         => __( 'IndexNow off', 'klevai-conector' ),
		'indexnow.enviar'             => __( 'Pages sent to search engines', 'klevai-conector' ),
		'robots.reglas'               => __( 'robots.txt rules', 'klevai-conector' ),
		'robots.quitar'               => __( 'robots.txt rules removed', 'klevai-conector' ),
		'llms.publicar'               => __( 'llms.txt for AI search', 'klevai-conector' ),
		'llms.quitar'                 => __( 'llms.txt removed', 'klevai-conector' ),
		'elementor.condiciones'      => __( 'Header and footer per language', 'klevai-conector' ),
		'chat.activar'                => __( 'klevAI chat on', 'klevai-conector' ),
		'chat.desactivar'             => __( 'klevAI chat off', 'klevai-conector' ),
		'enlaces.internos'            => __( 'Internal links', 'klevai-conector' ),
		'formularios.activar'         => __( 'Form contacts on', 'klevai-conector' ),
		'formularios.desactivar'      => __( 'Form contacts off', 'klevai-conector' ),
		'errores404.activar'          => __( '404 tracking on', 'klevai-conector' ),
		'errores404.desactivar'       => __( '404 tracking off', 'klevai-conector' ),
		'conversiones.google_ads'     => __( 'Google Ads conversion tag', 'klevai-conector' ),
		'conversiones.google_ads_quitar' => __( 'Google Ads conversion tag removed', 'klevai-conector' ),
		'conversiones.meta'           => __( 'Meta pixel', 'klevai-conector' ),
		'conversiones.meta_quitar'    => __( 'Meta pixel removed', 'klevai-conector' ),
		'panel.sugerencias'           => __( 'Suggestions updated', 'klevai-conector' ),
	);

	return isset( $nombres[ $accion ] ) ? $nombres[ $accion ] : $accion;
}

/**
 * Aplica la acción `panel.sugerencias`.
 *
 * @param array $datos Datos de la acción.
 * @return array
 */
function klevai_sugerencias_aplicar( $datos = array() ) {
	$items = array();

	if ( is_array( $datos ) && isset( $datos['sugerencias'] ) && is_array( $datos['sugerencias'] ) ) {
		$items = $datos['sugerencias'];
	} elseif ( is_array( $datos ) ) {
		$items = $datos;
	}

	$nuevas   = array();
	$contador = 0;

	foreach ( $items as $item ) {
		if ( ! is_array( $item ) || $contador >= 3 ) {
			break;
		}

		$titulo = isset( $item['titulo'] ) ? sanitize_text_field( wp_unslash( $item['titulo'] ) ) : '';
		$texto  = isset( $item['texto'] ) ? sanitize_text_field( wp_unslash( $item['texto'] ) ) : '';
		$url    = isset( $item['url'] ) ? esc_url_raw( wp_unslash( $item['url'] ), array( 'https' ) ) : '';

		if ( '' === $titulo || '' === $texto || '' === $url ) {
			continue;
		}

		if ( 60 < mb_strlen( $titulo ) ) {
			$titulo = mb_substr( $titulo, 0, 60 );
		}

		if ( 160 < mb_strlen( $texto ) ) {
			$texto = mb_substr( $texto, 0, 160 );
		}

		$host = wp_parse_url( $url, PHP_URL_HOST );

		if ( ! in_array( $host, array( 'app.klevai.es', 'landing.klevai.es' ), true ) ) {
			continue;
		}

		if ( 0 !== strpos( $url, 'https://' ) ) {
			continue;
		}

		$nuevas[] = array(
			'titulo' => $titulo,
			'texto'  => $texto,
			'url'    => $url,
		);

		$contador++;
	}

	$antes = get_option( 'klevai_sugerencias', array() );

	if ( empty( $nuevas ) ) {
		delete_option( 'klevai_sugerencias' );
	} else {
		update_option( 'klevai_sugerencias', $nuevas, false );
	}

	return array(
		'resumen' => sprintf(
			/* translators: %d: number of suggestions. */
			_n( '%d suggestion updated', '%d suggestions updated', count( $nuevas ), 'klevai-conector' ),
			count( $nuevas )
		),
		'antes'  => $antes,
		'objeto' => 'sitio',
	);
}

/**
 * Deshace la acción `panel.sugerencias`.
 *
 * @param int   $id    ID del registro.
 * @param mixed $antes Valor anterior de la opción.
 * @return true
 */
function klevai_sugerencias_deshacer( $antes, $datos ) {
	if ( null === $antes || ( is_array( $antes ) && empty( $antes ) ) ) {
		delete_option( 'klevai_sugerencias' );
	} elseif ( is_array( $antes ) ) {
		update_option( 'klevai_sugerencias', $antes, false );
	} else {
		delete_option( 'klevai_sugerencias' );
	}

	return true;
}

function klevai_sugerencias_registrar() {
	if ( ! function_exists( 'klevai_registrar_accion' ) ) {
		return;
	}

	klevai_registrar_accion(
		'panel.sugerencias',
		array(
			'campos'   => array(
				'sugerencias' => array(
					'tipo' => 'lista_objetos',
					'max'  => 3,
				),
			),
			'aplicar'  => 'klevai_sugerencias_aplicar',
			'deshacer' => 'klevai_sugerencias_deshacer',
		)
	);
}
add_action( 'klevai_acciones', 'klevai_sugerencias_registrar' );

/**
 * Página de ajustes.
 */
function klevai_pagina_ajustes() {
	if ( ! current_user_can( 'manage_options' ) ) {
		return;
	}

	$aviso = isset( $_GET['klevai_aviso'] ) ? sanitize_key( wp_unslash( $_GET['klevai_aviso'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Only selects which notice to show.
	?>
	<div class="wrap klevai-wrap">
		<h1><?php echo esc_html__( 'klevAI', 'klevai-conector' ); ?></h1>
		<p><?php echo esc_html__( 'klevAI can only make the changes listed below, and you can undo any of them.', 'klevai-conector' ); ?></p>

		<?php if ( 'desconectado' === $aviso ) : ?>
			<div class="notice notice-success is-dismissible"><p><?php echo esc_html__( 'Your site has been disconnected from klevAI.', 'klevai-conector' ); ?></p></div>
		<?php elseif ( 'deshecho' === $aviso ) : ?>
			<div class="notice notice-success is-dismissible"><p><?php echo esc_html__( 'The change has been undone.', 'klevai-conector' ); ?></p></div>
		<?php elseif ( 'error' === $aviso ) : ?>
			<div class="notice notice-error is-dismissible"><p><?php echo esc_html__( 'The action could not be completed. Please try again.', 'klevai-conector' ); ?></p></div>
		<?php endif; ?>

		<?php $estado = klevai_estado_conexion(); ?>
		<div class="klevai-card">
			<?php if ( empty( $estado['conectado'] ) ) : ?>
				<?php if ( ! wp_is_application_passwords_available() ) : ?>
					<p><?php echo esc_html__( 'Application passwords are disabled on this site (often by a security plugin). Enable them to connect klevAI.', 'klevai-conector' ); ?></p>
				<?php else : ?>
					<h2><?php echo esc_html__( 'Connect your site', 'klevai-conector' ); ?></h2>
					<p><?php echo esc_html__( 'Connect your site so klevAI can manage SEO and Google tools for you. You will be asked to approve the connection in WordPress.', 'klevai-conector' ); ?></p>
					<p>
						<a class="button button-primary" href="<?php echo esc_url( 'https://app.klevai.es/#/conexiones?wordpress_url=' . rawurlencode( home_url() ) ); ?>" target="_blank" rel="noopener noreferrer">
							<?php echo esc_html__( 'Connect with klevAI', 'klevai-conector' ); ?>
						</a>
					</p>
				<?php endif; ?>
			<?php else : ?>
				<h2><?php echo esc_html__( 'Connected', 'klevai-conector' ); ?></h2>
				<?php if ( '' !== $estado['cuenta'] ) : ?>
					<p><strong><?php echo esc_html__( 'klevAI account:', 'klevai-conector' ); ?></strong> <?php echo esc_html( $estado['cuenta'] ); ?></p>
				<?php endif; ?>
				<p><strong><?php echo esc_html__( 'WordPress user:', 'klevai-conector' ); ?></strong> <?php echo esc_html( $estado['usuario'] ); ?></p>
				<p><strong><?php echo esc_html__( 'Connected on:', 'klevai-conector' ); ?></strong> <?php echo esc_html( klevai_momento_conexion( $estado['creada'] ) ); ?></p>
				<p><strong><?php echo esc_html__( 'Last used:', 'klevai-conector' ); ?></strong> <?php echo null === $estado['ultimo_uso'] ? esc_html__( 'never', 'klevai-conector' ) : esc_html( sprintf( /* translators: %s: time difference. */ __( '%s ago', 'klevai-conector' ), human_time_diff( $estado['ultimo_uso'] ) ) ); ?></p>

				<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
					<?php wp_nonce_field( 'klevai_desconectar' ); ?>
					<input type="hidden" name="action" value="klevai_desconectar" />
					<button type="submit" class="button" onclick="return confirm('<?php echo esc_js( __( 'klevAI will stop being able to make changes. Continue?', 'klevai-conector' ) ); ?>');">
						<?php echo esc_html__( 'Disconnect', 'klevai-conector' ); ?>
					</button>
				</form>
			<?php endif; ?>
		</div>

		<?php $resumen = function_exists( 'klevai_resumen_mes' ) ? klevai_resumen_mes() : array( 'total' => 0, 'grupos' => array() ); ?>

		<?php if ( ! empty( $estado['conectado'] ) ) : ?>
			<div class="klevai-card">
				<h2><?php echo esc_html__( 'In the last 30 days', 'klevai-conector' ); ?></h2>

				<?php if ( empty( $resumen['total'] ) ) : ?>
					<p><?php echo esc_html__( 'klevAI is reviewing your site. You will see the improvements here.', 'klevai-conector' ); ?></p>
				<?php else : ?>
					<p class="klevai-resumen-total"><?php echo esc_html( $resumen['total'] ); ?></p>

					<?php if ( ! empty( $resumen['grupos'] ) ) : ?>
						<div class="klevai-resumen-grid">
							<?php foreach ( $resumen['grupos'] as $grupo ) : ?>
								<div class="klevai-ficha">
									<span class="klevai-ficha-numero"><?php echo esc_html( $grupo['cuenta'] ); ?></span>
									<span class="klevai-ficha-texto"><?php echo esc_html( $grupo['nombre'] ); ?></span>
								</div>
							<?php endforeach; ?>
						</div>
					<?php endif; ?>
				<?php endif; ?>

				<p>
					<a class="button button-primary klevai-boton-principal" href="<?php echo esc_url( 'https://app.klevai.es/' ); ?>" target="_blank" rel="noopener noreferrer">
						<?php echo esc_html__( 'Open klevAI', 'klevai-conector' ); ?>
					</a>
				</p>
			</div>
		<?php endif; ?>

		<?php
		$sugerencias = get_option( 'klevai_sugerencias', array() );
		if ( ! empty( $sugerencias ) && is_array( $sugerencias ) ) :
		?>
			<div class="klevai-card">
				<h2><?php echo esc_html__( 'Get more from klevAI', 'klevai-conector' ); ?></h2>

				<?php foreach ( $sugerencias as $sugerencia ) : ?>
					<?php if ( empty( $sugerencia['titulo'] ) || empty( $sugerencia['url'] ) ) continue; ?>
					<div class="klevai-sugerencia">
						<h3><?php echo esc_html( $sugerencia['titulo'] ); ?></h3>

						<?php if ( ! empty( $sugerencia['texto'] ) ) : ?>
							<p><?php echo esc_html( $sugerencia['texto'] ); ?></p>
						<?php endif; ?>

						<p>
							<a class="button" href="<?php echo esc_url( $sugerencia['url'] ); ?>" target="_blank" rel="noopener noreferrer"><?php echo esc_html__( 'Learn more', 'klevai-conector' ); ?></a>
						</p>
					</div>
				<?php endforeach; ?>
			</div>
		<?php endif; ?>

		<?php if ( ! empty( $estado['conectado'] ) ) : ?>
			<div class="klevai-card">
				<h2><?php echo esc_html__( 'Connect Google and Meta', 'klevai-conector' ); ?></h2>
				<p><?php echo esc_html__( 'Read-only: your marketing team can see your results, never change anything.', 'klevai-conector' ); ?></p>
				<p>
					<a class="button button-primary" href="<?php echo esc_url( KLEVAI_URL_CONEXIONES ); ?>" target="_blank" rel="noopener noreferrer">
						<?php echo esc_html__( 'Open klevAI connections', 'klevai-conector' ); ?>
					</a>
				</p>
			</div>
		<?php endif; ?>

		<h2 class="klevai-titulo"><?php echo esc_html__( 'Change log', 'klevai-conector' ); ?></h2>
		<?php
		$entradas = function_exists( 'klevai_registro_listar' ) ? klevai_registro_listar( 200 ) : array();

		if ( empty( $entradas ) ) :
			?>
			<p><?php echo esc_html__( 'No changes yet.', 'klevai-conector' ); ?></p>
		<?php else : ?>
			<table class="widefat striped klevai-tabla">
				<thead>
					<tr>
						<th><?php echo esc_html__( 'Date', 'klevai-conector' ); ?></th>
						<th><?php echo esc_html__( 'Action', 'klevai-conector' ); ?></th>
						<th><?php echo esc_html__( 'Item', 'klevai-conector' ); ?></th>
						<th><?php echo esc_html__( 'Summary', 'klevai-conector' ); ?></th>
						<th><?php echo esc_html__( 'User', 'klevai-conector' ); ?></th>
						<th></th>
					</tr>
				</thead>
				<tbody>
				<?php foreach ( $entradas as $entrada ) : ?>
					<?php
					$fecha_entrada = isset( $entrada['fecha'] ) ? strtotime( $entrada['fecha'] ) : time();
					if ( false === $fecha_entrada ) {
						$fecha_entrada = time();
					}

					$objeto = isset( $entrada['objeto'] ) ? sanitize_text_field( wp_unslash( $entrada['objeto'] ) ) : 'site';
					?>
					<tr>
						<td><?php echo esc_html( wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), $fecha_entrada ) ); ?></td>
						<td><?php echo esc_html( klevai_nombre_accion( isset( $entrada['accion'] ) ? $entrada['accion'] : '' ) ); ?></td>
						<td>
							<?php
							if ( preg_match( '/^post:(\d+)$/', $objeto, $coincidencias ) ) {
								$post_id = absint( $coincidencias[1] );
								$enlace  = get_edit_post_link( $post_id, 'raw' );
								$titulo  = get_the_title( $post_id );

								if ( $enlace ) {
									echo '<a href="' . esc_url( $enlace ) . '">' . esc_html( $titulo ) . '</a>';
								} else {
									echo esc_html( $objeto );
								}
							} elseif ( preg_match( '/^term:(\d+)$/', $objeto, $coincidencias ) ) {
								$termino = get_term( absint( $coincidencias[1] ) );
								echo esc_html( $termino instanceof WP_Term ? $termino->name : $objeto );
							} elseif ( in_array( $objeto, array( 'sitio', 'imagenes', 'klevai_formularios', 'woocommerce:product-schema' ), true ) ) {
								echo esc_html( 'imagenes' === $objeto ? __( 'Images', 'klevai-conector' ) : __( 'Whole site', 'klevai-conector' ) );
							} else {
								echo esc_html( $objeto );
							}
							?>
						</td>
						<td><?php echo esc_html( isset( $entrada['resumen'] ) ? $entrada['resumen'] : '' ); ?></td>
						<td><?php echo esc_html( isset( $entrada['usuario'] ) ? $entrada['usuario'] : '' ); ?></td>
						<td>
							<?php if ( ! empty( $entrada['deshecho'] ) ) : ?>
								<?php echo esc_html__( 'Undone', 'klevai-conector' ); ?>
							<?php elseif ( 'deshacer' === $entrada['accion'] ) : ?>
								&nbsp;
							<?php else : ?>
								<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
									<?php wp_nonce_field( 'klevai_deshacer_' . $entrada['id'] ); ?>
									<input type="hidden" name="action" value="klevai_deshacer" />
									<input type="hidden" name="id" value="<?php echo absint( $entrada['id'] ); ?>" />
									<button type="submit" class="button button-small"><?php echo esc_html__( 'Undo', 'klevai-conector' ); ?></button>
								</form>
							<?php endif; ?>
						</td>
					</tr>
				<?php endforeach; ?>
				</tbody>
			</table>
		<?php endif; ?>

		<h2 class="klevai-titulo"><?php echo esc_html__( 'What klevAI can do', 'klevai-conector' ); ?></h2>
		<?php if ( function_exists( 'klevai_acciones_registradas' ) ) : ?>
			<?php
			// Solo lo que klevAI puede hacer; quitar, apagar o deshacer va en el registro, no aquí.
			$acciones = array_filter(
				array_keys( klevai_acciones_registradas() ),
				function ( $accion ) {
					return ! preg_match( '/(_quitar|\.quitar|\.desactivar|_desactivar)$/', $accion ) && 'panel.sugerencias' !== $accion;
				}
			);
			?>
			<?php if ( empty( $acciones ) ) : ?>
				<p><?php echo esc_html__( 'No actions are available right now.', 'klevai-conector' ); ?></p>
			<?php else : ?>
				<ul>
					<?php foreach ( $acciones as $accion ) : ?>
						<li><?php echo esc_html( klevai_nombre_accion( $accion ) ); ?></li>
					<?php endforeach; ?>
				</ul>
			<?php endif; ?>
		<?php endif; ?>
	</div>
	<?php
}

add_action( 'admin_post_klevai_desconectar', 'klevai_administracion_desconectar' );
function klevai_administracion_desconectar() {
	if ( ! current_user_can( 'manage_options' ) ) {
		wp_die( esc_html__( 'You are not allowed to do that.', 'klevai-conector' ) );
	}

	check_admin_referer( 'klevai_desconectar' );

	if ( class_exists( 'WP_Application_Passwords' ) ) {
		$usuarios = get_users(
			array(
				'role'   => 'administrator',
				'fields' => array( 'ID' ),
			)
		);

		foreach ( $usuarios as $usuario ) {
			$passwords = WP_Application_Passwords::get_user_application_passwords( $usuario->ID );

			if ( ! is_array( $passwords ) ) {
				continue;
			}

			foreach ( $passwords as $password ) {
				$password = (array) $password;

				if ( isset( $password['app_id'] ) && KLEVAI_APP_ID === $password['app_id'] && ! empty( $password['uuid'] ) ) {
					WP_Application_Passwords::delete_application_password( $usuario->ID, $password['uuid'] );
				}
			}
		}
	}

	delete_option( 'klevai_conexion' );

	wp_safe_redirect( add_query_arg( 'klevai_aviso', 'desconectado', admin_url( 'options-general.php?page=klevai-conector' ) ) );
	exit;
}

add_action( 'admin_post_klevai_deshacer', 'klevai_administracion_deshacer' );
function klevai_administracion_deshacer() {
	if ( ! current_user_can( 'manage_options' ) ) {
		wp_die( esc_html__( 'You are not allowed to do that.', 'klevai-conector' ) );
	}

	$id = isset( $_POST['id'] ) ? absint( wp_unslash( $_POST['id'] ) ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Missing -- Verified with check_admin_referer() on the next line.
	check_admin_referer( 'klevai_deshacer_' . $id );

	$resultado = klevai_deshacer( $id );

	if ( is_wp_error( $resultado ) ) {
		wp_safe_redirect( add_query_arg( 'klevai_aviso', 'error', admin_url( 'options-general.php?page=klevai-conector' ) ) );
		exit;
	}

	wp_safe_redirect( add_query_arg( 'klevai_aviso', 'deshecho', admin_url( 'options-general.php?page=klevai-conector' ) ) );
	exit;
}
