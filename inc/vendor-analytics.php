<?php
/**
 * Vendor click analytics.
 *
 * Counts clicks from the Vendor List block out to each vendor (website,
 * booking, Instagram, Facebook, email, phone) and shows them under
 * Vendors → Analytics, so the venue can show vendors the traffic it sends.
 *
 * Privacy: only daily totals are stored (date, vendor, link type, count).
 * No IP address, user agent, cookie or user ID is saved. A short-lived hashed
 * key is kept in a transient (a few minutes) purely to ignore repeat clicks
 * and floods; it can't be turned back into an IP.
 *
 * Front end: blocks/vendor-list/view.ts sends a beacon to the REST route.
 *
 * @package WebOk\BrannenLakeEstates
 */

namespace WebOk\BrannenLakeEstates;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

const VENDOR_CLICKS_DB_VERSION = '1';

/** Link types the block can send, with their admin labels. */
const VENDOR_CLICK_TYPES = [
	'website'   => 'Website',
	'booking'   => 'Booking',
	'instagram' => 'Instagram',
	'facebook'  => 'Facebook',
	'email'     => 'Email',
	'phone'     => 'Phone',
];

/** Who can see the Analytics page (Editors and Tammy's Owner role). */
const VENDOR_CLICKS_CAP = 'edit_others_posts';

/** Ignore the same visitor clicking the same vendor link again within this many seconds. */
const VENDOR_CLICK_DEDUPE_SECONDS = 60;

/** At most this many counted clicks per visitor per hour (stops scripted floods). */
const VENDOR_CLICK_HOURLY_CAP = 40;

function vendor_clicks_table(): string {
	global $wpdb;
	return $wpdb->prefix . 'ble_vendor_clicks';
}

/**
 * Create the table on first load after the theme is deployed (or when the
 * schema version changes). One row per day + vendor + link type.
 */
function vendor_clicks_install(): void {
	if ( \get_option( 'ble_vendor_clicks_db' ) === VENDOR_CLICKS_DB_VERSION ) {
		return;
	}
	global $wpdb;
	require_once ABSPATH . 'wp-admin/includes/upgrade.php';
	$table   = vendor_clicks_table();
	$charset = $wpdb->get_charset_collate();
	\dbDelta( "CREATE TABLE {$table} (
		day date NOT NULL,
		vendor_id bigint(20) unsigned NOT NULL,
		link_type varchar(20) NOT NULL,
		clicks int(10) unsigned NOT NULL DEFAULT 0,
		PRIMARY KEY  (day,vendor_id,link_type),
		KEY vendor_day (vendor_id,day)
	) {$charset};" );
	\update_option( 'ble_vendor_clicks_db', VENDOR_CLICKS_DB_VERSION, true );
}
\add_action( 'init', __NAMESPACE__ . '\\vendor_clicks_install' );

/* -------------------------------------------------------------------------
 * Recording
 * ---------------------------------------------------------------------- */

\add_action( 'rest_api_init', function (): void {
	\register_rest_route( 'ble/v1', '/vendor-click', [
		'methods'             => 'POST',
		'permission_callback' => '__return_true', // Public, like any page-view counter. Validated below.
		'args'                => [
			'vendor' => [ 'required' => true, 'type' => 'integer', 'minimum' => 1 ],
			'type'   => [ 'required' => true, 'type' => 'string', 'enum' => \array_keys( VENDOR_CLICK_TYPES ) ],
		],
		'callback'            => __NAMESPACE__ . '\\vendor_click_endpoint',
	] );
} );

/**
 * True for crawlers, link previewers, headless browsers and empty user agents.
 */
function vendor_click_is_bot( string $ua ): bool {
	if ( '' === \trim( $ua ) ) {
		return true;
	}
	return (bool) \preg_match( '/bot|crawl|spider|slurp|preview|fetch|scan|monitor|curl|wget|python|httpclient|java\/|go-http|headless|phantom|lighthouse|pingdom|uptime/i', $ua );
}

/**
 * Record one click. Always answers 204 so the browser has nothing to do,
 * whether the click was counted or ignored.
 */
function vendor_click_endpoint( \WP_REST_Request $request ): \WP_REST_Response {
	$done = new \WP_REST_Response( null, 204 );

	$vendor_id = (int) $request['vendor'];
	$type      = (string) $request['type'];
	$ua        = isset( $_SERVER['HTTP_USER_AGENT'] ) ? (string) \wp_unslash( $_SERVER['HTTP_USER_AGENT'] ) : ''; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized

	if ( vendor_click_is_bot( $ua ) ) {
		return $done;
	}
	// Same-site only: the beacon comes from this site's own pages.
	$origin = $request->get_header( 'origin' ) ?: $request->get_header( 'referer' );
	if ( $origin && \wp_parse_url( $origin, PHP_URL_HOST ) !== \wp_parse_url( \home_url(), PHP_URL_HOST ) ) {
		return $done;
	}
	if ( 'ble_vendor' !== \get_post_type( $vendor_id ) || 'publish' !== \get_post_status( $vendor_id ) ) {
		return $done;
	}

	// Short-lived, salted hash of the visitor, used only for these two limits.
	$ip      = isset( $_SERVER['REMOTE_ADDR'] ) ? (string) $_SERVER['REMOTE_ADDR'] : ''; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput
	$visitor = \substr( \hash_hmac( 'sha256', $ip . '|' . $ua, \wp_salt( 'nonce' ) ), 0, 20 );

	$dedupe_key = 'ble_vc_' . \md5( $visitor . '|' . $vendor_id . '|' . $type );
	if ( \get_transient( $dedupe_key ) ) {
		return $done;
	}
	$hour_key = 'ble_vch_' . $visitor;
	$hourly   = (int) \get_transient( $hour_key );
	if ( $hourly >= VENDOR_CLICK_HOURLY_CAP ) {
		return $done;
	}
	\set_transient( $dedupe_key, 1, VENDOR_CLICK_DEDUPE_SECONDS );
	\set_transient( $hour_key, $hourly + 1, HOUR_IN_SECONDS );

	global $wpdb;
	$table = vendor_clicks_table();
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery
	$wpdb->query( $wpdb->prepare(
		"INSERT INTO {$table} (day, vendor_id, link_type, clicks) VALUES (%s, %d, %s, 1)
		 ON DUPLICATE KEY UPDATE clicks = clicks + 1", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		\wp_date( 'Y-m-d' ),
		$vendor_id,
		$type
	) );

	return $done;
}

/* -------------------------------------------------------------------------
 * Reporting
 * ---------------------------------------------------------------------- */

/**
 * Click totals per vendor and link type between two dates (inclusive).
 *
 * @return array<int, array<string, int>> vendor_id => [ link_type => clicks, 'total' => clicks ]
 */
function vendor_clicks_by_vendor( string $from, string $to ): array {
	global $wpdb;
	$table = vendor_clicks_table();
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
	$rows = $wpdb->get_results( $wpdb->prepare(
		"SELECT vendor_id, link_type, SUM(clicks) AS n FROM {$table} WHERE day BETWEEN %s AND %s GROUP BY vendor_id, link_type",
		$from,
		$to
	) );
	$out = [];
	foreach ( (array) $rows as $r ) {
		$id                         = (int) $r->vendor_id;
		$out[ $id ][ $r->link_type ] = (int) $r->n;
		$out[ $id ]['total']         = ( $out[ $id ]['total'] ?? 0 ) + (int) $r->n;
	}
	return $out;
}

/**
 * Daily click counts for one vendor.
 *
 * @return array<string, array<string, int>> 'Y-m-d' => [ link_type => clicks, 'total' => clicks ]
 */
function vendor_clicks_daily( int $vendor_id, string $from, string $to ): array {
	global $wpdb;
	$table = vendor_clicks_table();
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
	$rows = $wpdb->get_results( $wpdb->prepare(
		"SELECT day, link_type, clicks FROM {$table} WHERE vendor_id = %d AND day BETWEEN %s AND %s ORDER BY day DESC",
		$vendor_id,
		$from,
		$to
	) );
	$out = [];
	foreach ( (array) $rows as $r ) {
		$out[ $r->day ][ $r->link_type ] = (int) $r->clicks;
		$out[ $r->day ]['total']         = ( $out[ $r->day ]['total'] ?? 0 ) + (int) $r->clicks;
	}
	return $out;
}

/** Earliest day with any recorded click, or today. */
function vendor_clicks_first_day(): string {
	global $wpdb;
	$table = vendor_clicks_table();
	$first = $wpdb->get_var( "SELECT MIN(day) FROM {$table}" ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
	return $first ?: \wp_date( 'Y-m-d' );
}

/** Range presets shown in the dropdown. */
function vendor_clicks_presets(): array {
	return [
		'30'     => 'Last 30 days',
		'7'      => 'Last 7 days',
		'90'     => 'Last 90 days',
		'365'    => 'Last 12 months',
		'month'  => 'This month',
		'year'   => 'This year',
		'all'    => 'All time',
		'custom' => 'Custom dates',
	];
}

/**
 * Resolve the range from the query string.
 *
 * @return array{0:string,1:string,2:string} [ from, to, preset ]
 */
function vendor_clicks_range( array $q ): array {
	$today  = \wp_date( 'Y-m-d' );
	$preset = isset( $q['range'] ) ? \sanitize_key( $q['range'] ) : '30';
	if ( ! isset( vendor_clicks_presets()[ $preset ] ) ) {
		$preset = '30';
	}
	$valid = static fn( $d ) => \is_string( $d ) && \preg_match( '/^\d{4}-\d{2}-\d{2}$/', $d ) ? $d : null;

	switch ( $preset ) {
		case 'month':
			return [ \wp_date( 'Y-m-01' ), $today, $preset ];
		case 'year':
			return [ \wp_date( 'Y-01-01' ), $today, $preset ];
		case 'all':
			return [ vendor_clicks_first_day(), $today, $preset ];
		case 'custom':
			$from = $valid( $q['from'] ?? null ) ?? \wp_date( 'Y-m-d', \strtotime( '-29 days' ) );
			$to   = $valid( $q['to'] ?? null ) ?? $today;
			if ( $from > $to ) {
				[ $from, $to ] = [ $to, $from ];
			}
			return [ $from, $to, $preset ];
		default:
			$days = (int) $preset;
			return [ \wp_date( 'Y-m-d', \strtotime( '-' . ( $days - 1 ) . ' days' ) ), $today, $preset ];
	}
}

/** Human date, e.g. "Nov 28, 2026". */
function vendor_clicks_date( string $ymd ): string {
	return \date_i18n( 'M j, Y', \strtotime( $ymd . ' 12:00:00' ) );
}

/**
 * Published (plus any clicked, since-trashed) vendors with their type names.
 *
 * @param int[] $extra_ids Vendor IDs that have clicks, so removed vendors still show.
 * @return array<int, array{name:string, types:string, status:string}>
 */
function vendor_clicks_vendor_list( array $extra_ids ): array {
	$posts = \get_posts( [
		'post_type'   => 'ble_vendor',
		'post_status' => 'publish',
		'numberposts' => -1,
		'orderby'     => 'title',
		'order'       => 'ASC',
	] );
	$extra = \array_diff( $extra_ids, \wp_list_pluck( $posts, 'ID' ) );
	if ( $extra ) {
		$posts = \array_merge( $posts, \get_posts( [ 'post_type' => 'ble_vendor', 'post_status' => 'any', 'include' => $extra, 'numberposts' => -1 ] ) );
	}
	$out = [];
	foreach ( $posts as $p ) {
		$types          = \wp_get_post_terms( $p->ID, 'ble_vendor_type', [ 'fields' => 'names' ] );
		$out[ $p->ID ] = [
			'name'   => \html_entity_decode( \get_the_title( $p ), ENT_QUOTES ),
			'types'  => \is_array( $types ) ? \html_entity_decode( \implode( ', ', $types ), ENT_QUOTES ) : '',
			'status' => $p->post_status,
		];
	}
	foreach ( \array_diff( $extra_ids, \array_keys( $out ) ) as $gone ) {
		$out[ $gone ] = [ 'name' => \sprintf( 'Deleted vendor #%d', $gone ), 'types' => '', 'status' => 'deleted' ];
	}
	return $out;
}

/* -------------------------------------------------------------------------
 * Admin page: Vendors → Analytics
 * ---------------------------------------------------------------------- */

\add_action( 'admin_menu', function (): void {
	\add_submenu_page(
		'edit.php?post_type=ble_vendor',
		\__( 'Vendor Analytics', 'brannen-lake-estates' ),
		\__( 'Analytics', 'brannen-lake-estates' ),
		VENDOR_CLICKS_CAP,
		'ble-vendor-analytics',
		__NAMESPACE__ . '\\vendor_analytics_page'
	);
} );

/** Link back to this page with the current range kept. */
function vendor_analytics_url( array $args = [] ): string {
	$keep = \array_intersect_key( $_GET, \array_flip( [ 'range', 'from', 'to', 'orderby', 'order' ] ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
	return \add_query_arg(
		\array_merge( [ 'post_type' => 'ble_vendor', 'page' => 'ble-vendor-analytics' ], \array_map( 'sanitize_text_field', \wp_unslash( $keep ) ), $args ),
		\admin_url( 'edit.php' )
	);
}

function vendor_analytics_page(): void {
	if ( ! \current_user_can( VENDOR_CLICKS_CAP ) ) {
		return;
	}
	// phpcs:disable WordPress.Security.NonceVerification.Recommended -- read-only report filters.
	$q                       = \wp_unslash( $_GET );
	[ $from, $to, $preset ]  = vendor_clicks_range( $q );
	$vendor_id               = isset( $q['vendor'] ) ? \absint( $q['vendor'] ) : 0;
	// phpcs:enable

	echo '<div class="wrap ble-va">';
	echo '<h1 class="wp-heading-inline">' . \esc_html__( 'Vendor Analytics', 'brannen-lake-estates' ) . '</h1>';
	vendor_analytics_styles();
	vendor_analytics_filters( $from, $to, $preset, $vendor_id );

	if ( $vendor_id ) {
		vendor_analytics_detail( $vendor_id, $from, $to );
	} else {
		vendor_analytics_overview( $from, $to, $q );
	}

	echo '<p class="description ble-va__note">' . \esc_html__(
		'Counts clicks on each vendor’s buttons in the Vendor List block (Preferred Vendors, Photography and anywhere else the block is used). Repeat clicks by the same visitor within a minute, known bots, and clicks while logged in to WordPress are not counted. No personal information is stored, only daily totals.',
		'brannen-lake-estates'
	) . '</p>';
	echo '</div>';
}

function vendor_analytics_styles(): void {
	?>
	<style>
		.ble-va__filters { display:flex; flex-wrap:wrap; gap:.5rem; align-items:center; margin:1rem 0 1.25rem; }
		.ble-va__filters label { font-weight:600; }
		.ble-va__custom { display:none; gap:.5rem; align-items:center; }
		.ble-va__filters[data-range="custom"] .ble-va__custom { display:inline-flex; }
		.ble-va__stats { display:grid; grid-template-columns:repeat(auto-fit,minmax(10rem,1fr)); gap:.75rem; margin:0 0 1.5rem; }
		.ble-va__stat { background:#fff; border:1px solid #c3c4c7; border-radius:4px; padding:.9rem 1rem; }
		.ble-va__stat strong { display:block; font-size:1.75rem; line-height:1.2; font-variant-numeric:tabular-nums; }
		.ble-va__stat span { color:#50575e; }
		.ble-va table td.num, .ble-va table th.num { text-align:right; font-variant-numeric:tabular-nums; }
		.ble-va table td.zero { color:#a7aaad; }
		.ble-va table td.total { font-weight:600; }
		.ble-va__note { margin-top:1.5rem; max-width:60rem; }
		.ble-va__bar { display:inline-block; height:.5rem; background:#72aee6; border-radius:2px; vertical-align:middle; margin-right:.4rem; }
		@media print { #adminmenumain, #wpadminbar, .ble-va__filters, .ble-va__no-print, #wpfooter, .notice { display:none !important; } #wpcontent { margin-left:0 !important; } }
	</style>
	<?php
}

function vendor_analytics_filters( string $from, string $to, string $preset, int $vendor_id ): void {
	?>
	<form method="get" class="ble-va__filters" data-range="<?= \esc_attr( $preset ); ?>">
		<input type="hidden" name="post_type" value="ble_vendor">
		<input type="hidden" name="page" value="ble-vendor-analytics">
		<?php if ( $vendor_id ) : ?><input type="hidden" name="vendor" value="<?= (int) $vendor_id; ?>"><?php endif; ?>
		<label for="ble-va-range"><?php \esc_html_e( 'Date range', 'brannen-lake-estates' ); ?></label>
		<select id="ble-va-range" name="range" onchange="this.form.dataset.range=this.value; if(this.value!=='custom') this.form.submit();">
			<?php foreach ( vendor_clicks_presets() as $key => $label ) : ?>
				<option value="<?= \esc_attr( $key ); ?>" <?php \selected( $preset, $key ); ?>><?= \esc_html( $label ); ?></option>
			<?php endforeach; ?>
		</select>
		<span class="ble-va__custom">
			<input type="date" name="from" value="<?= \esc_attr( $from ); ?>" aria-label="<?php \esc_attr_e( 'From', 'brannen-lake-estates' ); ?>">
			<span>to</span>
			<input type="date" name="to" value="<?= \esc_attr( $to ); ?>" aria-label="<?php \esc_attr_e( 'To', 'brannen-lake-estates' ); ?>">
		</span>
		<button type="submit" class="button"><?php \esc_html_e( 'Apply', 'brannen-lake-estates' ); ?></button>
		<a class="button" href="<?= \esc_url( \wp_nonce_url( \add_query_arg( [ 'action' => 'ble_vendor_clicks_csv', 'from' => $from, 'to' => $to, 'vendor' => $vendor_id ?: null ], \admin_url( 'admin-post.php' ) ), 'ble_vendor_clicks_csv' ) ); ?>"><?php \esc_html_e( 'Download CSV', 'brannen-lake-estates' ); ?></a>
		<button type="button" class="button" onclick="window.print()"><?php \esc_html_e( 'Print', 'brannen-lake-estates' ); ?></button>
		<span class="description"><?= \esc_html( vendor_clicks_date( $from ) . ' – ' . vendor_clicks_date( $to ) ); ?></span>
	</form>
	<?php
}

function vendor_analytics_overview( string $from, string $to, array $q ): void {
	$today    = \wp_date( 'Y-m-d' );
	$range    = vendor_clicks_by_vendor( $from, $to );
	$last30   = vendor_clicks_by_vendor( \wp_date( 'Y-m-d', \strtotime( '-29 days' ) ), $today );
	$all_time = vendor_clicks_by_vendor( '1970-01-01', $today );
	$vendors  = vendor_clicks_vendor_list( \array_keys( $all_time ) );

	$total    = \array_sum( \array_column( $range, 'total' ) );
	$clicked  = \count( \array_filter( $range, static fn( $r ) => ! empty( $r['total'] ) ) );
	$by_type  = [];
	foreach ( VENDOR_CLICK_TYPES as $k => $label ) {
		$by_type[ $k ] = \array_sum( \array_column( $range, $k ) );
	}
	\arsort( $by_type );
	$top_type = $total ? VENDOR_CLICK_TYPES[ \array_key_first( $by_type ) ] : '—';

	// Sorting.
	$orderby = isset( $q['orderby'] ) ? \sanitize_key( $q['orderby'] ) : 'total';
	$order   = isset( $q['order'] ) && 'asc' === \strtolower( (string) $q['order'] ) ? 'asc' : 'desc';
	$rows    = [];
	foreach ( $vendors as $id => $v ) {
		if ( 'publish' !== $v['status'] && empty( $range[ $id ]['total'] ) ) {
			continue; // Removed vendors only show when they have clicks in this range.
		}
		$rows[ $id ] = $v + [
			'range'  => $range[ $id ] ?? [],
			'last30' => $last30[ $id ]['total'] ?? 0,
			'all'    => $all_time[ $id ]['total'] ?? 0,
		];
	}
	$sort_val = static function ( array $r ) use ( $orderby ) {
		switch ( $orderby ) {
			case 'name':
				return \strtolower( $r['name'] );
			case 'type':
				return \strtolower( $r['types'] );
			case 'last30':
				return $r['last30'];
			case 'all':
				return $r['all'];
			default:
				return isset( VENDOR_CLICK_TYPES[ $orderby ] ) ? ( $r['range'][ $orderby ] ?? 0 ) : ( $r['range']['total'] ?? 0 );
		}
	};
	\uasort( $rows, static function ( $a, $b ) use ( $sort_val, $order ) {
		$c = $sort_val( $a ) <=> $sort_val( $b );
		if ( 0 === $c ) {
			return \strcasecmp( $a['name'], $b['name'] );
		}
		return 'asc' === $order ? $c : -$c;
	} );
	$max = \max( [ 1, ...\array_map( static fn( $r ) => $r['range']['total'] ?? 0, $rows ) ] );

	$th = static function ( string $key, string $label, bool $num = true ) use ( $orderby, $order ): void {
		$is      = $orderby === $key;
		$next    = $is && 'desc' === $order ? 'asc' : ( $is ? 'desc' : ( 'name' === $key || 'type' === $key ? 'asc' : 'desc' ) );
		$classes = [ 'manage-column', $is ? 'sorted' : 'sortable', $is ? $order : ( 'asc' === $next ? 'desc' : 'asc' ) ];
		if ( $num ) {
			$classes[] = 'num';
		}
		\printf(
			'<th scope="col" class="%s"><a href="%s"><span>%s</span><span class="sorting-indicators"><span class="sorting-indicator asc" aria-hidden="true"></span><span class="sorting-indicator desc" aria-hidden="true"></span></span></a></th>',
			\esc_attr( \implode( ' ', $classes ) ),
			\esc_url( vendor_analytics_url( [ 'orderby' => $key, 'order' => $next ] ) ),
			\esc_html( $label )
		);
	};
	?>
	<div class="ble-va__stats">
		<div class="ble-va__stat"><strong><?= \esc_html( \number_format_i18n( $total ) ); ?></strong><span><?php \esc_html_e( 'Clicks to vendors', 'brannen-lake-estates' ); ?></span></div>
		<div class="ble-va__stat"><strong><?= \esc_html( \number_format_i18n( $clicked ) ); ?></strong><span><?php \esc_html_e( 'Vendors clicked', 'brannen-lake-estates' ); ?></span></div>
		<div class="ble-va__stat"><strong><?= \esc_html( $top_type ); ?></strong><span><?php \esc_html_e( 'Most-used link', 'brannen-lake-estates' ); ?></span></div>
		<div class="ble-va__stat"><strong><?= \esc_html( \number_format_i18n( \array_sum( \array_column( $all_time, 'total' ) ) ) ); ?></strong><span><?php \esc_html_e( 'All-time clicks', 'brannen-lake-estates' ); ?></span></div>
	</div>

	<table class="wp-list-table widefat fixed striped">
		<thead>
			<tr>
				<?php
				$th( 'name', 'Vendor', false );
				$th( 'type', 'Type', false );
				$th( 'total', 'Clicks (range)' );
				foreach ( VENDOR_CLICK_TYPES as $k => $label ) {
					$th( $k, $label );
				}
				$th( 'last30', 'Last 30 days' );
				$th( 'all', 'All time' );
				?>
			</tr>
		</thead>
		<tbody>
			<?php if ( ! $rows ) : ?>
				<tr><td colspan="<?= 5 + \count( VENDOR_CLICK_TYPES ); ?>"><?php \esc_html_e( 'No vendors yet.', 'brannen-lake-estates' ); ?></td></tr>
			<?php endif; ?>
			<?php foreach ( $rows as $id => $r ) :
				$n = $r['range']['total'] ?? 0; ?>
				<tr>
					<td><strong><a href="<?= \esc_url( vendor_analytics_url( [ 'vendor' => $id ] ) ); ?>"><?= \esc_html( $r['name'] ); ?></a></strong><?php if ( 'publish' !== $r['status'] ) : ?> <span class="description">(<?= \esc_html( $r['status'] ); ?>)</span><?php endif; ?></td>
					<td><?= \esc_html( $r['types'] ); ?></td>
					<td class="num total"><?php if ( $n ) : ?><span class="ble-va__bar" style="width:<?= (int) \round( 3 * $n / $max ); ?>rem" aria-hidden="true"></span><?php endif; ?><?= \esc_html( \number_format_i18n( $n ) ); ?></td>
					<?php foreach ( \array_keys( VENDOR_CLICK_TYPES ) as $k ) :
						$c = $r['range'][ $k ] ?? 0; ?>
						<td class="num<?= $c ? '' : ' zero'; ?>"><?= \esc_html( \number_format_i18n( $c ) ); ?></td>
					<?php endforeach; ?>
					<td class="num<?= $r['last30'] ? '' : ' zero'; ?>"><?= \esc_html( \number_format_i18n( $r['last30'] ) ); ?></td>
					<td class="num<?= $r['all'] ? '' : ' zero'; ?>"><?= \esc_html( \number_format_i18n( $r['all'] ) ); ?></td>
				</tr>
			<?php endforeach; ?>
		</tbody>
	</table>
	<?php
}

function vendor_analytics_detail( int $vendor_id, string $from, string $to ): void {
	$vendors = vendor_clicks_vendor_list( [ $vendor_id ] );
	$v       = $vendors[ $vendor_id ];
	$daily   = vendor_clicks_daily( $vendor_id, $from, $to );
	$today   = \wp_date( 'Y-m-d' );
	$last30  = vendor_clicks_by_vendor( \wp_date( 'Y-m-d', \strtotime( '-29 days' ) ), $today )[ $vendor_id ]['total'] ?? 0;
	$all     = vendor_clicks_by_vendor( '1970-01-01', $today )[ $vendor_id ]['total'] ?? 0;
	$totals  = [];
	foreach ( $daily as $row ) {
		foreach ( $row as $k => $n ) {
			$totals[ $k ] = ( $totals[ $k ] ?? 0 ) + $n;
		}
	}
	?>
	<p class="ble-va__no-print"><a href="<?= \esc_url( \remove_query_arg( 'vendor', vendor_analytics_url() ) ); ?>">&larr; <?php \esc_html_e( 'All vendors', 'brannen-lake-estates' ); ?></a></p>
	<h2><?= \esc_html( $v['name'] ); ?><?php if ( $v['types'] ) : ?> <span class="description">· <?= \esc_html( $v['types'] ); ?></span><?php endif; ?></h2>

	<div class="ble-va__stats">
		<div class="ble-va__stat"><strong><?= \esc_html( \number_format_i18n( $totals['total'] ?? 0 ) ); ?></strong><span><?= \esc_html( vendor_clicks_date( $from ) . ' – ' . vendor_clicks_date( $to ) ); ?></span></div>
		<div class="ble-va__stat"><strong><?= \esc_html( \number_format_i18n( $last30 ) ); ?></strong><span><?php \esc_html_e( 'Last 30 days', 'brannen-lake-estates' ); ?></span></div>
		<div class="ble-va__stat"><strong><?= \esc_html( \number_format_i18n( $all ) ); ?></strong><span><?php \esc_html_e( 'All time', 'brannen-lake-estates' ); ?></span></div>
		<?php foreach ( VENDOR_CLICK_TYPES as $k => $label ) :
			if ( empty( $totals[ $k ] ) ) {
				continue;
			} ?>
			<div class="ble-va__stat"><strong><?= \esc_html( \number_format_i18n( $totals[ $k ] ) ); ?></strong><span><?= \esc_html( $label ); ?></span></div>
		<?php endforeach; ?>
	</div>

	<table class="wp-list-table widefat fixed striped">
		<thead>
			<tr>
				<th scope="col"><?php \esc_html_e( 'Date', 'brannen-lake-estates' ); ?></th>
				<th scope="col" class="num"><?php \esc_html_e( 'Clicks', 'brannen-lake-estates' ); ?></th>
				<?php foreach ( VENDOR_CLICK_TYPES as $label ) : ?><th scope="col" class="num"><?= \esc_html( $label ); ?></th><?php endforeach; ?>
			</tr>
		</thead>
		<tbody>
			<?php if ( ! $daily ) : ?>
				<tr><td colspan="<?= 2 + \count( VENDOR_CLICK_TYPES ); ?>"><?php \esc_html_e( 'No clicks in this date range.', 'brannen-lake-estates' ); ?></td></tr>
			<?php endif; ?>
			<?php foreach ( $daily as $day => $row ) : ?>
				<tr>
					<td><?= \esc_html( vendor_clicks_date( $day ) ); ?></td>
					<td class="num total"><?= \esc_html( \number_format_i18n( $row['total'] ) ); ?></td>
					<?php foreach ( \array_keys( VENDOR_CLICK_TYPES ) as $k ) :
						$c = $row[ $k ] ?? 0; ?>
						<td class="num<?= $c ? '' : ' zero'; ?>"><?= \esc_html( \number_format_i18n( $c ) ); ?></td>
					<?php endforeach; ?>
				</tr>
			<?php endforeach; ?>
		</tbody>
	</table>
	<?php
}

/**
 * CSV download: one row per vendor for the range, or one row per day for a
 * single vendor.
 */
\add_action( 'admin_post_ble_vendor_clicks_csv', function (): void {
	if ( ! \current_user_can( VENDOR_CLICKS_CAP ) ) {
		\wp_die( \esc_html__( 'Sorry, you are not allowed to do that.', 'brannen-lake-estates' ), 403 );
	}
	\check_admin_referer( 'ble_vendor_clicks_csv' );
	[ $from, $to ] = vendor_clicks_range( [ 'range' => 'custom' ] + \wp_unslash( $_GET ) );
	$vendor_id     = isset( $_GET['vendor'] ) ? \absint( $_GET['vendor'] ) : 0;
	$types         = VENDOR_CLICK_TYPES;

	if ( $vendor_id ) {
		$name     = vendor_clicks_vendor_list( [ $vendor_id ] )[ $vendor_id ]['name'];
		$filename = \sprintf( 'vendor-clicks-%s-%s-to-%s.csv', \sanitize_title( $name ), $from, $to );
		$header   = \array_merge( [ 'Date', 'Vendor', 'Clicks' ], \array_values( $types ) );
		$lines    = [];
		foreach ( vendor_clicks_daily( $vendor_id, $from, $to ) as $day => $row ) {
			$lines[] = \array_merge( [ $day, $name, $row['total'] ], \array_map( static fn( $k ) => $row[ $k ] ?? 0, \array_keys( $types ) ) );
		}
	} else {
		$range    = vendor_clicks_by_vendor( $from, $to );
		$filename = \sprintf( 'vendor-clicks-%s-to-%s.csv', $from, $to );
		$header   = \array_merge( [ 'Vendor', 'Type', 'Clicks' ], \array_values( $types ) );
		$lines    = [];
		foreach ( vendor_clicks_vendor_list( \array_keys( $range ) ) as $id => $v ) {
			$row     = $range[ $id ] ?? [];
			$lines[] = \array_merge( [ $v['name'], $v['types'], $row['total'] ?? 0 ], \array_map( static fn( $k ) => $row[ $k ] ?? 0, \array_keys( $types ) ) );
		}
		\usort( $lines, static fn( $a, $b ) => $b[2] <=> $a[2] ?: \strcasecmp( $a[0], $b[0] ) );
	}

	\nocache_headers();
	\header( 'Content-Type: text/csv; charset=utf-8' );
	\header( 'Content-Disposition: attachment; filename="' . $filename . '"' );
	$out = \fopen( 'php://output', 'w' );
	\fwrite( $out, "\xEF\xBB\xBF" ); // BOM so Excel reads accents correctly.
	\fputcsv( $out, $header );
	foreach ( $lines as $line ) {
		// Guard against spreadsheet formula injection from vendor names.
		$line = \array_map( static fn( $c ) => \is_string( $c ) && \preg_match( '/^[=+\-@]/', $c ) ? "'" . $c : $c, $line );
		\fputcsv( $out, $line );
	}
	\fclose( $out );
	exit;
} );
