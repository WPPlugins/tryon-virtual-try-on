import { __, sprintf } from '@wordpress/i18n';

function Meter( { label, section, hint } ) {
	if ( ! section ) {
		return null;
	}
	const unlimited = section.is_unlimited || section.limit === 0;
	const percent = unlimited ? 0 : Math.min( 100, Math.round( section.percent_used || 0 ) );
	let tone = 'ok';
	if ( section.is_exceeded ) {
		tone = 'critical';
	} else if ( section.is_near_limit ) {
		tone = 'warning';
	}
	return (
		<div className={ `tryon-virtual-meter is-${ tone }` }>
			<div className="tryon-virtual-meter__top">
				<span className="tryon-virtual-meter__label">{ label }</span>
				<span className="tryon-virtual-meter__value">
					{ unlimited
						? sprintf(
							/* translators: %d: amount used. */
							__( '%d used · unlimited', 'tryon-virtual-try-on' ),
							section.used
						)
						: sprintf(
							/* translators: 1: amount used, 2: limit. */
							__( '%1$d of %2$d', 'tryon-virtual-try-on' ),
							section.used,
							section.limit
						) }
				</span>
			</div>
			{ ! unlimited && (
				<div className="tryon-virtual-meter__track" role="progressbar" aria-valuenow={ percent } aria-valuemin={ 0 } aria-valuemax={ 100 } aria-label={ label }>
					<div className="tryon-virtual-meter__fill" style={ { width: `${ percent }%` } } />
				</div>
			) }
			{ hint && <p className="tryon-virtual-meter__hint">{ hint }</p> }
		</div>
	);
}

/**
 * This month's AI try-ons and products against the plan's limits.
 *
 * @param {Object} props
 * @param {Object} props.usage /v1/usage answer.
 */
export default function UsageMeters( { usage } ) {
	if ( ! usage ) {
		return <p className="tryon-virtual-muted">{ __( 'Usage is not available right now.', 'tryon-virtual-try-on' ) }</p>;
	}
	return (
		<div className="tryon-virtual-meters">
			<Meter
				label={ __( 'AI try-ons this month', 'tryon-virtual-try-on' ) }
				section={ usage.swap }
				hint={ usage.swap && usage.swap.is_exceeded ? __( 'Limit reached: shoppers cannot create new try-ons until next month or an upgrade.', 'tryon-virtual-try-on' ) : '' }
			/>
			<Meter label={ __( 'Try-on opens this month', 'tryon-virtual-try-on' ) } section={ usage.opens } />
		</div>
	);
}
