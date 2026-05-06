<?php
/**
 * Uninstall handler for List All Pages/Post.
 *
 * @package LL706_Content_API
 */

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

delete_option( 'll706_content_api_options' );
delete_option( 'll706_content_api_options_version' );
delete_option( 'll706_content_api_rewrite_version' );
