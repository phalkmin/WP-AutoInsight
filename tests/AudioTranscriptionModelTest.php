<?php
/**
 * Transcription model and request shape come from the provider registry.
 *
 * OpenAI shuts whisper-1 down on 2027-02-26. Its replacement takes the input
 * language as languages[] and answers with JSON.
 *
 * @package WP-AutoInsight
 */

/**
 * Transcribe a dummy file against one canned reply.
 *
 * @param string $language_setting Saved transcription language.
 * @param string $reply            Raw response body.
 * @return array{text: string, body: string} Transcript and the multipart body that was sent.
 */
function abcc_test_transcribe_with( $language_setting, $reply ) {
	$GLOBALS['abcc_test_options']['abcc_transcription_language'] = $language_setting;

	$file = sys_get_temp_dir() . '/abcc-transcription-test.mp3';
	file_put_contents( $file, 'audio-bytes' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents
	abcc_test_queue_http_response( $reply );

	try {
		$text = abcc_transcribe_audio( 'k', $file );
	} finally {
		unlink( $file ); // phpcs:ignore WordPress.WP.AlternativeFunctions.unlink_unlink
	}

	return array(
		'text' => $text,
		'body' => (string) $GLOBALS['abcc_http_last_request']['args']['body'],
	);
}

/**
 * The JSON reply of the current transcription model.
 *
 * @param string $text Transcript.
 * @return string
 */
function abcc_test_transcription_json( $text ) {
	return wp_json_encode(
		array(
			'text'      => $text,
			'languages' => array( array( 'code' => 'en' ) ),
		)
	);
}

abcc_test(
	'transcription sends the model named in the registry, not whisper-1',
	function () {
		$sent = abcc_test_transcribe_with( 'auto', abcc_test_transcription_json( 'hello' ) );

		abcc_assert_true( false !== strpos( $sent['body'], "name=\"model\"\r\n\r\ngpt-transcribe\r\n" ), 'The registry model must be sent.' );
		abcc_assert_false( false !== strpos( $sent['body'], 'whisper-1' ), 'whisper-1 shuts down on 2027-02-26.' );
	}
);

abcc_test(
	'a chosen language is sent as languages[] and the singular field is never sent',
	function () {
		$sent = abcc_test_transcribe_with( 'pt', abcc_test_transcription_json( 'olá' ) );

		abcc_assert_true( false !== strpos( $sent['body'], "name=\"languages[]\"\r\n\r\npt\r\n" ), 'pt must travel as languages[].' );
		abcc_assert_false( false !== strpos( $sent['body'], 'name="language"' ), 'The API takes one of the two fields, never both.' );
	}
);

abcc_test(
	'auto and empty send no language field at all',
	function () {
		foreach ( array( 'auto', '' ) as $setting ) {
			$sent = abcc_test_transcribe_with( $setting, abcc_test_transcription_json( 'hello' ) );
			abcc_assert_false( false !== strpos( $sent['body'], 'name="languages[]"' ), 'No languages[] for "' . $setting . '".' );
			abcc_assert_false( false !== strpos( $sent['body'], 'name="language"' ), 'No language for "' . $setting . '".' );
		}
	}
);

abcc_test(
	'no response_format is requested and the transcript is read from the JSON reply',
	function () {
		$sent = abcc_test_transcribe_with( 'auto', abcc_test_transcription_json( "  First line.\nSecond line.  " ) );

		abcc_assert_false( false !== strpos( $sent['body'], 'name="response_format"' ), 'The current model documents only its default JSON reply.' );
		abcc_assert_same( "First line.\nSecond line.", $sent['text'] );
	}
);

abcc_test(
	'a plain-text reply is still accepted as the transcript',
	function () {
		$sent = abcc_test_transcribe_with( 'auto', "  plain transcript  \n" );

		abcc_assert_same( 'plain transcript', $sent['text'] );
	}
);

abcc_test(
	'a JSON reply without a transcript fails instead of saving the JSON as the transcript',
	function () {
		$thrown = false;
		try {
			abcc_test_transcribe_with( 'auto', '{"languages":[]}' );
		} catch ( Exception $e ) {
			$thrown = true;
		}

		abcc_assert_true( $thrown, 'A reply with no text is a failed transcription.' );
	}
);

abcc_test(
	'the registry decides the model and the language field',
	function () {
		add_filter(
			'abcc_provider_registry',
			function ( $registry ) {
				$registry['openai']['transcription'] = array(
					'model'          => 'some-later-model',
					'language_field' => 'language',
				);
				return $registry;
			}
		);

		$sent = abcc_test_transcribe_with( 'pt', abcc_test_transcription_json( 'olá' ) );

		abcc_assert_true( false !== strpos( $sent['body'], "name=\"model\"\r\n\r\nsome-later-model\r\n" ), 'The filtered model must be sent.' );
		abcc_assert_true( false !== strpos( $sent['body'], "name=\"language\"\r\n\r\npt\r\n" ), 'The filtered language field must be used.' );
	}
);

abcc_test(
	'transcription language defaults to auto',
	function () {
		abcc_assert_same( 'auto', abcc_get_setting_default( 'abcc_transcription_language' ) );
	}
);
