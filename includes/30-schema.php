<?php
/**
 * Datos estructurados para Google: locales, preguntas frecuentes, artículos y migas de pan.
 *
 * klevAI manda estos datos desde su panel con las acciones «schema.*». Aquí se validan contra
 * una lista cerrada de tipos, se guardan en la entrada o en el sitio y se imprimen en el <head>.
 *
 * @package klevai-conector
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Tipos de datos estructurados que acepta el plugin (lista cerrada).
 *
 * @return array
 */
function klevai_schema_tipos() {
	return array(
		'FAQPage',
		'Article',
		'BlogPosting',
		'BreadcrumbList',
		'LocalBusiness',
		'Restaurant',
		'Organization',
		'Service',
		'Event',
		'Menu',
		'VideoObject',
		'HowTo',
		'Product',
		'ProfessionalService',
		'Store',
		'BeautySalon',
		'HealthAndBeautyBusiness',
		'Dentist',
		'MedicalClinic',
		'AutoRepair',
		'HomeAndConstructionBusiness',
		'LegalService',
		'RealEstateAgent',
		'SportsActivityLocation',
		'LodgingBusiness',
		'Hotel',
		'CafeOrCoffeeShop',
		'BarOrPub',
		'Bakery',
	);
}

/**
 * Tipos que describen un negocio: van en el sitio, no en una entrada.
 *
 * @return array
 */
function klevai_schema_tipos_negocio() {
	return array(
		'LocalBusiness',
		'Restaurant',
		'Organization',
		'ProfessionalService',
		'Store',
		'BeautySalon',
		'HealthAndBeautyBusiness',
		'Dentist',
		'MedicalClinic',
		'AutoRepair',
		'HomeAndConstructionBusiness',
		'LegalService',
		'RealEstateAgent',
		'SportsActivityLocation',
		'LodgingBusiness',
		'Hotel',
		'CafeOrCoffeeShop',
		'BarOrPub',
		'Bakery',
	);
}

/**
 * Error 400 diciendo qué campo falta.
 *
 * @param string $campo Campo que falta.
 * @return WP_Error
 */
function klevai_schema_falta( $campo ) {
	return new WP_Error(
		'klevai_schema_falta',
		sprintf(
			/* translators: %s: name of the missing field. */
			__( 'Missing field: %s', 'klevai-conector' ),
			$campo
		),
		array( 'status' => 400 )
	);
}

/**
 * Comprueba los mínimos de cada tipo. Devuelve true o WP_Error.
 *
 * @param string $tipo  Tipo ya comprobado.
 * @param array  $datos Datos ya saneados.
 * @return true|WP_Error
 */
function klevai_schema_minimos( $tipo, $datos ) {
	if ( 'FAQPage' === $tipo ) {
		if ( empty( $datos['mainEntity'] ) || ! is_array( $datos['mainEntity'] ) ) {
			return klevai_schema_falta( 'mainEntity' );
		}
		foreach ( $datos['mainEntity'] as $pregunta ) {
			if ( ! is_array( $pregunta ) || ! isset( $pregunta['name'] ) || '' === trim( (string) $pregunta['name'] ) ) {
				return klevai_schema_falta( 'mainEntity[].name' );
			}
			$respuesta = isset( $pregunta['acceptedAnswer'] ) ? $pregunta['acceptedAnswer'] : null;
			if ( ! is_array( $respuesta ) || ! isset( $respuesta['text'] ) || '' === trim( (string) $respuesta['text'] ) ) {
				return klevai_schema_falta( 'mainEntity[].acceptedAnswer.text' );
			}
		}
		return true;
	}

	if ( 'Article' === $tipo || 'BlogPosting' === $tipo ) {
		if ( ! isset( $datos['headline'] ) || '' === trim( (string) $datos['headline'] ) ) {
			return klevai_schema_falta( 'headline' );
		}
		return true;
	}

	if ( 'BreadcrumbList' === $tipo ) {
		if ( empty( $datos['itemListElement'] ) || ! is_array( $datos['itemListElement'] ) ) {
			return klevai_schema_falta( 'itemListElement' );
		}
		foreach ( $datos['itemListElement'] as $elemento ) {
			if ( ! is_array( $elemento ) || ! isset( $elemento['position'] ) ) {
				return klevai_schema_falta( 'itemListElement[].position' );
			}
			$tiene_item   = isset( $elemento['item'] ) && '' !== $elemento['item'];
			$tiene_nombre = isset( $elemento['name'] ) && '' !== trim( (string) $elemento['name'] );
			if ( ! $tiene_item && ! $tiene_nombre ) {
				return klevai_schema_falta( 'itemListElement[].item' );
			}
		}
		return true;
	}

	$tipos_local = array(
		'LocalBusiness',
		'Restaurant',
		'ProfessionalService',
		'Store',
		'BeautySalon',
		'HealthAndBeautyBusiness',
		'Dentist',
		'MedicalClinic',
		'AutoRepair',
		'HomeAndConstructionBusiness',
		'LegalService',
		'RealEstateAgent',
		'SportsActivityLocation',
		'LodgingBusiness',
		'Hotel',
		'CafeOrCoffeeShop',
		'BarOrPub',
		'Bakery',
	);

	if ( in_array( $tipo, $tipos_local, true ) ) {
		if ( ! isset( $datos['name'] ) || '' === trim( (string) $datos['name'] ) ) {
			return klevai_schema_falta( 'name' );
		}
		if ( ! isset( $datos['address'] ) || ! is_array( $datos['address'] ) ) {
			return klevai_schema_falta( 'address' );
		}
		if ( ! isset( $datos['address']['streetAddress'] ) || '' === trim( (string) $datos['address']['streetAddress'] ) ) {
			return klevai_schema_falta( 'address.streetAddress' );
		}
		if ( ! isset( $datos['address']['addressLocality'] ) || '' === trim( (string) $datos['address']['addressLocality'] ) ) {
			return klevai_schema_falta( 'address.addressLocality' );
		}
		return true;
	}

	if ( 'Service' === $tipo ) {
		if ( ! isset( $datos['name'] ) || '' === trim( (string) $datos['name'] ) ) {
			return klevai_schema_falta( 'name' );
		}
		return true;
	}

	if ( 'Event' === $tipo ) {
		if ( ! isset( $datos['name'] ) || '' === trim( (string) $datos['name'] ) ) {
			return klevai_schema_falta( 'name' );
		}
		if ( ! isset( $datos['startDate'] ) || '' === trim( (string) $datos['startDate'] ) ) {
			return klevai_schema_falta( 'startDate' );
		}
		if ( ! isset( $datos['location'] ) || ! is_array( $datos['location'] ) ) {
			return klevai_schema_falta( 'location' );
		}
		return true;
	}

	if ( 'Menu' === $tipo ) {
		if ( empty( $datos['hasMenuSection'] ) || ! is_array( $datos['hasMenuSection'] ) ) {
			return klevai_schema_falta( 'hasMenuSection' );
		}
		foreach ( $datos['hasMenuSection'] as $seccion ) {
			if ( ! is_array( $seccion ) || ! isset( $seccion['name'] ) || '' === trim( (string) $seccion['name'] ) ) {
				return klevai_schema_falta( 'hasMenuSection[].name' );
			}
			if ( empty( $seccion['hasMenuItem'] ) || ! is_array( $seccion['hasMenuItem'] ) ) {
				return klevai_schema_falta( 'hasMenuSection[].hasMenuItem' );
			}
			foreach ( $seccion['hasMenuItem'] as $plato ) {
				if ( ! is_array( $plato ) || ! isset( $plato['name'] ) || '' === trim( (string) $plato['name'] ) ) {
					return klevai_schema_falta( 'hasMenuSection[].hasMenuItem[].name' );
				}
			}
		}
		return true;
	}

	if ( 'VideoObject' === $tipo ) {
		if ( ! isset( $datos['name'] ) || '' === trim( (string) $datos['name'] ) ) {
			return klevai_schema_falta( 'name' );
		}
		if ( ! isset( $datos['thumbnailUrl'] ) || '' === trim( (string) $datos['thumbnailUrl'] ) ) {
			return klevai_schema_falta( 'thumbnailUrl' );
		}
		if ( ! isset( $datos['uploadDate'] ) || '' === trim( (string) $datos['uploadDate'] ) ) {
			return klevai_schema_falta( 'uploadDate' );
		}
		return true;
	}

	if ( 'HowTo' === $tipo ) {
		if ( ! isset( $datos['name'] ) || '' === trim( (string) $datos['name'] ) ) {
			return klevai_schema_falta( 'name' );
		}
		if ( empty( $datos['step'] ) || ! is_array( $datos['step'] ) ) {
			return klevai_schema_falta( 'step' );
		}
		foreach ( $datos['step'] as $paso ) {
			if ( ! is_array( $paso ) || ! isset( $paso['text'] ) || '' === trim( (string) $paso['text'] ) ) {
				return klevai_schema_falta( 'step[].text' );
			}
		}
		return true;
	}

	if ( 'Product' === $tipo ) {
		if ( ! isset( $datos['name'] ) || '' === trim( (string) $datos['name'] ) ) {
			return klevai_schema_falta( 'name' );
		}
		if ( isset( $datos['offers'] ) ) {
			if ( ! is_array( $datos['offers'] ) ) {
				return klevai_schema_falta( 'offers' );
			}
			if ( ! isset( $datos['offers']['price'] ) || '' === trim( (string) $datos['offers']['price'] ) ) {
				return klevai_schema_falta( 'offers.price' );
			}
			if ( ! isset( $datos['offers']['priceCurrency'] ) || '' === trim( (string) $datos['offers']['priceCurrency'] ) ) {
				return klevai_schema_falta( 'offers.priceCurrency' );
			}
		}
		return true;
	}

	if ( 'Organization' === $tipo ) {
		if ( ! isset( $datos['name'] ) || '' === trim( (string) $datos['name'] ) ) {
			return klevai_schema_falta( 'name' );
		}
		return true;
	}

	return true;
}

/**
 * Valida un dato estructurado: tipo de la lista cerrada y mínimos.
 *
 * Fuerza @context y @type: lo que venga en $datos para esas dos claves se ignora.
 *
 * @param string $tipo  Tipo pedido.
 * @param array  $datos Datos ya saneados.
 * @return array|WP_Error
 */
function klevai_schema_validar( $tipo, $datos ) {
	if ( ! in_array( $tipo, klevai_schema_tipos(), true ) ) {
		return new WP_Error(
			'klevai_schema_tipo',
			__( 'That structured data type is not allowed.', 'klevai-conector' ),
			array( 'status' => 400 )
		);
	}
	if ( ! is_array( $datos ) ) {
		return new WP_Error(
			'klevai_schema_datos',
			__( 'The structured data has to be an object.', 'klevai-conector' ),
			array( 'status' => 400 )
		);
	}
	$datos['@context'] = 'https://schema.org';
	$datos['@type']    = $tipo;
	$error             = klevai_schema_minimos( $tipo, $datos );
	if ( is_wp_error( $error ) ) {
		return $error;
	}
	return $datos;
}

/**
 * Sanea el campo «datos» y lo deja en array, listo para validar.
 *
 * @param string|array $crudo Valor recibido.
 * @return array|WP_Error
 */
function klevai_schema_datos_limpios( $crudo ) {
	if ( is_array( $crudo ) ) {
		$crudo = wp_json_encode( $crudo );
	}
	return klevai_limpiar_json( $crudo );
}

/**
 * Aplica «schema.post»: guarda el dato estructurado de un tipo en la entrada.
 *
 * @param array $datos Datos ya validados y saneados.
 * @return array|WP_Error
 */
function klevai_schema_post_aplicar( $datos ) {
	$post = klevai_post_valido( $datos['post_id'] );
	if ( is_wp_error( $post ) ) {
		return $post;
	}
	$limpios = klevai_schema_datos_limpios( $datos['datos'] );
	if ( is_wp_error( $limpios ) ) {
		return $limpios;
	}
	$valido = klevai_schema_validar( $datos['tipo'], $limpios );
	if ( is_wp_error( $valido ) ) {
		return $valido;
	}
	$antes   = klevai_meta_foto( $post->ID, array( '_klevai_schemas' ) );
	$schemas = get_post_meta( $post->ID, '_klevai_schemas', true );
	if ( ! is_array( $schemas ) ) {
		$schemas = array();
	}
	$schemas[ $datos['tipo'] ] = $valido;
	update_post_meta( $post->ID, '_klevai_schemas', $schemas );
	return array(
		'objeto'  => 'post:' . $post->ID,
		'resumen' => sprintf(
			/* translators: 1: structured data type, 2: post title. */
			__( 'Structured data (%1$s) set on "%2$s"', 'klevai-conector' ),
			$datos['tipo'],
			get_the_title( $post )
		),
		'antes'   => $antes,
	);
}

/**
 * Aplica «schema.post_quitar»: quita el dato estructurado de un tipo.
 *
 * @param array $datos Datos ya validados y saneados.
 * @return array|WP_Error
 */
function klevai_schema_post_quitar_aplicar( $datos ) {
	$post = klevai_post_valido( $datos['post_id'] );
	if ( is_wp_error( $post ) ) {
		return $post;
	}
	$schemas = get_post_meta( $post->ID, '_klevai_schemas', true );
	if ( ! is_array( $schemas ) || ! isset( $schemas[ $datos['tipo'] ] ) ) {
		return new WP_Error(
			'klevai_schema_no_esta',
			__( 'There is no structured data of that type on this post.', 'klevai-conector' ),
			array( 'status' => 404 )
		);
	}
	$antes = klevai_meta_foto( $post->ID, array( '_klevai_schemas' ) );
	unset( $schemas[ $datos['tipo'] ] );
	update_post_meta( $post->ID, '_klevai_schemas', $schemas );
	return array(
		'objeto'  => 'post:' . $post->ID,
		'resumen' => sprintf(
			/* translators: 1: structured data type, 2: post title. */
			__( 'Structured data (%1$s) removed from "%2$s"', 'klevai-conector' ),
			$datos['tipo'],
			get_the_title( $post )
		),
		'antes'   => $antes,
	);
}

/**
 * Deshace «schema.post» y «schema.post_quitar» devolviendo la meta como estaba.
 *
 * @param array $antes Foto de la meta.
 * @param array $datos Datos de la acción.
 * @return true|WP_Error
 */
function klevai_schema_post_deshacer( $antes, $datos ) {
	$post_id = isset( $datos['post_id'] ) ? absint( $datos['post_id'] ) : 0;
	if ( ! $post_id ) {
		return new WP_Error(
			'klevai_schema_post',
			__( 'Missing post.', 'klevai-conector' ),
			array( 'status' => 400 )
		);
	}
	klevai_meta_restaurar( $post_id, $antes );
	return true;
}

/**
 * Aplica «schema.sitio»: guarda un dato estructurado de negocio para el sitio entero.
 *
 * @param array $datos Datos ya validados y saneados.
 * @return array|WP_Error
 */
function klevai_schema_sitio_aplicar( $datos ) {
	$limpios = klevai_schema_datos_limpios( $datos['datos'] );
	if ( is_wp_error( $limpios ) ) {
		return $limpios;
	}
	$valido = klevai_schema_validar( $datos['tipo'], $limpios );
	if ( is_wp_error( $valido ) ) {
		return $valido;
	}
	$clave  = (string) $datos['clave'];
	$donde  = ( isset( $datos['donde'] ) && 'todas' === $datos['donde'] ) ? 'todas' : 'portada';
	$antes  = klevai_opcion_foto( 'klevai_schema_sitio' );
	$sitios = get_option( 'klevai_schema_sitio', array() );
	if ( ! is_array( $sitios ) ) {
		$sitios = array();
	}
	$sitios[ $clave ] = array(
		'tipo'  => $datos['tipo'],
		'datos' => $valido,
		'donde' => $donde,
	);
	update_option( 'klevai_schema_sitio', $sitios, false );
	return array(
		'objeto'  => 'sitio',
		'resumen' => sprintf(
			/* translators: 1: structured data type, 2: key of the location. */
			__( 'Site structured data (%1$s) set as "%2$s"', 'klevai-conector' ),
			$datos['tipo'],
			$clave
		),
		'antes'   => $antes,
	);
}

/**
 * Aplica «schema.sitio_quitar»: quita un dato estructurado de negocio del sitio.
 *
 * @param array $datos Datos ya validados y saneados.
 * @return array|WP_Error
 */
function klevai_schema_sitio_quitar_aplicar( $datos ) {
	$clave  = (string) $datos['clave'];
	$sitios = get_option( 'klevai_schema_sitio', array() );
	if ( ! is_array( $sitios ) || ! isset( $sitios[ $clave ] ) ) {
		return new WP_Error(
			'klevai_schema_sitio_no_esta',
			__( 'There is no site structured data with that key.', 'klevai-conector' ),
			array( 'status' => 404 )
		);
	}
	$antes = klevai_opcion_foto( 'klevai_schema_sitio' );
	unset( $sitios[ $clave ] );
	update_option( 'klevai_schema_sitio', $sitios, false );
	return array(
		'objeto'  => 'sitio',
		'resumen' => sprintf(
			/* translators: %s: key of the location. */
			__( 'Site structured data removed: "%s"', 'klevai-conector' ),
			$clave
		),
		'antes'   => $antes,
	);
}

/**
 * Deshace «schema.sitio» y «schema.sitio_quitar» devolviendo la opción como estaba.
 *
 * @param array $antes Foto de la opción.
 * @param array $datos Datos de la acción.
 * @return true
 */
function klevai_schema_sitio_deshacer( $antes, $datos ) {
	klevai_opcion_restaurar( 'klevai_schema_sitio', $antes );
	return true;
}

/**
 * Registra las acciones «schema.*» en la lista cerrada.
 */
add_action( 'klevai_acciones', 'klevai_schema_registrar' );
function klevai_schema_registrar() {
	klevai_registrar_accion(
		'schema.post',
		array(
			'campos'   => array(
				'post_id' => array( 'tipo' => 'entero', 'obligatorio' => true ),
				'tipo'    => array( 'tipo' => 'lista', 'obligatorio' => true, 'valores' => klevai_schema_tipos() ),
				'datos'   => array( 'tipo' => 'json', 'obligatorio' => true ),
			),
			'aplicar'  => 'klevai_schema_post_aplicar',
			'deshacer' => 'klevai_schema_post_deshacer',
		)
	);

	klevai_registrar_accion(
		'schema.post_quitar',
		array(
			'campos'   => array(
				'post_id' => array( 'tipo' => 'entero', 'obligatorio' => true ),
				'tipo'    => array( 'tipo' => 'lista', 'obligatorio' => true, 'valores' => klevai_schema_tipos() ),
			),
			'aplicar'  => 'klevai_schema_post_quitar_aplicar',
			'deshacer' => 'klevai_schema_post_deshacer',
		)
	);

	klevai_registrar_accion(
		'schema.sitio',
		array(
			'campos'   => array(
				'clave' => array( 'tipo' => 'texto', 'obligatorio' => true, 'max' => 40 ),
				'tipo'  => array( 'tipo' => 'lista', 'obligatorio' => true, 'valores' => klevai_schema_tipos_negocio() ),
				'datos' => array( 'tipo' => 'json', 'obligatorio' => true ),
				'donde' => array( 'tipo' => 'lista', 'obligatorio' => false, 'valores' => array( 'portada', 'todas' ) ),
			),
			'aplicar'  => 'klevai_schema_sitio_aplicar',
			'deshacer' => 'klevai_schema_sitio_deshacer',
		)
	);

	klevai_registrar_accion(
		'schema.sitio_quitar',
		array(
			'campos'   => array(
				'clave' => array( 'tipo' => 'texto', 'obligatorio' => true, 'max' => 40 ),
			),
			'aplicar'  => 'klevai_schema_sitio_quitar_aplicar',
			'deshacer' => 'klevai_schema_sitio_deshacer',
		)
	);
}

/**
 * Imprime los datos estructurados en el <head>.
 */
add_action( 'wp_head', 'klevai_schema_imprimir', 5 );
function klevai_schema_imprimir() {
	if ( is_singular() ) {
		$post_id = get_queried_object_id();
		if ( $post_id ) {
			$schemas = get_post_meta( $post_id, '_klevai_schemas', true );
			if ( is_array( $schemas ) ) {
				foreach ( $schemas as $datos ) {
					klevai_schema_script( $datos );
				}
			}
			// Los artículos del Blog ya publicados guardan su dato en la meta antigua.
			$antiguo = get_post_meta( $post_id, '_klevai_schema', true );
			if ( is_string( $antiguo ) && '' !== trim( $antiguo ) ) {
				$decodificado = json_decode( $antiguo, true );
				if ( is_array( $decodificado ) ) {
					klevai_schema_script( $decodificado );
				}
			}
		}
	}

	$sitios = get_option( 'klevai_schema_sitio', array() );
	if ( ! is_array( $sitios ) ) {
		return;
	}
	foreach ( $sitios as $sitio ) {
		if ( ! is_array( $sitio ) || empty( $sitio['datos'] ) || ! is_array( $sitio['datos'] ) ) {
			continue;
		}
		$donde = isset( $sitio['donde'] ) ? $sitio['donde'] : 'portada';
		if ( 'todas' === $donde || ( 'portada' === $donde && is_front_page() ) ) {
			klevai_schema_script( $sitio['datos'] );
		}
	}
}

/**
 * Imprime un dato estructurado como <script type="application/ld+json">.
 *
 * @param array $datos Dato a imprimir.
 */
function klevai_schema_script( $datos ) {
	if ( ! is_array( $datos ) || ! $datos ) {
		return;
	}
	$json = wp_json_encode(
		$datos,
		JSON_HEX_TAG | JSON_HEX_AMP | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES
	);
	if ( ! is_string( $json ) || '' === $json ) {
		return;
	}
	echo '<script type="application/ld+json">' . $json . '</script>' . "\n"; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
}
