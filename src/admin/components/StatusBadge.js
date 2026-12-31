import { __ } from '@wordpress/i18n';

const LABELS = {
	off: () => __( 'Off', 'tryon-virtual-try-on' ),
	queued: () => __( 'Sending…', 'tryon-virtual-try-on' ),
	processing: () => __( 'Preparing', 'tryon-virtual-try-on' ),
	live: () => __( 'Live', 'tryon-virtual-try-on' ),
	needs_images: () => __( 'Needs an image', 'tryon-virtual-try-on' ),
	needs_category: () => __( 'Needs a category', 'tryon-virtual-try-on' ),
	paused: () => __( 'Off in TryOn', 'tryon-virtual-try-on' ),
	error: () => __( 'Error', 'tryon-virtual-try-on' ),
};

const TONES = {
	off: 'neutral',
	queued: 'info',
	processing: 'info',
	live: 'success',
	needs_images: 'warning',
	needs_category: 'warning',
	paused: 'warning',
	error: 'critical',
};

/**
 * Where a product stands, as a small coloured badge.
 *
 * @param {Object} props
 * @param {string} props.status One of the statuses TryOn_Virtual_Product_Sync::status() returns.
 */
export default function StatusBadge( { status } ) {
	const label = LABELS[ status ] ? LABELS[ status ]() : status;
	return (
		<span className={ `tryon-virtual-badge is-${ TONES[ status ] || 'neutral' }` }>
			{ ( status === 'queued' || status === 'processing' ) && <span className="tryon-virtual-badge__pulse" aria-hidden="true" /> }
			{ label }
		</span>
	);
}
