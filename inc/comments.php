<?php
/**
 * Comments — site-wide switch (Settings › General › Comments).
 *
 * Brannen Lake Estates doesn't use comments, so they're off by default.
 * When off: no comment support on any post type, no comment forms, lists or
 * counts (including the TT5 comment blocks), no comment feeds, REST routes or
 * XML-RPC methods, and no Comments/Discussion screens or admin-bar link.
 * Existing comments stay in the database untouched; tick the box to bring
 * everything back.
 *
 * @package WebOk\BrannenLakeEstates
 */

namespace WebOk\BrannenLakeEstates;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

const COMMENTS_OPTION = 'ble_comments_enabled';

/**
 * True when comments are switched off (the default).
 */
function comments_disabled(): bool {
	return '1' !== (string) \get_option( COMMENTS_OPTION, '0' );
}

/**
 * Settings › General: "Comments" checkbox.
 */
\add_action( 'admin_init', function (): void {
	\register_setting( 'general', COMMENTS_OPTION, [
		'type'              => 'string',
		'default'           => '0',
		'sanitize_callback' => static fn( $v ) => $v ? '1' : '0',
		'show_in_rest'      => false,
	] );
	\add_settings_field(
		COMMENTS_OPTION,
		\__( 'Comments', 'brannen-lake-estates' ),
		static function (): void {
			$on = ! comments_disabled();
			?>
			<label for="<?= \esc_attr( COMMENTS_OPTION ); ?>">
				<input type="checkbox" id="<?= \esc_attr( COMMENTS_OPTION ); ?>" name="<?= \esc_attr( COMMENTS_OPTION ); ?>" value="1" <?php \checked( $on ); ?>>
				<?php \esc_html_e( 'Allow comments on this site', 'brannen-lake-estates' ); ?>
			</label>
			<p class="description"><?php \esc_html_e( 'Off by default. When off, comments are hidden everywhere: on pages and posts, in feeds, in the admin menu, and from spam bots. Existing comments are kept and come back if you turn this on.', 'brannen-lake-estates' ); ?></p>
			<?php
		},
		'general'
	);
} );

if ( ! comments_disabled() ) {
	return;
}

// ── Post types: drop comment and trackback support ─────────────────────────
\add_action( 'init', function (): void {
	foreach ( \get_post_types() as $type ) {
		if ( \post_type_supports( $type, 'comments' ) ) {
			\remove_post_type_support( $type, 'comments' );
			\remove_post_type_support( $type, 'trackbacks' );
		}
	}
}, 100 );

// ── Front end: closed everywhere, nothing to show ──────────────────────────
\add_filter( 'comments_open', '__return_false', 20 );
\add_filter( 'pings_open', '__return_false', 20 );
\add_filter( 'comments_array', '__return_empty_array', 10 );
\add_filter( 'get_comments_number', '__return_zero' );
\add_filter( 'feed_links_show_comments_feed', '__return_false' );

// Block themes (TT5): remove the comment blocks wherever a template uses them.
\add_filter( 'render_block', function ( string $html, array $block ): string {
	$name = $block['blockName'] ?? '';
	if ( \in_array( $name, [ 'core/comments', 'core/comments-title', 'core/comment-template', 'core/comments-pagination', 'core/post-comments-form', 'core/post-comments-count', 'core/post-comments-link', 'core/latest-comments' ], true ) ) {
		return '';
	}
	return $html;
}, 10, 2 );

// Comment feeds and the comment reply script.
\add_action( 'template_redirect', function (): void {
	if ( \is_comment_feed() ) {
		\wp_safe_redirect( \home_url( '/' ), 301 );
		exit;
	}
} );
\add_action( 'wp_enqueue_scripts', static fn() => \wp_dequeue_script( 'comment-reply' ), 100 );
\add_filter( 'wp_headers', function ( array $headers ): array {
	unset( $headers['X-Pingback'] );
	return $headers;
} );

// Block direct posts to wp-comments-post.php.
\add_action( 'pre_comment_on_post', function (): void {
	\wp_die( \esc_html__( 'Comments are closed.', 'brannen-lake-estates' ), '', [ 'response' => 403 ] );
} );

// ── REST API and XML-RPC ────────────────────────────────────────────────────
\add_filter( 'rest_endpoints', function ( array $endpoints ): array {
	foreach ( \array_keys( $endpoints ) as $route ) {
		if ( 0 === \strpos( $route, '/wp/v2/comments' ) ) {
			unset( $endpoints[ $route ] );
		}
	}
	return $endpoints;
} );
\add_filter( 'xmlrpc_methods', function ( array $methods ): array {
	foreach ( [ 'wp.getComment', 'wp.getComments', 'wp.deleteComment', 'wp.editComment', 'wp.newComment', 'wp.getCommentStatusList', 'wp.getCommentCount', 'pingback.ping', 'pingback.extensions.getPingbacks' ] as $m ) {
		unset( $methods[ $m ] );
	}
	return $methods;
} );

// ── Admin: menus, screens, admin bar, dashboard, widgets ────────────────────
\add_action( 'admin_menu', function (): void {
	\remove_menu_page( 'edit-comments.php' );
	\remove_submenu_page( 'options-general.php', 'options-discussion.php' );
}, 100 );

\add_action( 'admin_init', function (): void {
	global $pagenow;
	if ( \in_array( $pagenow, [ 'edit-comments.php', 'comment.php', 'options-discussion.php' ], true ) ) {
		\wp_safe_redirect( \admin_url() );
		exit;
	}
} );

// Dashboard (At a Glance, Activity) and anything else that queries comments: none.
\add_filter( 'wp_count_comments', static fn() => (object) [ 'approved' => 0, 'moderated' => 0, 'spam' => 0, 'trash' => 0, 'post-trashed' => 0, 'total_comments' => 0, 'all' => 0 ], 10, 0 );
\add_filter( 'comments_pre_query', static fn( $result, $query ) => ! empty( $query->query_vars['count'] ) ? 0 : [], 10, 2 );


\add_action( 'admin_bar_menu', static fn( $bar ) => $bar->remove_node( 'comments' ), 100 );

\add_action( 'widgets_init', static fn() => \unregister_widget( 'WP_Widget_Recent_Comments' ) );
