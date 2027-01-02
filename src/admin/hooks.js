import { useState, useEffect, useRef, useCallback, useMemo, __ } from './wp';
import { get } from './api';
import { toast } from './ui/toast';

export const errorText = ( e ) => ( e && e.message ) || __( 'The site did not answer. Check your connection and try again.', 'liberonda-privacy' );

// Load a route once, with reload and local updates.
export function useLoad( path, params ) {
	const key = path + JSON.stringify( params || {} );
	const [ state, setState ] = useState( { data: null, error: null, loading: true } );
	const latest = useRef( key );
	const load = useCallback( () => {
		latest.current = key;
		setState( ( s ) => ( { ...s, loading: true } ) );
		return get( path, params ).then(
			( data ) => latest.current === key && setState( { data, error: null, loading: false } ),
			( error ) => latest.current === key && setState( ( s ) => ( { ...s, error, loading: false } ) )
		);
	}, [ key ] );
	useEffect( () => {
		load();
	}, [ load ] );
	const setData = useCallback( ( data ) => setState( { data, error: null, loading: false } ), [] );
	return { ...state, reload: load, setData };
}

// Editable copy of saved data with undo, dirty state and a save action.
export function useDraft( saved, onSave ) {
	const [ base, setBase ] = useState( saved );
	const [ draft, setDraft ] = useState( saved );
	const [ saving, setSaving ] = useState( false );
	const dirty = useMemo( () => JSON.stringify( base ) !== JSON.stringify( draft ), [ base, draft ] );
	const reset = useCallback( ( value ) => {
		setBase( value );
		setDraft( value );
	}, [] );

	useEffect( () => {
		if ( ! dirty ) {
			return undefined;
		}
		const warn = ( e ) => {
			e.preventDefault();
			e.returnValue = '';
		};
		window.addEventListener( 'beforeunload', warn );
		return () => window.removeEventListener( 'beforeunload', warn );
	}, [ dirty ] );

	const save = async () => {
		setSaving( true );
		try {
			const result = await onSave( draft, base );
			reset( result === undefined ? draft : result );
			toast( __( 'Changes saved', 'liberonda-privacy' ) );
			return true;
		} catch ( e ) {
			toast( errorText( e ), 'error' );
			return false;
		} finally {
			setSaving( false );
		}
	};
	return { draft, setDraft, dirty, saving, save, discard: () => setDraft( base ), reset };
}

// Set a nested value by path without mutating: setIn( obj, 'a.b', 1 ).
export function setIn( obj, path, value ) {
	const [ head, ...rest ] = Array.isArray( path ) ? path : path.split( '.' );
	const copy = Array.isArray( obj ) ? obj.slice() : { ...obj };
	copy[ head ] = rest.length ? setIn( copy[ head ] || {}, rest, value ) : value;
	return copy;
}

export const getIn = ( obj, path ) => path.split( '.' ).reduce( ( o, k ) => ( o === undefined || o === null ? undefined : o[ k ] ), obj );
