<?php
/**
 * The 4.2 draft-mode notice shows on the plugin's screens and the Posts list,
 * never across the whole admin.
 *
 * @package WP-AutoInsight
 */

/**
 * Render the draft-mode notice as if the admin were on the given screen.
 *
 * @param string $screen_id Screen ID.
 * @return string Notice markup, or '' when nothing is shown.
 */
function abcc_test_render_draft_notice_on( $screen_id ) {
	$screen                              = new stdClass();
	$screen->id                          = $screen_id;
	$GLOBALS['abcc_test_current_screen'] = $screen;

	$GLOBALS['abcc_test_options']['abcc_draft_mode_notice'] = 1;

	ob_start();
	abcc_display_draft_mode_notice();
	return (string) ob_get_clean();
}

abcc_test(
	'the draft-mode notice shows on the plugin screens and the Posts list',
	function () {
		foreach ( array( 'toplevel_page_automated-blog-content-creator-post', 'edit-post' ) as $screen_id ) {
			$html = abcc_test_render_draft_notice_on( $screen_id );
			abcc_assert_true( false !== strpos( $html, 'data-abcc-notice="draft-mode"' ), 'Expected the notice on ' . $screen_id );
		}
	}
);

abcc_test(
	'the draft-mode notice stays off the rest of the admin',
	function () {
		foreach ( array( 'dashboard', 'plugins', 'edit-page', 'options-general' ) as $screen_id ) {
			abcc_assert_same( '', abcc_test_render_draft_notice_on( $screen_id ), 'No notice expected on ' . $screen_id );
		}
	}
);

abcc_test(
	'the draft-mode notice is not shown when the screen is unknown',
	function () {
		$GLOBALS['abcc_test_current_screen']                    = null;
		$GLOBALS['abcc_test_options']['abcc_draft_mode_notice'] = 1;

		ob_start();
		abcc_display_draft_mode_notice();

		abcc_assert_same( '', (string) ob_get_clean() );
	}
);
