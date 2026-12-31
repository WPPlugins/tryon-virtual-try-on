import { useState } from '@wordpress/element';
import { Button, Modal, CheckboxControl, Notice } from '@wordpress/components';
import { __ } from '@wordpress/i18n';
import { useEffect } from '@wordpress/element';
import { api, errorMessage } from '../api';
import { useApp } from '../context';
import PageHeader from '../components/PageHeader';
import ProductTable from '../components/ProductTable';

function EnableAllModal( { onClose } ) {
	const { notify, reload } = useApp();
	const [ categories, setCategories ] = useState( [] );
	const [ chosen, setChosen ] = useState( [] );
	const [ busy, setBusy ] = useState( false );

	useEffect( () => {
		api.categories().then( ( r ) => setCategories( r.categories ) ).catch( () => {} );
	}, [] );

	const submit = async () => {
		setBusy( true );
		try {
			await api.enableAll( chosen );
			notify( 'success', __( 'Try-on is being switched on in the background. Products appear here as they are sent.', 'tryon-virtual-try-on' ) );
			await reload();
			onClose( true );
		} catch ( e ) {
			notify( 'error', errorMessage( e ) );
			setBusy( false );
		}
	};

	return (
		<Modal title={ __( 'Switch try-on on for many products', 'tryon-virtual-try-on' ) } onRequestClose={ () => onClose( false ) } size="medium">
			<p>{ __( 'Choose store categories, or leave all unticked for every published product.', 'tryon-virtual-try-on' ) }</p>
			<div className="tryon-virtual-checklist">
				{ categories.map( ( c ) => (
					<CheckboxControl
						__nextHasNoMarginBottom
						key={ c.id }
						label={ `${ c.name } (${ c.count })` }
						checked={ chosen.includes( c.id ) }
						onChange={ ( on ) => setChosen( ( s ) => ( on ? [ ...s, c.id ] : s.filter( ( id ) => id !== c.id ) ) ) }
					/>
				) ) }
			</div>
			<div className="tryon-virtual-step-actions">
				<Button variant="tertiary" onClick={ () => onClose( false ) }>
					{ __( 'Cancel', 'tryon-virtual-try-on' ) }
				</Button>
				<Button variant="primary" onClick={ submit } isBusy={ busy } disabled={ busy }>
					{ chosen.length ? __( 'Switch on for these categories', 'tryon-virtual-try-on' ) : __( 'Switch on for all products', 'tryon-virtual-try-on' ) }
				</Button>
			</div>
		</Modal>
	);
}

/**
 * Products: switch try-on on or off, set categories, see each product's status.
 */
export default function Products() {
	const { state, urls } = useApp();
	const [ modal, setModal ] = useState( false );
	const [ tableKey, setTableKey ] = useState( 0 );

	return (
		<>
			<PageHeader
				title={ __( 'Products', 'tryon-virtual-try-on' ) }
				subtitle={ __( 'Products with try-on switched on get the button once TryOn has prepared them.', 'tryon-virtual-try-on' ) }
				actions={
					<Button variant="primary" onClick={ () => setModal( true ) } disabled={ ! state.connected }>
						{ __( 'Switch on for many', 'tryon-virtual-try-on' ) }
					</Button>
				}
			/>
			{ ! state.connected && (
				<Notice status="warning" isDismissible={ false }>
					{ __( 'Connect your TryOn account to switch try-on on.', 'tryon-virtual-try-on' ) } <a href={ urls.dashboard }>{ __( 'Connect', 'tryon-virtual-try-on' ) }</a>
				</Notice>
			) }
			{ ! state.settings.defaultCategory && state.connected && (
				<Notice status="warning" isDismissible={ false }>
					{ __( 'Set your main product category so products without their own category can be sent.', 'tryon-virtual-try-on' ) }{ ' ' }
					<a href={ urls.settings }>{ __( 'Settings', 'tryon-virtual-try-on' ) }</a>
				</Notice>
			) }
			<ProductTable key={ tableKey } />
			{ modal && (
				<EnableAllModal
					onClose={ ( changed ) => {
						setModal( false );
						if ( changed ) {
							setTableKey( ( k ) => k + 1 );
						}
					} }
				/>
			) }
		</>
	);
}
