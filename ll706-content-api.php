<?php
/**
 * Plugin Name: List All Pages/Post
 * Plugin URI: https://github.com/jcjason12108-alt/ll706-content-api
 * Description: Clean WordPress REST API endpoints for listing posts and pages for n8n/RAG ingestion workflows.
 * Version: 1.0.7
 * Requires at least: 5.8
 * Tested up to: 7.0
 * Requires PHP: 7.4
 * Author: LL706
 * License: GPL-2.0-or-later
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain: ll706-content-api
 * Update URI: https://github.com/jcjason12108-alt/ll706-content-api
 *
 * @package LL706_Content_API
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( file_exists( __DIR__ . '/plugin-update-checker/plugin-update-checker.php' ) ) {
	require_once __DIR__ . '/plugin-update-checker/plugin-update-checker.php';

	$ll706_content_api_update_checker = \YahnisElsts\PluginUpdateChecker\v6\PucFactory::buildUpdateChecker(
		'https://github.com/jcjason12108-alt/ll706-content-api/',
		__FILE__,
		'll706-content-api'
	);
	$ll706_content_api_update_checker->setBranch( 'main' );
	$ll706_content_api_update_checker->getVcsApi()->enableReleaseAssets(
		'/^ll706-content-api\.zip$/',
		\YahnisElsts\PluginUpdateChecker\v6p0\Vcs\Api::REQUIRE_RELEASE_ASSETS
	);

	add_filter(
		$ll706_content_api_update_checker->getUniqueName( 'vcs_update_detection_strategies' ),
		static function ( array $strategies ): array {
			return isset( $strategies['latest_release'] ) ? array( 'latest_release' => $strategies['latest_release'] ) : array();
		}
	);
}

if ( ! class_exists( 'LL706_Content_API' ) ) {
	/**
	 * Registers LL706 REST endpoints and shortcodes.
	 */
	final class LL706_Content_API {
		private const REST_NAMESPACE = 'll706/v1';
		private const DEFAULT_LIMIT  = 500;
		private const MAX_LIMIT      = 2000;
		private const OPTION_NAME    = 'll706_content_api_options';
		private const VERSION        = '1.0.7';

		/**
		 * Boot the plugin.
		 */
		public static function init(): void {
			add_action( 'init', array( __CLASS__, 'add_firecrawl_rewrite_rules' ) );
			add_action( 'admin_menu', array( __CLASS__, 'add_settings_page' ) );
			add_action( 'admin_init', array( __CLASS__, 'register_settings' ) );
			add_action( 'admin_init', array( __CLASS__, 'maybe_upgrade_options' ) );
			add_action( 'admin_init', array( __CLASS__, 'maybe_flush_rewrite_rules' ) );
			add_action( 'rest_api_init', array( __CLASS__, 'register_routes' ) );
			add_filter( 'query_vars', array( __CLASS__, 'add_query_vars' ) );
			add_action( 'template_redirect', array( __CLASS__, 'maybe_render_firecrawl_page' ) );
			add_shortcode( 'll706_posts_endpoint', array( __CLASS__, 'posts_shortcode' ) );
			add_shortcode( 'll706_pages_endpoint', array( __CLASS__, 'pages_shortcode' ) );
			add_shortcode( 'll706_content_api_endpoint', array( __CLASS__, 'endpoint_shortcode' ) );
		}

		/**
		 * Activation handler.
		 */
		public static function activate(): void {
			self::add_firecrawl_rewrite_rules();
			flush_rewrite_rules();
		}

		/**
		 * Deactivation handler.
		 */
		public static function deactivate(): void {
			flush_rewrite_rules();
		}

		/**
		 * Flush rewrite rules once per plugin version.
		 */
		public static function maybe_flush_rewrite_rules(): void {
			if ( get_option( 'll706_content_api_rewrite_version' ) === self::VERSION ) {
				return;
			}

			self::add_firecrawl_rewrite_rules();
			flush_rewrite_rules();
			update_option( 'll706_content_api_rewrite_version', self::VERSION, false );
		}

		/**
		 * Upgrade saved options between plugin versions.
		 */
		public static function maybe_upgrade_options(): void {
			if ( get_option( 'll706_content_api_options_version' ) === self::VERSION ) {
				return;
			}

			$options = get_option( self::OPTION_NAME, array() );

			if ( ! is_array( $options ) ) {
				$options = array();
			}

			$options = array_merge( self::default_options(), $options );
			update_option( self::OPTION_NAME, self::sanitize_options( $options ), false );
			update_option( 'll706_content_api_options_version', self::VERSION, false );
		}

		/**
		 * Add public Firecrawl routes.
		 */
		public static function add_firecrawl_rewrite_rules(): void {
			add_rewrite_rule( '^ll706-firecrawl/(posts|pages)/?$', 'index.php?ll706_firecrawl=$matches[1]', 'top' );
		}

		/**
		 * Add query vars for Firecrawl pages.
		 *
		 * @param array<int,string> $vars Query vars.
		 * @return array<int,string>
		 */
		public static function add_query_vars( array $vars ): array {
			$vars[] = 'll706_firecrawl';

			return $vars;
		}

		/**
		 * Add settings page.
		 */
		public static function add_settings_page(): void {
			add_options_page(
				__( 'List All Pages/Post', 'll706-content-api' ),
				__( 'List All Pages/Post', 'll706-content-api' ),
				'manage_options',
				'll706-content-api',
				array( __CLASS__, 'render_settings_page' )
			);
		}

		/**
		 * Register plugin settings.
		 */
		public static function register_settings(): void {
			register_setting(
				'll706_content_api_settings',
				self::OPTION_NAME,
				array(
					'type'              => 'array',
					'sanitize_callback' => array( __CLASS__, 'sanitize_options' ),
					'default'           => self::default_options(),
				)
			);

			add_settings_section(
				'll706_content_api_defaults',
				__( 'API Defaults', 'll706-content-api' ),
				static function () {
					echo '<p>' . esc_html__( 'These defaults are used when a request does not provide the matching query parameter.', 'll706-content-api' ) . '</p>';
				},
				'll706-content-api'
			);

			add_settings_field(
				'default_limit',
				__( 'Default limit', 'll706-content-api' ),
				array( __CLASS__, 'render_default_limit_field' ),
				'll706-content-api',
				'll706_content_api_defaults'
			);

			add_settings_field(
				'default_include_content',
				__( 'Include content by default', 'll706-content-api' ),
				array( __CLASS__, 'render_include_content_field' ),
				'll706-content-api',
				'll706_content_api_defaults'
			);

			add_settings_field(
				'default_orderby',
				__( 'Default order by', 'll706-content-api' ),
				array( __CLASS__, 'render_orderby_field' ),
				'll706-content-api',
				'll706_content_api_defaults'
			);

			add_settings_field(
				'default_order',
				__( 'Default order', 'll706-content-api' ),
				array( __CLASS__, 'render_order_field' ),
				'll706-content-api',
				'll706_content_api_defaults'
			);

			add_settings_field(
				'require_login',
				__( 'Restrict links', 'll706-content-api' ),
				array( __CLASS__, 'render_require_login_field' ),
				'll706-content-api',
				'll706_content_api_defaults'
			);
		}

		/**
		 * Default option values.
		 *
		 * @return array<string,mixed>
		 */
		private static function default_options(): array {
			return array(
				'default_limit'           => self::DEFAULT_LIMIT,
				'default_include_content' => true,
				'default_orderby'         => 'date',
				'default_order'           => 'desc',
				'require_login'           => false,
			);
		}

		/**
		 * Get merged plugin options.
		 *
		 * @return array<string,mixed>
		 */
		private static function get_options(): array {
			$options = get_option( self::OPTION_NAME, array() );

			return array_merge( self::default_options(), is_array( $options ) ? $options : array() );
		}

		/**
		 * Sanitize settings.
		 *
		 * @param mixed $options Raw options.
		 * @return array<string,mixed>
		 */
		public static function sanitize_options( $options ): array {
			$options = is_array( $options ) ? $options : array();

			return array(
				'default_limit'           => self::sanitize_limit( $options['default_limit'] ?? self::DEFAULT_LIMIT ),
				'default_include_content' => ! empty( $options['default_include_content'] ),
				'default_orderby'         => strtolower( self::sanitize_orderby( $options['default_orderby'] ?? 'date' ) ),
				'default_order'           => strtolower( self::sanitize_order( $options['default_order'] ?? 'desc' ) ),
				'require_login'           => ! empty( $options['require_login'] ),
			);
		}

		/**
		 * Render settings page.
		 */
		public static function render_settings_page(): void {
			if ( ! current_user_can( 'manage_options' ) ) {
				return;
			}

			?>
			<div class="wrap">
				<h1><?php echo esc_html__( 'List All Pages/Post', 'll706-content-api' ); ?></h1>
				<style>
					.ll706-content-api-panel {
						background: #fff;
						border: 1px solid #dcdcde;
						border-radius: 8px;
						box-shadow: 0 1px 2px rgba(0, 0, 0, 0.04);
						margin: 20px 0;
						max-width: 980px;
						padding: 20px 24px;
					}

					.ll706-content-api-links {
						display: grid;
						gap: 12px;
						grid-template-columns: repeat(auto-fit, minmax(260px, 1fr));
						margin-top: 14px;
					}

					.ll706-content-api-link {
						align-items: center;
						background: #f6f7f7;
						border: 1px solid #dcdcde;
						border-radius: 8px;
						display: flex;
						justify-content: space-between;
						min-height: 58px;
						padding: 14px 16px;
						text-decoration: none;
					}

					.ll706-content-api-link:hover,
					.ll706-content-api-link:focus {
						background: #f0f6fc;
						border-color: #72aee6;
						box-shadow: 0 0 0 1px #72aee6;
					}

					.ll706-content-api-link strong {
						color: #1d2327;
						display: block;
						font-size: 14px;
					}

					.ll706-content-api-link span {
						color: #50575e;
						display: block;
						font-size: 12px;
						margin-top: 4px;
					}

					.ll706-content-api-link em {
						background: #2271b1;
						border-radius: 999px;
						color: #fff;
						font-style: normal;
						padding: 4px 10px;
					}
				</style>
				<form action="options.php" method="post">
					<div class="ll706-content-api-panel">
						<?php
						settings_fields( 'll706_content_api_settings' );
						do_settings_sections( 'll706-content-api' );
						submit_button();
						?>
					</div>
				</form>

				<div class="ll706-content-api-panel">
					<h2><?php echo esc_html__( 'Firecrawl Links', 'll706-content-api' ); ?></h2>
					<p><?php echo esc_html__( 'Use these as Firecrawl start URLs. They are simple HTML pages with crawlable links to published content.', 'll706-content-api' ); ?></p>
					<div class="ll706-content-api-links">
						<?php foreach ( self::settings_firecrawl_rows() as $label => $url ) : ?>
							<a class="ll706-content-api-link" href="<?php echo esc_url( $url ); ?>" target="_blank" rel="noopener noreferrer">
								<span>
									<strong><?php echo esc_html( $label ); ?></strong>
									<span><?php echo esc_html( $url ); ?></span>
								</span>
								<em><?php echo esc_html__( 'Open', 'll706-content-api' ); ?></em>
							</a>
						<?php endforeach; ?>
					</div>
				</div>

				<div class="ll706-content-api-panel">
					<h2><?php echo esc_html__( 'JSON API Links', 'll706-content-api' ); ?></h2>
					<div class="ll706-content-api-links">
						<?php foreach ( self::settings_endpoint_rows() as $label => $url ) : ?>
							<a class="ll706-content-api-link" href="<?php echo esc_url( $url ); ?>" target="_blank" rel="noopener noreferrer">
								<span>
									<strong><?php echo esc_html( $label ); ?></strong>
									<span><?php echo esc_html( $url ); ?></span>
								</span>
								<em><?php echo esc_html__( 'Open', 'll706-content-api' ); ?></em>
							</a>
						<?php endforeach; ?>
					</div>
				</div>

				<p>
					<?php echo esc_html__( 'Security: non-published status requests require permission to edit that content type and to read each returned item. Password-protected content is excluded.', 'll706-content-api' ); ?>
				</p>
			</div>
			<?php
		}

		/**
		 * Settings endpoint rows.
		 *
		 * @return array<string,string>
		 */
		private static function settings_endpoint_rows(): array {
			return array(
				__( 'Posts JSON with content', 'll706-content-api' ) => add_query_arg( 'include_content', 'true', rest_url( self::REST_NAMESPACE . '/posts' ) ),
				__( 'Pages JSON with content', 'll706-content-api' ) => add_query_arg( 'include_content', 'true', rest_url( self::REST_NAMESPACE . '/pages' ) ),
				__( 'Posts summary', 'll706-content-api' ) => rest_url( self::REST_NAMESPACE . '/posts/summary' ),
				__( 'Pages summary', 'll706-content-api' ) => rest_url( self::REST_NAMESPACE . '/pages/summary' ),
			);
		}

		/**
		 * Settings Firecrawl rows.
		 *
		 * @return array<string,string>
		 */
		private static function settings_firecrawl_rows(): array {
			return array(
				__( 'Firecrawl posts start URL', 'll706-content-api' ) => home_url( '/ll706-firecrawl/posts/' ),
				__( 'Firecrawl pages start URL', 'll706-content-api' ) => home_url( '/ll706-firecrawl/pages/' ),
			);
		}

		/**
		 * Render default limit field.
		 */
		public static function render_default_limit_field(): void {
			$options = self::get_options();

			printf(
				'<input type="number" min="1" max="%1$d" name="%2$s[default_limit]" value="%3$d" class="small-text"> <p class="description">%4$s</p>',
				(int) self::MAX_LIMIT,
				esc_attr( self::OPTION_NAME ),
				(int) $options['default_limit'],
				esc_html__( 'Maximum allowed value is 2000.', 'll706-content-api' )
			);
		}

		/**
		 * Render include content field.
		 */
		public static function render_include_content_field(): void {
			$options = self::get_options();

			printf(
				'<label><input type="checkbox" name="%1$s[default_include_content]" value="1" %2$s> %3$s</label>',
				esc_attr( self::OPTION_NAME ),
				checked( ! empty( $options['default_include_content'] ), true, false ),
				esc_html__( 'Include cleaned content when include_content is not supplied.', 'll706-content-api' )
			);
		}

		/**
		 * Render orderby field.
		 */
		public static function render_orderby_field(): void {
			$options = self::get_options();
			$choices = array(
				'date'     => __( 'Date', 'll706-content-api' ),
				'modified' => __( 'Modified', 'll706-content-api' ),
				'title'    => __( 'Title', 'll706-content-api' ),
				'id'       => __( 'ID', 'll706-content-api' ),
			);

			echo '<select name="' . esc_attr( self::OPTION_NAME ) . '[default_orderby]">';
			foreach ( $choices as $value => $label ) {
				printf(
					'<option value="%1$s" %2$s>%3$s</option>',
					esc_attr( $value ),
					selected( $options['default_orderby'], $value, false ),
					esc_html( $label )
				);
			}
			echo '</select>';
		}

		/**
		 * Render order field.
		 */
		public static function render_order_field(): void {
			$options = self::get_options();
			$choices = array(
				'desc' => __( 'Descending', 'll706-content-api' ),
				'asc'  => __( 'Ascending', 'll706-content-api' ),
			);

			echo '<select name="' . esc_attr( self::OPTION_NAME ) . '[default_order]">';
			foreach ( $choices as $value => $label ) {
				printf(
					'<option value="%1$s" %2$s>%3$s</option>',
					esc_attr( $value ),
					selected( $options['default_order'], $value, false ),
					esc_html( $label )
				);
			}
			echo '</select>';
		}

		/**
		 * Render require login field.
		 */
		public static function render_require_login_field(): void {
			$options = self::get_options();

			printf(
				'<label><input type="checkbox" name="%1$s[require_login]" value="1" %2$s> %3$s</label><p class="description">%4$s</p>',
				esc_attr( self::OPTION_NAME ),
				checked( ! empty( $options['require_login'] ), true, false ),
				esc_html__( 'Require a logged-in user with permission to edit the requested content type for API and Firecrawl links.', 'll706-content-api' ),
				esc_html__( 'Leave unchecked when n8n or Firecrawl needs public access to published content.', 'll706-content-api' )
			);
		}

		/**
		 * Render Firecrawl-friendly HTML pages.
		 */
		public static function maybe_render_firecrawl_page(): void {
			$type = get_query_var( 'll706_firecrawl' );

			if ( ! $type ) {
				$type = self::get_query_param_string( 'll706_firecrawl' );
			}

			$type = self::sanitize_firecrawl_type( $type );

			if ( ! $type ) {
				return;
			}

			$post_type = 'pages' === $type ? 'page' : 'post';

			if ( ! self::public_access_allowed( $post_type ) ) {
				nocache_headers();
				status_header( 403 );
				header( 'Content-Type: text/plain; charset=' . get_bloginfo( 'charset' ) );
				echo esc_html__( 'Permission to edit this content type is required.', 'll706-content-api' );
				exit;
			}

			$query     = self::get_firecrawl_query( $post_type );

			nocache_headers();
			status_header( 200 );
			header( 'Content-Type: text/html; charset=' . get_bloginfo( 'charset' ) );

			self::print_firecrawl_html( $type, $post_type, $query );
			exit;
		}

		/**
		 * Sanitize Firecrawl type.
		 *
		 * @param mixed $type Raw type.
		 * @return string
		 */
		private static function sanitize_firecrawl_type( $type ): string {
			$type = sanitize_key( (string) $type );

			return in_array( $type, array( 'posts', 'pages' ), true ) ? $type : '';
		}

		/**
		 * Build Firecrawl query.
		 *
		 * @param string $post_type Post type.
		 * @return WP_Query
		 */
		private static function get_firecrawl_query( string $post_type ): WP_Query {
			$options = self::get_options();
			$limit   = '' !== self::get_query_param_string( 'limit' ) ? self::sanitize_limit( self::get_query_param_string( 'limit' ) ) : (int) $options['default_limit'];
			$orderby = '' !== self::get_query_param_string( 'orderby' ) ? self::sanitize_orderby( self::get_query_param_string( 'orderby' ) ) : self::sanitize_orderby( $options['default_orderby'] );
			$order   = '' !== self::get_query_param_string( 'order' ) ? self::sanitize_order( self::get_query_param_string( 'order' ) ) : self::sanitize_order( $options['default_order'] );

			$query_args = array(
				'post_type'              => $post_type,
				'post_status'            => 'publish',
				'has_password'           => false,
				'posts_per_page'         => $limit,
				'orderby'                => $orderby,
				'order'                  => $order,
				'no_found_rows'          => true,
				'ignore_sticky_posts'    => true,
				'update_post_meta_cache' => false,
				'update_post_term_cache' => false,
			);

			$modified_after = self::sanitize_date( self::get_query_param_string( 'modified_after' ) );
			if ( $modified_after ) {
				$query_args['date_query'] = array(
					array(
						'column'    => 'post_modified_gmt',
						'after'     => $modified_after . ' 00:00:00',
						'inclusive' => true,
					),
				);
			}

			if ( 'post' === $post_type ) {
				$category = sanitize_title( self::get_query_param_string( 'category' ) );
				$tag      = sanitize_title( self::get_query_param_string( 'tag' ) );

				if ( '' !== $category ) {
					$query_args['category_name'] = $category;
				}

				if ( '' !== $tag ) {
					$query_args['tag'] = $tag;
				}
			}

			return new WP_Query( $query_args );
		}

		/**
		 * Get a scalar query parameter.
		 *
		 * @param string $key Query parameter key.
		 * @return string
		 */
		private static function get_query_param_string( string $key ): string {
			if ( ! isset( $_GET[ $key ] ) || is_array( $_GET[ $key ] ) ) {
				return '';
			}

			return sanitize_text_field( wp_unslash( $_GET[ $key ] ) );
		}

		/**
		 * Print Firecrawl HTML.
		 *
		 * @param string   $type Route type.
		 * @param string   $post_type Post type.
		 * @param WP_Query $query Query.
		 */
		private static function print_firecrawl_html( string $type, string $post_type, WP_Query $query ): void {
			$title        = 'posts' === $type ? __( 'Published Posts', 'll706-content-api' ) : __( 'Published Pages', 'll706-content-api' );
			$json_route   = 'post' === $post_type ? 'posts' : 'pages';
			$json_url     = rest_url( self::REST_NAMESPACE . '/' . $json_route );
			$summary_url  = rest_url( self::REST_NAMESPACE . '/' . $json_route . '/summary' );
			$updated_text = gmdate( 'c' );

			?><!doctype html>
<html <?php language_attributes(); ?>>
<head>
	<meta charset="<?php echo esc_attr( get_bloginfo( 'charset' ) ); ?>">
	<meta name="viewport" content="width=device-width, initial-scale=1">
	<meta name="robots" content="noindex, follow">
	<title><?php echo esc_html( $title . ' - ' . get_bloginfo( 'name' ) ); ?></title>
	<link rel="alternate" type="application/json" href="<?php echo esc_url( $json_url ); ?>">
	<style>
		body {
			background: #f6f7f7;
			color: #1d2327;
			font-family: -apple-system, BlinkMacSystemFont, "Segoe UI", sans-serif;
			line-height: 1.5;
			margin: 0;
			padding: 32px;
		}

		main {
			background: #fff;
			border: 1px solid #dcdcde;
			border-radius: 8px;
			margin: 0 auto;
			max-width: 920px;
			padding: 28px;
		}

		h1 {
			font-size: 28px;
			margin: 0 0 8px;
		}

		p {
			color: #50575e;
			margin: 0 0 20px;
		}

		ul {
			list-style: none;
			margin: 0;
			padding: 0;
		}

		li {
			border-top: 1px solid #dcdcde;
			padding: 14px 0;
		}

		a {
			color: #135e96;
			font-size: 17px;
			font-weight: 600;
			text-decoration: none;
		}

		a:hover,
		a:focus {
			text-decoration: underline;
		}

		time,
		.ll706-meta {
			color: #646970;
			display: block;
			font-size: 13px;
			margin-top: 4px;
		}
	</style>
</head>
<body>
	<main>
		<h1><?php echo esc_html( $title ); ?></h1>
		<p>
			<?php
			printf(
				/* translators: 1: generated timestamp, 2: JSON URL, 3: summary URL. */
				esc_html__( 'Generated %1$s. JSON: %2$s. Summary: %3$s.', 'll706-content-api' ),
				esc_html( $updated_text ),
				esc_html( $json_url ),
				esc_html( $summary_url )
			);
			?>
		</p>

		<ul>
			<?php foreach ( $query->posts as $post ) : ?>
				<?php if ( 'publish' !== $post->post_status || ! empty( $post->post_password ) ) { continue; } ?>
				<?php
				$permalink = get_permalink( $post );
				$permalink = is_string( $permalink ) ? $permalink : '';
				?>
				<li>
					<a href="<?php echo esc_url( $permalink ); ?>"><?php echo esc_html( self::clean_text( get_the_title( $post ) ) ); ?></a>
					<time datetime="<?php echo esc_attr( mysql_to_rfc3339( $post->post_modified_gmt ?: $post->post_modified ) ); ?>">
						<?php echo esc_html( mysql_to_rfc3339( $post->post_modified_gmt ?: $post->post_modified ) ); ?>
					</time>
					<span class="ll706-meta"><?php echo esc_html( self::normalize_url( $permalink ) ); ?></span>
				</li>
			<?php endforeach; ?>
		</ul>
	</main>
</body>
</html>
			<?php
			wp_reset_postdata();
		}

		/**
		 * Register REST routes.
		 */
		public static function register_routes(): void {
			register_rest_route(
				self::REST_NAMESPACE,
				'/posts',
				array(
					'methods'             => WP_REST_Server::READABLE,
					'callback'            => static function ( WP_REST_Request $request ) {
						return self::get_items_response( 'post', $request );
					},
					'permission_callback' => static function ( WP_REST_Request $request ) {
						return self::items_permission_callback( $request, 'post' );
					},
					'args'                => self::get_collection_args( 'post' ),
				)
			);

			register_rest_route(
				self::REST_NAMESPACE,
				'/pages',
				array(
					'methods'             => WP_REST_Server::READABLE,
					'callback'            => static function ( WP_REST_Request $request ) {
						return self::get_items_response( 'page', $request );
					},
					'permission_callback' => static function ( WP_REST_Request $request ) {
						return self::items_permission_callback( $request, 'page' );
					},
					'args'                => self::get_collection_args( 'page' ),
				)
			);

			register_rest_route(
				self::REST_NAMESPACE,
				'/posts/summary',
				array(
					'methods'             => WP_REST_Server::READABLE,
					'callback'            => static function () {
						return self::get_summary_response( 'post' );
					},
					'permission_callback' => static function () {
						return self::summary_permission_callback( 'post' );
					},
				)
			);

			register_rest_route(
				self::REST_NAMESPACE,
				'/pages/summary',
				array(
					'methods'             => WP_REST_Server::READABLE,
					'callback'            => static function () {
						return self::get_summary_response( 'page' );
					},
					'permission_callback' => static function () {
						return self::summary_permission_callback( 'page' );
					},
				)
			);
		}

		/**
		 * Validate summary permissions.
		 *
		 * @param string $post_type Post type.
		 * @return true|WP_Error
		 */
		public static function summary_permission_callback( string $post_type ) {
			if ( self::public_access_allowed( $post_type ) ) {
				return true;
			}

			return self::restricted_access_error();
		}

		/**
		 * Validate collection permissions.
		 *
		 * @param WP_REST_Request $request   REST request.
		 * @param string          $post_type Post type.
		 * @return true|WP_Error
		 */
		public static function items_permission_callback( WP_REST_Request $request, string $post_type ) {
			$status = self::sanitize_status( $request->get_param( 'status' ) );

			if ( 'publish' === $status && ! self::public_access_allowed( $post_type ) ) {
				return self::restricted_access_error();
			}

			if ( 'publish' === $status ) {
				return true;
			}

			$edit_capability = 'page' === $post_type ? 'edit_pages' : 'edit_posts';
			if ( is_user_logged_in() && current_user_can( $edit_capability ) ) {
				return true;
			}

			return new WP_Error(
				'll706_content_api_forbidden_status',
				__( 'Permission to edit this content type is required to request non-published content.', 'll706-content-api' ),
				array( 'status' => rest_authorization_required_code() )
			);
		}

		/**
		 * Whether public API access is currently allowed.
		 */
		private static function public_access_allowed( string $post_type ): bool {
			$options = self::get_options();

			if ( empty( $options['require_login'] ) ) {
				return true;
			}

			return is_user_logged_in() && current_user_can( 'page' === $post_type ? 'edit_pages' : 'edit_posts' );
		}

		/**
		 * Access error for restricted public links.
		 *
		 * @return WP_Error
		 */
		private static function restricted_access_error(): WP_Error {
			return new WP_Error(
				'll706_content_api_restricted',
				__( 'Permission to edit the requested content type is required for this content API.', 'll706-content-api' ),
				array( 'status' => rest_authorization_required_code() )
			);
		}

		/**
		 * Route argument definitions.
		 *
		 * @param string $post_type Post type.
		 * @return array<string,array<string,mixed>>
		 */
		private static function get_collection_args( string $post_type ): array {
			$options = self::get_options();
			$args = array(
				'include_content' => array(
					'description'       => __( 'Include cleaned post/page content in each item.', 'll706-content-api' ),
					'type'              => 'boolean',
					'required'          => false,
					'default'           => (bool) $options['default_include_content'],
					'sanitize_callback' => 'rest_sanitize_boolean',
				),
				'limit'           => array(
					'description'       => __( 'Maximum number of items to return.', 'll706-content-api' ),
					'type'              => 'integer',
					'required'          => false,
					'default'           => (int) $options['default_limit'],
					'sanitize_callback' => array( __CLASS__, 'sanitize_limit' ),
				),
				'status'          => array(
					'description'       => __( 'Post status to query.', 'll706-content-api' ),
					'type'              => 'string',
					'required'          => false,
					'default'           => 'publish',
					'sanitize_callback' => array( __CLASS__, 'sanitize_status' ),
				),
				'modified_after'  => array(
					'description'       => __( 'Only return content modified after YYYY-MM-DD.', 'll706-content-api' ),
					'type'              => 'string',
					'required'          => false,
					'sanitize_callback' => array( __CLASS__, 'sanitize_date' ),
				),
				'author'          => array(
					'description'       => __( 'Author user ID.', 'll706-content-api' ),
					'type'              => 'integer',
					'required'          => false,
					'sanitize_callback' => 'absint',
				),
				'orderby'         => array(
					'description'       => __( 'Sort field.', 'll706-content-api' ),
					'type'              => 'string',
					'required'          => false,
					'default'           => (string) $options['default_orderby'],
					'sanitize_callback' => array( __CLASS__, 'sanitize_orderby' ),
				),
				'order'           => array(
					'description'       => __( 'Sort direction.', 'll706-content-api' ),
					'type'              => 'string',
					'required'          => false,
					'default'           => (string) $options['default_order'],
					'sanitize_callback' => array( __CLASS__, 'sanitize_order' ),
				),
			);

			if ( 'post' === $post_type ) {
				$args['category'] = array(
					'description'       => __( 'Category slug.', 'll706-content-api' ),
					'type'              => 'string',
					'required'          => false,
					'sanitize_callback' => 'sanitize_title',
				);
				$args['tag']      = array(
					'description'       => __( 'Tag slug.', 'll706-content-api' ),
					'type'              => 'string',
					'required'          => false,
					'sanitize_callback' => 'sanitize_title',
				);
			}

			return $args;
		}

		/**
		 * Build a posts/pages response.
		 *
		 * @param string          $post_type Post type.
		 * @param WP_REST_Request $request REST request.
		 * @return WP_REST_Response
		 */
		private static function get_items_response( string $post_type, WP_REST_Request $request ): WP_REST_Response {
			$include_content = rest_sanitize_boolean( $request->get_param( 'include_content' ) );
			$status          = self::sanitize_status( $request->get_param( 'status' ) );
			$query_args      = array(
				'post_type'              => $post_type,
				'post_status'            => $status,
				'has_password'           => false,
				'posts_per_page'         => self::sanitize_limit( $request->get_param( 'limit' ) ),
				'orderby'                => self::sanitize_orderby( $request->get_param( 'orderby' ) ),
				'order'                  => self::sanitize_order( $request->get_param( 'order' ) ),
				'no_found_rows'          => true,
				'ignore_sticky_posts'    => true,
				'update_post_meta_cache' => false,
				'update_post_term_cache' => 'post' === $post_type,
			);

			$modified_after = self::sanitize_date( $request->get_param( 'modified_after' ) );
			if ( $modified_after ) {
				$query_args['date_query'] = array(
					array(
						'column'    => 'post_modified_gmt',
						'after'     => $modified_after . ' 00:00:00',
						'inclusive' => true,
					),
				);
			}

			$author = absint( $request->get_param( 'author' ) );
			if ( $author > 0 ) {
				$query_args['author'] = $author;
			}

			if ( 'post' === $post_type ) {
				$category = sanitize_title( (string) $request->get_param( 'category' ) );
				$tag      = sanitize_title( (string) $request->get_param( 'tag' ) );

				if ( '' !== $category ) {
					$query_args['category_name'] = $category;
				}

				if ( '' !== $tag ) {
					$query_args['tag'] = $tag;
				}
			}

			$query = new WP_Query( $query_args );
			$items = array();

			foreach ( $query->posts as $post ) {
				if ( ! empty( $post->post_password ) ) {
					continue;
				}

				if ( 'publish' !== $post->post_status && ! current_user_can( 'read_post', $post->ID ) ) {
					continue;
				}

				if ( 'publish' !== $status && 'publish' === $post->post_status && ! current_user_can( 'edit_post', $post->ID ) ) {
					continue;
				}

				$items[] = self::format_item( $post, $include_content );
			}

			wp_reset_postdata();

			return rest_ensure_response( $items );
		}

		/**
		 * Format a single post or page.
		 *
		 * @param WP_Post $post Post object.
		 * @param bool    $include_content Include content field.
		 * @return array<string,mixed>
		 */
		private static function format_item( WP_Post $post, bool $include_content ): array {
			$type            = 'page' === $post->post_type ? 'page' : 'post';
			$title           = self::clean_text( get_the_title( $post ) );
			$cleaned_content = self::clean_content( $post->post_content );
			$url             = get_permalink( $post );
			$url             = is_string( $url ) ? esc_url_raw( $url ) : '';

			$item = array(
				'id'             => (int) $post->ID,
				'type'           => $type,
				'title'          => $title,
				'slug'           => sanitize_title( $post->post_name ),
				'url'            => $url,
				'normalized_url' => self::normalize_url( $url ),
				'excerpt'        => self::get_excerpt( $post, $cleaned_content ),
				'date'           => mysql_to_rfc3339( $post->post_date_gmt ?: $post->post_date ),
				'modified'       => mysql_to_rfc3339( $post->post_modified_gmt ?: $post->post_modified ),
				'status'         => sanitize_key( $post->post_status ),
				'author_id'      => (int) $post->post_author,
				'content_hash'   => self::content_hash( $title, $cleaned_content, $url, $post->post_modified_gmt ?: $post->post_modified ),
			);

			if ( $include_content ) {
				$item['content'] = $cleaned_content;
			}

			if ( 'post' === $type ) {
				$item['categories'] = self::get_terms_for_item( $post->ID, 'category' );
				$item['tags']       = self::get_terms_for_item( $post->ID, 'post_tag' );
			}

			if ( 'page' === $type ) {
				$item['parent_id']  = (int) $post->post_parent;
				$item['menu_order'] = (int) $post->menu_order;
			}

			return $item;
		}

		/**
		 * Summary response.
		 *
		 * @param string $post_type Post type.
		 * @return WP_REST_Response
		 */
		private static function get_summary_response( string $post_type ): WP_REST_Response {
			$latest_query   = new WP_Query(
				array(
					'post_type'              => $post_type,
					'post_status'            => 'publish',
					'has_password'           => false,
					'posts_per_page'         => 1,
					'orderby'                => 'modified',
					'order'                  => 'DESC',
					'no_found_rows'          => false,
					'ignore_sticky_posts'    => true,
					'update_post_meta_cache' => false,
					'update_post_term_cache' => false,
					'fields'                 => 'ids',
				)
			);
			$total = (int) $latest_query->found_posts;
			$latest_modified = null;

			if ( ! empty( $latest_query->posts ) ) {
				$latest_id       = (int) $latest_query->posts[0];
				$latest_modified = mysql_to_rfc3339( (string) get_post_field( 'post_modified_gmt', $latest_id ) );
			}

			wp_reset_postdata();

			$route = 'post' === $post_type ? 'posts' : 'pages';

			return rest_ensure_response(
				array(
					'content_type'         => $post_type,
					'total_published'      => $total,
					'latest_modified'      => $latest_modified,
					'endpoint_url'         => esc_url_raw( rest_url( self::REST_NAMESPACE . '/' . $route ) ),
					'available_parameters' => self::available_parameters( $post_type ),
				)
			);
		}

		/**
		 * Available parameters for summary endpoints.
		 *
		 * @param string $post_type Post type.
		 * @return array<int,string>
		 */
		private static function available_parameters( string $post_type ): array {
			$parameters = array(
				'include_content=true|false',
				'limit=number',
				'status=publish|draft|pending|private|future|any',
				'modified_after=YYYY-MM-DD',
				'author=ID',
				'orderby=date|modified|title|id',
				'order=asc|desc',
			);

			if ( 'post' === $post_type ) {
				$parameters[] = 'category=slug';
				$parameters[] = 'tag=slug';
			}

			return $parameters;
		}

		/**
		 * Sanitize limit.
		 *
		 * @param mixed $value Raw value.
		 * @return int
		 */
		public static function sanitize_limit( $value ): int {
			$limit = absint( $value );

			if ( $limit < 1 ) {
				return self::DEFAULT_LIMIT;
			}

			return min( $limit, self::MAX_LIMIT );
		}

		/**
		 * Sanitize status.
		 *
		 * @param mixed $value Raw value.
		 * @return string
		 */
		public static function sanitize_status( $value ): string {
			$status  = sanitize_key( (string) $value );
			$allowed = array( 'publish', 'draft', 'pending', 'private', 'future', 'any' );

			return in_array( $status, $allowed, true ) ? $status : 'publish';
		}

		/**
		 * Sanitize date.
		 *
		 * @param mixed $value Raw value.
		 * @return string
		 */
		public static function sanitize_date( $value ): string {
			$date = sanitize_text_field( (string) $value );

			if ( preg_match( '/^\d{4}-\d{2}-\d{2}$/', $date ) && strtotime( $date ) ) {
				return $date;
			}

			return '';
		}

		/**
		 * Sanitize orderby.
		 *
		 * @param mixed $value Raw value.
		 * @return string
		 */
		public static function sanitize_orderby( $value ): string {
			$orderby = sanitize_key( (string) $value );
			$allowed = array(
				'date'     => 'date',
				'modified' => 'modified',
				'title'    => 'title',
				'id'       => 'ID',
			);

			return $allowed[ $orderby ] ?? 'date';
		}

		/**
		 * Sanitize order direction.
		 *
		 * @param mixed $value Raw value.
		 * @return string
		 */
		public static function sanitize_order( $value ): string {
			$order = strtolower( sanitize_text_field( (string) $value ) );

			return 'asc' === $order ? 'ASC' : 'DESC';
		}

		/**
		 * Get compact terms.
		 *
		 * @param int    $post_id Post ID.
		 * @param string $taxonomy Taxonomy name.
		 * @return array<int,array<string,string>>
		 */
		private static function get_terms_for_item( int $post_id, string $taxonomy ): array {
			$terms = get_the_terms( $post_id, $taxonomy );

			if ( empty( $terms ) || is_wp_error( $terms ) ) {
				return array();
			}

			return array_values(
				array_map(
					static function ( WP_Term $term ): array {
						return array(
							'name' => self::clean_text( $term->name ),
							'slug' => sanitize_title( $term->slug ),
						);
					},
					$terms
				)
			);
		}

		/**
		 * Clean body content for JSON/RAG use.
		 *
		 * @param string $content Raw content.
		 * @return string
		 */
		private static function clean_content( string $content ): string {
			$content = strip_shortcodes( $content );
			$content = do_blocks( $content );
			$content = wp_strip_all_tags( $content, true );
			$content = html_entity_decode( $content, ENT_QUOTES | ENT_HTML5, get_bloginfo( 'charset' ) );

			return self::collapse_whitespace( $content );
		}

		/**
		 * Clean short text values.
		 *
		 * @param string $text Raw text.
		 * @return string
		 */
		private static function clean_text( string $text ): string {
			$text = wp_strip_all_tags( $text, true );
			$text = html_entity_decode( $text, ENT_QUOTES | ENT_HTML5, get_bloginfo( 'charset' ) );

			return self::collapse_whitespace( $text );
		}

		/**
		 * Collapse whitespace.
		 *
		 * @param string $text Raw text.
		 * @return string
		 */
		private static function collapse_whitespace( string $text ): string {
			return trim( (string) preg_replace( '/\s+/u', ' ', $text ) );
		}

		/**
		 * Build an excerpt.
		 *
		 * @param WP_Post $post Post object.
		 * @param string  $cleaned_content Cleaned content.
		 * @return string
		 */
		private static function get_excerpt( WP_Post $post, string $cleaned_content ): string {
			$excerpt = '' !== $post->post_excerpt ? self::clean_text( $post->post_excerpt ) : wp_trim_words( $cleaned_content, 55, '' );

			return self::clean_text( $excerpt );
		}

		/**
		 * Normalize URL for duplicate detection.
		 *
		 * @param string $url URL.
		 * @return string
		 */
		private static function normalize_url( string $url ): string {
			$url = strtolower( trim( $url ) );
			$url = preg_replace( '#^https?://#', '', $url );
			$url = preg_replace( '#^www\.#', '', (string) $url );
			$url = preg_replace( '/[?#].*$/', '', (string) $url );
			$url = rtrim( (string) $url, '/' );

			return sanitize_text_field( $url );
		}

		/**
		 * Build content hash.
		 *
		 * @param string $title Title.
		 * @param string $cleaned_content Cleaned content.
		 * @param string $url URL.
		 * @param string $modified Modified timestamp.
		 * @return string
		 */
		private static function content_hash( string $title, string $cleaned_content, string $url, string $modified ): string {
			return hash( 'sha256', implode( "\n", array( $title, $cleaned_content, $url, $modified ) ) );
		}

		/**
		 * Shortcode for posts endpoint.
		 *
		 * @param array<string,mixed> $atts Shortcode attributes.
		 * @return string
		 */
		public static function posts_shortcode( $atts = array() ): string {
			$atts = is_array( $atts ) ? $atts : array();

			return self::endpoint_shortcode( array_merge( $atts, array( 'type' => 'posts' ) ) );
		}

		/**
		 * Shortcode for pages endpoint.
		 *
		 * @param array<string,mixed> $atts Shortcode attributes.
		 * @return string
		 */
		public static function pages_shortcode( $atts = array() ): string {
			$atts = is_array( $atts ) ? $atts : array();

			return self::endpoint_shortcode( array_merge( $atts, array( 'type' => 'pages' ) ) );
		}

		/**
		 * Render an endpoint link shortcode.
		 *
		 * Usage: [ll706_content_api_endpoint type="posts" summary="false" label="Posts JSON"]
		 *
		 * @param array<string,mixed> $atts Shortcode attributes.
		 * @return string
		 */
		public static function endpoint_shortcode( $atts = array() ): string {
			$atts = is_array( $atts ) ? $atts : array();

			$atts = shortcode_atts(
				array(
					'type'    => 'posts',
					'summary' => 'false',
					'label'   => '',
				),
				$atts,
				'll706_content_api_endpoint'
			);

			$type = 'pages' === sanitize_key( (string) $atts['type'] ) ? 'pages' : 'posts';
			$path = self::REST_NAMESPACE . '/' . $type;

			if ( rest_sanitize_boolean( $atts['summary'] ) ) {
				$path .= '/summary';
			}

			$url   = rest_url( $path );
			$label = '' !== $atts['label'] ? self::clean_text( (string) $atts['label'] ) : $url;

			return sprintf(
				'<a href="%1$s" rel="nofollow">%2$s</a>',
				esc_url( $url ),
				esc_html( $label )
			);
		}
	}

	LL706_Content_API::init();
	register_activation_hook( __FILE__, array( 'LL706_Content_API', 'activate' ) );
	register_deactivation_hook( __FILE__, array( 'LL706_Content_API', 'deactivate' ) );
}
