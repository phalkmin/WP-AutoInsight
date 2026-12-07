<?php
/**
 * Versioned settings schema and migration helpers.
 *
 * @package WP-AutoInsight
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly.
}

/**
 * Get the default content template.
 *
 * @return array
 */
function abcc_get_default_content_template() {
	return array(
		'name'   => 'Default Template',
		'prompt' => 'Write a {tone} blog post in {language} titled "{title}", focused on {keyword}, '
			. 'for readers interested in {category}. Work these related keywords in naturally where they fit: {keywords}. '
			. 'Open with a concrete hook — a specific detail or scenario — never a broad scene-setting cliché. '
			. 'Prefer short paragraphs and concrete examples over abstractions, and close with a takeaway the reader can act on.',
	);
}

/**
 * Human name for a stored content template slug.
 *
 * @since 4.5.2
 * @param string $slug Template slug.
 * @return string Name, or the slug when unknown.
 */
function abcc_get_content_template_name( $slug ) {
	$slug      = (string) $slug;
	$templates = abcc_get_setting( 'abcc_content_templates', array() );

	if ( is_array( $templates ) && ! empty( $templates[ $slug ]['name'] ) ) {
		return (string) $templates[ $slug ]['name'];
	}

	return '' === $slug ? 'default' : $slug;
}

/**
 * Build the content templates array from the settings form arrays.
 *
 * Names and prompts are keyed by slug; the slug list only fixes the order.
 * The built-in Default template is read-only and always present.
 *
 * @since 4.5.0
 * @param array $slugs   Ordered template slugs.
 * @param array $names   Template names keyed by slug.
 * @param array $prompts Template prompts keyed by slug.
 * @return array
 */
function abcc_sanitize_content_templates_input( $slugs, $names, $prompts ) {
	$templates = array();
	$names     = is_array( $names ) ? $names : array();
	$prompts   = is_array( $prompts ) ? $prompts : array();

	foreach ( (array) $slugs as $slug ) {
		$slug = sanitize_key( (string) $slug );
		if ( '' === $slug || 'default' === $slug ) {
			continue;
		}
		$templates[ $slug ] = array(
			'name'   => isset( $names[ $slug ] ) ? sanitize_text_field( (string) $names[ $slug ] ) : '',
			'prompt' => isset( $prompts[ $slug ] ) ? sanitize_textarea_field( (string) $prompts[ $slug ] ) : '',
		);
	}

	$templates['default'] = abcc_get_default_content_template();

	return $templates;
}

/**
 * Build keyword groups from the form arrays; rows with no name and no keywords are dropped.
 *
 * @since 4.5.2
 * @param array $names       Group names by index.
 * @param array $keywords    Keyword textareas by index.
 * @param array $categories  Category IDs by index.
 * @param array $templates   Template slugs by index.
 * @param array $models      Model overrides by index (already restricted to callable models by the caller).
 * @param array $char_limits Length overrides by index.
 * @return array
 */
function abcc_sanitize_keyword_groups_input( $names, $keywords, $categories, $templates, $models, $char_limits ) {
	$groups = array();
	foreach ( (array) $names as $index => $name ) {
		$name           = sanitize_text_field( (string) $name );
		$keywords_raw   = isset( $keywords[ $index ] ) ? sanitize_textarea_field( (string) $keywords[ $index ] ) : '';
		$keywords_array = array_values( array_filter( array_map( 'trim', explode( "\n", $keywords_raw ) ), 'strlen' ) );

		if ( '' === $name && empty( $keywords_array ) ) {
			continue;
		}

		$char_limit = isset( $char_limits[ $index ] ) ? absint( $char_limits[ $index ] ) : 0;
		if ( $char_limit > 0 ) {
			$char_limit = min( 4000, max( 100, $char_limit ) );
		}

		$groups[] = array(
			'name'       => $name,
			'keywords'   => $keywords_array,
			'category'   => isset( $categories[ $index ] ) ? absint( $categories[ $index ] ) : 0,
			'template'   => isset( $templates[ $index ] ) ? sanitize_text_field( (string) $templates[ $index ] ) : 'default',
			'model'      => isset( $models[ $index ] ) ? sanitize_text_field( (string) $models[ $index ] ) : '',
			'char_limit' => $char_limit,
		);
	}
	return $groups;
}

/**
 * Get the versioned settings schema.
 *
 * @return array
 */
function abcc_get_settings_schema() {
	$schema = array(
		'version'  => ABCC_VERSION,
		'settings' => array(
			'abcc_version'                    => array(
				'default' => ABCC_VERSION,
				'export'  => false,
			),
			'abcc_onboarding_completed'       => array(
				'default' => false,
				'export'  => false,
			),
			'abcc_keyword_groups'             => array(
				'default' => array(
					array(
						'name'     => 'Default Group',
						'keywords' => array(),
						'category' => 0,
						'template' => 'default',
					),
				),
			),
			'abcc_content_templates'          => array(
				'default' => array(
					'default' => abcc_get_default_content_template(),
				),
			),
			'custom_tone'                     => array( 'default' => '' ),
			'openai_tone'                     => array( 'default' => 'friendly' ),
			'openai_generate_seo'             => array( 'default' => true ),
			'abcc_draft_first'                => array(
				'default' => true,
				'export'  => false,
			),
			'abcc_default_post_status'        => array(
				'default'  => 'draft',
				'sanitize' => 'abcc_sanitize_post_status',
			),
			'abcc_content_language'           => array(
				'default'  => 'site',
				'sanitize' => 'abcc_sanitize_content_language',
			),
			// '' means the audience is derived from the category or keyword.
			'abcc_content_audience'           => array(
				'default'  => '',
				'sanitize' => 'sanitize_text_field',
			),
			'abcc_answer_engine_mode'         => array(
				'default'  => false,
				'sanitize' => 'rest_sanitize_boolean',
			),
			'abcc_selected_post_types'        => array( 'default' => array( 'post' ) ),
			'prompt_select'                   => array( 'default' => 'openai::gpt-5.4-mini' ),
			'abcc_fallback_chain'             => array(
				'default'  => array(),
				'sanitize' => 'abcc_sanitize_fallback_chain',
			),
			'abcc_composer_last_source'       => array(
				'default'  => '',
				'export'   => false,
				'sanitize' => 'abcc_sanitize_composer_source',
			),
			'openai_api_key'                  => array( 'default' => '' ),
			'gemini_api_key'                  => array( 'default' => '' ),
			'claude_api_key'                  => array( 'default' => '' ),
			'perplexity_api_key'              => array( 'default' => '' ),
			'openrouter_api_key'              => array( 'default' => '' ),
			'custom_api_key'                  => array( 'default' => '' ),
			// Kept on reset with its key: a key left behind would be sent to the next host entered.
			'abcc_custom_endpoint'            => array(
				'reset'    => false,
				'default'  => array(
					'base_url'            => '',
					'model'               => '',
					'context_window'      => 8192,
					'max_output'          => 4096,
					'allow_local'         => false,
					'is_local'            => false,
					'constant_key_origin' => '',
				),
				'sanitize' => 'abcc_sanitize_custom_endpoint',
			),
			// provider => model ID => definition; merged into the registry on read.
			'abcc_custom_models'              => array(
				'default'  => array(),
				'sanitize' => 'abcc_sanitize_custom_models',
			),
			'stability_api_key'               => array( 'default' => '' ),
			'abcc_perplexity_citation_style'  => array( 'default' => 'inline' ),
			'abcc_perplexity_recency_filter'  => array( 'default' => '' ),
			'openai_auto_create'              => array( 'default' => '' ),
			// 1200 ≈ 900 words. Installs from before 4.6 that never saved a length are pinned to 200 on upgrade.
			'openai_char_limit'               => array( 'default' => 1200 ),
			'openai_email_notifications'      => array( 'default' => false ),
			'openai_generate_images'          => array( 'default' => true ),
			'preferred_image_service'         => array( 'default' => 'auto' ),
			'abcc_image_style'                => array(
				'default'  => 'editorial photography',
				'sanitize' => 'abcc_sanitize_image_style',
			),
			'abcc_image_style_custom'         => array(
				'default'  => '',
				'sanitize' => 'abcc_sanitize_image_style_custom',
			),
			'abcc_gemini_image_model'         => array( 'default' => 'gemini-2.5-flash-image' ),
			'abcc_gemini_image_size'          => array( 'default' => '2K' ),
			'abcc_openai_image_model'         => array( 'default' => 'gpt-image-2.5-flare' ),
			'abcc_openai_image_size'          => array( 'default' => '1024x1024' ),
			'abcc_openai_image_quality'       => array( 'default' => 'medium' ),
			'abcc_stability_image_size'       => array( 'default' => '1024x1024' ),
			'abcc_enable_audio_transcription' => array( 'default' => true ),
			'abcc_supported_audio_formats'    => array( 'default' => array( 'mp3', 'wav', 'm4a', 'webm' ) ),
			'abcc_transcription_language'     => array( 'default' => 'auto' ),
			'abcc_audio_default_mode'         => array(
				'default'  => 'transcript_plus_intro',
				'sanitize' => 'abcc_sanitize_audio_mode',
			),
			'abcc_auto_alt_text'              => array( 'default' => true ),
			'abcc_enable_infographics'        => array( 'default' => true ),
			'abcc_infographic_provider'       => array(
				'default'  => 'auto',
				'sanitize' => 'abcc_sanitize_infographic_provider',
			),
			'abcc_topics_last_sweep'          => array(
				'default'  => 0,
				'export'   => false,
				'sanitize' => 'absint',
			),
			'abcc_first_generation_at'        => array(
				'default'  => 0,
				'export'   => false,
				'sanitize' => 'absint',
			),
			'abcc_generation_success_count'   => array(
				'default'  => 0,
				'export'   => false,
				'sanitize' => 'absint',
			),
			'abcc_last_generation_error_at'   => array(
				'default'  => 0,
				'export'   => false,
				'sanitize' => 'absint',
			),
			'abcc_allowed_roles'              => array( 'default' => array( 'administrator', 'editor' ) ),
			'abcc_debug_logging'              => array( 'default' => false ),
		),
	);

	// Extensions add keys under 'settings'; abcc_get_setting() reads them and
	// abcc_get_exportable_settings() skips entries flagged 'export' => false.
	return apply_filters( 'abcc_settings_schema', $schema );
}

/**
 * Sanitize a post-status setting value.
 *
 * Generated posts are only ever created as draft or publish; anything
 * unexpected falls back to the safe default.
 *
 * @since 4.2.0
 * @param mixed $value Raw value.
 * @return string 'publish' or 'draft'.
 */
function abcc_sanitize_post_status( $value ) {
	return 'publish' === $value ? 'publish' : 'draft';
}

/**
 * @since 4.5.2
 * @param mixed $value Raw value.
 * @return string One of auto|openai|stability|gemini.
 */
function abcc_sanitize_infographic_provider( $value ) {
	$value = is_string( $value ) ? sanitize_key( $value ) : '';
	return in_array( $value, array( 'auto', 'openai', 'stability', 'gemini' ), true ) ? $value : 'auto';
}

/**
 * Keep only real, non-attachment post types; an empty selection means Posts.
 *
 * @since 4.5.2
 * @param array $raw Submitted post type slugs.
 * @return string[]
 */
function abcc_sanitize_selected_post_types( $raw ) {
	$clean = array();
	foreach ( (array) $raw as $slug ) {
		$slug = sanitize_key( (string) $slug );
		if ( '' === $slug || 'attachment' === $slug || ! post_type_exists( $slug ) ) {
			continue;
		}
		$clean[] = $slug;
	}
	$clean = array_values( array_unique( $clean ) );

	return empty( $clean ) ? array( 'post' ) : $clean;
}

/**
 * Sanitize a Composer source token.
 *
 * Valid shapes are 'group:<int>' (keyword-group index) and 'topic:<int>'
 * (topic post ID). Anything else — including non-strings — collapses to
 * the empty string, which the resolver treats as "first group with keywords".
 *
 * @since 4.3.0
 * @param mixed $value Raw value.
 * @return string '' | 'group:N' | 'topic:N'
 */
function abcc_sanitize_composer_source( $value ) {
	if ( ! is_string( $value ) || '' === $value ) {
		return '';
	}

	if ( preg_match( '/^(group|topic):(\d+)$/', $value, $matches ) ) {
		return $matches[1] . ':' . (int) $matches[2];
	}

	return '';
}

/**
 * Get a setting definition.
 *
 * @param string $key Setting key.
 * @return array|null
 */
function abcc_get_setting_definition( $key ) {
	$schema = abcc_get_settings_schema();

	return $schema['settings'][ $key ] ?? null;
}

/**
 * Get the default value for a setting.
 *
 * @param string $key      Setting key.
 * @param mixed  $fallback Fallback default.
 * @return mixed
 */
function abcc_get_setting_default( $key, $fallback = null ) {
	$definition = abcc_get_setting_definition( $key );

	if ( isset( $definition['default'] ) ) {
		return $definition['default'];
	}

	return $fallback;
}

/**
 * Get a setting value using the schema default when needed.
 *
 * @param string $key      Setting key.
 * @param mixed  $fallback Fallback default.
 * @return mixed
 */
function abcc_get_setting( $key, $fallback = null ) {
	return get_option( $key, abcc_get_setting_default( $key, $fallback ) );
}

/**
 * Settings worth carrying to another site: no credentials, no internal state.
 *
 * @since 4.5.2
 * @return array key => value, with booleans as booleans.
 */
function abcc_get_exportable_settings() {
	$schema   = abcc_get_settings_schema();
	$exported = array();

	foreach ( $schema['settings'] as $key => $def ) {
		if ( '_api_key' === substr( $key, -8 ) || ( isset( $def['export'] ) && false === $def['export'] ) ) {
			continue;
		}
		// Extension schema entries may omit a default.
		$default = is_array( $def ) && array_key_exists( 'default', $def ) ? $def['default'] : null;
		$value   = abcc_get_setting( $key, $default );
		if ( is_bool( $default ) ) {
			$value = ( true === $value || '1' === $value || 1 === $value );
		}
		$exported[ $key ] = $value;
	}

	return $exported;
}

/**
 * Restore every portable setting to its schema default.
 *
 * Uses the export rule: credentials and `'export' => false` entries (version,
 * onboarding and other install state) are kept, since resetting them would
 * re-run migrations and reopen the wizard. `'reset' => false` entries (the
 * custom endpoint) are kept too. The capability grant follows the restored
 * role list.
 *
 * @since 4.5.2
 * @return void
 */
function abcc_reset_settings() {
	$schema = abcc_get_settings_schema();

	foreach ( $schema['settings'] as $key => $def ) {
		if ( '_api_key' === substr( $key, -8 ) || ( isset( $def['export'] ) && false === $def['export'] ) || ( isset( $def['reset'] ) && false === $def['reset'] ) ) {
			continue;
		}
		abcc_update_setting( $key, is_array( $def ) && array_key_exists( 'default', $def ) ? $def['default'] : null );
	}

	if ( function_exists( 'abcc_sync_prompt_ai_capability' ) ) {
		abcc_sync_prompt_ai_capability( abcc_get_setting( 'abcc_allowed_roles', array( 'administrator', 'editor' ) ) );
	}
}

/**
 * Update a setting.
 *
 * @param string $key   Setting key.
 * @param mixed  $value Value.
 * @return bool
 */
function abcc_update_setting( $key, $value ) {
	return update_option( $key, $value );
}

/**
 * Queue a one-time migration notice.
 *
 * @param string $from_version Previous version.
 * @param string $to_version   Current version.
 * @return void
 */
function abcc_queue_settings_migration_notice( $from_version, $to_version ) {
	update_option(
		'abcc_settings_migration_notice',
		array(
			'from' => $from_version,
			'to'   => $to_version,
		)
	);
}

/**
 * Display the migration notice.
 *
 * @return void
 */
function abcc_display_settings_migration_notice() {
	if ( ! current_user_can( 'manage_options' ) ) {
		return;
	}

	$notice = get_option( 'abcc_settings_migration_notice', array() );
	if ( empty( $notice['from'] ) || empty( $notice['to'] ) ) {
		return;
	}

	delete_option( 'abcc_settings_migration_notice' );
	?>
	<div class="notice notice-success is-dismissible">
		<p>
			<?php
			echo esc_html(
				sprintf(
					/* translators: 1: previous version, 2: current version */
					__( 'Settings migrated from v%1$s to v%2$s. Your API keys and keyword groups are intact.', 'automated-blog-content-creator' ),
					$notice['from'],
					$notice['to']
				)
			);
			?>
		</p>
	</div>
	<?php
}
add_action( 'admin_notices', 'abcc_display_settings_migration_notice' );

/**
 * Whether the current admin screen may carry one of the plugin's notices.
 *
 * The plugin's own screens and the Posts list; never the whole admin
 * (WordPress.org guideline 11).
 *
 * @since 4.6.1
 * @return bool
 */
function abcc_is_plugin_notice_screen() {
	$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
	if ( ! $screen || empty( $screen->id ) ) {
		return false;
	}
	$id = (string) $screen->id;

	return 'edit-post' === $id || false !== strpos( $id, 'automated-blog-content-creator' );
}

/**
 * Display the one-time draft-mode notice after upgrading to 4.2.
 *
 * Existing installs default to draft-first after the upgrade; the notice
 * explains the change and links to the setting. Dismissal is per-user.
 *
 * @since 4.2.0
 * @return void
 */
function abcc_display_draft_mode_notice() {
	if ( ! current_user_can( 'manage_options' ) ) {
		return;
	}

	if ( 1 !== (int) get_option( 'abcc_draft_mode_notice', 0 ) ) {
		return;
	}

	if ( ! abcc_is_plugin_notice_screen() ) {
		return;
	}

	if ( get_user_meta( get_current_user_id(), 'abcc_draft_mode_notice_dismissed', true ) ) {
		return;
	}

	$settings_url = admin_url( 'admin.php?page=automated-blog-content-creator-post&tab=settings' );
	?>
	<div class="notice notice-info is-dismissible" data-abcc-notice="draft-mode">
		<p>
			<strong><?php esc_html_e( 'WP-AutoInsight 4.2:', 'automated-blog-content-creator' ); ?></strong>
			<?php esc_html_e( 'Generated posts are now saved as drafts by default so you can review them before they go live. Prefer immediate publishing? Change it in the settings.', 'automated-blog-content-creator' ); ?>
			<a href="<?php echo esc_url( $settings_url ); ?>"><?php esc_html_e( 'Review setting', 'automated-blog-content-creator' ); ?></a>
		</p>
	</div>
	<script>
	jQuery( function ( $ ) {
		$( document ).on( 'click', '[data-abcc-notice="draft-mode"] .notice-dismiss', function () {
			$.post( ajaxurl, {
				action: 'abcc_dismiss_draft_mode_notice',
				nonce: '<?php echo esc_js( wp_create_nonce( 'abcc_dismiss_draft_mode_notice' ) ); ?>'
			} );
		} );
	} );
	</script>
	<?php
}
add_action( 'admin_notices', 'abcc_display_draft_mode_notice' );

/**
 * Persist per-user dismissal of the draft-mode notice.
 *
 * @since 4.2.0
 * @return void
 */
function abcc_handle_dismiss_draft_mode_notice() {
	check_ajax_referer( 'abcc_dismiss_draft_mode_notice', 'nonce' );

	if ( ! current_user_can( 'manage_options' ) ) {
		wp_send_json_error();
		return;
	}

	update_user_meta( get_current_user_id(), 'abcc_draft_mode_notice_dismissed', 1 );
	wp_send_json_success();
}
add_action( 'wp_ajax_abcc_dismiss_draft_mode_notice', 'abcc_handle_dismiss_draft_mode_notice' );

/**
 * One-time notice after upgrading to 4.6: what the current length costs and
 * what a full article would cost. Shown on the plugin's screens and the
 * Dashboard while the length is below the new default; dismissal is per user.
 *
 * @since 4.6.0
 * @return void
 */
function abcc_display_length_notice() {
	if ( ! current_user_can( 'manage_options' ) || ! abcc_is_length_notice_screen() ) {
		return;
	}

	if ( 1 !== (int) get_option( 'abcc_length_notice', 0 ) ) {
		return;
	}

	if ( get_user_meta( get_current_user_id(), 'abcc_length_notice_dismissed', true ) ) {
		return;
	}

	$text = abcc_get_length_notice_text();
	if ( '' === $text['message'] ) {
		return;
	}

	$settings_url = admin_url( 'admin.php?page=automated-blog-content-creator-post&tab=settings' );
	?>
	<div class="notice notice-info is-dismissible" data-abcc-notice="length">
		<p>
			<strong><?php esc_html_e( 'WP-AutoInsight 4.6:', 'automated-blog-content-creator' ); ?></strong>
			<?php echo esc_html( $text['message'] ); ?>
			<a href="<?php echo esc_url( $settings_url ); ?>"><?php esc_html_e( 'Change post length', 'automated-blog-content-creator' ); ?></a>
		</p>
	</div>
	<script>
	jQuery( function ( $ ) {
		$( document ).on( 'click', '[data-abcc-notice="length"] .notice-dismiss', function () {
			$.post( ajaxurl, {
				action: 'abcc_dismiss_length_notice',
				nonce: '<?php echo esc_js( wp_create_nonce( 'abcc_dismiss_length_notice_nonce' ) ); ?>'
			} );
		} );
	} );
	</script>
	<?php
}
add_action( 'admin_notices', 'abcc_display_length_notice' );

/**
 * The plugin's own screens and the WordPress Dashboard; never the whole admin.
 *
 * @since 4.6.0
 * @return bool
 */
function abcc_is_length_notice_screen() {
	$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
	if ( ! $screen || empty( $screen->id ) ) {
		return false;
	}
	$id = (string) $screen->id;

	return 'dashboard' === $id || false !== strpos( $id, 'automated-blog-content-creator' );
}

/**
 * Text of the 4.6 length notice, or an empty message when the length is already at the new default.
 *
 * @since 4.6.0
 * @return array{message: string}
 */
function abcc_get_length_notice_text() {
	$current_limit = (int) abcc_get_setting( 'openai_char_limit', 200 );
	$full_limit    = (int) abcc_get_setting_default( 'openai_char_limit', 1200 );

	if ( $current_limit >= $full_limit ) {
		return array( 'message' => '' );
	}

	$current = abcc_get_length_cost_text( $current_limit );
	$full    = abcc_get_length_cost_text( $full_limit );

	if ( null === $current['cost'] || null === $full['cost'] ) {
		$message = sprintf(
			/* translators: 1: current word count, 2: word count of a full article */
			__( 'Your posts are still set to about %1$s words. You can now write full articles of about %2$s words. Longer posts cost more, and the price of your current model is unknown.', 'automated-blog-content-creator' ),
			number_format_i18n( $current['words'] ),
			number_format_i18n( $full['words'] )
		);
	} else {
		$message = sprintf(
			/* translators: 1: current word count, 2: current cost, 3: word count of a full article, 4: its cost */
			__( 'Your posts are still set to about %1$s words (≈$%2$s each). You can now write full articles of about %3$s words for ≈$%4$s each with your current model.', 'automated-blog-content-creator' ),
			number_format_i18n( $current['words'] ),
			abcc_format_cost_amount( $current['cost'] ),
			number_format_i18n( $full['words'] ),
			abcc_format_cost_amount( $full['cost'] )
		);
	}

	return array( 'message' => $message );
}

/**
 * Persist per-user dismissal of the 4.6 length notice.
 *
 * @since 4.6.0
 * @return void
 */
function abcc_handle_dismiss_length_notice() {
	check_ajax_referer( 'abcc_dismiss_length_notice_nonce', 'nonce' );

	if ( ! current_user_can( 'manage_options' ) ) {
		wp_send_json_error();
		return;
	}

	update_user_meta( get_current_user_id(), 'abcc_length_notice_dismissed', 1 );
	wp_send_json_success();
}
add_action( 'wp_ajax_abcc_dismiss_length_notice', 'abcc_handle_dismiss_length_notice' );

/**
 * Run settings migrations.
 *
 * @return void
 */
function abcc_run_settings_migrations() {
	$had_version = false !== get_option( 'abcc_version' );
	// No version and no current or legacy install options: nothing to migrate.
	$is_fresh = ! $had_version
		&& false === get_option( 'openai_api_key' )
		&& false === get_option( 'abcc_content_templates' )
		&& false === get_option( 'abcc_keyword_groups' )
		&& false === get_option( 'prompt_select' )
		&& false === get_option( 'openai_keywords' )
		&& false === get_option( 'openai_selected_categories' );

	if ( $is_fresh ) {
		$schema = abcc_get_settings_schema();
		foreach ( $schema['settings'] as $key => $definition ) {
			if ( 0 === strpos( $key, 'openai_' ) && false !== get_option( $key ) ) {
				$is_fresh = false;
				break;
			}
		}
	}

	$installed_version = get_option( 'abcc_version', '1.0.0' );
	$start_version     = $installed_version;

	if ( version_compare( $installed_version, '3.3.0', '<' ) ) {
		$installed_version = '3.3.0';
		abcc_update_setting( 'abcc_version', $installed_version );
	}

	if ( version_compare( $installed_version, '3.5.0', '<' ) ) {
		if ( false === get_option( 'abcc_content_templates' ) ) {
			abcc_update_setting(
				'abcc_content_templates',
				array(
					'default' => abcc_get_default_content_template(),
				)
			);
		}

		if ( false === get_option( 'abcc_keyword_groups' ) ) {
			$old_keywords        = get_option( 'openai_keywords', '' );
			$selected_categories = get_option( 'openai_selected_categories', array() );
			$keyword_array       = array_filter( array_map( 'trim', explode( "\n", $old_keywords ) ) );

			abcc_update_setting(
				'abcc_keyword_groups',
				array(
					array(
						'name'     => 'Default Group',
						'keywords' => $keyword_array,
						'category' => ! empty( $selected_categories ) ? (int) $selected_categories[0] : 0,
						'template' => 'default',
					),
				)
			);
		}

		$installed_version = '3.5.0';
		abcc_update_setting( 'abcc_version', $installed_version );
	}

	if ( version_compare( $installed_version, '3.6.0', '<' ) ) {
		if ( method_exists( 'ABCC_Plugin', 'instance' ) ) {
			ABCC_Plugin::instance()->setup_prompt_ai_capability();
		}

		$installed_version = '3.6.0';
		abcc_update_setting( 'abcc_version', $installed_version );
	}

	if ( version_compare( $installed_version, '3.7.0', '<' ) ) {
		$installed_version = '3.7.0';
		abcc_update_setting( 'abcc_version', $installed_version );
	}

	if ( version_compare( $installed_version, '3.8.0', '<' ) ) {
		if ( false === get_option( 'abcc_content_templates' ) ) {
			abcc_update_setting(
				'abcc_content_templates',
				array(
					'default' => abcc_get_default_content_template(),
				)
			);
		}

		$current_model = get_option( 'prompt_select', '' );
		if ( empty( $current_model ) ) {
			abcc_update_setting( 'prompt_select', abcc_get_setting_default( 'prompt_select' ) );
		}

		$installed_version = '3.8.0';
		abcc_update_setting( 'abcc_version', $installed_version );
	}

	if ( version_compare( $installed_version, '4.0.0', '<' ) ) {
		// Seed allowed roles if not already set (new in 4.0).
		if ( false === get_option( 'abcc_allowed_roles' ) ) {
			abcc_update_setting( 'abcc_allowed_roles', abcc_get_setting_default( 'abcc_allowed_roles' ) );
		}

		// Seed debug logging flag if not already set (new in 4.0).
		if ( false === get_option( 'abcc_debug_logging' ) ) {
			abcc_update_setting( 'abcc_debug_logging', abcc_get_setting_default( 'abcc_debug_logging' ) );
		}

		$installed_version = '4.0.0';
		abcc_update_setting( 'abcc_version', $installed_version );
	}

	if ( version_compare( $installed_version, '4.2.0', '<' ) ) {
		// Raw get_option on purpose: abcc_get_setting would mask an explicit
		// false ("always publish") behind the schema default (true).
		$old_draft_first = get_option( 'abcc_draft_first' );
		if ( false !== $old_draft_first ) {
			abcc_update_setting( 'abcc_default_post_status', $old_draft_first ? 'draft' : 'publish' );

			// One-time notice for real upgrades whose stored preference was
			// translated; fresh installs and pre-draft_first installs (no
			// behavior change — both default to draft) are skipped.
			if ( version_compare( $start_version, '1.0.0', '>' ) ) {
				update_option( 'abcc_draft_mode_notice', 1 );
			}
		}
		// abcc_draft_first is superseded — left in place until the UI swap;
		// abcc_resolve_post_status() reads only abcc_default_post_status.

		$installed_version = '4.2.0';
		abcc_update_setting( 'abcc_version', $installed_version );
	}

	if ( version_compare( get_option( 'abcc_version', '1.0.0' ), ABCC_VERSION, '<' ) ) {
		// Cron events are scheduled on activation only (since 4.4.0); re-check
		// on upgrade so installs that lost them recover without a reactivate.
		if ( ! wp_next_scheduled( 'abcc_daily_provider_health_check' ) ) {
			wp_schedule_event( time(), 'daily', 'abcc_daily_provider_health_check' );
		}
		if ( ! wp_next_scheduled( 'abcc_run_topic_schedules' ) ) {
			wp_schedule_event( time() + HOUR_IN_SECONDS, 'hourly', 'abcc_run_topic_schedules' );
		}

		// The 'default' template slug is read-only in the UI, so upgrades can
		// refresh it — otherwise stored copies keep the wording of whatever
		// version first wrote them. Custom templates are never touched.
		$abcc_templates = abcc_get_setting( 'abcc_content_templates', array() );
		if ( is_array( $abcc_templates ) ) {
			$abcc_templates['default'] = abcc_get_default_content_template();
			abcc_update_setting( 'abcc_content_templates', $abcc_templates );
		}

		// 4.6 raised the default length from 200 to 1200. An install that never
		// saved one keeps writing 150-word posts until its owner chooses otherwise.
		if ( ! $is_fresh && version_compare( $start_version, '4.6.0', '<' ) ) {
			if ( false === get_option( 'openai_char_limit' ) ) {
				abcc_update_setting( 'openai_char_limit', 200 );
			}
			if ( false === get_option( 'abcc_length_notice' ) ) {
				update_option( 'abcc_length_notice', 1 );
			}
		}

		abcc_update_setting( 'abcc_version', ABCC_VERSION );
	}

	if ( ! $is_fresh && version_compare( $start_version, ABCC_VERSION, '<' ) ) {
		abcc_queue_settings_migration_notice( $start_version, ABCC_VERSION );
	}
}
