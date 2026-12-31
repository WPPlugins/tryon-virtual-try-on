import { SelectControl } from '@wordpress/components';
import { __ } from '@wordpress/i18n';
import { useApp } from '../context';

/**
 * A TryOn category picker.
 *
 * @param {Object}   props
 * @param {string}   props.value       Selected category ('' for none).
 * @param {Function} props.onChange    Called with the new value.
 * @param {string}   props.emptyLabel  Label of the empty choice; no empty choice when omitted.
 * @param {string}   props.label       Field label.
 * @param {boolean}  props.hideLabel   Visually hide the label.
 */
export default function CategorySelect( { value, onChange, emptyLabel, label, hideLabel, ...rest } ) {
	const { state } = useApp();
	const options = Object.entries( state.categories ).map( ( [ key, name ] ) => ( { value: key, label: name } ) );
	if ( emptyLabel !== undefined ) {
		options.unshift( { value: '', label: emptyLabel } );
	}
	return (
		<SelectControl
			__nextHasNoMarginBottom
			__next40pxDefaultSize
			label={ label || __( 'TryOn category', 'tryon-virtual-try-on' ) }
			hideLabelFromVision={ hideLabel }
			value={ value || '' }
			options={ options }
			onChange={ onChange }
			{ ...rest }
		/>
	);
}
