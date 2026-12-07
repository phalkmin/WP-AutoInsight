<?php
/**
 * Onboarding functionality for WP-AutoInsight
 *
 * @package WP-AutoInsight
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly.
}

/**
 * Ordered onboarding step model.
 *
 * Numbered steps drive the progress indicator and navigation; 'success' is
 * the terminal screen (num 0). Provider-first flow as of v4.3.
 *
 * @since 4.3.0
 * @return array
 */
function abcc_get_onboarding_steps() {
	return array(
		array(
			'key'     => 'provider',
			'num'     => 1,
			'partial' => 'step-providers.php',
			'title'   => __( 'Connect a provider', 'automated-blog-content-creator' ),
		),
		array(
			'key'     => 'post_status',
			'num'     => 2,
			'partial' => 'step-post-status.php',
			'title'   => __( 'New post default', 'automated-blog-content-creator' ),
		),
		array(
			'key'     => 'first_topic',
			'num'     => 3,
			'partial' => 'step-first-topic.php',
			'title'   => __( 'Create a Topic', 'automated-blog-content-creator' ),
		),
		array(
			'key'     => 'try_audio',
			'num'     => 4,
			'partial' => 'step-try-audio.php',
			'title'   => __( 'Try audio', 'automated-blog-content-creator' ),
		),
		array(
			'key'     => 'success',
			'num'     => 0,
			'partial' => 'step-success.php',
			'title'   => __( 'All set', 'automated-blog-content-creator' ),
		),
	);
}

/**
 * Show the onboarding page for new users.
 *
 * @since 3.1.0
 * @return void
 */
function abcc_show_onboarding_page() {
	wp_enqueue_style( 'abcc-onboarding-styles', plugins_url( '/css/onboarding.css', __DIR__ ), array(), ABCC_VERSION );
	wp_enqueue_script( 'abcc-onboarding-scripts', plugins_url( '/js/onboarding.js', __DIR__ ), array( 'jquery', 'abcc-ui-script' ), ABCC_VERSION, true );

	// Provider IDs only; key values never reach the page.
	$configured_providers = array();
	foreach ( abcc_get_provider_ids() as $provider_id ) {
		if ( ! empty( abcc_get_provider_api_key( $provider_id ) ) ) {
			$configured_providers[] = $provider_id;
		}
	}

	wp_localize_script(
		'abcc-onboarding-scripts',
		'abccOnboarding',
		array(
			'ajaxurl'             => admin_url( 'admin-ajax.php' ),
			'nonce'               => wp_create_nonce( 'abcc_onboarding' ),
			'configuredProviders' => $configured_providers,
			'providerNames'       => wp_list_pluck( abcc_get_provider_registry(), 'name' ),
			'i18n'                => array(
				'testing'          => __( 'Testing connection...', 'automated-blog-content-creator' ),
				'success'          => __( 'Connection successful!', 'automated-blog-content-creator' ),
				'error'            => __( 'Connection failed. Please check your API key.', 'automated-blog-content-creator' ),
				'keySaved'         => __( 'Key already saved', 'automated-blog-content-creator' ),
				'enterKey'         => __( 'Please enter an API key', 'automated-blog-content-creator' ),
				'test'             => __( 'Test', 'automated-blog-content-creator' ),
				'testConnection'   => __( 'Test Connection', 'automated-blog-content-creator' ),
				'finishing'        => __( 'Finishing...', 'automated-blog-content-creator' ),
				'finish'           => __( 'Finish setup', 'automated-blog-content-creator' ),
				'saveFailed'       => __( 'Could not save your choice. Please try again.', 'automated-blog-content-creator' ),
				'topicFailed'      => __( 'Could not create the topic. Please try again.', 'automated-blog-content-creator' ),
				'networkError'     => __( 'Network error. Please try again.', 'automated-blog-content-creator' ),
				'leaveWarning'     => __( 'Are you sure you want to leave? Your onboarding progress will be lost.', 'automated-blog-content-creator' ),
				/* translators: %s: Comma-separated list of connected AI providers. */
				'connectedVia'     => __( 'Connected via WordPress Connectors: %s', 'automated-blog-content-creator' ),
				'confirmSkip'      => __( 'Are you sure you want to skip the setup? You can always configure WP-AutoInsight later in the settings.', 'automated-blog-content-creator' ),
				'connectorsActive' => __( '✓ Connectors Active', 'automated-blog-content-creator' ),
				'copyKey'          => __( 'Copy API key', 'automated-blog-content-creator' ),
			),
		)
	);

	?>
	<div class="wrap abcc-onboarding-wrap">
		<?php // core common.js moves admin notices after the first .wrap h1 unless this marker exists, which lands them in the white-on-gradient header. ?>
		<hr class="wp-header-end">
		<div class="abcc-onboarding-container">
			<!-- Header -->
			<div class="abcc-onboarding-header">
				<h1><?php esc_html_e( 'Welcome to WP-AutoInsight!', 'automated-blog-content-creator' ); ?></h1>
				<p><?php esc_html_e( 'Let\'s get you set up and creating content in just a few minutes.', 'automated-blog-content-creator' ); ?></p>
				<div class="abcc-progress-bar">
					<div class="abcc-progress-fill" data-step="1"></div>
				</div>
				<div class="abcc-step-indicators">
					<?php
					foreach ( abcc_get_onboarding_steps() as $step ) :
						if ( 0 === $step['num'] ) {
							continue;
						}
						$active = 1 === $step['num'] ? ' active' : '';
						?>
						<span class="abcc-step<?php echo esc_attr( $active ); ?>" data-step="<?php echo (int) $step['num']; ?>"><?php echo (int) $step['num']; ?></span>
					<?php endforeach; ?>
				</div>
			</div>

	<?php
	foreach ( abcc_get_onboarding_steps() as $step ) {
		$partial = __DIR__ . '/admin/onboarding/' . $step['partial'];
		if ( file_exists( $partial ) ) {
			include $partial;
		}
	}
	?>
		</div>
	</div>
	<?php
}

/**
 * Get icon for onboarding goal.
 *
 * @since 3.1.0
 * @param string $goal_key The goal identifier.
 * @return string SVG icon markup.
 */
function abcc_get_goal_icon( $goal_key ) {
	$icons = array(
		'blogger'  => '<span class="dashicons dashicons-admin-users"></span>',
		'business' => '<span class="dashicons dashicons-building"></span>',
		'news'     => '<span class="dashicons dashicons-megaphone"></span>',
		'creative' => '<span class="dashicons dashicons-art"></span>',
	);

	return $icons[ $goal_key ] ?? '<span class="dashicons dashicons-welcome-write-blog"></span>';
}

/**
 * Check if user has any API key configured.
 *
 * @since 3.1.0
 * @return bool Whether any API key is configured.
 */
function abcc_has_any_api_key() {
	foreach ( abcc_get_provider_ids() as $provider ) {
		if ( abcc_provider_is_ready( $provider ) ) {
			return true;
		}
	}

	return false;
}

/**
 * Check if user has generated any content.
 *
 * @since 3.1.0
 * @return bool Whether any content has been generated.
 */
function abcc_has_generated_content() {
	// Check if any posts were created by the plugin.
	$posts = get_posts(
		array(
			'meta_query'     => array(
				array(
					'key'     => '_abcc_generated',
					'compare' => 'EXISTS',
				),
			),
			'posts_per_page' => 1,
		)
	);

	return ! empty( $posts );
}

/**
 * Mark existing users to skip onboarding.
 *
 * @since 3.1.0
 * @return void
 */
function abcc_check_existing_user_on_activation() {
	// Runs on every admin_init; once the flag is set nothing below can change it.
	if ( get_option( 'abcc_onboarding_completed', false ) ) {
		return;
	}

	// If any API key exists or any content has been generated, mark as completed.
	if ( abcc_has_any_api_key() || abcc_has_generated_content() ) {
		update_option( 'abcc_onboarding_completed', true );
	}
}

/**
 * AJAX handler for API key testing.
 *
 * @since 3.1.0
 * @return void
 */
function abcc_handle_onboarding_test_api() {
	check_ajax_referer( 'abcc_onboarding', 'nonce' );

	if ( ! current_user_can( 'manage_options' ) ) {
		wp_send_json_error( array( 'message' => __( 'Permission denied.', 'automated-blog-content-creator' ) ) );
		return;
	}

	$provider     = isset( $_POST['provider'] ) ? sanitize_text_field( wp_unslash( $_POST['provider'] ) ) : '';
	$api_key      = isset( $_POST['api_key'] ) ? sanitize_text_field( wp_unslash( $_POST['api_key'] ) ) : '';
	$is_wp_config = isset( $_POST['wp_config'] ) && $_POST['wp_config'] === 'true';

	// On multisite the custom endpoint's key belongs to the network admin.
	if ( 'custom' === sanitize_key( $provider ) && ! abcc_current_user_can_manage_custom_endpoint() ) {
		wp_send_json_error( array( 'message' => __( 'Only a network administrator can change the custom endpoint.', 'automated-blog-content-creator' ) ) );
		return;
	}

	// Get API key from wp-config if needed
	if ( $is_wp_config ) {
		$constant_name = abcc_get_provider_constant_name( $provider );
		if ( ! empty( $constant_name ) && defined( $constant_name ) ) {
			$api_key = constant( $constant_name );
		}
	}

	if ( empty( $api_key ) ) {
		wp_send_json_error( array( 'message' => __( 'API key is required', 'automated-blog-content-creator' ) ) );
		return;
	}

	$test_result = abcc_test_provider_connection( $provider, $api_key );
	// A typed key is only a candidate until it passes; its failures must not mark a working key.
	if ( is_wp_error( $test_result ) ) {
		if ( $is_wp_config ) {
			abcc_record_provider_validation( $provider, false, $test_result->get_error_message() );
		}
		wp_send_json_error( array( 'message' => $test_result->get_error_message() ) );
		return;
	}

	if ( empty( $test_result['success'] ) ) {
		if ( $is_wp_config ) {
			abcc_record_provider_validation( $provider, false, (string) ( $test_result['error'] ?? '' ) );
		}
		wp_send_json_error( array( 'message' => $test_result['error'] ) );
		return;
	}

	abcc_record_provider_validation( $provider, true );

	// Save the API key only if it's not from wp-config and provider is a known valid value.
	if ( ! $is_wp_config && in_array( $provider, abcc_get_provider_ids(), true ) ) {
		abcc_set_provider_saved_api_key( $provider, $api_key );
	}

	// Keep a model the site can already use; restart auto-tests wp-config keys.
	$current_provider = abcc_get_provider_for_model( abcc_get_setting( 'prompt_select' ) );
	$first_model      = abcc_get_provider_default_model( $provider );
	if ( ! empty( $first_model ) && empty( abcc_get_provider_api_key( $current_provider ) ) ) {
		abcc_update_setting( 'prompt_select', abcc_build_model_selection( $provider, $first_model ) );
	}

	wp_send_json_success( array( 'message' => __( 'Connection successful!', 'automated-blog-content-creator' ) ) );
}
add_action( 'wp_ajax_abcc_onboarding_test_api', 'abcc_handle_onboarding_test_api' );

/**
 * AJAX handler for skipping onboarding.
 *
 * @since 3.1.0
 * @return void
 */
function abcc_handle_onboarding_skip() {
	check_ajax_referer( 'abcc_onboarding', 'nonce' );

	if ( ! current_user_can( 'manage_options' ) ) {
		wp_send_json_error( array( 'message' => __( 'Permission denied.', 'automated-blog-content-creator' ) ) );
		return;
	}

	update_option( 'abcc_onboarding_completed', true );
	wp_send_json_success( array( 'message' => 'Onboarding skipped' ) );
}
add_action( 'wp_ajax_abcc_onboarding_skip', 'abcc_handle_onboarding_skip' );

/**
 * AJAX: create the user's first Topic during onboarding (optional step).
 *
 * @since 4.3.0
 * @return void
 */
function abcc_handle_onboarding_first_topic() {
	check_ajax_referer( 'abcc_onboarding', 'nonce' );

	if ( ! current_user_can( 'manage_options' ) ) {
		wp_send_json_error( array( 'message' => __( 'Permission denied.', 'automated-blog-content-creator' ) ) );
		return;
	}

	$title     = isset( $_POST['title'] ) ? sanitize_text_field( wp_unslash( $_POST['title'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Missing -- nonce verified above.
	$prompt    = isset( $_POST['prompt'] ) ? sanitize_textarea_field( wp_unslash( $_POST['prompt'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Missing
	$frequency = isset( $_POST['frequency'] ) ? sanitize_key( wp_unslash( $_POST['frequency'] ) ) : 'weekly'; // phpcs:ignore WordPress.Security.NonceVerification.Missing

	if ( '' === $title || '' === $prompt ) {
		wp_send_json_error( array( 'message' => __( 'A topic needs a name and a prompt.', 'automated-blog-content-creator' ) ) );
		return;
	}

	$topic_id = abcc_create_topic(
		array(
			'title'     => $title,
			'prompt'    => $prompt,
			'frequency' => $frequency,
		)
	);

	if ( is_wp_error( $topic_id ) ) {
		wp_send_json_error( array( 'message' => $topic_id->get_error_message() ) );
		return;
	}

	wp_send_json_success( array( 'topic_id' => $topic_id ) );
}
add_action( 'wp_ajax_abcc_onboarding_first_topic', 'abcc_handle_onboarding_first_topic' );

/**
 * AJAX: finish onboarding from the final step.
 *
 * @since 4.3.0
 * @return void
 */
function abcc_handle_onboarding_complete() {
	check_ajax_referer( 'abcc_onboarding', 'nonce' );

	if ( ! current_user_can( 'manage_options' ) ) {
		wp_send_json_error( array( 'message' => __( 'Permission denied.', 'automated-blog-content-creator' ) ) );
		return;
	}

	update_option( 'abcc_onboarding_completed', true );
	set_transient( 'abcc_onboarding_just_completed', true, 300 );

	wp_send_json_success();
}
add_action( 'wp_ajax_abcc_onboarding_complete', 'abcc_handle_onboarding_complete' );

/**
 * AJAX: persist the default post-status choice from onboarding.
 *
 * @since 4.3.0
 * @return void
 */
function abcc_handle_onboarding_post_status() {
	check_ajax_referer( 'abcc_onboarding', 'nonce' );

	if ( ! current_user_can( 'manage_options' ) ) {
		wp_send_json_error( array( 'message' => __( 'Permission denied.', 'automated-blog-content-creator' ) ) );
		return;
	}

	$raw_status = isset( $_POST['status'] ) ? sanitize_text_field( wp_unslash( $_POST['status'] ) ) : 'draft'; // phpcs:ignore WordPress.Security.NonceVerification.Missing -- nonce verified above via check_ajax_referer.
	$status     = abcc_sanitize_post_status( $raw_status ); // Enforces draft|publish.
	abcc_update_setting( 'abcc_default_post_status', $status );

	if ( isset( $_POST['language'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Missing -- nonce verified above via check_ajax_referer.
		abcc_update_setting(
			'abcc_content_language',
			abcc_sanitize_content_language( sanitize_text_field( wp_unslash( $_POST['language'] ) ) ) // phpcs:ignore WordPress.Security.NonceVerification.Missing -- nonce verified above via check_ajax_referer.
		);
	}

	wp_send_json_success( array( 'status' => abcc_get_setting( 'abcc_default_post_status' ) ) );
}
add_action( 'wp_ajax_abcc_onboarding_post_status', 'abcc_handle_onboarding_post_status' );

/**
 * Test OpenAI API connection.
 *
 * @since 3.1.0
 * @param string $api_key The API key to test.
 * @return mixed Whether the connection test succeeded.
 */
function abcc_test_openai_connection( $api_key ) {
	try {
		$client   = new ABCC_OpenAI_Client( $api_key );
		$response = $client->create_chat_completion(
			array(
				array(
					'role'    => 'user',
					'content' => 'Hello',
				),
			),
			array(
				'model'      => abcc_get_provider_connection_test_model( 'openai' ),
				'max_tokens' => 5,
			)
		);

		if ( is_wp_error( $response ) ) {
			return array(
				'success' => false,
				'error'   => abcc_get_transport_error_text( $response ),
			);
		}

		if ( ! isset( $response['choices'] ) ) {
			return array(
				'success' => false,
				'error'   => __( 'Unexpected response format from OpenAI', 'automated-blog-content-creator' ),
			);
		}

		return array( 'success' => true );

	} catch ( Exception $e ) {
		return array(
			'success' => false,
			'error'   => sprintf(
				/* translators: %s: Error message */
				__( 'OpenAI connection failed: %s', 'automated-blog-content-creator' ),
				$e->getMessage()
			),
		);
	}
}

/**
 * Test Claude API connection.
 *
 * @since 3.1.0
 * @param string $api_key The API key to test.
 * @return mixed Whether the connection test succeeded.
 */
function abcc_test_claude_connection( $api_key ) {
	try {
		$headers = array(
			'Content-Type'      => 'application/json',
			'x-api-key'         => $api_key,
			'anthropic-version' => '2023-06-01',
		);

		$body = array(
			'model'      => abcc_get_provider_connection_test_model( 'claude' ),
			'max_tokens' => 5,
			'messages'   => array(
				array(
					'role'    => 'user',
					'content' => 'Hello',
				),
			),
		);

		$response = wp_remote_post(
			'https://api.anthropic.com/v1/messages',
			array(
				'headers' => $headers,
				'body'    => wp_json_encode( $body ),
				'timeout' => 30,
			)
		);

		if ( is_wp_error( $response ) ) {
			return array(
				'success' => false,
				'error'   => abcc_get_network_error_message( $response ),
			);
		}

		$response_code = wp_remote_retrieve_response_code( $response );
		$response_body = wp_remote_retrieve_body( $response );

		if ( 200 !== $response_code ) {
			$error_data = json_decode( $response_body, true );
			$error_msg  = isset( $error_data['error']['message'] ) ? $error_data['error']['message'] : 'Unknown API error';

			return array(
				'success' => false,
				'error'   => sprintf(
					/* translators: 1: HTTP status code, 2: Error message */
					__( 'Claude API error (%1$d): %2$s', 'automated-blog-content-creator' ),
					$response_code,
					$error_msg
				),
			);
		}

		// Verify response has expected structure
		$data = json_decode( $response_body, true );
		if ( ! isset( $data['content'] ) || ! is_array( $data['content'] ) ) {
			return array(
				'success' => false,
				'error'   => __( 'Unexpected response format from Claude API', 'automated-blog-content-creator' ),
			);
		}

		return array( 'success' => true );

	} catch ( Exception $e ) {
		return array(
			'success' => false,
			'error'   => sprintf(
				/* translators: %s: Error message */
				__( 'Claude connection failed: %s', 'automated-blog-content-creator' ),
				$e->getMessage()
			),
		);
	}
}

/**
 * Test Gemini API connection.
 *
 * @since 3.1.0
 * @param string $api_key The API key to test.
 * @return mixed Whether the connection test succeeded.
 */
function abcc_test_gemini_connection( $api_key ) {
	$model             = abcc_get_provider_connection_test_model( 'gemini' );
	$flags             = function_exists( 'abcc_get_model_flags' ) ? abcc_get_model_flags( 'gemini', $model ) : array();
	$min_output        = ! empty( $flags['min_output_tokens'] ) ? (int) $flags['min_output_tokens'] : 0;
	$generation_config = array(
		'maxOutputTokens' => max( 16, $min_output ),
	);

	if ( ! empty( $flags['thinking_level'] ) ) {
		$generation_config['thinkingConfig'] = array(
			'thinkingLevel' => strtoupper( (string) $flags['thinking_level'] ),
		);
	} elseif ( isset( $flags['thinking_budget'] ) && null !== $flags['thinking_budget'] ) {
		$generation_config['thinkingConfig'] = array(
			'thinkingBudget' => (int) $flags['thinking_budget'],
		);
	}

	$url      = 'https://generativelanguage.googleapis.com/v1beta/models/' . rawurlencode( $model ) . ':generateContent';
	$response = wp_remote_post(
		$url,
		array(
			'headers'            => array(
				'Content-Type'   => 'application/json',
				'x-goog-api-key' => $api_key,
			),
			'body'               => wp_json_encode(
				array(
					'contents'         => array(
						array( 'parts' => array( array( 'text' => 'Hello' ) ) ),
					),
					'generationConfig' => $generation_config,
				)
			),
			'timeout'            => 15,
			'redirection'        => 0,
			'reject_unsafe_urls' => true,
		)
	);

	if ( is_wp_error( $response ) ) {
		return array(
			'success' => false,
			'error'   => abcc_get_transport_error_text( $response ),
		);
	}

	$code = wp_remote_retrieve_response_code( $response );
	if ( $code < 200 || $code >= 300 ) {
		$data    = json_decode( wp_remote_retrieve_body( $response ), true );
		$message = $data['error']['message'] ?? sprintf(
			/* translators: %d: HTTP status code */
			__( 'Gemini API returned HTTP %d', 'automated-blog-content-creator' ),
			$code
		);
		return array(
			'success' => false,
			'error'   => $message,
		);
	}

	$data  = json_decode( wp_remote_retrieve_body( $response ), true );
	$parts = isset( $data['candidates'][0]['content']['parts'] ) && is_array( $data['candidates'][0]['content']['parts'] )
		? $data['candidates'][0]['content']['parts']
		: array();
	$text  = null;

	foreach ( $parts as $part ) {
		if ( ! is_array( $part ) || ! empty( $part['thought'] ) ) {
			continue;
		}
		if ( isset( $part['text'] ) && is_string( $part['text'] ) ) {
			$text = $part['text'];
			break;
		}
	}

	if ( null === $text ) {
		return array(
			'success' => false,
			'error'   => __( 'Gemini API returned empty response', 'automated-blog-content-creator' ),
		);
	}

	return array( 'success' => true );
}

/**
 * Admin notice for completed onboarding.
 *
 * @since 3.1.0
 * @return void
 */
function abcc_onboarding_completed_notice() {
	if ( get_transient( 'abcc_onboarding_just_completed' ) ) {
		delete_transient( 'abcc_onboarding_just_completed' );
		?>
		<div class="notice notice-success is-dismissible">
			<p><?php esc_html_e( '🎉 Welcome to WP-AutoInsight! You\'re all set up and ready to start creating content.', 'automated-blog-content-creator' ); ?></p>
		</div>
		<?php
	}
}
add_action( 'admin_notices', 'abcc_onboarding_completed_notice' );

/**
 * Test Perplexity API connection.
 *
 * @since 3.3.0
 * @param string $api_key The API key to test.
 * @return array Whether the connection test succeeded.
 */
function abcc_test_perplexity_connection( $api_key ) {
	try {
		$response = wp_remote_post(
			'https://api.perplexity.ai/chat/completions',
			array(
				'headers' => array(
					'Content-Type'       => 'application/json',
					'Authorization'      => 'Bearer ' . $api_key,
					'X-Pplx-Integration' => 'wp-autoinsight',
				),
				'body'    => wp_json_encode(
					array(
						'model'      => abcc_get_provider_connection_test_model( 'perplexity' ),
						'max_tokens' => 5,
						'messages'   => array(
							array(
								'role'    => 'user',
								'content' => 'Hello',
							),
						),
					)
				),
				'timeout' => 30,
			)
		);

		if ( is_wp_error( $response ) ) {
			return array(
				'success' => false,
				'error'   => abcc_get_network_error_message( $response ),
			);
		}

		$response_code = wp_remote_retrieve_response_code( $response );
		$response_body = wp_remote_retrieve_body( $response );

		if ( 200 !== $response_code ) {
			$error_data = json_decode( $response_body, true );
			$error_msg  = isset( $error_data['error']['message'] ) ? $error_data['error']['message'] : 'Unknown API error';

			return array(
				'success' => false,
				'error'   => sprintf(
					/* translators: 1: HTTP status code, 2: Error message */
					__( 'Perplexity API error (%1$d): %2$s', 'automated-blog-content-creator' ),
					$response_code,
					$error_msg
				),
			);
		}

		$data = json_decode( $response_body, true );
		if ( ! isset( $data['choices'] ) || ! is_array( $data['choices'] ) ) {
			return array(
				'success' => false,
				'error'   => __( 'Unexpected response format from Perplexity API', 'automated-blog-content-creator' ),
			);
		}

		return array( 'success' => true );

	} catch ( Exception $e ) {
		return array(
			'success' => false,
			'error'   => sprintf(
				/* translators: %s: Error message */
				__( 'Perplexity connection failed: %s', 'automated-blog-content-creator' ),
				$e->getMessage()
			),
		);
	}
}
