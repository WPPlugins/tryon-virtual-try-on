/**
 * The plugin's own REST routes (includes/class-rest-controller.php). WordPress adds the REST nonce
 * to every apiFetch call on admin screens.
 */
import apiFetch from '@wordpress/api-fetch';
import { addQueryArgs } from '@wordpress/url';
import { __ } from '@wordpress/i18n';

const NS = '/tryon-virtual/v1';

const get = ( path, query = {} ) =>
	apiFetch( { path: addQueryArgs( NS + path, query ) } );
const post = ( path, data = {} ) =>
	apiFetch( { path: NS + path, method: 'POST', data } );

export const api = {
	state: () => get( '/state' ),
	connect: ( apiKey, shopSlug ) =>
		post( '/connect', { api_key: apiKey, shop_slug: shopSlug } ),
	connectStart: () => post( '/connect/start' ),
	disconnect: () => post( '/disconnect' ),
	saveSettings: ( settings ) => post( '/settings', settings ),
	setOnboarding: ( done ) => post( '/onboarding', { done } ),
	products: ( query ) => get( '/products', query ),
	enable: ( ids ) => post( '/products/enable', { ids } ),
	disable: ( ids ) => post( '/products/disable', { ids } ),
	enableAll: ( categories = [] ) =>
		post( '/products/enable-all', { categories } ),
	setCategory: ( id, category ) =>
		post( `/products/${ id }/category`, { category } ),
	retry: ( id ) => post( `/products/${ id }/retry` ),
	refresh: () => post( '/refresh' ),
	autoRefresh: () => post( '/refresh', { auto: true } ),
	process: () => post( '/process' ),
	categories: () => get( '/categories' ),
	sampleProduct: () => get( '/sample-product' ),
};

/**
 * A message for a failed call.
 *
 * @param {Object} error apiFetch error.
 * @return {string} Message.
 */
export function errorMessage( error ) {
	return (
		( error && error.message ) ||
		__( 'Something went wrong. Please try again.', 'tryon-virtual-try-on' )
	);
}
