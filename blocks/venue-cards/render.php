<?php
/**
 * Venue Cards — render template.
 *
 * Responsive card grid showcasing each ceremony setting.
 * 1 col on mobile, 2 on tablet, up to 4 on desktop.
 * Each card: image, title, short description, optional link.
 *
 * @package WebOk\BrannenLakeEstates
 *
 * @var array $block ACF block metadata.
 */

namespace WebOk\BrannenLakeEstates;

$eyebrow = \get_field( 'eyebrow' );
$heading = \get_field( 'heading' );
$items   = \get_field( 'items' );

if ( ! $heading || empty( $items ) ) {
	return;
}
?>
<section class="ble-venue-cards px-6" aria-labelledby="ble-venue-cards-heading">
	<div class="max-w-6xl xl:max-w-7xl 2xl:max-w-[1400px] mx-auto">

		<?php /* ── Section header ──────────────────────────────────────────── */ ?>
		<div class="text-center mb-16" data-ble-reveal>

			<?php if ( $eyebrow ) : ?>
			<p class="ble-venue-cards__eyebrow font-sans text-xs tracking-[0.2em] uppercase text-sage mb-6">
				<?= \esc_html( $eyebrow ); ?>
			</p>
			<?php endif; ?>

			<h2
				id="ble-venue-cards-heading"
				class="ble-venue-cards__heading font-serif font-light italic text-charcoal leading-tight"
			>
				<?= \esc_html( $heading ); ?>
			</h2>

		</div>

		<?php /* ── Card grid ──────────────────────────────────────────────── */ ?>
		<div class="ble-venue-cards__grid">

			<?php foreach ( $items as $item ) :
				$image = $item['image'] ?? null;
				$title = $item['title'] ?? '';
				$desc  = $item['description'] ?? '';
				$link  = $item['link'] ?? null;
				$tag   = ! empty( $link['url'] ) ? 'a' : 'div';
				$img_alt = ! empty( $image['alt'] ) ? $image['alt'] : \esc_attr( $title );
				// Responsive sources: phones were downloading the full upload (up to 830 KB).
				$img_srcset = ! empty( $image['ID'] ) ? \wp_get_attachment_image_srcset( (int) $image['ID'], 'full' ) : '';
				// The frame is 3:4 and object-cover, so a landscape photo is shown
				// wider than the card: scale the slot widths by how much it overflows.
				$img_scale = 1;
				if ( ! empty( $image['width'] ) && ! empty( $image['height'] ) ) {
					$img_scale = \max( 1, ( 4 / 3 ) * (int) $image['width'] / (int) $image['height'] );
				}
				$img_sizes = \sprintf(
					'(min-width: 1536px) %1$dpx, (min-width: 1024px) %2$svw, (min-width: 640px) %3$svw, calc((100vw - 3rem) * %4$s)',
					(int) \ceil( 330 * $img_scale ),
					\round( 25 * $img_scale, 1 ),
					\round( 50 * $img_scale, 1 ),
					\round( $img_scale, 3 )
				);
			?>

			<<?= $tag; ?>
				class="ble-venue-cards__card"
				data-ble-reveal
				<?php if ( $tag === 'a' ) : ?>
					href="<?= \esc_url( $link['url'] ); ?>"
					<?php if ( ! empty( $link['target'] ) ) : ?>
						target="<?= \esc_attr( $link['target'] ); ?>"
						rel="noopener noreferrer"
					<?php endif; ?>
					aria-label="<?= \esc_attr( sprintf( 'Learn more about the %s venue at Brannen Lake Estates', $title ) ); ?>"
					title="<?= \esc_attr( sprintf( 'Learn more about the %s venue at Brannen Lake Estates', $title ) ); ?>"
				<?php endif; ?>
			>

				<?php if ( $image ) : ?>
				<div class="ble-venue-cards__image-wrap">
					<img
						src="<?= \esc_url( $image['url'] ); ?>"
						<?php if ( $img_srcset ) : ?>
						srcset="<?= \esc_attr( $img_srcset ); ?>"
						sizes="<?= \esc_attr( $img_sizes ); ?>"
						<?php endif; ?>
						alt="<?= \esc_attr( $img_alt ); ?>"
						class="ble-venue-cards__image"
						loading="lazy"
						decoding="async"
						<?php
						// WordPress turns a lazy image with a width attribute into
						// sizes="auto", which uses the card's width. That's too small for
						// a landscape photo cropped into the 3:4 frame, so leave width and
						// height off those (the frame's aspect-ratio already sizes the box).
						if ( $img_scale <= 1 ) : ?>
						width="<?= \esc_attr( $image['width'] ?? '' ); ?>"
						height="<?= \esc_attr( $image['height'] ?? '' ); ?>"
						<?php endif; ?>
					/>
				</div>
				<?php endif; ?>

				<h3 class="ble-venue-cards__title font-serif font-normal italic text-charcoal">
					<?= \esc_html( $title ); ?>
				</h3>

				<?php if ( $desc ) : ?>
				<p class="ble-venue-cards__desc font-sans font-light text-charcoal leading-relaxed">
					<?= \esc_html( $desc ); ?>
				</p>
				<?php endif; ?>

				<?php if ( $tag === 'a' ) : ?>
				<span class="ble-venue-cards__link-text font-sans text-sm text-sage">
					<?= \esc_html( $link['title'] ?: sprintf( 'Explore %s', $title ) ); ?>
				</span>
				<?php endif; ?>

			</<?= $tag; ?>>

			<?php endforeach; ?>

		</div>

	</div>
</section>
