/**
 * TryOn Virtual admin app. PHP renders <div id="tryon-virtual-root" data-page="…"> on each TryOn
 * screen and prints window.tryonVirtual (page, state, urls) before this script.
 */
import { createRoot, useEffect } from '@wordpress/element';
import { Notice, SnackbarList } from '@wordpress/components';
import { __, sprintf } from '@wordpress/i18n';
import { AppProvider, useApp } from './context';
import { api } from './api';
import Setup from './pages/Setup';
import Dashboard from './pages/Dashboard';
import Products from './pages/Products';
import Settings from './pages/Settings';
import Plan from './pages/Plan';
import Help from './pages/Help';
import './style.scss';

const PAGES = {
	dashboard: Dashboard,
	products: Products,
	settings: Settings,
	plan: Plan,
	help: Help,
};

function Snackbar() {
	const { notice, notify } = useApp();
	useEffect( () => {
		// An error stays until the merchant dismisses it; only success and info notices go by themselves.
		if ( ! notice || notice.status === 'error' ) {
			return undefined;
		}
		const timer = setTimeout( () => notify( null ), 6000 );
		return () => clearTimeout( timer );
	}, [ notice, notify ] );
	if ( ! notice ) {
		return null;
	}
	if ( notice.status === 'error' ) {
		return (
			<div className="tryon-virtual-error-notice">
				<Notice status="error" onRemove={ () => notify( null ) }>
					{ notice.message }
				</Notice>
			</div>
		);
	}
	return (
		<div className="tryon-virtual-snackbar">
			<SnackbarList
				notices={ [
					{ id: String( notice.id ), content: notice.message },
				] }
				onRemove={ () => notify( null ) }
			/>
		</div>
	);
}

const CONNECT_PARAMS = [
	'tryon_connected',
	'tryon_connect_failed',
	'tryon_connect_cancelled',
];

/**
 * The plugin sends the merchant back here after the TryOn round trip with one result parameter.
 * Show it once, then drop the parameters from the address bar.
 */
function useConnectResult() {
	const { notify } = useApp();
	useEffect( () => {
		const params = new URLSearchParams( window.location.search );
		if ( ! CONNECT_PARAMS.some( ( name ) => params.has( name ) ) ) {
			return;
		}
		if ( params.get( 'tryon_connected' ) === '1' ) {
			notify(
				'success',
				__( 'Connected to TryOn.', 'tryon-virtual-try-on' )
			);
		} else if ( params.has( 'tryon_connect_failed' ) ) {
			notify(
				'error',
				sprintf(
					/* translators: %s: short error code, for example invalid_state. */
					__(
						'TryOn could not finish connecting this site (%s). Try again, or connect with an API key.',
						'tryon-virtual-try-on'
					),
					params.get( 'tryon_connect_failed' )
				)
			);
		} else if ( params.get( 'tryon_connect_cancelled' ) === '1' ) {
			notify(
				'info',
				__( 'Connection cancelled.', 'tryon-virtual-try-on' )
			);
		}
		CONNECT_PARAMS.forEach( ( name ) => params.delete( name ) );
		const query = params.toString();
		window.history.replaceState(
			null,
			'',
			window.location.pathname +
				( query ? '?' + query : '' ) +
				window.location.hash
		);
		// eslint-disable-next-line react-hooks/exhaustive-deps
	}, [] );
}

function App() {
	const { state, page } = useApp();
	useConnectResult();

	// Run any due background jobs on open: some hosts never run WP-Cron for an idle shop.
	useEffect( () => {
		if ( state.connected ) {
			api.process().catch( () => {} );
		}
		// eslint-disable-next-line react-hooks/exhaustive-deps
	}, [] );
	// Setup until it is finished (help stays reachable).
	const showSetup = ! state.onboarding.done && page !== 'help';
	const Page = showSetup ? Setup : PAGES[ page ] || Dashboard;
	return (
		<div className="tryon-virtual-app">
			{ state.keyRejected && page !== 'settings' && ! showSetup && (
				<Notice status="error" isDismissible={ false }>
					{ __(
						'TryOn no longer accepts your API key, so try-on is paused on your store.',
						'tryon-virtual-try-on'
					) }{ ' ' }
					<a href={ window.tryonVirtual.urls.settings }>
						{ __( 'Connect again', 'tryon-virtual-try-on' ) }
					</a>
				</Notice>
			) }
			<Page />
			<Snackbar />
		</div>
	);
}

const root = document.getElementById( 'tryon-virtual-root' );
if ( root && window.tryonVirtual ) {
	createRoot( root ).render(
		<AppProvider initial={ window.tryonVirtual }>
			<App />
		</AppProvider>
	);
}
