<?php
/**
 * Image generation functions.
 *
 * @package WP-AutoInsight
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly.
}

/**
 * Image models offered per provider: id => label. Audited 2026-11-05.
 *
 * @since 4.5.3
 * @param string $provider 'openai' or 'gemini'.
 * @return array<string, string>
 */
function abcc_get_image_model_options( $provider ) {
	$options = array(
		'openai' => array(
			'gpt-image-2.5-flare'    => __( 'GPT Image 2.5 Flare (fast, default)', 'automated-blog-content-creator' ),
			'gpt-image-2.5-sunburst' => __( 'GPT Image 2.5 Sunburst (higher quality)', 'automated-blog-content-creator' ),
		),
		'gemini' => array(
			'gemini-2.5-flash-image'      => __( 'Flash (faster)', 'automated-blog-content-creator' ),
			'gemini-3.1-flash-lite-image' => __( 'Flash-Lite 3.1 (cheapest, 1K only)', 'automated-blog-content-creator' ),
			'gemini-3-pro-image'          => __( 'Pro (higher quality)', 'automated-blog-content-creator' ),
		),
	);

	return isset( $options[ $provider ] ) ? $options[ $provider ] : array();
}

/**
 * Output sizes a Gemini image model accepts.
 *
 * @since 4.6.1
 * @param string $model Gemini image model ID.
 * @return string[]
 */
function abcc_get_gemini_image_sizes( $model ) {
	if ( 'gemini-3.1-flash-lite-image' === (string) $model ) {
		return array( '1K' );
	}

	return array( '1K', '2K', '4K' );
}

/**
 * Picker options plus the stored model when it is retired-but-still-served,
 * so the form never silently switches a selection the provider still accepts.
 *
 * @since 4.5.3
 * @param string $provider 'openai' or 'gemini'.
 * @param string $stored   Resolved stored model ID.
 * @return array<string, string>
 */
function abcc_get_image_model_picker_options( $provider, $stored ) {
	$options = abcc_get_image_model_options( $provider );
	$stored  = (string) $stored;
	$retired = abcc_get_retired_image_models();

	if ( '' !== $stored && ! isset( $options[ $stored ] ) && isset( $retired[ $provider ][ $stored ] ) ) {
		$options = array_merge(
			array(
				/* translators: %s: model ID */
				$stored => sprintf( __( '%s (retiring soon)', 'automated-blog-content-creator' ), $stored ),
			),
			$options
		);
	}

	return $options;
}

/**
 * Retired image model IDs and what replaces them, with the retirement date.
 *
 * @since 4.5.3
 * @return array<string, array<string, array{successor: string, retires: string}>>
 */
function abcc_get_retired_image_models() {
	return array(
		'openai' => array(
			'dall-e-2'         => array(
				'successor' => 'gpt-image-2.5-flare',
				'retires'   => '2026-05-12',
			),
			'dall-e-3'         => array(
				'successor' => 'gpt-image-2.5-flare',
				'retires'   => '2026-05-12',
			),
			'gpt-image-1'      => array(
				'successor' => 'gpt-image-2.5-flare',
				'retires'   => '2026-10-23',
			),
			'gpt-image-1-mini' => array(
				'successor' => 'gpt-image-2.5-flare',
				'retires'   => '2026-12-01',
			),
			'gpt-image-1.5'    => array(
				'successor' => 'gpt-image-2.5-sunburst',
				'retires'   => '2026-12-01',
			),
		),
		'gemini' => array(
			'gemini-3-pro-image-preview' => array(
				'successor' => 'gemini-3-pro-image',
				'retires'   => '2026-06-25',
			),
			'gemini-2.5-flash-image'     => array(
				'successor' => 'gemini-3.1-flash-lite-image',
				'retires'   => '2027-03-15',
			),
		),
	);
}

/**
 * Map a stored image model to one the provider still serves.
 *
 * Past its retirement date an ID becomes its successor; IDs the plugin never
 * offered fall back to the provider's first option.
 *
 * @since 4.5.3
 * @param string   $provider 'openai' or 'gemini'.
 * @param string   $model    Stored model ID.
 * @param int|null $now      Unix time; null means now.
 * @return string
 */
function abcc_resolve_image_model( $provider, $model, $now = null ) {
	$model   = trim( (string) $model );
	$now     = null === $now ? abcc_get_retirement_now() : (int) $now;
	$retired = abcc_get_retired_image_models();
	$options = abcc_get_image_model_options( $provider );
	$map     = isset( $retired[ $provider ] ) ? $retired[ $provider ] : array();

	for ( $hops = 0; $hops < 3 && isset( $map[ $model ] ); $hops++ ) {
		$retires = strtotime( $map[ $model ]['retires'] . ' UTC' );
		if ( false !== $retires && $now < $retires ) {
			return $model;
		}
		$model = $map[ $model ]['successor'];
	}

	if ( '' === $model || ( ! isset( $options[ $model ] ) && ! isset( $map[ $model ] ) ) ) {
		reset( $options );
		return (string) key( $options );
	}

	return $model;
}

/**
 * Remember why the last image call failed, for the notice and the bulk table.
 *
 * @since 4.5.2
 * @param string $message Provider or transport reason; '' clears it.
 * @return void
 */
function abcc_set_last_image_error( $message ) {
	$GLOBALS['abcc_last_image_error'] = sanitize_text_field( (string) $message );
}

/**
 * @since 4.5.2
 * @return string Reason recorded by the last image attempt, or ''.
 */
function abcc_get_last_image_error() {
	return isset( $GLOBALS['abcc_last_image_error'] ) ? (string) $GLOBALS['abcc_last_image_error'] : '';
}

/**
 * Generates a featured image using AI services.
 *
 * @param string $text_model The text model being used.
 * @param array  $keywords Keywords for image generation.
 * @param array  $category_names Category names for context.
 * @return string|false Image URL on success, false on failure.
 */
function abcc_generate_featured_image( $text_model, $keywords, $category_names = array() ) {
	try {
		abcc_set_last_image_error( '' );

		// Check if image generation is enabled.
		if ( ! abcc_get_setting( 'openai_generate_images', true ) ) {
			return false;
		}

		// Build image prompt.
		$prompt = abcc_build_image_prompt( $keywords, $category_names );

		// Determine which service to use.
		$image_service = abcc_determine_image_service( $text_model );

		if ( empty( $image_service['service'] ) ) {
			abcc_debug_log( 'No available image generation service' );
			abcc_set_last_image_error( __( 'No image provider is set up. Featured images need an OpenAI, Gemini or Stability AI key under Connections > API Keys. To stop trying, turn featured images off under Media.', 'automated-blog-content-creator' ) );
			return false;
		}

		abcc_debug_log(
			sprintf(
				'Attempting to generate image using %s service with prompt: %s',
				$image_service['service'],
				$prompt
			)
		);

		// Generate image using determined service.
		switch ( $image_service['service'] ) {
			case 'openai':
				$openai_model   = abcc_get_setting( 'abcc_openai_image_model' );
				$openai_size    = abcc_get_setting( 'abcc_openai_image_size', '1024x1024' );
				$openai_quality = abcc_get_setting( 'abcc_openai_image_quality', 'medium' );
				$images         = abcc_openai_generate_images( $image_service['api_key'], $prompt, 1, $openai_size, $openai_quality, $openai_model );
				if ( ! empty( $images ) && is_array( $images ) ) {
					return $images[0];
				}
				break;

			case 'stability':
				$stability_size = abcc_get_setting( 'abcc_stability_image_size', '1024x1024' );
				$result         = abcc_stability_generate_images( $prompt, 1, $image_service['api_key'], $stability_size );
				if ( false !== $result ) {
					return $result;
				}
				break;

			case 'gemini':
				$gemini_image_model = abcc_get_setting( 'abcc_gemini_image_model' );
				$gemini_image_size  = abcc_get_setting( 'abcc_gemini_image_size', '2K' );
				$result             = abcc_gemini_generate_images( $image_service['api_key'], $prompt, $gemini_image_model, $gemini_image_size );
				if ( false !== $result ) {
					return $result;
				}
				break;
		}

		abcc_debug_log( 'Image generation failed for selected service' );
		return false;

	} catch ( Exception $e ) {
		abcc_debug_log( 'Image Generation Error: ' . $e->getMessage() );
		abcc_set_last_image_error( $e->getMessage() );
		return false;
	}
}

/**
 * Record whether featured-image generation was attempted and how it went.
 *
 * @since 4.4.0
 * @param int    $post_id Post ID.
 * @param bool   $success Whether generation succeeded.
 * @param string $reason  Failure reason. Ignored on success.
 * @return void
 */
function abcc_record_image_generation_attempt( $post_id, $success, $reason = '' ) {
	update_post_meta(
		(int) $post_id,
		'_abcc_image_generation_attempted',
		$success ? '1' : ( '' !== $reason ? $reason : __( 'Unknown error', 'automated-blog-content-creator' ) )
	);
}

/**
 * Resolve the keywords and model to use when retrying a failed featured image.
 *
 * The original generation's inputs live in _abcc_generation_params on the
 * content post (_abcc_job_keywords only exists on job posts). Posts without
 * params fall back to the post title.
 *
 * @since 4.4.0
 * @param int $post_id Post ID.
 * @return array array( 'keywords' => string[], 'model' => string )
 */
function abcc_get_image_retry_context( $post_id ) {
	$post_id  = (int) $post_id;
	$keywords = array();
	$model    = abcc_get_setting( 'prompt_select', '' );

	$params = json_decode( (string) get_post_meta( $post_id, '_abcc_generation_params', true ), true );

	if ( is_array( $params ) ) {
		if ( ! empty( $params['focus_keyword'] ) ) {
			// The original image prompt used the focus keyword, not the full list.
			$keywords = array( (string) $params['focus_keyword'] );
		} elseif ( ! empty( $params['keywords'] ) ) {
			$keywords = array_values( array_filter( array_map( 'strval', (array) $params['keywords'] ), 'strlen' ) );
		}

		if ( ! empty( $params['model'] ) ) {
			$model = (string) $params['model'];
		}
	}

	if ( empty( $keywords ) ) {
		$title    = get_the_title( $post_id );
		$keywords = '' !== (string) $title ? array( (string) $title ) : array();
	}

	return array(
		'keywords' => $keywords,
		'model'    => $model,
	);
}

/**
 * Build the meta box notice for a post whose featured image failed.
 *
 * @since 4.4.0
 * @param int $post_id Post ID.
 * @return string Notice HTML, or '' when there is nothing to report.
 */
function abcc_get_image_failure_notice_html( $post_id ) {
	$attempt = (string) get_post_meta( (int) $post_id, '_abcc_image_generation_attempted', true );

	if ( '' === $attempt || '1' === $attempt ) {
		return '';
	}

	return sprintf(
		'<div class="abcc-image-failure abcc-meta-notice"><p>%1$s <button type="button" class="button button-small abcc-retry-image" data-post-id="%2$d" data-nonce="%4$s">%3$s</button></p></div>',
		esc_html(
			sprintf(
				/* translators: %s: failure reason from the image provider */
				__( 'Could not generate a featured image — %s', 'automated-blog-content-creator' ),
				$attempt
			)
		),
		(int) $post_id,
		esc_html__( 'Retry', 'automated-blog-content-creator' ),
		esc_attr( wp_create_nonce( 'abcc_retry_image' ) )
	);
}

/**
 * Build featured image alt text.
 *
 * @param string $title           Post title.
 * @param string $primary_keyword Primary keyword.
 * @return string
 */
function abcc_build_featured_image_alt_text( $title, $primary_keyword ) {
	$title           = trim( (string) $title );
	$primary_keyword = trim( (string) $primary_keyword );

	if ( '' === $title ) {
		return '';
	}

	// Sites without an SEO plugin have no primary keyword; the title alone is
	// still a real description, an empty alt is not.
	return '' === $primary_keyword ? $title : $title . ' - ' . $primary_keyword;
}

/**
 * Register a local image file as an attachment and set it as the featured image.
 *
 * media_sideload_image() HTTP-GETs a URL we just wrote to disk — a round trip to
 * the site's own frontend that fails on local, basic-auth, and firewalled
 * installs. Registering from the local path skips the network entirely.
 *
 * @since 4.4.0
 * @param int    $post_id  Target post.
 * @param string $path     Absolute path to an image file inside the uploads dir.
 * @param string $alt_text Optional alt text.
 * @param array  $args     Optional. 'title' attachment title; 'set_thumbnail' (default true).
 * @return int|false Attachment ID, or false on failure.
 */
function abcc_attach_local_image_to_post( $post_id, $path, $alt_text = '', $args = array() ) {
	$args = wp_parse_args(
		(array) $args,
		array(
			'title'         => '',
			'set_thumbnail' => true,
		)
	);

	if ( ! file_exists( $path ) ) {
		abcc_debug_log( 'Featured Image Error: local file missing at ' . $path );
		return false;
	}

	if ( ! function_exists( 'wp_generate_attachment_metadata' ) ) {
		require_once ABSPATH . 'wp-admin/includes/image.php';
	}

	$filetype = wp_check_filetype( basename( $path ), null );

	$attachment_id = wp_insert_attachment(
		array(
			'post_mime_type' => $filetype['type'] ? $filetype['type'] : 'image/png',
			'post_title'     => '' !== trim( (string) $args['title'] ) ? sanitize_text_field( $args['title'] ) : sanitize_file_name( pathinfo( $path, PATHINFO_FILENAME ) ),
			'post_content'   => '',
			'post_status'    => 'inherit',
		),
		$path,
		$post_id
	);

	if ( is_wp_error( $attachment_id ) || ! $attachment_id ) {
		abcc_debug_log( 'Featured Image Error: wp_insert_attachment failed for ' . $path );
		return false;
	}

	wp_update_attachment_metadata( $attachment_id, wp_generate_attachment_metadata( $attachment_id, $path ) );

	if ( ! empty( $alt_text ) ) {
		update_post_meta( $attachment_id, '_wp_attachment_image_alt', $alt_text );
	}

	if ( ! empty( $args['set_thumbnail'] ) ) {
		set_post_thumbnail( $post_id, $attachment_id );
	}

	return (int) $attachment_id;
}

/**
 * Sets the featured image for a post.
 *
 * @param int    $post_id Post ID.
 * @param string $image_url Image URL.
 * @param string $alt_text Optional alt text.
 * @param array  $args Optional. See abcc_attach_local_image_to_post().
 * @return int|false Attachment ID on success, false on failure.
 */
function abcc_set_featured_image( $post_id, $image_url, $alt_text = '', $args = array() ) {
	try {
		// Local file: register directly, no self-HTTP.
		if ( 0 === strpos( $image_url, 'file://' ) || file_exists( $image_url ) ) {
			return abcc_attach_local_image_to_post( $post_id, str_replace( 'file://', '', $image_url ), $alt_text, $args );
		}

		// Generated images live in our own uploads dir — map the URL back to a
		// path so attaching never needs a loopback HTTP request.
		$uploads = wp_upload_dir();
		if ( ! empty( $uploads['baseurl'] ) && 0 === strpos( $image_url, $uploads['baseurl'] ) ) {
			$local_path = $uploads['basedir'] . substr( $image_url, strlen( $uploads['baseurl'] ) );
			if ( file_exists( $local_path ) ) {
				return abcc_attach_local_image_to_post( $post_id, $local_path, $alt_text, $args );
			}
		}

		if ( ! function_exists( 'media_sideload_image' ) ) {
			require_once ABSPATH . 'wp-admin/includes/media.php';
			require_once ABSPATH . 'wp-admin/includes/file.php';
			require_once ABSPATH . 'wp-admin/includes/image.php';
		}

		// Download and attach the image.
		$attachment_id = media_sideload_image( $image_url, $post_id, null, 'id' );

		if ( is_wp_error( $attachment_id ) ) {
			throw new Exception( $attachment_id->get_error_message() );
		}

		// Set alt text if provided.
		if ( ! empty( $alt_text ) ) {
			update_post_meta( $attachment_id, '_wp_attachment_image_alt', $alt_text );
		}

		if ( ! empty( $args['title'] ) ) {
			wp_update_post(
				array(
					'ID'         => $attachment_id,
					'post_title' => sanitize_text_field( $args['title'] ),
				)
			);
		}

		// Set as featured image.
		set_post_thumbnail( $post_id, $attachment_id );
		return $attachment_id;

	} catch ( Exception $e ) {
		abcc_debug_log( 'Featured Image Error: ' . $e->getMessage() );
		return false;
	}
}

/**
 * Curated image style presets. slug => translatable label.
 *
 * Slugs double as the prompt text, so they stay in English regardless of the
 * admin locale — image models respond best to English style terms.
 *
 * @since 4.5.0
 * @return array<string, string>
 */
function abcc_get_image_style_options() {
	return array(
		'editorial photography' => __( 'Editorial photography', 'automated-blog-content-creator' ),
		'flat illustration'     => __( 'Flat illustration', 'automated-blog-content-creator' ),
		'3D render'             => __( '3D render', 'automated-blog-content-creator' ),
		'minimalist line art'   => __( 'Minimalist line art', 'automated-blog-content-creator' ),
		'watercolor'            => __( 'Watercolor', 'automated-blog-content-creator' ),
		'cinematic'             => __( 'Cinematic', 'automated-blog-content-creator' ),
		'custom'                => __( 'Custom…', 'automated-blog-content-creator' ),
	);
}

/**
 * Sanitize the image style setting. Unknown values fall back to the default preset.
 *
 * @since 4.5.0
 * @param mixed $value Raw value.
 * @return string
 */
function abcc_sanitize_image_style( $value ) {
	if ( is_string( $value ) && isset( abcc_get_image_style_options()[ $value ] ) ) {
		return $value;
	}

	return 'editorial photography';
}

/**
 * Sanitize the custom image style text: plain text, at most 200 characters.
 *
 * @since 4.5.0
 * @param mixed $value Raw value.
 * @return string
 */
function abcc_sanitize_image_style_custom( $value ) {
	if ( ! is_string( $value ) ) {
		return '';
	}

	$value = sanitize_text_field( wp_strip_all_tags( $value ) );

	return mb_substr( $value, 0, 200 );
}

/**
 * Effective style text for image prompts.
 *
 * A preset returns its slug; 'custom' returns the saved custom text, or the
 * default preset when that text is blank so a half-configured setting never
 * emits "Style: ".
 *
 * @since 4.5.0
 * @return string
 */
function abcc_get_effective_image_style() {
	$style = abcc_sanitize_image_style( abcc_get_setting( 'abcc_image_style', 'editorial photography' ) );

	if ( 'custom' !== $style ) {
		return $style;
	}

	$custom = abcc_sanitize_image_style_custom( abcc_get_setting( 'abcc_image_style_custom', '' ) );

	return '' !== $custom ? $custom : 'editorial photography';
}

/**
 * Builds the image generation prompt.
 *
 * Shape: "{keywords}. Related to: {categories}. Style: {style}. Clean
 * composition, natural lighting, no text, no watermarks, no logos."
 *
 * @param array $keywords Keywords for the image.
 * @param array $category_names Category names for context.
 * @return string The generated prompt.
 */
function abcc_build_image_prompt( $keywords, $category_names ) {
	$prompt_parts = array();

	if ( ! empty( $keywords ) ) {
		$prompt_parts[] = implode( ', ', array_map( 'sanitize_text_field', (array) $keywords ) );
	}

	if ( ! empty( $category_names ) ) {
		$prompt_parts[] = 'Related to: ' . implode( ', ', array_map( 'sanitize_text_field', (array) $category_names ) );
	}

	$prompt_parts[] = 'Style: ' . abcc_get_effective_image_style();

	// Text and logos in generated images are almost always garbled; keep them out.
	$prompt_parts[] = 'Clean composition, natural lighting, no text, no watermarks, no logos';

	$prompt_parts = array_filter(
		array_map(
			static function ( $part ) {
				return rtrim( trim( (string) $part ), '.' );
			},
			$prompt_parts
		),
		'strlen'
	);

	return implode( '. ', $prompt_parts ) . '.';
}
