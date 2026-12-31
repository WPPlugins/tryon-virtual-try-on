import { __ } from '@wordpress/i18n';

const SIZES = {
	small: { padding: '8px 16px', minHeight: 36, fontSize: 14 },
	medium: { padding: '12px 24px', minHeight: 44, fontSize: 16 },
	large: { padding: '16px 32px', minHeight: 52, fontSize: 18 },
};

/**
 * The storefront button as it will look, on a mock product summary.
 *
 * @param {Object} props
 * @param {Object} props.button Button settings.
 */
export default function ButtonPreview( { button } ) {
	const size = SIZES[ button.size ] || SIZES.medium;
	const justify = { left: 'flex-start', center: 'center', right: 'flex-end' }[ button.align ] || 'flex-start';
	return (
		<div className="tryon-virtual-preview" aria-label={ __( 'Button preview', 'tryon-virtual-try-on' ) }>
			<div className="tryon-virtual-preview__product">
				<div className="tryon-virtual-preview__image" aria-hidden="true" />
				<div className="tryon-virtual-preview__summary">
					<div className="tryon-virtual-preview__line is-title" />
					<div className="tryon-virtual-preview__line is-price" />
					<div className="tryon-virtual-preview__cart" aria-hidden="true">
						{ __( 'Add to cart', 'tryon-virtual-try-on' ) }
					</div>
					<div style={ { display: 'flex', justifyContent: justify, marginTop: 12 } }>
						<span
							className="tryon-virtual-preview__button"
							style={ {
								...size,
								width: button.full_width ? '100%' : 'auto',
								background: button.background,
								color: button.text_color,
								border: `1px solid ${ button.border_color }`,
								borderRadius: Number( button.border_radius ),
							} }
						>
							{ button.show_icon && (
								<svg aria-hidden="true" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="1.8" strokeLinecap="round" strokeLinejoin="round">
									<path d="M12 3l1.8 3.7L18 8l-3.2 2.9.8 4.1L12 13l-3.6 2 .8-4.1L6 8l4.2-1.3z" />
									<path d="M5 19h14" />
								</svg>
							) }
							{ button.label || __( 'Try it on', 'tryon-virtual-try-on' ) }
						</span>
					</div>
				</div>
			</div>
		</div>
	);
}
