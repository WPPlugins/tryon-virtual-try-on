import { TextControl, SelectControl, ToggleControl, RangeControl, BaseControl, ColorIndicator, Dropdown, ColorPicker, Button } from '@wordpress/components';
import { __ } from '@wordpress/i18n';

function ColorField( { label, value, onChange } ) {
	return (
		<BaseControl __nextHasNoMarginBottom label={ label } className="tryon-virtual-color-field">
			<Dropdown
				popoverProps={ { placement: 'bottom-start' } }
				renderToggle={ ( { isOpen, onToggle } ) => (
					<Button variant="secondary" onClick={ onToggle } aria-expanded={ isOpen } className="tryon-virtual-color-toggle">
						<ColorIndicator colorValue={ value } />
						<span>{ value }</span>
					</Button>
				) }
				renderContent={ () => <ColorPicker color={ value } onChange={ onChange } enableAlpha={ false } /> }
			/>
		</BaseControl>
	);
}

/**
 * The fields of the storefront button. Structured only: no custom CSS.
 *
 * @param {Object}   props
 * @param {Object}   props.value    Button settings.
 * @param {Function} props.onChange Called with the whole new settings object.
 */
export default function ButtonSettings( { value, onChange } ) {
	const set = ( key ) => ( v ) => onChange( { ...value, [ key ]: v } );
	return (
		<div className="tryon-virtual-button-settings">
			<TextControl
				__nextHasNoMarginBottom
				__next40pxDefaultSize
				label={ __( 'Button text', 'tryon-virtual-try-on' ) }
				placeholder={ __( 'Try it on', 'tryon-virtual-try-on' ) }
				help={ __( 'Leave empty to use “Try it on” in your store’s language.', 'tryon-virtual-try-on' ) }
				value={ value.label }
				maxLength={ 40 }
				onChange={ set( 'label' ) }
			/>
			<div className="tryon-virtual-grid-3">
				<ColorField label={ __( 'Background', 'tryon-virtual-try-on' ) } value={ value.background } onChange={ set( 'background' ) } />
				<ColorField label={ __( 'Text', 'tryon-virtual-try-on' ) } value={ value.text_color } onChange={ set( 'text_color' ) } />
				<ColorField label={ __( 'Border', 'tryon-virtual-try-on' ) } value={ value.border_color } onChange={ set( 'border_color' ) } />
			</div>
			<RangeControl
				__nextHasNoMarginBottom
				__next40pxDefaultSize
				label={ __( 'Corner radius', 'tryon-virtual-try-on' ) }
				value={ Number( value.border_radius ) }
				onChange={ set( 'border_radius' ) }
				min={ 0 }
				max={ 40 }
			/>
			<div className="tryon-virtual-grid-2">
				<SelectControl
					__nextHasNoMarginBottom
					__next40pxDefaultSize
					label={ __( 'Size', 'tryon-virtual-try-on' ) }
					value={ value.size }
					options={ [
						{ value: 'small', label: __( 'Small', 'tryon-virtual-try-on' ) },
						{ value: 'medium', label: __( 'Medium', 'tryon-virtual-try-on' ) },
						{ value: 'large', label: __( 'Large', 'tryon-virtual-try-on' ) },
					] }
					onChange={ set( 'size' ) }
				/>
				<SelectControl
					__nextHasNoMarginBottom
					__next40pxDefaultSize
					label={ __( 'Alignment', 'tryon-virtual-try-on' ) }
					value={ value.align }
					disabled={ value.full_width }
					options={ [
						{ value: 'left', label: __( 'Left', 'tryon-virtual-try-on' ) },
						{ value: 'center', label: __( 'Center', 'tryon-virtual-try-on' ) },
						{ value: 'right', label: __( 'Right', 'tryon-virtual-try-on' ) },
					] }
					onChange={ set( 'align' ) }
				/>
			</div>
			<ToggleControl __nextHasNoMarginBottom label={ __( 'Full width', 'tryon-virtual-try-on' ) } checked={ !! value.full_width } onChange={ set( 'full_width' ) } />
			<ToggleControl __nextHasNoMarginBottom label={ __( 'Show icon', 'tryon-virtual-try-on' ) } checked={ !! value.show_icon } onChange={ set( 'show_icon' ) } />
		</div>
	);
}
