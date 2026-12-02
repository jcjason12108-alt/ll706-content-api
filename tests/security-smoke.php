<?php
/**
 * Read-only smoke test: wp eval-file tests/security-smoke.php
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit( 1 );
}

wp_set_current_user( 0 );

foreach ( array( 'post' => 'posts', 'page' => 'pages' ) as $post_type => $route ) {
	$request = new WP_REST_Request( 'GET', '/ll706/v1/' . $route );
	$request->set_param( 'limit', 2000 );
	$request->set_param( 'include_content', true );
	$response = rest_do_request( $request );

	if ( 200 !== $response->get_status() ) {
		throw new RuntimeException( 'Public ' . $route . ' route failed.' );
	}

	foreach ( $response->get_data() as $item ) {
		$post = get_post( $item['id'] );
		if ( ! $post || 'publish' !== $post->post_status || '' !== $post->post_password ) {
			throw new RuntimeException( 'Protected or non-published ' . $post_type . ' was exposed.' );
		}
	}

	$private_request = new WP_REST_Request( 'GET', '/ll706/v1/' . $route );
	$private_request->set_param( 'status', 'private' );
	if ( 401 !== rest_do_request( $private_request )->get_status() ) {
		throw new RuntimeException( 'Anonymous private ' . $route . ' request was not denied.' );
	}
}

echo "Security smoke test passed.\n";
