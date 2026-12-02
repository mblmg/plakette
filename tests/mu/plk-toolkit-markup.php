<?php
/**
 * Test fixture (mu-plugin): defects for the toolkit checks (speed_image_dims, privacy_cdn, a11y_animations, a11y_link_names, a11y_img_alt).
 * Assets are created by tests/seed-toolkit.php.
 */
add_action(
	'wp_enqueue_scripts',
	function () {
		wp_enqueue_script( 'plk-test-gsap', 'https://unpkg.com/gsap@3.12.5/dist/gsap.min.js', array(), null, true );
	}
);

// Images without width/height in the content of the front page (no wp-image-N class, so WordPress cannot add them).
add_filter(
	'the_content',
	function ( $content ) {
		static $done = false;
		$a = get_option( 'plk_toolkit_assets' );
		if ( $done || ! is_front_page() || ! is_array( $a ) ) {
			return $content;
		}
		$done = true;
		return $content . "\n" . '<p class="plk-test-imgs"><img src="' . esc_url( $a['jpg'] ) . '" alt="Erdbeerkuchen im Anschnitt"> <img src="' . esc_url( $a['svg'] ) . '" alt="Logo der Konditorei Sonnenschein"></p>';
	},
	99
);

// Breakdance-like markup: entrance animation and a social icon link without text.
add_action(
	'wp_footer',
	function () {
		if ( ! is_front_page() ) {
			return;
		}
		echo '<div class="plk-test-social" data-entrance="fadeInUp"><p>Folge uns</p>'
			. '<a class="breakdance-link" href="https://www.instagram.com/x" target="_blank" aria-label="custom"><svg viewBox="0 0 24 24" width="24" height="24" aria-hidden="true"><path d="M2 2h20v20H2z"/></svg></a>'
			. '</div>' . "\n";
	},
	5
);

// Images without any alt attribute in a "template" (like a Breakdance header logo and a loop banner): a11y_img_alt.
// A decorative image with aria-hidden and a data: placeholder must not be reported.
add_action(
	'wp_footer',
	function () {
		$a = get_option( 'plk_toolkit_assets' );
		if ( ! is_front_page() || ! is_array( $a ) ) {
			return;
		}
		echo '<div class="plk-test-template"><img class="bde-image2" width="240" height="80" src="' . esc_url( $a['svg'] ) . '" loading="lazy">'
			. '<img class="bde-image2" width="300" height="200" src="' . esc_url( $a['jpg'] ) . '" loading="lazy">'
			. '<img src="' . esc_url( $a['svg'] ) . '" aria-hidden="true" width="10" height="10">'
			. '<img src="data:image/gif;base64,R0lGODlhAQABAAAAACw=" width="1" height="1"></div>' . "\n";
	},
	6
);
