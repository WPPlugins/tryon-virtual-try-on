/**
 * TryOn Button block: drawn by PHP on the storefront (TryOn_Virtual_Storefront::render_block),
 * a preview in the editor.
 */
import { registerBlockType } from '@wordpress/blocks';
import { useBlockProps } from '@wordpress/block-editor';
import { __ } from '@wordpress/i18n';
import metadata from './block.json';

function Edit() {
	const blockProps = useBlockProps( { className: 'tryon-virtual-block-preview' } );
	return (
		<div { ...blockProps }>
			<button
				type="button"
				disabled
				style={ {
					width: '100%',
					padding: '12px 24px',
					background: '#111',
					color: '#fff',
					border: '1px solid #111',
					borderRadius: 4,
					fontWeight: 600,
				} }
			>
				{ __( 'Try it on', 'tryon-virtual-try-on' ) }
			</button>
			<p style={ { fontSize: 12, opacity: 0.7, margin: '6px 0 0' } }>
				{ __(
					'Shown only on products with try-on switched on and ready. Style it in TryOn → Settings.',
					'tryon-virtual-try-on'
				) }
			</p>
		</div>
	);
}

registerBlockType( metadata.name, {
	edit: Edit,
	save: () => null,
} );
