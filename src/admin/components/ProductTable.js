import { useCallback, useEffect, useRef, useState } from '@wordpress/element';
import { Button, FormToggle, SearchControl, SelectControl, Spinner, Notice, Tooltip } from '@wordpress/components';
import { __, _n, sprintf } from '@wordpress/i18n';
import { api, errorMessage } from '../api';
import { useApp } from '../context';
import StatusBadge from './StatusBadge';
import CategorySelect from './CategorySelect';

const PER_PAGE = 20;
const BUSY_STATUSES = [ 'queued', 'processing' ];
// 'paused' is not busy: TryOn has it off and polling will not change that.

/**
 * The store's WooCommerce products with a try-on switch, TryOn category and status for each.
 *
 * @param {Object}   props
 * @param {boolean}  props.compact   Fewer columns (used in setup).
 * @param {Function} props.onChange  Called after products are switched on or off.
 */
export default function ProductTable( { compact = false, onChange } ) {
	const { state, notify, reload } = useApp();
	const [ query, setQuery ] = useState( { page: 1, search: '', category: '', status: '' } );
	const [ data, setData ] = useState( null );
	const [ loading, setLoading ] = useState( true );
	const [ error, setError ] = useState( '' );
	const [ selected, setSelected ] = useState( [] );
	const [ busyIds, setBusyIds ] = useState( [] );
	const [ wooCategories, setWooCategories ] = useState( [] );
	const [ searchInput, setSearchInput ] = useState( '' );
	const requestId = useRef( 0 );

	// Search as the merchant types, a moment after they stop.
	useEffect( () => {
		const timer = setTimeout( () => {
			setQuery( ( q ) => ( q.search === searchInput ? q : { ...q, page: 1, search: searchInput } ) );
		}, 300 );
		return () => clearTimeout( timer );
	}, [ searchInput ] );

	const load = useCallback(
		async ( quiet = false ) => {
			const id = ++requestId.current;
			if ( ! quiet ) {
				setLoading( true );
			}
			try {
				const result = await api.products( { ...query, per_page: PER_PAGE } );
				if ( id === requestId.current ) {
					setData( result );
					setError( '' );
				}
			} catch ( e ) {
				if ( id === requestId.current ) {
					setError( errorMessage( e ) );
				}
			} finally {
				if ( id === requestId.current ) {
					setLoading( false );
				}
			}
		},
		[ query ]
	);

	useEffect( () => {
		load();
	}, [ load ] );

	useEffect( () => {
		api.categories().then( ( r ) => setWooCategories( r.categories ) ).catch( () => {} );
	}, [] );

	// While products are being sent or prepared: run what is queued (WP-Cron may not), ask TryOn
	// for news, and redraw. Every 5 seconds while something is queued, else every 15.
	const hasQueued = !! data && data.products.some( ( p ) => p.tryonStatus === 'queued' );
	const hasBusy = !! data && data.products.some( ( p ) => BUSY_STATUSES.includes( p.tryonStatus ) );
	useEffect( () => {
		if ( ! hasBusy ) {
			return undefined;
		}
		let stopped = false;
		const timer = setTimeout( async () => {
			try {
				const result = await api.process();
				if ( ! result.ran ) {
					await api.autoRefresh();
				}
			} catch ( e ) {}
			if ( ! stopped ) {
				load( true );
			}
		}, hasQueued ? 5000 : 15000 );
		return () => {
			stopped = true;
			clearTimeout( timer );
		};
	}, [ hasBusy, hasQueued, data, load ] );

	const replaceRows = ( rows ) => {
		setData( ( current ) => ( {
			...current,
			products: current.products.map( ( p ) => rows.find( ( r ) => r.id === p.id ) || p ),
		} ) );
	};

	const toggle = async ( ids, on ) => {
		setBusyIds( ( b ) => [ ...b, ...ids ] );
		try {
			const result = on ? await api.enable( ids ) : await api.disable( ids );
			replaceRows( result.products );
			reload();
			if ( onChange ) {
				onChange();
			}
		} catch ( e ) {
			notify( 'error', errorMessage( e ) );
		} finally {
			setBusyIds( ( b ) => b.filter( ( id ) => ! ids.includes( id ) ) );
		}
	};

	const bulk = async ( on ) => {
		const ids = [ ...selected ];
		await toggle( ids, on );
		setSelected( [] );
		notify(
			'success',
			on
				? sprintf(
					/* translators: %d: number of products. */
					_n( 'Try-on switched on for %d product.', 'Try-on switched on for %d products.', ids.length, 'tryon-virtual-try-on' ),
					ids.length
				)
				: sprintf(
					/* translators: %d: number of products. */
					_n( 'Try-on switched off for %d product.', 'Try-on switched off for %d products.', ids.length, 'tryon-virtual-try-on' ),
					ids.length
				)
		);
	};

	const setCategory = async ( product, category ) => {
		setBusyIds( ( b ) => [ ...b, product.id ] );
		try {
			const result = await api.setCategory( product.id, category );
			replaceRows( [ result.product ] );
		} catch ( e ) {
			notify( 'error', errorMessage( e ) );
		} finally {
			setBusyIds( ( b ) => b.filter( ( id ) => id !== product.id ) );
		}
	};

	const retry = async ( product ) => {
		setBusyIds( ( b ) => [ ...b, product.id ] );
		try {
			const result = await api.retry( product.id );
			replaceRows( [ result.product ] );
		} catch ( e ) {
			notify( 'error', errorMessage( e ) );
		} finally {
			setBusyIds( ( b ) => b.filter( ( id ) => id !== product.id ) );
		}
	};

	const rows = data ? data.products : [];
	const allSelected = rows.length > 0 && rows.every( ( p ) => selected.includes( p.id ) );
	const setQ = ( patch ) => setQuery( ( q ) => ( { ...q, page: 1, ...patch } ) );

	return (
		<div className={ `tryon-virtual-products${ compact ? ' is-compact' : '' }` }>
			<div className="tryon-virtual-products__filters">
				<SearchControl
					__nextHasNoMarginBottom
					value={ searchInput }
					onChange={ setSearchInput }
					placeholder={ __( 'Search products', 'tryon-virtual-try-on' ) }
				/>
				<SelectControl
					__nextHasNoMarginBottom
					__next40pxDefaultSize
					label={ __( 'Store category', 'tryon-virtual-try-on' ) }
					hideLabelFromVision
					value={ query.category }
					options={ [
						{ value: '', label: __( 'All store categories', 'tryon-virtual-try-on' ) },
						...wooCategories.map( ( c ) => ( { value: String( c.id ), label: `${ c.name } (${ c.count })` } ) ),
					] }
					onChange={ ( category ) => setQ( { category } ) }
				/>
				<SelectControl
					__nextHasNoMarginBottom
					__next40pxDefaultSize
					label={ __( 'Try-on', 'tryon-virtual-try-on' ) }
					hideLabelFromVision
					value={ query.status }
					options={ [
						{ value: '', label: __( 'All products', 'tryon-virtual-try-on' ) },
						{ value: 'on', label: __( 'Try-on on', 'tryon-virtual-try-on' ) },
					] }
					onChange={ ( status ) => setQ( { status } ) }
				/>
			</div>

			<div className={ `tryon-virtual-products__bulk${ selected.length ? ' is-active' : '' }` } role="region" aria-label={ __( 'Bulk actions', 'tryon-virtual-try-on' ) }>
				{ selected.length > 0 ? (
					<>
						<span>
							{ sprintf(
								/* translators: %d: number of selected products. */
								_n( '%d selected', '%d selected', selected.length, 'tryon-virtual-try-on' ),
								selected.length
							) }
						</span>
						<Button variant="primary" size="compact" onClick={ () => bulk( true ) } disabled={ ! state.connected }>
							{ __( 'Switch try-on on', 'tryon-virtual-try-on' ) }
						</Button>
						<Button variant="secondary" size="compact" onClick={ () => bulk( false ) }>
							{ __( 'Switch try-on off', 'tryon-virtual-try-on' ) }
						</Button>
						<Button variant="tertiary" size="compact" onClick={ () => setSelected( [] ) }>
							{ __( 'Clear', 'tryon-virtual-try-on' ) }
						</Button>
					</>
				) : (
					<span className="tryon-virtual-muted">{ __( 'Tick products to switch try-on on or off for several at once.', 'tryon-virtual-try-on' ) }</span>
				) }
			</div>

			{ error && (
				<Notice status="error" isDismissible={ false }>
					{ error }
				</Notice>
			) }

			<table className="wp-list-table widefat striped tryon-virtual-table">
				<thead>
					<tr>
						<td className="check-column">
							<input
								type="checkbox"
								aria-label={ __( 'Select all on this page', 'tryon-virtual-try-on' ) }
								checked={ allSelected }
								onChange={ ( e ) => setSelected( e.target.checked ? rows.map( ( p ) => p.id ) : [] ) }
							/>
						</td>
						<th scope="col">{ __( 'Product', 'tryon-virtual-try-on' ) }</th>
						{ ! compact && <th scope="col">{ __( 'TryOn category', 'tryon-virtual-try-on' ) }</th> }
						<th scope="col">{ __( 'Status', 'tryon-virtual-try-on' ) }</th>
						<th scope="col" className="tryon-virtual-table__toggle">{ __( 'Try-on', 'tryon-virtual-try-on' ) }</th>
					</tr>
				</thead>
				<tbody>
					{ loading && ! data && (
						<tr>
							<td colSpan={ compact ? 4 : 5 } className="tryon-virtual-table__empty">
								<Spinner />
							</td>
						</tr>
					) }
					{ data && rows.length === 0 && (
						<tr>
							<td colSpan={ compact ? 4 : 5 } className="tryon-virtual-table__empty">
								{ query.search || query.category || query.status
									? __( 'No products match these filters.', 'tryon-virtual-try-on' )
									: __( 'Your store has no products yet.', 'tryon-virtual-try-on' ) }
							</td>
						</tr>
					) }
					{ rows.map( ( product ) => {
						const busy = busyIds.includes( product.id );
						return (
							<tr key={ product.id } className={ busy ? 'is-busy' : '' }>
								<th scope="row" className="check-column">
									<input
										type="checkbox"
										aria-label={ product.name }
										checked={ selected.includes( product.id ) }
										onChange={ ( e ) => {
											const on = e.target.checked;
											setSelected( ( s ) => ( on ? [ ...s, product.id ] : s.filter( ( id ) => id !== product.id ) ) );
										} }
									/>
								</th>
								<td>
									<div className="tryon-virtual-product-cell">
										{ product.image ? (
											<img src={ product.image } alt="" width="40" height="40" loading="lazy" />
										) : (
											<span className="tryon-virtual-product-cell__noimage" aria-hidden="true" />
										) }
										<div>
											<a href={ product.editLink } className="row-title">
												{ product.name }
											</a>
											<div className="tryon-virtual-muted">
												{ product.wooCategories.join( ', ' ) || __( 'Uncategorized', 'tryon-virtual-try-on' ) }
												{ product.status !== 'publish' && ` · ${ product.status }` }
											</div>
										</div>
									</div>
								</td>
								{ ! compact && (
									<td className="tryon-virtual-table__category">
										<CategorySelect
											label={ sprintf(
												/* translators: %s: product name. */
												__( 'TryOn category for %s', 'tryon-virtual-try-on' ),
												product.name
											) }
											hideLabel
											value={ product.categorySource === 'override' ? product.category : '' }
											emptyLabel={
												product.category && product.categorySource !== 'override'
													? sprintf(
														/* translators: %s: category name. */
														__( 'Automatic (%s)', 'tryon-virtual-try-on' ),
														state.categories[ product.category ]
													)
													: __( 'Automatic (not set)', 'tryon-virtual-try-on' )
											}
											onChange={ ( category ) => setCategory( product, category ) }
											disabled={ busy }
										/>
									</td>
								) }
								<td>
									<StatusBadge status={ product.tryonStatus } />
									{ product.error && (
										<div className="tryon-virtual-row-error">
											{ product.error }{ ' ' }
											{ product.tryonStatus === 'needs_images' ? (
												<a href={ product.editLink }>{ __( 'Edit product', 'tryon-virtual-try-on' ) }</a>
											) : (
												<Button variant="link" onClick={ () => retry( product ) } disabled={ busy }>
													{ __( 'Try again', 'tryon-virtual-try-on' ) }
												</Button>
											) }
										</div>
									) }
									{ product.tryonStatus === 'paused' && (
										<div className="tryon-virtual-row-error">
											{ __( 'TryOn has try-on off for this product: it was switched off in the TryOn panel, or your plan’s product limit is reached.', 'tryon-virtual-try-on' ) }{ ' ' }
											<Button variant="link" onClick={ () => retry( product ) } disabled={ busy }>
												{ __( 'Switch on again', 'tryon-virtual-try-on' ) }
											</Button>
										</div>
									) }
									{ product.tryonStatus === 'live' && (
										<div>
											<a href={ product.permalink } target="_blank" rel="noopener noreferrer" className="tryon-virtual-muted">
												{ __( 'View on store', 'tryon-virtual-try-on' ) }
											</a>
										</div>
									) }
								</td>
								<td className="tryon-virtual-table__toggle">
									<Tooltip text={ state.connected ? '' : __( 'Connect your account first', 'tryon-virtual-try-on' ) }>
										<span>
											<FormToggle
												checked={ product.enabled }
												disabled={ busy || ( ! state.connected && ! product.enabled ) }
												onChange={ () => toggle( [ product.id ], ! product.enabled ) }
												aria-label={ sprintf(
													/* translators: %s: product name. */
													__( 'Try-on for %s', 'tryon-virtual-try-on' ),
													product.name
												) }
											/>
										</span>
									</Tooltip>
								</td>
							</tr>
						);
					} ) }
				</tbody>
			</table>

			{ data && data.pages > 1 && (
				<div className="tryon-virtual-pagination">
					<Button variant="secondary" size="compact" disabled={ query.page <= 1 } onClick={ () => setQuery( ( q ) => ( { ...q, page: q.page - 1 } ) ) }>
						{ __( 'Previous', 'tryon-virtual-try-on' ) }
					</Button>
					<span>
						{ sprintf(
							/* translators: 1: current page, 2: number of pages. */
							__( 'Page %1$d of %2$d', 'tryon-virtual-try-on' ),
							query.page,
							data.pages
						) }
					</span>
					<Button variant="secondary" size="compact" disabled={ query.page >= data.pages } onClick={ () => setQuery( ( q ) => ( { ...q, page: q.page + 1 } ) ) }>
						{ __( 'Next', 'tryon-virtual-try-on' ) }
					</Button>
				</div>
			) }
		</div>
	);
}
