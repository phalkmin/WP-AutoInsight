<?php
/**
 * User-facing generation error messages.
 *
 * The wrapper produces machine codes; this maps them to sentences a
 * non-technical site owner can act on. Raw upstream strings never reach the
 * user — they go to the debug log.
 *
 * @package WP-AutoInsight
 * @since 4.4.0
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly.
}

/**
 * Turn a generation WP_Error into an actionable user-facing message.
 *
 * @since 4.4.0
 * @param mixed $error   WP_Error from the provider wrapper. Other types yield the generic message.
 * @param array $context Optional 'provider' and 'model'.
 * @return string Translated, escaped-safe plain text (no markup).
 */
function abcc_format_generation_error( $error, $context = array() ) {
	$provider_id    = isset( $context['provider'] ) ? (string) $context['provider'] : '';
	$provider_label = '';

	if ( '' !== $provider_id && function_exists( 'abcc_get_provider' ) ) {
		$provider       = abcc_get_provider( $provider_id );
		$provider_label = ! empty( $provider['name'] ) ? $provider['name'] : ucfirst( $provider_id );
	} elseif ( '' !== $provider_id ) {
		$provider_label = ucfirst( $provider_id );
	}

	if ( '' === $provider_label ) {
		$provider_label = __( 'The AI provider', 'automated-blog-content-creator' );
	}

	$code = is_wp_error( $error ) ? $error->get_error_code() : '';

	switch ( $code ) {
		case 'abcc_no_api_key':
			return sprintf(
				/* translators: %s: provider name */
				__( 'No API key configured for %s. Add one in Connections > API Keys.', 'automated-blog-content-creator' ),
				$provider_label
			);

		case 'abcc_provider_auth_error':
			return sprintf(
				/* translators: %s: provider name */
				__( '%s rejected the API key. Check it under Connections > API Keys.', 'automated-blog-content-creator' ),
				$provider_label
			);

		case 'abcc_provider_rate_limited':
			return sprintf(
				/* translators: %s: provider name */
				__( '%s is rate limiting requests. Wait a minute and try again, or switch to another provider.', 'automated-blog-content-creator' ),
				$provider_label
			);

		case 'abcc_provider_server_error':
			return sprintf(
				/* translators: %s: provider name */
				__( '%s is having server trouble. This is on their side. Try again shortly or use a different provider.', 'automated-blog-content-creator' ),
				$provider_label
			);

		case 'context_overflow':
			return __( 'The prompt is longer than this model can accept. Use fewer keywords, or lower Content Length under Settings > General.', 'automated-blog-content-creator' );

		case 'abcc_provider_text_unsupported':
			return sprintf(
				/* translators: %s: provider name */
				__( '%s does not generate text. Choose a different provider for this task.', 'automated-blog-content-creator' ),
				$provider_label
			);

		case 'abcc_unknown_provider':
			return __( 'That provider is not available. Pick a model from Connections > API Keys.', 'automated-blog-content-creator' );

		case 'abcc_unknown_model':
			return __( 'The saved model names a provider this site does not have. Pick a model from Connections > API Keys.', 'automated-blog-content-creator' );

		case 'abcc_provider_payment_required':
			return sprintf(
				/* translators: %s: provider name */
				__( '%s reports the key is out of credits or over its spending limit. Add credits or raise the limit, then try again.', 'automated-blog-content-creator' ),
				$provider_label
			);

		case 'abcc_reasoning_only':
			return sprintf(
				/* translators: %s: provider name */
				__( '%s spent the whole output budget thinking and returned no text. Raise Content Length under Settings > General, or pick a non-reasoning model.', 'automated-blog-content-creator' ),
				$provider_label
			);

		case 'abcc_provider_cannot_comply':
			return sprintf(
				/* translators: %s: provider name */
				__( 'The selected %s model cannot return the structured output this step needs. Pick another model under Connections > API Keys.', 'automated-blog-content-creator' ),
				$provider_label
			);

		case 'http_request_failed':
			return sprintf(
				/* translators: %s: provider name */
				__( 'Could not reach %s. Check the connection from your server, or try a different provider.', 'automated-blog-content-creator' ),
				$provider_label
			);

		case 'wpai_connector_not_approved':
			return abcc_get_connector_approval_message( '' !== $provider_id ? $provider_label : '' );

		case 'abcc_provider_content_blocked':
			return sprintf(
				/* translators: %s: provider name */
				__( '%s blocked the prompt or refused to generate this content. Revise the topic or source facts and try again.', 'automated-blog-content-creator' ),
				$provider_label
			);

		case 'abcc_provider_empty_completion':
			return sprintf(
				/* translators: %s: provider name */
				__( '%s returned an empty response. Try again, or raise Content Length under Settings > General. Reasoning models can spend the whole budget before writing anything.', 'automated-blog-content-creator' ),
				$provider_label
			);

		case 'abcc_provider_parse_error':
			return sprintf(
				/* translators: %s: provider name */
				__( '%s returned something unexpected. Try again, or switch providers if it keeps happening.', 'automated-blog-content-creator' ),
				$provider_label
			);

		case 'abcc_seo_unparseable':
			return sprintf(
				/* translators: %s: provider name */
				__( '%s returned SEO data that could not be read. Try again or switch providers.', 'automated-blog-content-creator' ),
				$provider_label
			);

		case 'abcc_provider_http_error':
			// Non-auth, non-rate-limit, non-5xx HTTP failure — in practice a
			// 400/404 for an unsupported parameter or a retired model ID.
			$status = 0;
			if ( is_wp_error( $error ) ) {
				$data   = $error->get_error_data();
				$status = is_array( $data ) && isset( $data['status'] ) ? (int) $data['status'] : 0;
			}
			// Redirects are never followed, so the key cannot travel to another host.
			if ( $status >= 300 && $status < 400 ) {
				return sprintf(
					/* translators: 1: provider name, 2: HTTP status code */
					__( '%1$s answered with a redirect (HTTP %2$d), and redirects are not followed. Enter the final address under Connections > API Keys.', 'automated-blog-content-creator' ),
					$provider_label,
					$status
				);
			}
			return sprintf(
				/* translators: 1: provider name, 2: HTTP status code */
				__( '%1$s rejected the request (HTTP %2$d). The selected model may no longer be available. Pick another under Connections > API Keys.', 'automated-blog-content-creator' ),
				$provider_label,
				$status
			);
	}

	// Unknown code: the raw message goes to the log, not the screen.
	if ( is_wp_error( $error ) ) {
		abcc_debug_log( 'Unmapped generation error [' . $code . ']: ' . $error->get_error_message() );
	}

	return __( 'Content generation failed. Check Content > Generation Log for details.', 'automated-blog-content-creator' );
}

/**
 * Message for a request the WordPress AI plugin blocked.
 *
 * Its Connector Approval feature refuses requests that carry a Connectors key
 * until an administrator approves the calling plugin.
 *
 * @since 4.6.1
 * @param string $provider_label Provider name, or '' when unknown.
 * @return string
 */
function abcc_get_connector_approval_message( $provider_label = '' ) {
	if ( '' === $provider_label ) {
		return __( 'WordPress is blocking WP-AutoInsight from using this AI connector. An administrator can approve it under Tools > Connector Approvals.', 'automated-blog-content-creator' );
	}

	return sprintf(
		/* translators: %s: provider name */
		__( 'WordPress is blocking WP-AutoInsight from using the %s connector. An administrator can approve it under Tools > Connector Approvals.', 'automated-blog-content-creator' ),
		$provider_label
	);
}

/**
 * Text of a failed HTTP request for places that show the transport's own message.
 *
 * @since 4.6.1
 * @param WP_Error $error Error returned by the HTTP API.
 * @return string
 */
function abcc_get_transport_error_text( $error ) {
	if ( 'wpai_connector_not_approved' === $error->get_error_code() ) {
		return abcc_get_connector_approval_message();
	}

	return $error->get_error_message();
}

/**
 * Message for a request that never got an HTTP answer.
 *
 * A request WordPress refused is not a network problem, so it gets the
 * approval message instead of the "Network error" wrapper.
 *
 * @since 4.6.1
 * @param WP_Error $error Error returned by the HTTP API.
 * @return string Plain text; escape on output.
 */
function abcc_get_network_error_message( $error ) {
	if ( 'wpai_connector_not_approved' === $error->get_error_code() ) {
		return abcc_get_connector_approval_message();
	}

	return sprintf(
		/* translators: %s: error message */
		__( 'Network error: %s', 'automated-blog-content-creator' ),
		$error->get_error_message()
	);
}

/**
 * Whether a failed job should offer "Report this error".
 *
 * Key, quota and site-setting problems are the user's to fix; reporting them
 * to the author helps nobody.
 *
 * @since 4.5.2
 * @param string $code Error code stored on the job.
 * @return bool
 */
function abcc_should_offer_error_report( $code ) {
	return ! in_array(
		(string) $code,
		array( 'abcc_no_api_key', 'abcc_provider_auth_error', 'abcc_provider_rate_limited', 'abcc_provider_payment_required', 'abcc_ai_disabled', 'context_overflow', 'abcc_job_never_started', 'abcc_unknown_model', 'abcc_reasoning_only', 'abcc_provider_cannot_comply', 'abcc_provider_content_blocked', 'wpai_connector_not_approved' ),
		true
	);
}

/**
 * Advice for a failed job that its error message does not already give.
 *
 * abcc_format_generation_error() says what went wrong and, for most codes,
 * where to fix it. This returns a line only when the message leaves the fix
 * out, so a log row never gives the same advice twice.
 *
 * @since 4.5.0
 * @param mixed $error   WP_Error or error-code string.
 * @param array $context Optional 'provider' and 'model' (unused for now, kept for parity).
 * @return string Plain text, or '' when the message already says what to do.
 */
function abcc_get_generation_error_next_step( $error, $context = array() ) { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter.FoundAfterLastUsed -- parity with abcc_format_generation_error().
	$code = is_wp_error( $error ) ? $error->get_error_code() : (string) $error;

	switch ( $code ) {
		case 'abcc_provider_rate_limited':
		case 'abcc_provider_server_error':
		case 'http_request_failed':
		case 'abcc_provider_payment_required':
			// A backup that is already set has failed too; do not suggest setting one.
			if ( function_exists( 'abcc_get_fallback_chain' ) && ! empty( abcc_get_fallback_chain() ) ) {
				return '';
			}
			return __( 'To keep posts coming when one provider fails, set a fallback provider under Connections > API Keys.', 'automated-blog-content-creator' );

		case 'abcc_job_never_started':
			return __( 'On hosts that block loopback requests, trigger wp-cron.php from a server cron job.', 'automated-blog-content-creator' );

		case 'abcc_ai_disabled':
			return __( 'Turn AI back on in the WordPress settings to resume generation.', 'automated-blog-content-creator' );
	}

	return '';
}

/**
 * Remember the code of the most recent provider error in this request.
 *
 * abcc_openai_generate_post() throws formatted messages, which loses the
 * machine code the job log needs for its next-step hint. The pipeline records
 * the code here and the job runner reads it back after a failure.
 *
 * @since 4.5.0
 * @param mixed $error WP_Error|null from the wrapper; null clears the memory.
 * @return void
 */
function abcc_remember_generation_error( $error ) {
	$GLOBALS['abcc_last_generation_error_code'] = is_wp_error( $error ) ? (string) $error->get_error_code() : '';
}

/**
 * Code of the most recent provider error in this request ('' when none).
 *
 * @since 4.5.0
 * @return string
 */
function abcc_get_last_generation_error_code() {
	return isset( $GLOBALS['abcc_last_generation_error_code'] ) ? (string) $GLOBALS['abcc_last_generation_error_code'] : '';
}
