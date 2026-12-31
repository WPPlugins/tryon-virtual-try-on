import { useEffect, useState } from '@wordpress/element';
import {
	Button,
	Card,
	CardBody,
	CardHeader,
	Notice,
	ExternalLink,
	__experimentalConfirmDialog as ConfirmDialog,
} from '@wordpress/components';
import { __, sprintf } from '@wordpress/i18n';
import { api, errorMessage } from '../api';
import { useApp } from '../context';
import PageHeader from '../components/PageHeader';
import CategorySelect from '../components/CategorySelect';
import ButtonSettings from '../components/ButtonSettings';
import ButtonPreview from '../components/ButtonPreview';
import ConnectForm from '../components/ConnectForm';

function ConnectionCard() {
	const { state, setState, notify } = useApp();
	const [ confirming, setConfirming ] = useState( false );
	const [ reconnecting, setReconnecting ] = useState( false );

	const disconnect = async () => {
		setConfirming( false );
		try {
			setState( await api.disconnect() );
			notify(
				'success',
				__(
					'Disconnected. The try-on button no longer shows on your store.',
					'tryon-virtual-try-on'
				)
			);
		} catch ( e ) {
			notify( 'error', errorMessage( e ) );
		}
	};

	return (
		<Card>
			<CardHeader>
				<h2 className="tryon-virtual-card-title">
					{ __( 'Account', 'tryon-virtual-try-on' ) }
				</h2>
			</CardHeader>
			<CardBody>
				{ state.connected && ! reconnecting ? (
					<>
						{ state.keyRejected && (
							<Notice status="error" isDismissible={ false }>
								{ __(
									'TryOn no longer accepts this API key. Click Connect with TryOn to connect again.',
									'tryon-virtual-try-on'
								) }
							</Notice>
						) }
						{ state.shop.copiedFrom && (
							<Notice status="warning" isDismissible={ false }>
								{ sprintf(
									/* translators: %s: address of the site the API key was created on. */
									__(
										'This looks like a copy of %s; disconnecting here will not revoke the live store’s key.',
										'tryon-virtual-try-on'
									),
									state.shop.copiedFrom
								) }
							</Notice>
						) }
						<dl className="tryon-virtual-dl">
							<dt>{ __( 'Shop ID', 'tryon-virtual-try-on' ) }</dt>
							<dd>
								<code>{ state.shop.slug }</code>
							</dd>
							<dt>{ __( 'API key', 'tryon-virtual-try-on' ) }</dt>
							<dd>
								<code>{ state.shop.keyHint }</code>
							</dd>
							{ state.environment !== 'production' && (
								<>
									<dt>
										{ __(
											'Environment',
											'tryon-virtual-try-on'
										) }
									</dt>
									<dd>{ state.environment }</dd>
								</>
							) }
						</dl>
						<div className="tryon-virtual-inline-actions">
							<Button
								variant="secondary"
								onClick={ () => setReconnecting( true ) }
							>
								{ __( 'Change key', 'tryon-virtual-try-on' ) }
							</Button>
							<Button
								variant="tertiary"
								isDestructive
								onClick={ () => setConfirming( true ) }
							>
								{ __( 'Disconnect', 'tryon-virtual-try-on' ) }
							</Button>
							<ExternalLink href={ state.links.products }>
								{ __(
									'Open the TryOn panel',
									'tryon-virtual-try-on'
								) }
							</ExternalLink>
						</div>
					</>
				) : (
					<ConnectForm
						onConnected={ () => setReconnecting( false ) }
					/>
				) }
				<ConfirmDialog
					isOpen={ confirming }
					onConfirm={ disconnect }
					onCancel={ () => setConfirming( false ) }
					confirmButtonText={ __(
						'Disconnect',
						'tryon-virtual-try-on'
					) }
				>
					{ __(
						'Disconnect this store from TryOn? The try-on button disappears from your store. Your products and settings stay, so you can connect again later.',
						'tryon-virtual-try-on'
					) }
				</ConfirmDialog>
			</CardBody>
		</Card>
	);
}

function CategoriesCard() {
	const { state, setState, notify } = useApp();
	const [ defaultCategory, setDefaultCategory ] = useState(
		state.settings.defaultCategory
	);
	const [ map, setMap ] = useState( { ...state.settings.categoryMap } );
	const [ wooCategories, setWooCategories ] = useState( [] );
	const [ busy, setBusy ] = useState( false );

	useEffect( () => {
		api.categories()
			.then( ( r ) => setWooCategories( r.categories ) )
			.catch( () => {} );
	}, [] );

	const save = async () => {
		setBusy( true );
		try {
			const clean = Object.fromEntries(
				Object.entries( map ).filter( ( [ , v ] ) => v )
			);
			setState(
				await api.saveSettings( {
					defaultCategory,
					categoryMap: clean,
				} )
			);
			notify(
				'success',
				__(
					'Categories saved. Products affected are sent again.',
					'tryon-virtual-try-on'
				)
			);
		} catch ( e ) {
			notify( 'error', errorMessage( e ) );
		} finally {
			setBusy( false );
		}
	};

	return (
		<Card>
			<CardHeader>
				<h2 className="tryon-virtual-card-title">
					{ __( 'Product categories', 'tryon-virtual-try-on' ) }
				</h2>
			</CardHeader>
			<CardBody>
				<p className="tryon-virtual-muted">
					{ __(
						'TryOn picks its AI model by category. A product uses its own category if you set one on the Products screen, else the first matching store category below, else the main category.',
						'tryon-virtual-try-on'
					) }
				</p>
				<CategorySelect
					label={ __( 'Main category', 'tryon-virtual-try-on' ) }
					value={ defaultCategory }
					emptyLabel={ __( 'Choose…', 'tryon-virtual-try-on' ) }
					onChange={ setDefaultCategory }
				/>
				{ wooCategories.length > 0 && (
					<table className="widefat striped tryon-virtual-map">
						<thead>
							<tr>
								<th scope="col">
									{ __(
										'Store category',
										'tryon-virtual-try-on'
									) }
								</th>
								<th scope="col">
									{ __(
										'TryOn category',
										'tryon-virtual-try-on'
									) }
								</th>
							</tr>
						</thead>
						<tbody>
							{ wooCategories.map( ( c ) => (
								<tr key={ c.id }>
									<td>
										{ c.name }{ ' ' }
										<span className="tryon-virtual-muted">
											({ c.count })
										</span>
									</td>
									<td>
										<CategorySelect
											label={ sprintf(
												/* translators: %s: store category name. */
												__(
													'TryOn category for %s',
													'tryon-virtual-try-on'
												),
												c.name
											) }
											hideLabel
											value={ map[ c.id ] || '' }
											emptyLabel={ __(
												'Use main category',
												'tryon-virtual-try-on'
											) }
											onChange={ ( v ) =>
												setMap( ( m ) => ( {
													...m,
													[ c.id ]: v,
												} ) )
											}
										/>
									</td>
								</tr>
							) ) }
						</tbody>
					</table>
				) }
				<div className="tryon-virtual-card-actions">
					<Button
						variant="primary"
						onClick={ save }
						isBusy={ busy }
						disabled={ busy }
					>
						{ __( 'Save categories', 'tryon-virtual-try-on' ) }
					</Button>
				</div>
			</CardBody>
		</Card>
	);
}

function ButtonCard() {
	const { state, setState, notify, urls } = useApp();
	const [ button, setButton ] = useState( state.settings.button );
	const [ busy, setBusy ] = useState( false );

	const save = async () => {
		setBusy( true );
		try {
			setState( await api.saveSettings( { button } ) );
			notify( 'success', __( 'Button saved.', 'tryon-virtual-try-on' ) );
		} catch ( e ) {
			notify( 'error', errorMessage( e ) );
		} finally {
			setBusy( false );
		}
	};

	return (
		<Card>
			<CardHeader>
				<h2 className="tryon-virtual-card-title">
					{ __( 'Try-on button', 'tryon-virtual-try-on' ) }
				</h2>
			</CardHeader>
			<CardBody>
				<div className="tryon-virtual-two-col">
					<ButtonSettings value={ button } onChange={ setButton } />
					<ButtonPreview button={ button } />
				</div>
				<h3>{ __( 'Placement', 'tryon-virtual-try-on' ) }</h3>
				{ state.theme.block ? (
					<p>
						{ __(
							'Your theme uses blocks: the TryOn Button block sits under Add to cart in the product template. Move or remove it in the Site Editor.',
							'tryon-virtual-try-on'
						) }{ ' ' }
						<ExternalLink href={ urls.siteEditor }>
							{ __(
								'Open the product template',
								'tryon-virtual-try-on'
							) }
						</ExternalLink>
					</p>
				) : (
					<p>
						{ __(
							'The button appears under Add to cart on product pages.',
							'tryon-virtual-try-on'
						) }
					</p>
				) }
				<p className="tryon-virtual-muted">
					{ __(
						'Using a page builder or a custom product template? Place this shortcode where the button should go:',
						'tryon-virtual-try-on'
					) }{ ' ' }
					<code>{ state.shortcode }</code>
				</p>
				<div className="tryon-virtual-card-actions">
					<Button
						variant="primary"
						onClick={ save }
						isBusy={ busy }
						disabled={ busy }
					>
						{ __( 'Save button', 'tryon-virtual-try-on' ) }
					</Button>
				</div>
			</CardBody>
		</Card>
	);
}

/**
 * Settings: account, categories, button.
 */
export default function Settings() {
	const { state, setState, notify } = useApp();

	const restartSetup = async () => {
		try {
			setState( await api.setOnboarding( false ) );
			window.location.reload();
		} catch ( e ) {
			notify( 'error', errorMessage( e ) );
		}
	};

	return (
		<>
			<PageHeader
				title={ __( 'Settings', 'tryon-virtual-try-on' ) }
				actions={
					state.onboarding.done && (
						<Button variant="tertiary" onClick={ restartSetup }>
							{ __( 'Run setup again', 'tryon-virtual-try-on' ) }
						</Button>
					)
				}
			/>
			<div className="tryon-virtual-stack">
				<ConnectionCard />
				<CategoriesCard />
				<ButtonCard />
			</div>
		</>
	);
}
