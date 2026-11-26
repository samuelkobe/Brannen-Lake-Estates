/**
 * Admin bar offset (logged-in users only).
 *
 * On screens 600px and narrower, WordPress lets the admin bar scroll away
 * with the page, but the fixed header kept its 46px gap, leaving a strip of
 * page showing above it. This tracks how much of the admin bar is still on
 * screen and exposes it as --ble-admin-offset for the header's `top`.
 */

export function initAdminBarOffset(): void {
	if ( ! document.body.classList.contains( 'admin-bar' ) ) return
	const bar = document.getElementById( 'wpadminbar' )
	if ( ! bar ) return

	const root = document.documentElement
	let ticking = false

	const update = (): void => {
		ticking = false
		const visible = Math.max( 0, Math.round( bar.getBoundingClientRect().bottom ) )
		root.style.setProperty( '--ble-admin-offset', `${ visible }px` )
	}

	const request = (): void => {
		if ( ticking ) return
		ticking = true
		requestAnimationFrame( update )
	}

	update()
	window.addEventListener( 'scroll', request, { passive: true } )
	window.addEventListener( 'resize', request )
}
