<?php
defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

delete_option( 'llmsl_settings' );
foreach ( array( '_llmsl_exclude', '_llmsl_description', '_llmsl_markdown' ) as $key ) {
	delete_post_meta_by_key( $key );
}
