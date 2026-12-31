import { Button, Card, CardBody, CardHeader, ExternalLink } from '@wordpress/components';
import { __, sprintf } from '@wordpress/i18n';
import { useApp } from '../context';
import PageHeader from '../components/PageHeader';
import UsageMeters from '../components/UsageMeters';

/**
 * Plan: what the account is on and how much of it is used. Billing itself is in the TryOn panel.
 */
export default function Plan() {
	const { state } = useApp();
	const { usage } = state;
	const plan = usage && usage.plan ? usage.plan : null;

	return (
		<>
			<PageHeader title={ __( 'Plan', 'tryon-virtual-try-on' ) } subtitle={ __( 'Your TryOn plan and this month’s usage.', 'tryon-virtual-try-on' ) } />
			<div className="tryon-virtual-columns">
				<Card>
					<CardHeader>
						<h2 className="tryon-virtual-card-title">
							{ plan
								? sprintf(
									/* translators: %s: plan name. */
									__( '%s plan', 'tryon-virtual-try-on' ),
									plan.name
								)
								: __( 'Plan', 'tryon-virtual-try-on' ) }
						</h2>
						{ usage && <span className="tryon-virtual-muted">{ usage.month }</span> }
					</CardHeader>
					<CardBody>
						{ state.connected ? <UsageMeters usage={ usage } /> : <p>{ __( 'Connect your account to see your plan.', 'tryon-virtual-try-on' ) }</p> }
					</CardBody>
				</Card>
				<Card>
					<CardHeader>
						<h2 className="tryon-virtual-card-title">{ __( 'Change plan', 'tryon-virtual-try-on' ) }</h2>
					</CardHeader>
					<CardBody>
						<p>
							{ __( 'Plans differ in how many try-on opens and AI try-ons you get each month. Plans, invoices and payment details are managed in your TryOn account.', 'tryon-virtual-try-on' ) }
						</p>
						<Button variant="primary" href={ state.links.billing } target="_blank" rel="noopener noreferrer">
							{ plan && plan.type === 'free' ? __( 'See paid plans', 'tryon-virtual-try-on' ) : __( 'Manage plan and billing', 'tryon-virtual-try-on' ) }
						</Button>
						<p className="tryon-virtual-fineprint">
							<ExternalLink href="https://tryonvirtual.com/pricing">{ __( 'Compare plans', 'tryon-virtual-try-on' ) }</ExternalLink>
						</p>
					</CardBody>
				</Card>
			</div>
		</>
	);
}
