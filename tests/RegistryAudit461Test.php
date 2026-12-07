<?php
/**
 * Model audit of 2026-11-23 (4.6.1).
 *
 * Google closed the Gemini 2.5 models to projects that never used them, the
 * Flash-Lite image model only makes 1K images, and Gemini 3.8 / 3.6 Flash
 * double in price on 2027-01-01.
 *
 * @package WP-AutoInsight
 */

/**
 * Body of the last Gemini image request.
 *
 * @param string $model Image model.
 * @param string $size  Requested size.
 * @return array Decoded request body.
 */
function abcc_test_gemini_image_request( $model, $size ) {
	$GLOBALS['abcc_http_queue'][] = new WP_Error( 'http_request_failed', 'down' );
	abcc_gemini_generate_images( 'k', 'a cat', $model, $size );

	return json_decode( $GLOBALS['abcc_http_last_request']['args']['body'], true );
}

abcc_test(
	'the Gemini connection test uses a model a new key can reach',
	function () {
		abcc_assert_same( 'gemini-3.5-flash-lite', abcc_get_provider_connection_test_model( 'gemini' ) );
		abcc_assert_same( abcc_get_provider_default_model( 'gemini' ), abcc_get_provider_connection_test_model( 'gemini' ), 'The test model is the one onboarding selects.' );
	}
);

abcc_test(
	'Gemini 2.5 Flash-Lite stays usable and is labelled legacy',
	function () {
		$definition = abcc_get_model_definition( 'gemini-2.5-flash-lite', 'gemini' );

		abcc_assert_true( ! empty( $definition['legacy'] ), 'Google no longer opens the 2.5 models to new projects.' );
		abcc_assert_true( abcc_is_valid_text_model( 'gemini::gemini-2.5-flash-lite' ), 'A saved selection keeps working.' );
	}
);

abcc_test(
	'a dated price change takes effect on its date, not before',
	function () {
		$tokens = array(
			'input'  => 1000000,
			'output' => 1000000,
		);

		foreach ( array( 'gemini-3.8-flash', 'gemini-3.6-flash' ) as $model ) {
			abcc_assert_same( 4.5, abcc_estimate_call_cost( 'gemini', $model, $tokens ), $model . ' keeps $0.75 / $3.75 through 2026.' );
		}

		$estimate_before = abcc_estimate_post_cost( 'gemini::gemini-3.8-flash', 900 );

		add_filter(
			'abcc_retirement_now',
			function () {
				return strtotime( '2027-01-01 00:00:00 UTC' );
			}
		);

		foreach ( array( 'gemini-3.8-flash', 'gemini-3.6-flash' ) as $model ) {
			abcc_assert_same( 9.0, abcc_estimate_call_cost( 'gemini', $model, $tokens ), $model . ' costs $1.50 / $7.50 from 2027-01-01.' );
		}

		$estimate_after = abcc_estimate_post_cost( 'gemini::gemini-3.8-flash', 900 );
		abcc_assert_true( $estimate_after['cost'] > 1.9 * $estimate_before['cost'], 'The per-post estimate follows the new price.' );

		abcc_assert_same( 0.3 + 2.5, abcc_estimate_call_cost( 'gemini', 'gemini-3.5-flash-lite', $tokens ), 'A model with no dated change keeps its price.' );
	}
);

abcc_test(
	'Gemini Flash-Lite images are requested at 1K, the only size the model makes',
	function () {
		foreach ( array( '1K', '2K', '4K' ) as $size ) {
			$body = abcc_test_gemini_image_request( 'gemini-3.1-flash-lite-image', $size );
			abcc_assert_same( '1K', $body['generationConfig']['imageConfig']['imageSize'], 'Asked for ' . $size );
		}
	}
);

abcc_test(
	'other Gemini image models keep the chosen size',
	function () {
		$body = abcc_test_gemini_image_request( 'gemini-3-pro-image', '2K' );
		abcc_assert_same( '2K', $body['generationConfig']['imageConfig']['imageSize'] );

		$body = abcc_test_gemini_image_request( 'gemini-2.5-flash-image', '4K' );
		abcc_assert_same( '4K', $body['generationConfig']['imageConfig']['imageSize'] );
	}
);

abcc_test(
	'the successor of a retired Gemini image model is called at a size it supports',
	function () {
		add_filter(
			'abcc_retirement_now',
			function () {
				return strtotime( '2027-03-16 00:00:00 UTC' );
			}
		);

		$body = abcc_test_gemini_image_request( 'gemini-2.5-flash-image', '2K' );

		abcc_assert_true( false !== strpos( $GLOBALS['abcc_http_last_request']['url'], '/models/gemini-3.1-flash-lite-image:generateContent' ), 'The saved model maps to its successor.' );
		abcc_assert_same( '1K', $body['generationConfig']['imageConfig']['imageSize'] );
	}
);

abcc_test(
	'the Flash-Lite image option says it is 1K only',
	function () {
		$options = abcc_get_image_model_options( 'gemini' );
		abcc_assert_true( false !== strpos( $options['gemini-3.1-flash-lite-image'], '1K' ), 'Got: ' . $options['gemini-3.1-flash-lite-image'] );
	}
);

abcc_test(
	'current OpenAI models carry the audited context window',
	function () {
		foreach ( array( 'gpt-6-luna', 'gpt-6.1-terra', 'gpt-6.1-sol', 'gpt-5.4', 'gpt-5.5' ) as $model ) {
			abcc_assert_same( 1050000, abcc_get_model_definition( $model, 'openai' )['context_window'], $model );
		}
		abcc_assert_same( 400000, abcc_get_model_definition( 'gpt-5.4-mini', 'openai' )['context_window'] );
	}
);

abcc_test(
	'audited providers carry the audit date; Perplexity keeps its last confirmed one',
	function () {
		foreach ( array( 'openai', 'claude', 'gemini' ) as $provider ) {
			abcc_assert_same( '2026-11-23', abcc_get_provider( $provider )['pricing_date'], $provider );
		}
		abcc_assert_same( '2026-11-05', abcc_get_provider( 'perplexity' )['pricing_date'], 'Its prices could not be confirmed on 2026-11-23.' );
	}
);
