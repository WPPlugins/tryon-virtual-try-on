import { useState } from '@wordpress/element';
import {
	Button,
	TextControl,
	Notice,
	ExternalLink,
} from '@wordpress/components';
import { __ } from '@wordpress/i18n';
import { api, errorMessage } from '../api';
import { useApp } from '../context';

/**
 * Create an account or connect an existing one with an API key and the shop ID.
 *
 * @param {Object}   props
 * @param {Function} props.onConnected Called with the new state once connected.
 */
export default function ConnectForm( { onConnected } ) {
	const { state, setState } = useApp();
	const [ apiKey, setApiKey ] = useState( '' );
	const [ shopSlug, setShopSlug ] = useState( '' );
	const [ busy, setBusy ] = useState( false );
	const [ error, setError ] = useState( '' );
	const [ starting, setStarting ] = useState( false );
	const [ useKey, setUseKey ] = useState( false );

	const start = async () => {
		setStarting( true );
		setError( '' );
		try {
			const { url } = await api.connectStart();
			window.location.assign( url );
		} catch ( e ) {
			setError( errorMessage( e ) );
			setStarting( false );
		}
	};

	const submit = async ( event ) => {
		event.preventDefault();
		setBusy( true );
		setError( '' );
		try {
			const next = await api.connect( apiKey.trim(), shopSlug.trim() );
			setState( next );
			if ( onConnected ) {
				onConnected( next );
			}
		} catch ( e ) {
			setError( errorMessage( e ) );
		} finally {
			setBusy( false );
		}
	};

	return (
		<div className="tryon-virtual-connect">
			<div className="tryon-virtual-connect__new">
				<h3>{ __( 'Connect with TryOn', 'tryon-virtual-try-on' ) }</h3>
				<p>
					{ __(
						'Sign up or log in at TryOn, then confirm. The free plan includes AI try-ons every month, no card needed.',
						'tryon-virtual-try-on'
					) }
				</p>
				{ error && ! useKey && (
					<Notice status="error" isDismissible={ false }>
						{ error }
					</Notice>
				) }
				<Button
					variant="primary"
					onClick={ start }
					isBusy={ starting }
					disabled={ starting }
					__next40pxDefaultSize
				>
					{ starting
						? __( 'Opening TryOn…', 'tryon-virtual-try-on' )
						: __( 'Connect with TryOn', 'tryon-virtual-try-on' ) }
				</Button>
				<p>
					<Button
						variant="link"
						onClick={ () => setUseKey( ! useKey ) }
						aria-expanded={ useKey }
					>
						{ __(
							'Use an API key instead',
							'tryon-virtual-try-on'
						) }
					</Button>
				</p>
			</div>

			{ useKey && (
				<form
					className="tryon-virtual-connect__form"
					onSubmit={ submit }
				>
					<h3>
						{ __(
							'Connect with an API key',
							'tryon-virtual-try-on'
						) }
					</h3>
					<ol className="tryon-virtual-steps-list">
						<li>
							{ __(
								'In your TryOn panel, open Settings → API Keys, create a key and copy it.',
								'tryon-virtual-try-on'
							) }
						</li>
						<li>
							{ __(
								'In Install, copy your shop ID (the value after shop_slug=).',
								'tryon-virtual-try-on'
							) }
						</li>
						<li>
							{ __( 'Paste both here.', 'tryon-virtual-try-on' ) }
						</li>
					</ol>
					{ error && (
						<Notice status="error" isDismissible={ false }>
							{ error }
						</Notice>
					) }
					<TextControl
						__nextHasNoMarginBottom
						__next40pxDefaultSize
						label={ __( 'API key', 'tryon-virtual-try-on' ) }
						help={
							<>
								{ __(
									'Starts with tryon_sk_.',
									'tryon-virtual-try-on'
								) }{ ' ' }
								<ExternalLink href={ state.links.apiKeys }>
									{ __(
										'Create a key',
										'tryon-virtual-try-on'
									) }
								</ExternalLink>
							</>
						}
						value={ apiKey }
						onChange={ setApiKey }
						type="password"
						autoComplete="off"
						spellCheck={ false }
					/>
					<TextControl
						__nextHasNoMarginBottom
						__next40pxDefaultSize
						label={ __( 'Shop ID', 'tryon-virtual-try-on' ) }
						help={
							<>
								{ __(
									'You can also paste the whole install snippet.',
									'tryon-virtual-try-on'
								) }{ ' ' }
								<ExternalLink href={ state.links.install }>
									{ __(
										'Find your shop ID',
										'tryon-virtual-try-on'
									) }
								</ExternalLink>
							</>
						}
						value={ shopSlug }
						onChange={ setShopSlug }
						autoComplete="off"
						spellCheck={ false }
					/>
					<Button
						variant="primary"
						type="submit"
						isBusy={ busy }
						disabled={ busy || ! apiKey || ! shopSlug }
						__next40pxDefaultSize
					>
						{ busy
							? __( 'Connecting…', 'tryon-virtual-try-on' )
							: __( 'Connect', 'tryon-virtual-try-on' ) }
					</Button>
					<p className="tryon-virtual-fineprint">
						{ __(
							'Disconnecting never revokes a pasted key. A one-click connection is revoked when you disconnect it on the site that made it.',
							'tryon-virtual-try-on'
						) }
					</p>
					<p className="tryon-virtual-fineprint">
						{ __(
							'Connecting sends your product titles and images to TryOn Virtual when you switch try-on on for a product.',
							'tryon-virtual-try-on'
						) }{ ' ' }
						<ExternalLink href={ state.links.terms }>
							{ __( 'Terms', 'tryon-virtual-try-on' ) }
						</ExternalLink>
						{ ' · ' }
						<ExternalLink href={ state.links.privacy }>
							{ __( 'Privacy', 'tryon-virtual-try-on' ) }
						</ExternalLink>
					</p>
				</form>
			) }
		</div>
	);
}
