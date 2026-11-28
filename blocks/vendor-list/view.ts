/**
 * Vendor List — view script.
 *
 * Counts clicks on each vendor's links (website, booking, socials, email,
 * phone) so the venue can show vendors how much traffic it sends them.
 * See inc/vendor-analytics.php for the endpoint and the Vendors → Analytics page.
 *
 * - navigator.sendBeacon survives the page unloading or a new tab opening.
 * - Nothing personal is sent: just the vendor ID and which link was used.
 * - Logged-in users (Tammy, Sam) are skipped so testing doesn't inflate counts.
 * - Also fires a GA4 "vendor_click" event when gtag is on the page.
 */

type Gtag = ( command: 'event', name: string, params: Record<string, unknown> ) => void

const loggedIn = document.body.classList.contains( 'logged-in' )

document.querySelectorAll<HTMLElement>( '[data-ble-vendor-clicks]' ).forEach( ( section ) => {
	const endpoint = section.dataset.bleVendorClicks
	if ( !endpoint ) return

	const record = ( event: MouseEvent ): void => {
		// Left click, or middle click (auxclick) to open in a new tab.
		if ( event.type === 'auxclick' && event.button !== 1 ) return

		const link = ( event.target as Element | null )?.closest<HTMLAnchorElement>( 'a[data-ble-link]' )
		const card = link?.closest<HTMLElement>( '[data-ble-vendor]' )
		if ( !link || !card ) return

		const vendor = card.dataset.bleVendor ?? ''
		const type = link.dataset.bleLink ?? ''

		const gtag = ( window as unknown as { gtag?: Gtag } ).gtag
		if ( typeof gtag === 'function' ) {
			gtag( 'event', 'vendor_click', {
				vendor_id: vendor,
				vendor_name: card.dataset.bleVendorName ?? '',
				link_type: type,
				link_url: link.href,
				transport_type: 'beacon',
			} )
		}

		if ( loggedIn ) return

		const body = new URLSearchParams( { vendor, type } )
		if ( !navigator.sendBeacon?.( endpoint, body ) ) {
			fetch( endpoint, { method: 'POST', body, keepalive: true, credentials: 'omit' } ).catch( () => {} )
		}
	}

	section.addEventListener( 'click', record )
	section.addEventListener( 'auxclick', record )
} )

export {}
