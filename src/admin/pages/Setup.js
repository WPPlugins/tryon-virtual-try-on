import { useEffect, useState } from '@wordpress/element';
import { Button, Card, CardBody, Notice, ExternalLink } from '@wordpress/components';
import { __, sprintf } from '@wordpress/i18n';
import { api, errorMessage } from '../api';
import { useApp } from '../context';
import ConnectForm from '../components/ConnectForm';
import ProductTable from '../components/ProductTable';
import ButtonSettings from '../components/ButtonSettings';
import ButtonPreview from '../components/ButtonPreview';
import PageHeader from '../components/PageHeader';
import CategoryIcon from '../components/CategoryIcon';

const STEPS = [ 'connect', 'category', 'products', 'button', 'done' ];

function Stepper( { current } ) {
	const labels = {
		connect: __( 'Connect', 'tryon-virtual-try-on' ),
		category: __( 'What you sell', 'tryon-virtual-try-on' ),
		products: __( 'Products', 'tryon-virtual-try-on' ),
		button: __( 'Button', 'tryon-virtual-try-on' ),
		done: __( 'Done', 'tryon-virtual-try-on' ),
	};
	const index = STEPS.indexOf( current );
	return (
		<ol className="tryon-virtual-stepper">
			{ STEPS.map( ( step, i ) => (
				<li key={ step } className={ i < index ? 'is-done' : i === index ? 'is-current' : '' } aria-current={ i === index ? 'step' : undefined }>
					<span className="tryon-virtual-stepper__dot">{ i < index ? '✓' : i + 1 }</span>
					<span className="tryon-virtual-stepper__label">{ labels[ step ] }</span>
				</li>
			) ) }
		</ol>
	);
}

function CategoryStep( { onNext, onBack } ) {
	const { state, setState, notify } = useApp();
	const [ value, setValue ] = useState( state.settings.defaultCategory || '' );
	const [ busy, setBusy ] = useState( false );

	const save = async () => {
		setBusy( true );
		try {
			setState( await api.saveSettings( { defaultCategory: value } ) );
			onNext();
		} catch ( e ) {
			notify( 'error', errorMessage( e ) );
		} finally {
			setBusy( false );
		}
	};

	return (
		<>
			<h2>{ __( 'What do you sell?', 'tryon-virtual-try-on' ) }</h2>
			<p className="tryon-virtual-lead">
				{ __( 'TryOn uses a different AI model for each kind of product. Pick what most of your catalog is; you can change single products or whole store categories later.', 'tryon-virtual-try-on' ) }
			</p>
			<div className="tryon-virtual-choice-grid" role="radiogroup" aria-label={ __( 'Main product category', 'tryon-virtual-try-on' ) }>
				{ Object.entries( state.categories ).map( ( [ key, label ] ) => (
					<button
						type="button"
						key={ key }
						role="radio"
						aria-checked={ value === key }
						className={ `tryon-virtual-choice${ value === key ? ' is-selected' : '' }` }
						onClick={ () => setValue( key ) }
					>
						<span className="tryon-virtual-choice__icon" aria-hidden="true">
							<CategoryIcon category={ key } />
						</span>
						{ label }
					</button>
				) ) }
			</div>
			<div className="tryon-virtual-step-actions">
				<Button variant="tertiary" onClick={ onBack }>
					{ __( 'Back', 'tryon-virtual-try-on' ) }
				</Button>
				<Button variant="primary" onClick={ save } disabled={ ! value || busy } isBusy={ busy } __next40pxDefaultSize>
					{ __( 'Continue', 'tryon-virtual-try-on' ) }
				</Button>
			</div>
		</>
	);
}

function ProductsStep( { onNext, onBack } ) {
	const { state, reload, notify } = useApp();
	const [ busy, setBusy ] = useState( false );
	const [ allQueued, setAllQueued ] = useState( false );

	const enableAll = async () => {
		setBusy( true );
		try {
			await api.enableAll();
			setAllQueued( true );
			notify( 'success', __( 'Try-on is being switched on for all published products. This runs in the background.', 'tryon-virtual-try-on' ) );
			await reload();
		} catch ( e ) {
			notify( 'error', errorMessage( e ) );
		} finally {
			setBusy( false );
		}
	};

	return (
		<>
			<h2>{ __( 'Choose products for try-on', 'tryon-virtual-try-on' ) }</h2>
			<p className="tryon-virtual-lead">
				{ __( 'Switch try-on on for the products shoppers should try. Each one is sent to TryOn with its images and is ready in a minute or two.', 'tryon-virtual-try-on' ) }
			</p>
			<div className="tryon-virtual-inline-actions">
				<Button variant="secondary" onClick={ enableAll } isBusy={ busy } disabled={ busy || allQueued }>
					{ allQueued ? __( 'All products queued', 'tryon-virtual-try-on' ) : __( 'Switch on for all published products', 'tryon-virtual-try-on' ) }
				</Button>
				<span className="tryon-virtual-muted">{ __( 'or pick some below', 'tryon-virtual-try-on' ) }</span>
			</div>
			<ProductTable compact onChange={ reload } />
			<div className="tryon-virtual-step-actions">
				<Button variant="tertiary" onClick={ onBack }>
					{ __( 'Back', 'tryon-virtual-try-on' ) }
				</Button>
				<Button variant="primary" onClick={ onNext } disabled={ state.counts.enabled === 0 && ! allQueued } __next40pxDefaultSize>
					{ __( 'Continue', 'tryon-virtual-try-on' ) }
				</Button>
			</div>
		</>
	);
}

function ButtonStep( { onNext, onBack } ) {
	const { state, setState, urls, notify } = useApp();
	const [ button, setButton ] = useState( state.settings.button );
	const [ busy, setBusy ] = useState( false );

	const save = async () => {
		setBusy( true );
		try {
			setState( await api.saveSettings( { button } ) );
			onNext();
		} catch ( e ) {
			notify( 'error', errorMessage( e ) );
		} finally {
			setBusy( false );
		}
	};

	return (
		<>
			<h2>{ __( 'Your try-on button', 'tryon-virtual-try-on' ) }</h2>
			<Notice status="info" isDismissible={ false } className="tryon-virtual-theme-notice">
				{ state.theme.block ? (
					<>
						{ sprintf(
							/* translators: %s: theme name. */
							__( '%s is a block theme: the TryOn Button block is added under Add to cart on product pages. You can move it in the Site Editor.', 'tryon-virtual-try-on' ),
							state.theme.name
						) }{ ' ' }
						<ExternalLink href={ urls.siteEditor }>{ __( 'Open the product template', 'tryon-virtual-try-on' ) }</ExternalLink>
					</>
				) : (
					sprintf(
						/* translators: 1: theme name, 2: shortcode. */
						__( 'With %1$s, the button appears under Add to cart on product pages. If your page builder hides it, place the shortcode %2$s where you want it.', 'tryon-virtual-try-on' ),
						state.theme.name,
						state.shortcode
					)
				) }
			</Notice>
			<div className="tryon-virtual-two-col">
				<ButtonSettings value={ button } onChange={ setButton } />
				<ButtonPreview button={ button } />
			</div>
			<div className="tryon-virtual-step-actions">
				<Button variant="tertiary" onClick={ onBack }>
					{ __( 'Back', 'tryon-virtual-try-on' ) }
				</Button>
				<Button variant="primary" onClick={ save } isBusy={ busy } disabled={ busy } __next40pxDefaultSize>
					{ __( 'Save and finish', 'tryon-virtual-try-on' ) }
				</Button>
			</div>
		</>
	);
}

function DoneStep() {
	const { setState, urls, notify } = useApp();
	const [ sample, setSample ] = useState( null );
	const [ busy, setBusy ] = useState( false );

	useEffect( () => {
		api.sampleProduct().then( ( r ) => setSample( r.product ) ).catch( () => {} );
	}, [] );

	const finish = async () => {
		setBusy( true );
		try {
			setState( await api.setOnboarding( true ) );
			window.location.href = urls.dashboard;
		} catch ( e ) {
			notify( 'error', errorMessage( e ) );
			setBusy( false );
		}
	};

	return (
		<div className="tryon-virtual-done">
			<img className="tryon-virtual-done__mark" src={ window.tryonVirtual.urls.icon } alt="" width="64" height="64" />
			<h2>{ __( 'You’re all set', 'tryon-virtual-try-on' ) }</h2>
			<p className="tryon-virtual-lead">
				{ __( 'Your products are on their way to TryOn. The button appears on each product page as soon as that product is ready, usually within a couple of minutes.', 'tryon-virtual-try-on' ) }
			</p>
			<div className="tryon-virtual-inline-actions is-center">
				{ sample && (
					<Button variant="secondary" href={ sample.permalink } target="_blank" rel="noopener noreferrer">
						{ sample.tryonStatus === 'live'
							? __( 'Try it on your store', 'tryon-virtual-try-on' )
							: __( 'Open a product page', 'tryon-virtual-try-on' ) }
					</Button>
				) }
				<Button variant="primary" onClick={ finish } isBusy={ busy } __next40pxDefaultSize>
					{ __( 'Go to dashboard', 'tryon-virtual-try-on' ) }
				</Button>
			</div>
		</div>
	);
}

/**
 * First-run setup: connect, main category, products, button, done.
 */
export default function Setup() {
	const { state } = useApp();
	// Pick up where the merchant left off after a reload.
	const firstStep = () => {
		if ( ! state.connected ) {
			return 'connect';
		}
		if ( ! state.settings.defaultCategory ) {
			return 'category';
		}
		return state.counts.enabled > 0 ? 'button' : 'products';
	};
	const [ step, setStep ] = useState( firstStep );
	const go = ( delta ) => () => setStep( STEPS[ Math.max( 0, Math.min( STEPS.length - 1, STEPS.indexOf( step ) + delta ) ) ] );

	return (
		<div className="tryon-virtual-setup">
			<PageHeader
				title={ __( 'Set up TryOn Virtual', 'tryon-virtual-try-on' ) }
				subtitle={ __( 'AI virtual try-on on your product pages, in a few minutes.', 'tryon-virtual-try-on' ) }
			/>
			<Stepper current={ step } />
			<Card className="tryon-virtual-setup__card">
				<CardBody>
					{ step === 'connect' && (
						<>
							<h2>{ __( 'Connect your TryOn account', 'tryon-virtual-try-on' ) }</h2>
							<p className="tryon-virtual-lead">
								{ __( 'Shoppers upload a photo and see your product on themselves. TryOn creates the try-on image; your account holds your plan and usage.', 'tryon-virtual-try-on' ) }
							</p>
							<ConnectForm onConnected={ () => setStep( 'category' ) } />
						</>
					) }
					{ step === 'category' && <CategoryStep onNext={ go( 1 ) } onBack={ go( -1 ) } /> }
					{ step === 'products' && <ProductsStep onNext={ go( 1 ) } onBack={ go( -1 ) } /> }
					{ step === 'button' && <ButtonStep onNext={ go( 1 ) } onBack={ go( -1 ) } /> }
					{ step === 'done' && <DoneStep /> }
				</CardBody>
			</Card>
		</div>
	);
}
