/**
 * App-wide state: what PHP printed on load, refreshed after every change.
 */
import { createContext, useCallback, useContext, useState } from '@wordpress/element';
import { api } from './api';

const AppContext = createContext( null );

export function AppProvider( { initial, children } ) {
	const [ state, setState ] = useState( initial.state );
	const [ notice, setNotice ] = useState( null );

	const reload = useCallback( async () => {
		const next = await api.state();
		setState( next );
		return next;
	}, [] );

	const notify = useCallback( ( status, message ) => setNotice( message ? { status, message, id: Date.now() } : null ), [] );

	const value = {
		state,
		setState,
		reload,
		urls: initial.urls,
		page: initial.page,
		notice,
		notify,
	};
	return <AppContext.Provider value={ value }>{ children }</AppContext.Provider>;
}

export const useApp = () => useContext( AppContext );
