<?php
/**
 * The WordPress AI plugin can block requests that carry a Connectors key until
 * an administrator approves the calling plugin. The block arrives as
 * WP_Error( 'wpai_connector_not_approved' ) from the HTTP API.
 *
 * @package WP-AutoInsight
 */

/**
 * A blocked request, as the HTTP API returns it.
 *
 * @return WP_Error
 */
function abcc_test_connector_block() {
	return new WP_Error( 'wpai_connector_not_approved', 'raw upstream text', array( 'status' => 403 ) );
}

/**
 * A running topic job, for failure accounting.
 *
 * @param int $topic_id Topic ID.
 * @return int Job ID.
 */
function abcc_test_connector_topic_job( $topic_id ) {
	$job_id = wp_insert_post(
		array(
			'post_type'   => ABCC_Job::POST_TYPE,
			'post_status' => 'publish',
			'post_title'  => 'Generation Job: Topic',
		)
	);
	update_post_meta( $job_id, '_abcc_job_status', ABCC_Job::STATUS_RUNNING );
	update_post_meta( $job_id, '_abcc_job_source', 'topic' );
	update_post_meta(
		$job_id,
		'_abcc_job_payload',
		array(
			'topic_id' => $topic_id,
			'source'   => 'topic',
			'keywords' => array( 'x' ),
		)
	);
	return $job_id;
}

abcc_test(
	'a blocked connector gets a message that says where to approve the plugin',
	function () {
		$message = abcc_format_generation_error( abcc_test_connector_block(), array( 'provider' => 'claude' ) );

		abcc_assert_true( false !== strpos( $message, 'Tools > Connector Approvals' ), 'The message must name the screen: ' . $message );
		abcc_assert_true( false !== stripos( $message, 'claude' ), 'The message must name the provider: ' . $message );
		abcc_assert_false( false !== strpos( $message, 'raw upstream text' ), 'The raw upstream text must not reach the user.' );
	}
);

abcc_test(
	'a blocked connector keeps its code through the provider call',
	function () {
		$GLOBALS['abcc_http_queue'][] = abcc_test_connector_block();

		$result = abcc_call_provider_api( 'claude', 'claude-haiku-5-5', 'Prompt.', array( 'api_key' => 'sk-claude' ) );

		abcc_assert_true( is_wp_error( $result['error'] ), 'The call must fail.' );
		abcc_assert_same( 'wpai_connector_not_approved', $result['error']->get_error_code() );
	}
);

abcc_test(
	'a blocked connector lets a backup with its own key write the post',
	function () {
		abcc_test_reset_http_log();
		$GLOBALS['abcc_test_options'] = array(
			'claude_api_key'      => 'sk-claude',
			'abcc_fallback_chain' => array(
				array(
					'provider' => 'claude',
					'model'    => 'claude-sonnet-4-6',
				),
			),
		);
		$GLOBALS['abcc_http_queue'][] = abcc_test_connector_block();
		abcc_test_queue_claude_success( 'Rescued.' );

		$result = abcc_generate_content_detailed( 'sk-openai', 'Prompt.', 'gpt-5.4-mini', 200, array( 'job_id' => 9 ) );

		abcc_assert_same( null, $result['error'] );
		abcc_assert_same( 'claude', $result['served_provider'] );
	}
);

abcc_test(
	'a blocked connector with no backup reports the block, not a network error',
	function () {
		abcc_test_reset_http_log();
		$GLOBALS['abcc_test_options'] = array();
		$GLOBALS['abcc_http_queue'][] = abcc_test_connector_block();

		$result = abcc_generate_content_detailed( 'sk-openai', 'Prompt.', 'gpt-5.4-mini', 200, array( 'job_id' => 9 ) );

		abcc_assert_true( is_wp_error( $result['error'] ), 'The call must fail.' );
		abcc_assert_same( 'wpai_connector_not_approved', $result['error']->get_error_code() );
	}
);

abcc_test(
	'the fallback note names the connector block as the reason',
	function () {
		$label = abcc_get_fallback_reason_label( abcc_test_connector_block() );

		abcc_assert_true( 'error' !== $label, 'The reason must be specific, got: ' . $label );
		abcc_assert_true( false !== stripos( $label, 'approv' ), 'The reason must mention approval, got: ' . $label );
	}
);

abcc_test(
	'a blocked connector does not count toward topic auto-pause',
	function () {
		$topic_id = abcc_create_topic(
			array(
				'title'     => 'Connector block',
				'prompt'    => 'P',
				'frequency' => 'daily',
			)
		);

		for ( $i = 0; $i < 6; $i++ ) {
			abcc_mark_job_failed( abcc_test_connector_topic_job( $topic_id ), 'blocked', false, 'wpai_connector_not_approved' );
		}

		$topic = abcc_get_topic( $topic_id );
		abcc_assert_same( 0, $topic['consecutive_failures'], 'An approval the admin has not given yet is not a topic failure.' );
		abcc_assert_true( $topic['active'], 'The topic stays active.' );
	}
);

abcc_test(
	'a blocked connector does not offer "Report this error"',
	function () {
		abcc_assert_false( abcc_should_offer_error_report( 'wpai_connector_not_approved' ), 'The fix is the site administrator\'s, not the author\'s.' );
	}
);

abcc_test(
	'an image failure from a blocked connector says where to approve the plugin',
	function () {
		$text = abcc_get_transport_error_text( abcc_test_connector_block() );
		abcc_assert_true( false !== strpos( $text, 'Tools > Connector Approvals' ), 'Got: ' . $text );

		$other = abcc_get_transport_error_text( new WP_Error( 'http_request_failed', 'cURL error 28: timed out' ) );
		abcc_assert_same( 'cURL error 28: timed out', $other, 'Other transport errors keep their own text.' );
	}
);

abcc_test(
	'every connection test says where to approve a blocked connector',
	function () {
		$tests = array(
			'abcc_test_openai_connection',
			'abcc_test_claude_connection',
			'abcc_test_gemini_connection',
			'abcc_test_perplexity_connection',
		);

		foreach ( $tests as $callback ) {
			$GLOBALS['abcc_http_queue']   = array();
			$GLOBALS['abcc_http_queue'][] = abcc_test_connector_block();

			$result = call_user_func( $callback, 'sk-test-key-1234567890' );

			abcc_assert_false( ! empty( $result['success'] ), $callback . ' must fail.' );
			abcc_assert_true(
				false !== strpos( (string) $result['error'], 'Tools > Connector Approvals' ),
				$callback . ' must name the screen, got: ' . (string) $result['error']
			);
		}
	}
);

abcc_test(
	'the shared transport connection test says where to approve a blocked connector',
	function () {
		$GLOBALS['abcc_http_queue']   = array();
		$GLOBALS['abcc_http_queue'][] = abcc_test_connector_block();

		$result = abcc_test_transport_connection( 'openrouter', 'sk-or-test-key-1234567890' );

		abcc_assert_false( ! empty( $result['success'] ), 'The test must fail.' );
		abcc_assert_false( ! empty( $result['probe']['reachable'] ), 'A locally blocked request did not reach the provider.' );
		abcc_assert_false( ! empty( $result['probe']['authenticated'] ), 'A locally blocked request was never authenticated.' );
		abcc_assert_true(
			false !== strpos( (string) $result['error'], 'Tools > Connector Approvals' ),
			'Got: ' . (string) $result['error']
		);
		abcc_assert_false(
			false !== stripos( (string) $result['error'], 'accepted the key' ),
			'A blocked connector must not claim the provider accepted the key: ' . (string) $result['error']
		);
	}
);
