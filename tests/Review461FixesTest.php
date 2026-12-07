<?php
/**
 * Findings of the 4.6.1 review.
 *
 * @package WP-AutoInsight
 */

/**
 * Run a transcription against one canned transport result and return the error text.
 *
 * @param mixed $reply WP_Error or response array for the HTTP queue.
 * @return string Exception message, or '' when the call succeeded.
 */
function abcc_test_transcription_error( $reply ) {
	$file = sys_get_temp_dir() . '/abcc-review-461.mp3';
	file_put_contents( $file, 'audio-bytes' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents
	$GLOBALS['abcc_http_queue'][] = $reply;

	$message = '';
	try {
		abcc_transcribe_audio( 'k', $file );
	} catch ( Exception $e ) {
		$message = $e->getMessage();
	} finally {
		unlink( $file ); // phpcs:ignore WordPress.WP.AlternativeFunctions.unlink_unlink
	}

	return $message;
}

abcc_test(
	'a post estimate keeps the pricing date and source of the model it priced',
	function () {
		add_filter(
			'abcc_provider_registry',
			function ( $registry ) {
				$registry['openai']['text_models']['acme-live-priced'] = array(
					'name'           => 'Acme',
					'context_window' => 100000,
					'max_output'     => 8000,
					'price_input'    => 1.0,
					'price_output'   => 2.0,
					'pricing_date'   => '2026-11-20',
					'pricing_source' => 'catalog',
				);
				return $registry;
			}
		);

		$estimate = abcc_estimate_post_cost( 'openai::acme-live-priced', 900 );

		abcc_assert_same( '2026-11-20', $estimate['pricing_date'], 'A model priced from a live catalog reports that catalog\'s date.' );
		abcc_assert_same( 'catalog', $estimate['pricing_source'] );

		$registry_priced = abcc_estimate_post_cost( 'openai::gpt-5.4-mini', 900 );
		abcc_assert_same( '2026-11-23', $registry_priced['pricing_date'], 'A registry-priced model falls back to the provider date.' );
		abcc_assert_same( 'registry', $registry_priced['pricing_source'] );
	}
);

abcc_test(
	'a blocked connector during transcription says where to approve the plugin',
	function () {
		$message = abcc_test_transcription_error( new WP_Error( 'wpai_connector_not_approved', 'raw upstream text', array( 'status' => 403 ) ) );

		abcc_assert_true( false !== strpos( $message, 'Tools > Connector Approvals' ), 'Got: ' . $message );
		abcc_assert_false( false !== strpos( $message, '&gt;' ), 'Plain-text exception must not pre-escape HTML entities: ' . $message );
		abcc_assert_false( false !== strpos( $message, 'Network error' ), 'A request WordPress refused is not a network error: ' . $message );
		abcc_assert_false( false !== strpos( $message, 'raw upstream text' ), 'The raw upstream text must not reach the user.' );
	}
);

abcc_test(
	'a real network failure during transcription is still reported as one',
	function () {
		$message = abcc_test_transcription_error( new WP_Error( 'http_request_failed', 'cURL error 28: timed out' ) );

		abcc_assert_true( false !== strpos( $message, 'Network error: cURL error 28: timed out' ), 'Got: ' . $message );
	}
);

abcc_test(
	'connection tests do not call a blocked connector a network error',
	function () {
		foreach ( array( 'abcc_test_claude_connection', 'abcc_test_perplexity_connection' ) as $callback ) {
			$GLOBALS['abcc_http_queue']   = array();
			$GLOBALS['abcc_http_queue'][] = new WP_Error( 'wpai_connector_not_approved', 'raw upstream text', array( 'status' => 403 ) );

			$result = call_user_func( $callback, 'sk-test-key-1234567890' );

			abcc_assert_false( false !== strpos( (string) $result['error'], 'Network error' ), $callback . ' got: ' . (string) $result['error'] );
			abcc_assert_true( false !== strpos( (string) $result['error'], 'Tools > Connector Approvals' ), $callback . ' got: ' . (string) $result['error'] );

			$GLOBALS['abcc_http_queue'][] = new WP_Error( 'http_request_failed', 'timed out' );
			$down                         = call_user_func( $callback, 'sk-test-key-1234567890' );
			abcc_assert_true( false !== strpos( (string) $down['error'], 'Network error: timed out' ), $callback . ' got: ' . (string) $down['error'] );
		}
	}
);

abcc_test(
	'bulk generation stops at the first blocked connector instead of failing every keyword',
	function () {
		$script = file_get_contents( dirname( __DIR__ ) . '/js/admin.js' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents

		abcc_assert_same( 1, preg_match( '/var STOP_CODES\s*=\s*\[([^\]]*)\]/', $script, $match ), 'The stop list must be found.' );
		abcc_assert_true( false !== strpos( $match[1], "'wpai_connector_not_approved'" ), 'Got: ' . $match[1] );
	}
);

abcc_test(
	'a price change with no date is ignored',
	function () {
		add_filter(
			'abcc_retirement_now',
			function () {
				return strtotime( '2030-01-01 00:00:00 UTC' );
			}
		);

		$prices = abcc_get_model_prices(
			array(
				'price_input'  => 1.0,
				'price_output' => 2.0,
				'price_change' => array(
					'from'   => '',
					'input'  => 5.0,
					'output' => 9.0,
				),
			)
		);

		abcc_assert_same( 1.0, $prices['input'] );
		abcc_assert_same( 2.0, $prices['output'] );
	}
);
