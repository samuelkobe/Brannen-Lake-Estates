<?php
/**
 * Marketing Links — WP admin page with ready-to-copy UTM tracking links.
 *
 * Admin-only (Administrators and the Owner role, via edit_theme_options).
 * Nothing is output on the public site. Page addresses are looked up from
 * the real pages so the links stay right if a slug changes; the domain is
 * the site's own primary domain.
 *
 * @package WebOk\BrannenLakeEstates
 */

namespace WebOk\BrannenLakeEstates;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Domain for the links: the site's own address, so they always match the
 * primary domain (a redirect from www to the bare domain drops the ?utm tags).
 */
function marketing_links_domain(): string {
	return \untrailingslashit( \home_url() );
}

/**
 * Register the admin page.
 */
function marketing_links_menu(): void {
	\add_menu_page(
		\__( 'Marketing Links', 'brannen-lake-estates' ),
		\__( 'Marketing Links', 'brannen-lake-estates' ),
		'edit_theme_options',
		'ble-marketing-links',
		__NAMESPACE__ . '\\render_marketing_links_page',
		'dashicons-admin-links',
		27
	);
}
\add_action( 'admin_menu', __NAMESPACE__ . '\\marketing_links_menu' );

/**
 * Live path for a page slug (e.g. 'venue/the-runaway-barn'), or null if the page doesn't exist.
 */
function marketing_page_path( string $slug ): ?string {
	if ( '' === $slug ) {
		return '/';
	}
	$page = \get_page_by_path( $slug );
	if ( ! $page || 'publish' !== $page->post_status ) {
		return null;
	}
	return '/' . \trailingslashit( \get_page_uri( $page ) );
}

/**
 * Build a tagged link.
 *
 * @param string $slug   Page slug ('' for the homepage).
 * @param array  $params utm_* values.
 */
function marketing_link( string $slug, array $params ): ?string {
	$path = marketing_page_path( $slug );
	return $path ? marketing_links_domain() . $path . '?' . \http_build_query( $params, '', '&' ) : null;
}

/**
 * All link groups: [ heading, note, rows[ label, slug, params ] ].
 */
function marketing_link_groups(): array {
	$pages = [
		[ 'Venues', 'venue' ],
		[ 'Fields Of Forever', 'venue/fields-of-forever' ],
		[ 'Find Us in the Forest', 'venue/find-us-in-the-forest' ],
		[ 'Lakeside Love Story', 'venue/lakeside-lovestory' ],
		[ 'The Runaway Barn', 'venue/the-runaway-barn' ],
		[ 'Elopements', 'elopements' ],
		[ 'Availability', 'availability' ],
		[ 'Contact', 'contact-us' ],
	];
	$social = static function ( string $source, string $first_label, string $each, string $label_prefix ) use ( $pages ): array {
		$rows = [
			[ $first_label, '', [ 'utm_source' => $source, 'utm_medium' => 'social', 'utm_campaign' => 'profile' ] ],
			[ $label_prefix . ' (general)', '', [ 'utm_source' => $source, 'utm_medium' => 'social', 'utm_campaign' => $each ] ],
		];
		foreach ( $pages as [ $name, $slug ] ) {
			$rows[] = [ $label_prefix . ' about ' . $name, $slug, [ 'utm_source' => $source, 'utm_medium' => 'social', 'utm_campaign' => $each ] ];
		}
		return $rows;
	};
	$gbp = static fn( string $content, string $slug = '' ) => [ 'utm_source' => 'google', 'utm_medium' => 'organic', 'utm_campaign' => 'gbp', 'utm_content' => $content ];

	return [
		[ 'Facebook', 'Use the first link in the Website field of the Facebook page. Use the others when a post talks about that page.', $social( 'facebook', 'Page Website field', 'post', 'Post' ) ],
		[ 'Instagram', 'Use the first link in the bio. Captions can\'t be clicked, so the others are for Story link stickers.', $social( 'instagram', 'Bio link', 'story', 'Story' ) ],
		[ 'Google Business Profile', 'The first two are one-time settings in the profile. The rest are for Update posts.', [
			[ 'Website field', '', $gbp( 'website' ) ],
			[ 'Booking / appointment link', 'availability', $gbp( 'booking' ) ],
			[ 'Update post (general)', '', $gbp( 'update' ) ],
			[ 'Update post about Venues', 'venue', $gbp( 'update' ) ],
			[ 'Update post about Elopements', 'elopements', $gbp( 'update' ) ],
			[ 'Update post about Availability', 'availability', $gbp( 'update' ) ],
			[ 'Update post about Contact', 'contact-us', $gbp( 'update' ) ],
		] ],
		[ 'Wedding directories', 'Use these in the website field of each listing.', [
			[ 'WeddingWire listing', '', [ 'utm_source' => 'weddingwire', 'utm_medium' => 'referral', 'utm_campaign' => 'listing' ] ],
			[ 'The Knot listing', '', [ 'utm_source' => 'theknot', 'utm_medium' => 'referral', 'utm_campaign' => 'listing' ] ],
		] ],
		[ 'Email', 'The vendor links are for Sam\'s email to vendors. The signature link goes in your own email signature.', [
			[ 'Vendor email: homepage', '', [ 'utm_source' => 'vendors', 'utm_medium' => 'email', 'utm_campaign' => 'vendor-outreach' ] ],
			[ 'Vendor email: Preferred Vendors page', 'preferred-vendors', [ 'utm_source' => 'vendors', 'utm_medium' => 'email', 'utm_campaign' => 'vendor-outreach' ] ],
			[ 'Your email signature', '', [ 'utm_source' => 'email-signature', 'utm_medium' => 'email', 'utm_campaign' => 'signature' ] ],
		] ],
	];
}

/**
 * Render the admin page.
 */
function render_marketing_links_page(): void {
	if ( ! \current_user_can( 'edit_theme_options' ) ) {
		return;
	}
	?>
	<div class="wrap ble-mlinks">
		<h1><?php \esc_html_e( 'Marketing Links', 'brannen-lake-estates' ); ?></h1>
		<p class="ble-mlinks__intro">
			<?php \esc_html_e( 'These are tracking links for posting Brannen Lake Estates outside the website. Each one is the normal web address with a short tag on the end, so Google Analytics can show which places send couples to the site. Click Copy, then paste it where you\'re posting.', 'brannen-lake-estates' ); ?>
		</p>
		<div class="notice notice-info inline"><p>
			<strong><?php \esc_html_e( 'Only use these outside the website', 'brannen-lake-estates' ); ?></strong> &mdash;
			<?php \esc_html_e( 'never in menus, buttons or page text on the site itself, as that resets where the visitor came from.', 'brannen-lake-estates' ); ?>
		</p></div>

		<?php foreach ( marketing_link_groups() as [ $heading, $note, $rows ] ) : ?>
		<h2><?= \esc_html( $heading ); ?></h2>
		<p class="description"><?= \esc_html( $note ); ?></p>
		<table class="widefat striped ble-mlinks__table">
			<thead><tr><th class="ble-mlinks__label"><?php \esc_html_e( 'Use it for', 'brannen-lake-estates' ); ?></th><th><?php \esc_html_e( 'Link', 'brannen-lake-estates' ); ?></th><th class="ble-mlinks__btn"></th></tr></thead>
			<tbody>
			<?php foreach ( $rows as [ $label, $slug, $params ] ) :
				$url = marketing_link( $slug, $params ); ?>
				<tr>
					<td class="ble-mlinks__label"><?= \esc_html( $label ); ?></td>
					<?php if ( $url ) : ?>
					<td><input type="text" readonly class="ble-mlinks__url" value="<?= \esc_attr( $url ); ?>" aria-label="<?= \esc_attr( $label ); ?>" onclick="this.select()"></td>
					<td class="ble-mlinks__btn"><button type="button" class="button ble-mlinks__copy" data-url="<?= \esc_attr( $url ); ?>"><?php \esc_html_e( 'Copy', 'brannen-lake-estates' ); ?></button></td>
					<?php else : ?>
					<td colspan="2"><em><?php \esc_html_e( 'This page isn\'t published, so there\'s no link for it yet.', 'brannen-lake-estates' ); ?></em></td>
					<?php endif; ?>
				</tr>
			<?php endforeach; ?>
			</tbody>
		</table>
		<?php endforeach; ?>

		<h2><?php \esc_html_e( 'Making your own', 'brannen-lake-estates' ); ?></h2>
		<ul class="ble-mlinks__rules">
			<li><?php \esc_html_e( 'All lowercase, and dashes instead of spaces (vendor-outreach, not Vendor Outreach).', 'brannen-lake-estates' ); ?></li>
			<li><?php \esc_html_e( 'Reuse the words above. Only add a new source for a truly new place, such as pinterest.', 'brannen-lake-estates' ); ?></li>
			<li><?php
				\printf(
					/* translators: %s: link to Google's Campaign URL Builder */
					\esc_html__( 'Google\'s %s builds a link for you: paste the page address, then fill in source, medium and campaign.', 'brannen-lake-estates' ),
					'<a href="https://ga-dev-tools.google/campaign-url-builder/" target="_blank" rel="noopener noreferrer">' . \esc_html__( 'Campaign URL Builder', 'brannen-lake-estates' ) . '</a>'
				);
			?></li>
			<li><?php \esc_html_e( 'Results: in Google Analytics go to Reports › Acquisition › Traffic acquisition, and set the table to "Session source / medium".', 'brannen-lake-estates' ); ?></li>
		</ul>
	</div>
	<style>
		.ble-mlinks { max-width: 72rem; }
		.ble-mlinks__intro { font-size: 14px; max-width: 48rem; }
		.ble-mlinks h2 { margin-top: 2em; }
		.ble-mlinks__table { margin-top: .5em; }
		.ble-mlinks__table td { vertical-align: middle; }
		.ble-mlinks__label { width: 16rem; }
		.ble-mlinks__btn { width: 6rem; text-align: right; }
		.ble-mlinks__url { width: 100%; font-family: Menlo, Consolas, monospace; font-size: 12px; background: #f6f7f7; }
		.ble-mlinks__copy.is-copied { background: #00a32a; border-color: #00a32a; color: #fff; }
		.ble-mlinks__rules { list-style: disc; padding-left: 1.5em; max-width: 48rem; }
		@media (max-width: 782px) { .ble-mlinks__label { width: auto; } .ble-mlinks__btn { width: auto; } }
	</style>
	<script>
	document.querySelectorAll('.ble-mlinks__copy').forEach(function (btn) {
		btn.addEventListener('click', function () {
			var url = btn.dataset.url, label = btn.textContent;
			var done = function () {
				btn.textContent = <?= \wp_json_encode( \__( 'Copied!', 'brannen-lake-estates' ) ); ?>;
				btn.classList.add('is-copied');
				setTimeout(function () { btn.textContent = label; btn.classList.remove('is-copied'); }, 1800);
			};
			if (navigator.clipboard && window.isSecureContext) {
				navigator.clipboard.writeText(url).then(done);
			} else {
				var input = btn.closest('tr').querySelector('.ble-mlinks__url');
				input.select(); document.execCommand('copy'); done();
			}
		});
	});
	</script>
	<?php
}
