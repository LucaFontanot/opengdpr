import { h, useState, useEffect } from '../wp';
import { Icon } from './icons';

let push = () => {};

export const toast = ( text, kind = 'ok' ) => push( { id: Date.now() + Math.random(), text, kind } );

export function Toasts() {
	const [ items, setItems ] = useState( [] );
	useEffect( () => {
		push = ( item ) => {
			setItems( ( list ) => [ ...list.slice( -2 ), item ] );
			setTimeout( () => setItems( ( list ) => list.filter( ( i ) => i.id !== item.id ) ), item.kind === 'error' ? 9000 : 3500 );
		};
	}, [] );
	return (
		<div className="lbp-ui-toasts" role="status" aria-live="polite">
			{ items.map( ( i ) => (
				<div key={ i.id } className={ `lbp-ui-toast lbp-ui-toast--${ i.kind }` }>
					<Icon name={ i.kind === 'error' ? 'alert' : 'check' } />
					{ i.text }
				</div>
			) ) }
		</div>
	);
}
