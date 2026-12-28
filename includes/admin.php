<?php
/** Settings screen and the per-page box. */
defined( 'ABSPATH' ) || exit;

add_action(
	'admin_menu',
	function () {
		add_options_page( 'LLMs.txt Lite', 'LLMs.txt Lite', 'manage_options', 'llms-txt-lite', 'llmsl_settings_page' );
	}
);

add_action(
	'admin_init',
	function () {
		register_setting( 'llmsl', 'llmsl_settings', array( 'sanitize_callback' => 'llmsl_sanitize' ) );
	}
);

add_filter(
	'plugin_action_links_' . plugin_basename( dirname( __DIR__ ) . '/llms-txt-lite.php' ),
	function ( $links ) {
		array_unshift( $links, '<a href="' . esc_url( admin_url( 'options-general.php?page=llms-txt-lite' ) ) . '">Settings</a>' );
		return $links;
	}
);

function llmsl_sanitize( $in ) {
	$in = (array) $in;
	return array(
		'enable_index' => empty( $in['enable_index'] ) ? 0 : 1,
		'enable_md'    => empty( $in['enable_md'] ) ? 0 : 1,
		'redirect'     => empty( $in['redirect'] ) ? 0 : 1,
		'agents'       => sanitize_textarea_field( isset( $in['agents'] ) ? $in['agents'] : '' ),
		'post_types'   => array_map( 'sanitize_key', isset( $in['post_types'] ) ? (array) $in['post_types'] : array() ),
		'limit'        => min( 500, max( 1, absint( isset( $in['limit'] ) ? $in['limit'] : 100 ) ) ),
		'intro'        => sanitize_textarea_field( isset( $in['intro'] ) ? $in['intro'] : '' ),
		'extra'        => sanitize_textarea_field( isset( $in['extra'] ) ? $in['extra'] : '' ),
		'robots'       => preg_replace( '/^(?!#)(?=.)/m', '# ', str_replace( "\r", '', sanitize_textarea_field( isset( $in['robots'] ) ? $in['robots'] : '' ) ) ),
	);
}

function llmsl_checkbox( $key, $label ) {
	printf(
		'<label><input type="checkbox" name="llmsl_settings[%s]" value="1" %s> %s</label><br>',
		esc_attr( $key ),
		checked( llmsl_opt( $key ), 1, false ),
		esc_html( $label )
	);
}

function llmsl_textarea( $key, $rows, $help ) {
	printf(
		'<textarea name="llmsl_settings[%1$s]" rows="%2$d" class="large-text code">%3$s</textarea><p class="description">%4$s</p>',
		esc_attr( $key ),
		(int) $rows,
		esc_textarea( llmsl_opt( $key ) ),
		esc_html( $help )
	);
}

function llmsl_settings_page() {
	?>
	<div class="wrap">
		<h1>LLMs.txt Lite</h1>
		<?php if ( ! get_option( 'blog_public' ) ) : ?>
			<div class="notice notice-warning inline"><p>"Discourage search engines" is on under Settings &gt; Reading, so nothing is being served.</p></div>
		<?php endif; ?>
		<?php if ( file_exists( ABSPATH . 'llms.txt' ) ) : ?>
			<div class="notice notice-warning inline"><p>A real llms.txt file exists in your WordPress folder and will be served instead of this plugin's. Delete it, and turn off llms.txt in any other plugin.</p></div>
		<?php endif; ?>
		<p><a href="<?php echo esc_url( home_url( '/llms.txt' ) ); ?>" target="_blank" rel="noopener">View llms.txt</a></p>
		<form method="post" action="options.php">
			<?php settings_fields( 'llmsl' ); ?>
			<table class="form-table" role="presentation">
				<tr><th scope="row">Features</th><td>
					<?php
					llmsl_checkbox( 'enable_index', 'Serve /llms.txt' );
					llmsl_checkbox( 'enable_md', 'Serve a Markdown copy of each page (add .md to its address)' );
					llmsl_checkbox( 'redirect', 'Redirect AI agents from the HTML page to the Markdown copy' );
					?>
					<p class="description">Google, Bing and other search crawlers are never redirected, and neither are people in normal browsers.</p>
				</td></tr>
				<tr><th scope="row">AI agents to redirect</th><td>
					<?php llmsl_textarea( 'agents', 7, 'One per line. Matched against the browser user agent. Requests asking for text/markdown are also redirected.' ); ?>
				</td></tr>
				<tr><th scope="row">Content types</th><td>
					<?php foreach ( get_post_types( array( 'public' => true ), 'objects' ) as $type ) : ?>
						<?php
						if ( 'attachment' === $type->name ) {
							continue;
						}
						?>
						<label><input type="checkbox" name="llmsl_settings[post_types][]" value="<?php echo esc_attr( $type->name ); ?>" <?php checked( in_array( $type->name, (array) llmsl_opt( 'post_types' ), true ) ); ?>> <?php echo esc_html( $type->labels->name ); ?></label><br>
					<?php endforeach; ?>
				</td></tr>
				<tr><th scope="row">Links per type</th><td>
					<input type="number" min="1" max="500" name="llmsl_settings[limit]" value="<?php echo (int) llmsl_opt( 'limit' ); ?>">
				</td></tr>
				<tr><th scope="row">Site summary</th><td>
					<?php llmsl_textarea( 'intro', 3, 'Shown at the top of llms.txt. Blank uses the site tagline.' ); ?>
				</td></tr>
				<tr><th scope="row">Extra Markdown</th><td>
					<?php llmsl_textarea( 'extra', 5, 'Added to the end of llms.txt, for example contact details or key links.' ); ?>
				</td></tr>
				<tr><th scope="row">robots.txt notes</th><td>
					<?php llmsl_textarea( 'robots', 10, 'Added to the end of robots.txt as comments. Leave blank to add nothing.' ); ?>
				</td></tr>
			</table>
			<?php submit_button(); ?>
		</form>
	</div>
	<?php
}

add_action(
	'add_meta_boxes',
	function ( $post_type ) {
		if ( in_array( $post_type, (array) llmsl_opt( 'post_types' ), true ) ) {
			add_meta_box( 'llmsl', 'LLMs.txt Lite', 'llmsl_meta_box', $post_type, 'normal', 'low' );
		}
	}
);

function llmsl_meta_box( $post ) {
	wp_nonce_field( 'llmsl_save', 'llmsl_nonce' );
	?>
	<p><label><input type="checkbox" name="llmsl_exclude" value="1" <?php checked( get_post_meta( $post->ID, '_llmsl_exclude', true ), '1' ); ?>> Hide this from llms.txt and Markdown</label></p>
	<p><label for="llmsl_description">Short description for llms.txt (blank uses the excerpt)</label>
		<input type="text" class="widefat" id="llmsl_description" name="llmsl_description" value="<?php echo esc_attr( get_post_meta( $post->ID, '_llmsl_description', true ) ); ?>"></p>
	<p><label for="llmsl_markdown">Custom Markdown (blank converts the page automatically)</label>
		<textarea class="widefat code" rows="8" id="llmsl_markdown" name="llmsl_markdown"><?php echo esc_textarea( get_post_meta( $post->ID, '_llmsl_markdown', true ) ); ?></textarea></p>
	<?php if ( 'publish' === $post->post_status && llmsl_opt( 'enable_md' ) && llmsl_is_allowed( $post ) ) : ?>
		<p><a href="<?php echo esc_url( llmsl_md_url( $post ) ); ?>" target="_blank" rel="noopener">View Markdown</a></p>
	<?php endif; ?>
	<?php
}

add_action(
	'save_post',
	function ( $post_id ) {
		if ( ! isset( $_POST['llmsl_nonce'] ) || ! wp_verify_nonce( sanitize_key( $_POST['llmsl_nonce'] ), 'llmsl_save' ) ) {
			return;
		}
		if ( wp_is_post_autosave( $post_id ) || wp_is_post_revision( $post_id ) || ! current_user_can( 'edit_post', $post_id ) ) {
			return;
		}
		$values = array(
			'_llmsl_exclude'     => empty( $_POST['llmsl_exclude'] ) ? '' : '1',
			'_llmsl_description' => sanitize_text_field( wp_unslash( isset( $_POST['llmsl_description'] ) ? $_POST['llmsl_description'] : '' ) ),
			// Served as text/markdown with nosniff; still limited to safe post HTML.
			'_llmsl_markdown'    => wp_kses_post( wp_unslash( isset( $_POST['llmsl_markdown'] ) ? $_POST['llmsl_markdown'] : '' ) ),
		);
		foreach ( $values as $key => $value ) {
			if ( '' === $value ) {
				delete_post_meta( $post_id, $key );
			} else {
				update_post_meta( $post_id, $key, wp_slash( $value ) );
			}
		}
	}
);
