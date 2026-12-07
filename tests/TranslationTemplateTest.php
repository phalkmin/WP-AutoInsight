<?php
/**
 * The translation template is regenerated with each release.
 */

abcc_test(
	'translation template carries the plugin version',
	function () {
		$root = dirname( __DIR__ );
		$pot  = $root . '/languages/automated-blog-content-creator.pot';

		abcc_assert_true( file_exists( $pot ), 'languages/automated-blog-content-creator.pot is missing.' );

		preg_match( '/^\s*\*\s*Version:\s*(\S+)/m', file_get_contents( $root . '/auto-post.php' ), $plugin );
		preg_match( '/^"Project-Id-Version: .* (\S+)\\\\n"$/m', file_get_contents( $pot ), $template );

		abcc_assert_true( isset( $plugin[1], $template[1] ), 'Could not read the version from auto-post.php or the template.' );
		abcc_assert_same(
			$plugin[1],
			$template[1],
			'Regenerate the template after a version bump: see "Translation template" in AGENTS.md.'
		);
	}
);
