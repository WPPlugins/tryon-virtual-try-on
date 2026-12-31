import { useState } from '@wordpress/element';
import {
	Button,
	Card,
	CardBody,
	CardHeader,
	Notice,
	ExternalLink,
} from '@wordpress/components';
import { __, sprintf } from '@wordpress/i18n';
import { api, errorMessage } from '../api';
import { useApp } from '../context';
import PageHeader from '../components/PageHeader';
import UsageMeters from '../components/UsageMeters';
import ConnectForm from '../components/ConnectForm';

function Stat( { label, value, tone, href, hint } ) {
	const body = (
		<>
			<span className="tryon-virtual-stat__value">{ value }</span>
			<span className="tryon-virtual-stat__label">{ label }</span>
			{ hint && (
				<span className="tryon-virtual-stat__hint">{ hint }</span>
			) }
		</>
	);
	return href ? (
		<a className={ `tryon-virtual-stat is-${ tone }` } href={ href }>
			{ body }
		</a>
	) : (
		<div className={ `tryon-virtual-stat is-${ tone }` }>{ body }</div>
	);
}

/**
 * Overview: products by status, this month's usage, and where to go next.
 */
export default function Dashboard() {
	const { state, setState, urls, notify } = useApp();
	const [ refreshing, setRefreshing ] = useState( false );
	const { counts, usage } = state;

	const refresh = async () => {
		setRefreshing( true );
		try {
			setState( await api.refresh() );
		} catch ( e ) {
			notify( 'error', errorMessage( e ) );
		} finally {
			setRefreshing( false );
		}
	};

	// Disconnected after setup (Disconnect in Settings, or another site took the
	// key): the counts and usage are from the old connection, so show the way back.
	if ( ! state.connected ) {
		return (
			<>
				<PageHeader
					title={ __( 'TryOn Virtual', 'tryon-virtual-try-on' ) }
					subtitle={ __(
						'This store is not connected to TryOn, so the try-on button is not showing.',
						'tryon-virtual-try-on'
					) }
				/>
				<Card>
					<CardHeader>
						<h2>
							{ __(
								'Connect your TryOn account',
								'tryon-virtual-try-on'
							) }
						</h2>
					</CardHeader>
					<CardBody>
						<ConnectForm onConnected={ () => {} } />
					</CardBody>
				</Card>
			</>
		);
	}

	const planName = usage && usage.plan ? usage.plan.name : '';
	const swapExceeded = usage && usage.swap && usage.swap.is_exceeded;
	const swapNear =
		usage && usage.swap && usage.swap.is_near_limit && ! swapExceeded;

	return (
		<>
			<PageHeader
				title={ __( 'TryOn Virtual', 'tryon-virtual-try-on' ) }
				subtitle={
					state.shop.slug
						? sprintf(
								/* translators: 1: shop ID, 2: plan name. */
								__(
									'Connected as %1$s · %2$s plan',
									'tryon-virtual-try-on'
								),
								state.shop.slug,
								planName || '—'
						  )
						: ''
				}
				actions={
					<Button
						variant="secondary"
						onClick={ refresh }
						isBusy={ refreshing }
						disabled={ refreshing }
					>
						{ __( 'Refresh', 'tryon-virtual-try-on' ) }
					</Button>
				}
			/>

			{ swapExceeded && (
				<Notice status="error" isDismissible={ false }>
					{ __(
						'You have used all AI try-ons in your plan this month. Shoppers see the button but cannot create new try-ons.',
						'tryon-virtual-try-on'
					) }{ ' ' }
					<a href={ urls.plan }>
						{ __( 'See plans', 'tryon-virtual-try-on' ) }
					</a>
				</Notice>
			) }
			{ swapNear && (
				<Notice status="warning" isDismissible={ false }>
					{ __(
						'You are close to this month’s AI try-on limit.',
						'tryon-virtual-try-on'
					) }{ ' ' }
					<a href={ urls.plan }>
						{ __( 'See plans', 'tryon-virtual-try-on' ) }
					</a>
				</Notice>
			) }

			<div className="tryon-virtual-stats">
				<Stat
					label={ __( 'Live on your store', 'tryon-virtual-try-on' ) }
					value={ counts.live }
					tone="success"
					href={ urls.products }
				/>
				<Stat
					label={ __( 'Being prepared', 'tryon-virtual-try-on' ) }
					value={ counts.processing }
					tone="info"
					href={ urls.products }
				/>
				<Stat
					label={ __( 'Need attention', 'tryon-virtual-try-on' ) }
					value={ counts.attention }
					tone={ counts.attention ? 'warning' : 'neutral' }
					href={ urls.products }
					hint={
						counts.attention
							? __(
									'Missing image, category or an error',
									'tryon-virtual-try-on'
							  )
							: ''
					}
				/>
				<Stat
					label={ __(
						'AI try-ons this month',
						'tryon-virtual-try-on'
					) }
					value={ usage && usage.swap ? usage.swap.used : '—' }
					tone="neutral"
				/>
			</div>

			<div className="tryon-virtual-columns">
				<Card>
					<CardHeader>
						<h2 className="tryon-virtual-card-title">
							{ __( 'This month', 'tryon-virtual-try-on' ) }
						</h2>
						<a href={ urls.plan }>
							{ __( 'Plan details', 'tryon-virtual-try-on' ) }
						</a>
					</CardHeader>
					<CardBody>
						<UsageMeters usage={ usage } />
					</CardBody>
				</Card>

				<Card>
					<CardHeader>
						<h2 className="tryon-virtual-card-title">
							{ __( 'Next steps', 'tryon-virtual-try-on' ) }
						</h2>
					</CardHeader>
					<CardBody>
						<ul className="tryon-virtual-next">
							{ counts.enabled === 0 ? (
								<li>
									<a href={ urls.products }>
										{ __(
											'Switch try-on on for your first products',
											'tryon-virtual-try-on'
										) }
									</a>
								</li>
							) : (
								<li>
									<a href={ urls.products }>
										{ sprintf(
											/* translators: %d: number of products. */
											__(
												'Manage your %d try-on products',
												'tryon-virtual-try-on'
											),
											counts.enabled
										) }
									</a>
								</li>
							) }
							<li>
								<a href={ urls.settings }>
									{ __(
										'Style the try-on button',
										'tryon-virtual-try-on'
									) }
								</a>
							</li>
							<li>
								<ExternalLink href={ state.links.analytics }>
									{ __(
										'See try-on analytics in the TryOn panel',
										'tryon-virtual-try-on'
									) }
								</ExternalLink>
							</li>
							<li>
								<a href={ urls.help }>
									{ __(
										'Questions? Read the help',
										'tryon-virtual-try-on'
									) }
								</a>
							</li>
						</ul>
					</CardBody>
				</Card>
			</div>
		</>
	);
}
