import { h, Fragment, useState, useEffect, useRef, __, _n, sprintf } from '../wp';
import { Page, Section, Tabs, useTab, Button, SaveBar, Text, Area, Select, Switch, Check, Choice, Badge, Notice, Empty, Icon, Loaded, Pager, Modal, Confirm, toast, formatDate, localeName } from '../ui';
import { get, post, del } from '../api';
import { useLoad, useDraft, errorText } from '../hooks';

const admin = window.wpogAdmin;
const adminPage = ( slug, tab ) => `${ admin.adminUrl }?page=${ slug }${ tab ? '#' + tab : '' }`;
const DAY = 86400000;

/* Words for each kind of request */

const asks = ( type, name ) => sprintf( {
	access: __( '%s wants a copy of their data', 'opengdpr' ),
	rectification: __( '%s wants their data corrected', 'opengdpr' ),
	erasure: __( '%s wants their data deleted', 'opengdpr' ),
	restriction: __( '%s wants you to stop using their data for now', 'opengdpr' ),
	portability: __( '%s wants their data in a file for another service', 'opengdpr' ),
	objection: __( '%s objects to a use of their data', 'opengdpr' ),
	withdraw_consent: __( '%s takes back a consent', 'opengdpr' ),
	automated: __( '%s wants a person to review a decision', 'opengdpr' ),
	complaint: __( '%s complains about how you use their data', 'opengdpr' ),
	withdrawal: __( '%s cancels a purchase', 'opengdpr' ),
}[ type ] || '%s', name || __( 'Someone', 'opengdpr' ) );

const happened = ( r, ...events ) => r.log.some( ( e ) => events.includes( e.event ) );

// Steps in the order they should be done: { title, text, done, action }.
function stepsFor( r ) {
	const answered = r.status === 'done' || r.status === 'refused';
	const identity = {
		title: __( 'Be sure it is really them', 'opengdpr' ),
		text: r.identity === 'manual'
			? __( 'You entered or confirmed this request yourself. If you have doubts, write to the address you already have on file. Do not ask for a copy of an identity card.', 'opengdpr' )
			: __( 'Already checked: the person confirmed the request from their own e-mail or account.', 'opengdpr' ),
		done: !! r.identity,
	};
	const tool = r.tool && <Button small icon="external" href={ r.tool.url }>{ r.tool.label }</Button>;
	const proofs = r.email && (
		<Button
			small
			icon="search"
			href={ adminPage( 'wpog-records' ) }
			onClick={ () => {
				// Kept out of the address, which ends up in server logs.
				window.sessionStorage.setItem( 'wpog-records-search', r.email );
			} }
		>
			{ __( 'See their consents', 'opengdpr' ) }
		</Button>
	);
	const answer = ( text ) => ( { title: __( 'Reply', 'opengdpr' ), text, done: answered, reply: true } );
	const elsewhere = __( 'Look also where WordPress cannot: newsletter lists, e-mails, invoicing, spreadsheets, paper.', 'opengdpr' );
	const map = {
		access: [
			identity,
			{ title: __( 'Create the data file', 'opengdpr' ), text: __( 'WordPress collects what this site knows about the person: account, comments, orders, consents. It can send the file by itself.', 'opengdpr' ), done: happened( r, 'exported' ), action: tool },
			{ title: __( 'Add what is stored elsewhere', 'opengdpr' ), text: elsewhere },
			answer( __( 'Tell them the file is ready, what you use the data for and how long you keep it. Your privacy policy already explains this, so you can link it.', 'opengdpr' ) ),
		],
		portability: [
			identity,
			{ title: __( 'Create the data file', 'opengdpr' ), text: __( 'The file contains a version that other services can read.', 'opengdpr' ), done: happened( r, 'exported' ), action: tool },
			answer( __( 'Send the file, or tell them where to download it.', 'opengdpr' ) ),
		],
		erasure: [
			identity,
			{ title: __( 'Set aside what you must keep', 'opengdpr' ), text: __( 'Invoices and order data needed for taxes stay. The law wants them kept, so you may refuse to delete only those.', 'opengdpr' ) },
			{ title: __( 'Delete the rest', 'opengdpr' ), text: __( 'WordPress deletes or makes anonymous what it stores. Proofs of consent stay, without anything that identifies the device.', 'opengdpr' ), done: happened( r, 'erased' ), action: tool },
			{ title: __( 'Delete it elsewhere too', 'opengdpr' ), text: elsewhere },
			answer( __( 'Say what you deleted, and what you kept and why.', 'opengdpr' ) ),
		],
		rectification: [
			identity,
			{ title: __( 'Correct the data', 'opengdpr' ), text: __( 'Change it in the account, in open orders and in your other tools.', 'opengdpr' ), action: r.user_id ? <Button small icon="user" href={ `${ admin.adminUrl.replace( 'admin.php', 'user-edit.php' ) }?user_id=${ r.user_id }` }>{ __( 'Open their account', 'opengdpr' ) }</Button> : null },
			{ title: __( 'Tell the companies you gave it to', 'opengdpr' ), text: __( 'For example the courier or the newsletter service, so that the mistake does not come back.', 'opengdpr' ) },
			answer( __( 'Confirm what you changed.', 'opengdpr' ) ),
		],
		restriction: [
			identity,
			{ title: __( 'Stop using the data', 'opengdpr' ), text: __( 'Keep it, but do not send messages, analyse it or pass it on until the question is settled.', 'opengdpr' ) },
			answer( __( 'Confirm the pause. Before you start again you must tell the person.', 'opengdpr' ) ),
		],
		objection: [
			identity,
			{ title: __( 'Is it about advertising?', 'opengdpr' ), text: __( 'Then stop right away. No reason is needed and you cannot refuse. Remove them from every list.', 'opengdpr' ), action: proofs },
			{ title: __( 'Is it about something else?', 'opengdpr' ), text: __( 'Stop, unless you have a strong reason that weighs more than theirs. Then write down that reason.', 'opengdpr' ) },
			answer( __( 'Say what you stopped, or why you go on.', 'opengdpr' ) ),
		],
		withdraw_consent: [
			identity,
			{ title: __( 'Take the consent back', 'opengdpr' ), text: happened( r, 'consents_withdrawn' ) ? __( 'Done automatically: the withdrawal is already in the proofs.', 'opengdpr' ) : __( 'Read the message to see which consent they mean, then record the withdrawal in the proofs.', 'opengdpr' ), done: happened( r, 'consents_withdrawn' ), action: proofs },
			{ title: __( 'Check the newsletter list', 'opengdpr' ), text: __( 'Connected lists are updated by themselves. Remove the address by hand from any other list.', 'opengdpr' ) },
			answer( __( 'Confirm that it is done.', 'opengdpr' ) ),
		],
		automated: [
			identity,
			{ title: __( 'Let a person look at it', 'opengdpr' ), text: __( 'Someone who can change the outcome must review the decision and what the person says about it.', 'opengdpr' ) },
			answer( __( 'Explain the outcome and the reasons in plain words.', 'opengdpr' ) ),
		],
		complaint: [
			identity,
			{ title: __( 'Confirm that you received it', 'opengdpr' ), text: happened( r, 'acknowledged' ) ? __( 'Done automatically by e-mail.', 'opengdpr' ) : __( 'You have 30 days. Write to the person that you are looking into it.', 'opengdpr' ), done: answered || happened( r, 'acknowledged', 'reply' ) },
			{ title: __( 'Find out what happened', 'opengdpr' ), text: __( 'Start right away. If it takes long, tell the person how far you are.', 'opengdpr' ) },
			answer( __( 'Tell them the outcome without undue delay, and what you changed.', 'opengdpr' ) ),
		],
		withdrawal: [
			{
				title: __( 'Find the order', 'opengdpr' ),
				text: r.order && r.order.confirmed
					? r.identity === 'order'
						? __( 'The order number and e-mail address match, but the sender was not logged in. Check that it was the customer before you refund.', 'opengdpr' )
						: __( 'The order is linked. Check that the products and the name match.', 'opengdpr' )
					: __( 'We could not be sure which order it is. Look for it by name or number.', 'opengdpr' ),
				done: !! ( r.order && r.order.confirmed ),
				action: r.order && r.order.url ? <Button small icon="cart" href={ r.order.url }>{ sprintf( __( 'Open order %s', 'opengdpr' ), r.order.number ) }</Button> : null,
			},
			{ title: __( 'Agree on the return', 'opengdpr' ), text: __( 'The customer sends the goods back within 14 days. You may wait with the money until they arrive or until you see the proof of shipping.', 'opengdpr' ) },
			{ title: __( 'Give the money back', 'opengdpr' ), text: __( 'Refund the full price and the standard delivery cost, the same way the customer paid. An extra paid for express delivery is not refunded.', 'opengdpr' ), done: happened( r, 'refund' ) },
			answer( r.flags.includes( 'mail_failed' )
				? __( 'Send the copy of the statement above and confirm the refund.', 'opengdpr' )
				: happened( r, 'acknowledged' )
					? __( 'Confirm the refund. The customer already received the proof of the withdrawal.', 'opengdpr' )
					: __( 'Confirm the refund and the date you received the withdrawal. The customer has no written proof yet.', 'opengdpr' ) ),
		],
	};
	return map[ r.type ] || [ identity, answer( '' ) ];
}

/* Deadline */

const urgency = ( r ) => ( r.days_left === null ? 'closed' : r.overdue || r.days_left < 0 ? 'late' : r.days_left <= 7 ? 'soon' : 'calm' );

const daysText = ( r ) => {
	if ( r.overdue || r.days_left < 0 ) {
		const n = Math.max( 1, Math.abs( r.days_left ) );
		return sprintf( _n( '%d day late', '%d days late', n, 'opengdpr' ), n );
	}
	return r.days_left === 0 ? __( 'Last day', 'opengdpr' ) : sprintf( _n( '%d day left', '%d days left', r.days_left, 'opengdpr' ), r.days_left );
};

// Time used up since the request arrived, 0 to 100.
const elapsed = ( r ) => {
	const [ a, b ] = [ r.received_at, r.due_at ].map( ( d ) => new Date( d ).getTime() );
	return Math.max( 3, Math.min( 100, ( ( Date.now() - a ) / Math.max( DAY, b - a ) ) * 100 ) );
};

function Countdown( { r } ) {
	const u = urgency( r );
	return (
		<div className={ `og-due og-due--${ u }` }>
			{ u === 'closed' ? (
				<span className="og-due__icon"><Icon name={ r.status === 'refused' ? 'close' : r.status === 'unverified' ? 'mail' : 'check' } size={ 22 } /></span>
			) : (
				<Fragment>
					<strong>{ r.days_left === 0 ? 0 : Math.max( 1, Math.abs( r.days_left ) ) }</strong>
					<span>{ u === 'late' ? _n( 'day late', 'days late', Math.max( 1, Math.abs( r.days_left ) ), 'opengdpr' ) : _n( 'day left', 'days left', r.days_left, 'opengdpr' ) }</span>
					<i style={ { '--w': elapsed( r ) + '%' } } />
				</Fragment>
			) }
		</div>
	);
}

/* Inbox */

const GROUPS = [
	[ 'late', __( 'Past the deadline', 'opengdpr' ) ],
	[ 'soon', __( 'Within a week', 'opengdpr' ) ],
	[ 'calm', __( 'Later', 'opengdpr' ) ],
];

// Short label for the list, full explanation for the request itself.
const FLAGS = {
	no_match: [ __( 'Order not found', 'opengdpr' ), __( 'No order has this number and e-mail address. Look for it by hand: the statement is valid even if the customer mistyped something.', 'opengdpr' ) ],
	other_email: [ __( 'Different e-mail', 'opengdpr' ), __( 'The order exists but was placed with another e-mail address. Ask the address on the order before you refund.', 'opengdpr' ) ],
	late: [ __( 'Maybe late', 'opengdpr' ), __( 'The 14 days may be over. Check when the parcel was delivered before you refuse.', 'opengdpr' ) ],
	business: [ __( 'Maybe a company', 'opengdpr' ), __( 'The order seems to come from a company. Companies do not have this right.', 'opengdpr' ) ],
	mail_later: [ __( 'Receipt delayed', 'opengdpr' ), __( 'Too many receipts went out in one day. This one is sent automatically as soon as possible.', 'opengdpr' ) ],
	mail_failed: [ __( 'Receipt not sent', 'opengdpr' ), __( 'The customer did not get the receipt because the e-mail could not be sent. Send it yourself now: copy the statement below.', 'opengdpr' ) ],
};

const Row = ( { r, onOpen } ) => (
	<li>
		<a
			className="og-req"
			href={ `${ adminPage( 'wpog-requests' ) }&request=${ r.id }` }
			onClick={ ( e ) => {
				if ( ! e.metaKey && ! e.ctrlKey ) {
					e.preventDefault();
					onOpen( r.id );
				}
			} }
		>
			<Countdown r={ r } />
			<span className="og-req__what">
				<strong>{ asks( r.type, r.name || r.email ) }</strong>
				<span>
					{ r.name && r.email }
					<time dateTime={ r.received_at }>{ sprintf( __( 'Received %s', 'opengdpr' ), formatDate( r.received_at ) ) }</time>
					{ r.order && <span>{ sprintf( __( 'Order %s', 'opengdpr' ), r.order.number ) }</span> }
				</span>
			</span>
			<span className="og-req__status">
				{ r.flags.filter( ( f ) => FLAGS[ f ] ).map( ( f ) => <Badge key={ f } tone="warn">{ FLAGS[ f ][ 0 ] }</Badge> ) }
				<Badge tone={ { new: 'info', done: 'ok', extended: 'warn' }[ r.status ] }>{ r.status_label }</Badge>
			</span>
			<Icon name="right" />
		</a>
	</li>
);

function Inbox( { onOpen, onAdd, setTab, initial, onData } ) {
	const [ q, setQ ] = useState( { status: 'open', type: '', search: '', page: 1 } );
	const [ typed, setTyped ] = useState( '' );
	const state = useLoad( '/requests', q );
	useEffect( () => {
		const t = setTimeout( () => typed !== q.search && setQ( { ...q, search: typed, page: 1 } ), 300 );
		return () => clearTimeout( t );
	}, [ typed, q ] );
	useEffect( () => {
		if ( state.data ) {
			onData( state.data );
		}
	}, [ state.data ] );
	// The previous list stays on screen while another filter loads.
	const data = state.data || initial;
	if ( ! data ) {
		return <Loaded state={ state } lines={ 5 } />;
	}
	const c = data.counts;
	const everything = c.open + c.unverified + c.done + c.refused + c.loose;
	if ( ! everything ) {
		const form = data.pages.requests;
		return (
			<Section>
				<Empty
					icon="inbox"
					title={ __( 'No requests yet', 'opengdpr' ) }
					action={
						<div className="og-row">
							{ ! form.has_form && <Button kind="primary" onClick={ () => setTab( 'form' ) }>{ __( 'Publish the form', 'opengdpr' ) }</Button> }
							<Button onClick={ onAdd }>{ __( 'Enter a request by hand', 'opengdpr' ) }</Button>
						</div>
					}
				>
					{ form.has_form
						? __( 'When someone uses the form on your site, their request appears here with the date by which you must answer.', 'opengdpr' )
						: __( 'People have the right to ask what you know about them. Give them a form, so that requests arrive here with the date by which you must answer.', 'opengdpr' ) }
				</Empty>
			</Section>
		);
	}
	const grouped = q.status === 'open' && ! q.search;
	const list = ( rows ) => <ul className="og-reqs">{ rows.map( ( r ) => <Row key={ r.id } r={ r } onOpen={ onOpen } /> ) }</ul>;
	return (
		<Fragment>
			<div className="og-filters">
				<Choice
					label={ __( 'Show', 'opengdpr' ) }
					value={ q.status }
					onChange={ ( status ) => setQ( { ...q, status, page: 1 } ) }
					options={ [
						{ value: 'open', label: sprintf( __( 'To do (%d)', 'opengdpr' ), c.open ) },
						...( c.unverified ? [ { value: 'unverified', label: sprintf( __( 'Not confirmed (%d)', 'opengdpr' ), c.unverified ) } ] : [] ),
						...( c.loose ? [ { value: 'loose', label: sprintf( __( 'No order found (%d)', 'opengdpr' ), c.loose ) } ] : [] ),
						{ value: 'done', label: sprintf( __( 'Completed (%d)', 'opengdpr' ), c.done ) },
						...( c.refused ? [ { value: 'refused', label: sprintf( __( 'Refused (%d)', 'opengdpr' ), c.refused ) } ] : [] ),
						{ value: '', label: __( 'All', 'opengdpr' ) },
					] }
				/>
				<Select label={ __( 'Kind of request', 'opengdpr' ) } value={ q.type } onChange={ ( type ) => setQ( { ...q, type, page: 1 } ) } options={ [ { value: '', label: __( 'Every kind', 'opengdpr' ) }, ...Object.entries( data.types ).map( ( [ value, label ] ) => ( { value, label } ) ) ] } />
				<Text label={ __( 'Search', 'opengdpr' ) } type="search" placeholder={ __( 'Name, e-mail or reference', 'opengdpr' ) } value={ typed } onChange={ setTyped } />
			</div>
			{ q.status === 'loose' && <Notice>{ __( 'Anyone can send these from the public form, so they stay apart from your other requests. Look for the ones where a customer mistyped the order number: they are valid too.', 'opengdpr' ) }</Notice> }
			{ state.error && <Notice tone="fail" action={ <Button small onClick={ state.reload }>{ __( 'Try again', 'opengdpr' ) }</Button> }>{ errorText( state.error ) }</Notice> }
			<div className={ state.loading ? 'og-busy' : '' } aria-busy={ state.loading }>
				{ ! data.rows.length ? (
					<Section>
						{ q.type || q.search
							? <Empty icon="search" title={ __( 'Nothing found', 'opengdpr' ) } action={ <Button onClick={ () => { setTyped( '' ); setQ( { status: '', type: '', search: '', page: 1 } ); } }>{ __( 'Show all requests', 'opengdpr' ) }</Button> }>{ __( 'No request matches these filters.', 'opengdpr' ) }</Empty>
							: <Empty icon="check" title={ q.status === 'open' ? __( 'Nothing to do', 'opengdpr' ) : __( 'Nothing here', 'opengdpr' ) }>{ q.status === 'open' ? __( 'You have answered every request.', 'opengdpr' ) : __( 'No request has this status.', 'opengdpr' ) }</Empty> }
					</Section>
				) : grouped ? GROUPS.map( ( [ id, title ] ) => {
					const rows = data.rows.filter( ( r ) => urgency( r ) === id );
					return rows.length > 0 && <section key={ id } className="og-reqgroup"><h2>{ title }</h2>{ list( rows ) }</section>;
				} ) : list( data.rows ) }
				<Pager page={ q.page } total={ data.total } perPage={ 25 } onChange={ ( page ) => setQ( { ...q, page } ) } />
			</div>
		</Fragment>
	);
}

/* One request */

function Timeline( { r } ) {
	const u = urgency( r );
	if ( u === 'closed' ) {
		return (
			<Notice tone={ r.status === 'unverified' ? 'info' : 'ok' }>
				{ r.status === 'unverified'
					? __( 'The person has not opened the link we sent, so there is nothing to do yet. After 30 days the request is deleted.', 'opengdpr' )
					: sprintf( r.status === 'refused' ? __( 'Refused on %s.', 'opengdpr' ) : __( 'Completed on %s.', 'opengdpr' ), formatDate( r.closed_at, true ) ) }
			</Notice>
		);
	}
	return (
		<div className={ `og-until og-due--${ u }` }>
			<p>
				<strong>{ daysText( r ) }</strong>
				{ sprintf( u === 'late' ? __( 'You had to answer by %s. Answer today and explain the delay.', 'opengdpr' ) : r.type === 'withdrawal' ? __( 'Refund the customer by %s', 'opengdpr' ) : __( 'Answer by %s', 'opengdpr' ), formatDate( r.due_at ) ) }
			</p>
			<div className="og-until__bar"><i style={ { '--w': elapsed( r ) + '%' } } /></div>
			<div className="og-until__ends"><span>{ formatDate( r.received_at ) }</span><span>{ formatDate( r.due_at ) }</span></div>
		</div>
	);
}

const OUTCOMES = {
	'': [ __( 'Only write', 'opengdpr' ), __( 'Send message', 'opengdpr' ), __( 'The request stays open.', 'opengdpr' ) ],
	done: [ __( 'It is done', 'opengdpr' ), __( 'Send and complete', 'opengdpr' ), __( 'The person is told that the request is complete. Add anything they should know.', 'opengdpr' ) ],
	extended: [ __( 'I need more time', 'opengdpr' ), __( 'Send and extend', 'opengdpr' ), __( 'You can answer by %s, but only for difficult requests. Explain why: the law wants the reason.', 'opengdpr' ) ],
	refused: [ __( 'I refuse', 'opengdpr' ), __( 'Send refusal', 'opengdpr' ), __( 'Explain why. We add how the person can complain, as the law requires.', 'opengdpr' ) ],
};

const suggestion = ( r, outcome ) => {
	if ( outcome === 'done' ) {
		return {
			access: __( 'You will find your data in the file we sent you by e-mail. The link works for a few days, so please download it soon. How we use the data and how long we keep it is explained in our privacy policy.', 'opengdpr' ),
			portability: __( 'You will find your data in the file we sent you by e-mail. It can be read by other services.', 'opengdpr' ),
			erasure: __( 'We deleted your data. We only keep invoices and the order details needed for taxes, because the law obliges us to. They are deleted when that period ends.', 'opengdpr' ),
			rectification: __( 'We corrected your data and told the companies we had shared it with.', 'opengdpr' ),
			restriction: __( 'We keep your data but no longer use it. We will write to you before we start using it again.', 'opengdpr' ),
			objection: __( 'We no longer use your data for this purpose and removed you from our lists.', 'opengdpr' ),
			withdraw_consent: __( 'Your consent is withdrawn and we removed you from the related lists.', 'opengdpr' ),
			withdrawal: __( 'We refunded the full amount with the payment method you used. Depending on your bank it can take a few days to arrive.', 'opengdpr' ),
		}[ r.type ];
	}
	return outcome === 'extended' ? __( 'Your data is spread over several systems and we need more time to collect all of it.', 'opengdpr' ) : '';
};

function Reply( { r, onDone, box } ) {
	const [ outcome, setOutcome ] = useState( r.next.includes( 'done' ) ? 'done' : '' );
	const [ text, setText ] = useState( '' );
	const [ busy, setBusy ] = useState( false );
	const [ error, setError ] = useState( '' );
	const options = [ '', 'done', 'extended', 'refused' ].filter( ( o ) => ! o || r.next.includes( o ) );
	const must = ( outcome === '' || outcome === 'refused' || outcome === 'extended' ) && r.email;
	const sameLanguage = ( document.documentElement.lang || 'en' ).slice( 0, 2 ) === ( r.locale || 'en' ).slice( 0, 2 );
	const idea = sameLanguage && r.email ? suggestion( r, outcome ) : '';
	const send = async () => {
		if ( must && ! text.trim() ) {
			setError( outcome ? __( 'Write the reason first.', 'opengdpr' ) : __( 'Write a message first.', 'opengdpr' ) );
			return;
		}
		setBusy( true );
		try {
			const next = await post( '/requests/' + r.id, { status: outcome || undefined, reply: text } );
			onDone( next );
			setText( '' );
			if ( next.mail_sent === false ) {
				toast( __( 'Saved, but the e-mail could not be sent. Check the e-mail settings of your site.', 'opengdpr' ), 'error' );
			} else {
				toast( next.mail_sent ? __( 'Message sent', 'opengdpr' ) : __( 'Saved', 'opengdpr' ) );
			}
		} catch ( e ) {
			toast( errorText( e ), 'error' );
		}
		setBusy( false );
	};
	return (
		<div className="og-reply" ref={ box }>
			<h2>{ r.email ? sprintf( __( 'Write to %s', 'opengdpr' ), r.name || r.email ) : __( 'Close the request', 'opengdpr' ) }</h2>
			{ ! r.email && <Notice>{ __( 'There is no e-mail address. Answer by phone or letter, and write here what you said.', 'opengdpr' ) }</Notice> }
			<Choice label={ __( 'How does it stand?', 'opengdpr' ) } value={ outcome } onChange={ ( v ) => { setOutcome( v ); setError( '' ); } } options={ options.map( ( value ) => ( { value, label: OUTCOMES[ value ][ 0 ] } ) ) } help={ r.email ? sprintf( OUTCOMES[ outcome ][ 2 ], r.extend_to ? formatDate( r.extend_to ) : '' ) : undefined } />
			<Area label={ outcome === 'refused' || outcome === 'extended' ? __( 'Reason', 'opengdpr' ) : __( 'Message', 'opengdpr' ) } optional={ ! must } rows={ 5 } value={ text } error={ error } onChange={ ( v ) => { setText( v ); setError( '' ); } } help={ r.email ? __( 'The greeting and your company name are added for you.', 'opengdpr' ) : undefined } />
			{ ! sameLanguage && <p className="og-muted">{ sprintf( __( 'This person used your site in this language: %s.', 'opengdpr' ), localeName( r.locale ) ) }</p> }
			<div className="og-row">
				<Button kind={ outcome === 'refused' ? 'danger' : 'primary' } icon={ r.email ? 'mail' : 'check' } busy={ busy } onClick={ send }>{ r.email ? OUTCOMES[ outcome ][ 1 ] : __( 'Save', 'opengdpr' ) }</Button>
				{ idea && ! text && <Button kind="ghost" icon="text" onClick={ () => setText( idea ) }>{ __( 'Suggest a text', 'opengdpr' ) }</Button> }
			</div>
		</div>
	);
}

function Note( { r, onDone } ) {
	const [ text, setText ] = useState( '' );
	const [ busy, setBusy ] = useState( false );
	const save = async () => {
		setBusy( true );
		try {
			onDone( await post( '/requests/' + r.id, { note: text } ) );
			setText( '' );
		} catch ( e ) {
			toast( errorText( e ), 'error' );
		}
		setBusy( false );
	};
	return (
		<div className="og-stack og-note">
			<Area label={ __( 'Add a note for yourself', 'opengdpr' ) } rows={ 2 } value={ text } onChange={ setText } help={ __( 'The person never sees it.', 'opengdpr' ) } />
			{ text.trim() && <div><Button small busy={ busy } onClick={ save }>{ __( 'Save note', 'opengdpr' ) }</Button></div> }
		</div>
	);
}

function Detail( { id, onBack, channels } ) {
	const state = useLoad( '/requests/' + id );
	const [ ask, setAsk ] = useState( false );
	const [ busy, setBusy ] = useState( false );
	const box = useRef();
	const move = async ( status ) => {
		setBusy( true );
		try {
			state.setData( await post( '/requests/' + id, { status } ) );
		} catch ( e ) {
			toast( errorText( e ), 'error' );
		}
		setBusy( false );
	};
	const remove = async () => {
		setBusy( true );
		try {
			await del( '/requests/' + id );
			toast( __( 'Request deleted', 'opengdpr' ) );
			onBack();
		} catch ( e ) {
			toast( errorText( e ), 'error' );
			setBusy( false );
		}
	};
	return (
		<div className="og-page">
			<Button kind="ghost" small icon="left" className="og-back" onClick={ onBack }>{ __( 'All requests', 'opengdpr' ) }</Button>
			<Loaded state={ state } lines={ 7 }>
				{ ( r ) => {
					const open = r.days_left !== null;
					const closed = r.status === 'done' || r.status === 'refused';
					const facts = [
						[ __( 'Reference', 'opengdpr' ), r.reference ],
						[ __( 'Name', 'opengdpr' ), r.name ],
						[ __( 'E-mail', 'opengdpr' ), r.email && <a href={ 'mailto:' + r.email }>{ r.email }</a> ],
						[ __( 'Arrived through', 'opengdpr' ), channels[ r.channel ] ],
						[ __( 'Version of the documents', 'opengdpr' ), r.place ],
						[ __( 'Received', 'opengdpr' ), formatDate( r.received_at, true ) ],
						[ __( 'Order', 'opengdpr' ), r.order && ( r.order.url ? <a href={ r.order.url }>{ r.order.number }</a> : r.order.number ) ],
						[ __( 'Language', 'opengdpr' ), r.locale && localeName( r.locale ) ],
					].filter( ( f ) => f[ 1 ] );
					return (
						<Fragment>
							<header className="og-ask">
								<h1>{ asks( r.type, r.name || r.email ) }</h1>
								<Badge tone={ { new: 'info', done: 'ok', extended: 'warn' }[ r.status ] }>{ r.status_label }</Badge>
							</header>
							<div className="og-case">
								<div>
									<Timeline r={ r } />
									{ r.flags.filter( ( f ) => FLAGS[ f ] ).map( ( f ) => <Notice key={ f } tone="warn">{ FLAGS[ f ][ 1 ] }</Notice> ) }
									{ ( r.message || r.statement ) && (
										<blockquote className="og-said">
											<p>{ r.message || r.statement }</p>
											{ r.statement && (
												<footer className={ r.statement_ok ? '' : 'is-bad' }>
													<Icon name={ r.statement_ok ? 'shield' : 'alert' } size={ 16 } />
													{ r.statement_ok ? __( 'Exactly as the customer sent it, never changed since.', 'opengdpr' ) : __( 'This text was changed after it was sent. Do not use it as proof.', 'opengdpr' ) }
												</footer>
											) }
										</blockquote>
									) }
									{ r.items.length > 0 && (
										<div className="og-said__items">
											<h3>{ __( 'Products to return', 'opengdpr' ) }</h3>
											<ul>{ r.items.map( ( it, i ) => <li key={ i }>{ `${ it.qty } × ${ it.name }` }</li> ) }</ul>
										</div>
									) }
									{ r.status === 'unverified' ? (
										<Section title={ __( 'Do you know it is them?', 'opengdpr' ) } intro={ __( 'If they called you or wrote from an address you know, you can confirm the request yourself.', 'opengdpr' ) }>
											<Button busy={ busy } onClick={ () => move( 'new' ) }>{ __( 'Confirm the request', 'opengdpr' ) }</Button>
										</Section>
									) : (
										<Section
											title={ open ? __( 'What to do', 'opengdpr' ) : __( 'What was to do', 'opengdpr' ) }
											actions={ r.status === 'new' ? <Button small busy={ busy } onClick={ () => move( 'in_progress' ) }>{ __( 'I am working on it', 'opengdpr' ) }</Button> : null }
										>
											<ol className="og-steps">
												{ stepsFor( r ).map( ( s, i ) => (
													<li key={ i } className={ s.done ? 'is-done' : '' }>
														<span className="og-steps__n">{ s.done ? <Icon name="check" size={ 16 } /> : i + 1 }</span>
														<div>
															<h3>{ s.title }{ s.done && <span className="screen-reader-text"> { __( '(done)', 'opengdpr' ) }</span> }</h3>
															<p>{ s.text }</p>
															{ open && s.action }
															{ open && s.reply && <Reply r={ r } onDone={ state.setData } box={ box } /> }
														</div>
													</li>
												) ) }
											</ol>
											{ closed && <Button small icon="undo" className="og-reopen" busy={ busy } onClick={ () => move( 'in_progress' ) }>{ __( 'Open the request again', 'opengdpr' ) }</Button> }
										</Section>
									) }
								</div>
								<aside>
									<dl className="og-facts">{ facts.map( ( [ k, v ] ) => <div key={ k }><dt>{ k }</dt><dd>{ v }</dd></div> ) }</dl>
									<h2>{ __( 'What happened so far', 'opengdpr' ) }</h2>
									<Note r={ r } onDone={ state.setData } />
									<ol className="og-log">
										{ r.log.map( ( e, i ) => (
											<li key={ i } className={ e.event === 'mail_failed' ? 'is-bad' : '' }>
												<strong>{ e.label }</strong>
												{ e.text && <p>{ e.text }</p> }
												<time dateTime={ e.at }>{ formatDate( e.at, true ) }{ e.who && ', ' + e.who }</time>
											</li>
										) ) }
									</ol>
									<Button kind="ghost" small icon="trash" onClick={ () => setAsk( true ) }>{ __( 'Delete this request', 'opengdpr' ) }</Button>
								</aside>
							</div>
							{ ask && (
								<Confirm title={ __( 'Delete this request?', 'opengdpr' ) } action={ __( 'Delete', 'opengdpr' ) } busy={ busy } onConfirm={ remove } onClose={ () => setAsk( false ) }>
									<p>{ __( 'You lose the proof that you answered in time. Delete only tests, duplicates and spam: closed requests are removed automatically.', 'opengdpr' ) }</p>
								</Confirm>
							) }
						</Fragment>
					);
				} }
			</Loaded>
		</div>
	);
}

/* Entering a request by hand */

function Add( { types, channels, onClose, onSaved } ) {
	const today = new Date( Date.now() - new Date().getTimezoneOffset() * 60000 ).toISOString().slice( 0, 10 );
	const [ v, setV ] = useState( { type: 'access', name: '', email: '', channel: 'email', received_at: today, message: '', order_id: '', notify: true, locale: admin.locales[ 0 ] } );
	const [ error, setError ] = useState( '' );
	const [ busy, setBusy ] = useState( false );
	const set = ( key ) => ( value ) => setV( ( s ) => ( { ...s, [ key ]: value } ) );
	const save = async () => {
		setBusy( true );
		setError( '' );
		try {
			const r = await post( '/requests', { ...v, notify: v.notify && !! v.email } );
			toast( __( 'Request saved', 'opengdpr' ) );
			onSaved( r.id );
		} catch ( e ) {
			setError( errorText( e ) );
			setBusy( false );
		}
	};
	const options = ( map, skip = [] ) => Object.entries( map ).filter( ( [ k ] ) => ! skip.includes( k ) ).map( ( [ value, label ] ) => ( { value, label } ) );
	return (
		<Modal
			title={ __( 'Enter a request', 'opengdpr' ) }
			onClose={ onClose }
			footer={ <Fragment><Button onClick={ onClose }>{ __( 'Cancel', 'opengdpr' ) }</Button><Button kind="primary" busy={ busy } onClick={ save }>{ __( 'Save request', 'opengdpr' ) }</Button></Fragment> }
		>
			<div className="og-stack">
				<p className="og-muted">{ __( 'A request made by phone, letter or e-mail counts as much as one from the form. Enter it here so that you do not miss the date.', 'opengdpr' ) }</p>
				{ error && <Notice tone="fail">{ error }</Notice> }
				<Select label={ __( 'What does the person want?', 'opengdpr' ) } value={ v.type } onChange={ set( 'type' ) } options={ options( types, admin.shop ? [] : [ 'withdrawal' ] ) } />
				<div className="og-grid">
					<Text label={ __( 'Name', 'opengdpr' ) } value={ v.name } onChange={ set( 'name' ) } />
					<Text label={ __( 'E-mail', 'opengdpr' ) } type="email" value={ v.email } onChange={ set( 'email' ) } />
					<Select label={ __( 'How did it arrive?', 'opengdpr' ) } value={ v.channel } onChange={ set( 'channel' ) } options={ options( channels, [ 'web', 'account' ] ) } />
					<Text label={ __( 'When did it arrive?', 'opengdpr' ) } type="date" max={ today } value={ v.received_at } onChange={ set( 'received_at' ) } help={ __( 'The deadline counts from this day.', 'opengdpr' ) } />
					{ v.type === 'withdrawal' && <Text label={ __( 'Order number', 'opengdpr' ) } inputMode="numeric" value={ v.order_id } onChange={ set( 'order_id' ) } /> }
					{ admin.locales.length > 1 && <Select label={ __( 'Language for messages', 'opengdpr' ) } value={ v.locale } onChange={ set( 'locale' ) } options={ admin.locales.map( ( l ) => ( { value: l, label: localeName( l ) } ) ) } /> }
				</div>
				<Area label={ __( 'What they said or wrote', 'opengdpr' ) } optional value={ v.message } onChange={ set( 'message' ) } />
				<Check label={ __( 'Send them an e-mail to confirm that you received it', 'opengdpr' ) } checked={ v.notify && !! v.email } disabled={ ! v.email } onChange={ set( 'notify' ) } />
			</div>
		</Modal>
	);
}

/* The public form */

export function CopyCode( { code, label } ) {
	const [ done, setDone ] = useState( false );
	const copy = async () => {
		try {
			await navigator.clipboard.writeText( code );
			setDone( true );
			setTimeout( () => setDone( false ), 2000 );
		} catch ( e ) {
			toast( __( 'Your browser did not allow copying. Select the text and copy it.', 'opengdpr' ), 'error' );
		}
	};
	return (
		<div className="og-copy">
			<code>{ code }</code>
			<Button small icon={ done ? 'check' : 'copy' } onClick={ copy } aria-label={ label }>{ done ? __( 'Copied', 'opengdpr' ) : __( 'Copy', 'opengdpr' ) }</Button>
		</div>
	);
}

function PublicForm( { which, info, reload, title, what, pageTitle } ) {
	const [ busy, setBusy ] = useState( false );
	const [ name, setName ] = useState( pageTitle );
	const enable = async () => {
		setBusy( true );
		try {
			await post( '/settings/requests', { [ which === 'withdrawal' ? 'withdrawal_enabled' : 'enabled' ]: 1 } );
			await reload();
		} catch ( e ) {
			toast( errorText( e ), 'error' );
		}
		setBusy( false );
	};
	const create = async () => {
		setBusy( true );
		try {
			const page = await window.wp.apiFetch( { path: '/wp/v2/pages', method: 'POST', data: { title: name, status: 'publish', content: `<!-- wp:wpog/${ which } /-->` } } );
			await post( '/settings/general', { [ which + '_page_id' ]: page.id } );
			await reload();
			toast( __( 'Page published', 'opengdpr' ) );
		} catch ( e ) {
			toast( errorText( e ), 'error' );
		}
		setBusy( false );
	};
	const online = info.enabled && info.has_form;
	return (
		<section className={ 'og-pubform' + ( online ? ' is-online' : '' ) }>
			<header>
				<h2>{ title }</h2>
				<p>{ what }</p>
			</header>
			{ ! info.enabled ? (
				<div className="og-stack">
					<Notice tone="warn">{ __( 'The form is turned off. People cannot use it.', 'opengdpr' ) }</Notice>
					<div><Button kind="primary" busy={ busy } onClick={ enable }>{ __( 'Turn it on', 'opengdpr' ) }</Button></div>
				</div>
			) : online ? (
				<div className="og-stack">
					<p className="og-pubform__ok"><Icon name="check" />{ __( 'The form is online', 'opengdpr' ) }</p>
					<CopyCode code={ info.url } label={ __( 'Copy the address of the form', 'opengdpr' ) } />
					<div className="og-row">
						<Button icon="external" href={ info.url } target="_blank" rel="noopener">{ __( 'Open the form', 'opengdpr' ) }</Button>
						<Button kind="ghost" icon="edit" href={ `${ admin.adminUrl.replace( 'admin.php', 'post.php' ) }?post=${ info.page_id }&action=edit` }>{ __( 'Edit the page', 'opengdpr' ) }</Button>
					</div>
				</div>
			) : (
				<div className="og-stack">
					{ info.page_id > 0 && <Notice tone="warn">{ __( 'The page you chose does not show the form. Add this code to it, or create a new page.', 'opengdpr' ) }<CopyCode code={ info.shortcode } label={ __( 'Copy the code of the form', 'opengdpr' ) } /></Notice> }
					<div className="og-addrow og-addrow--end">
						<Text label={ __( 'Title of the new page', 'opengdpr' ) } value={ name } onChange={ setName } />
						<Button kind="primary" busy={ busy } disabled={ ! name.trim() } onClick={ create }>{ __( 'Publish the page', 'opengdpr' ) }</Button>
					</div>
					<p className="og-muted">
						{ __( 'Until then the form already works here:', 'opengdpr' ) } <a href={ info.url } target="_blank" rel="noopener">{ __( 'temporary address', 'opengdpr' ) }</a>
					</p>
				</div>
			) }
			{ which === 'withdrawal' && info.shop_function_active && <Notice tone="warn">{ __( 'WooCommerce has a similar function and it is also on. Turn one of the two off, otherwise customers find two different forms.', 'opengdpr' ) }</Notice> }
		</section>
	);
}

const Forms = ( { data, reload } ) => (
	<div className="og-stack">
		<PublicForm which="requests" info={ data.pages.requests } reload={ reload } title={ __( 'Privacy requests', 'opengdpr' ) } pageTitle={ __( 'Your data, your choices', 'opengdpr' ) } what={ __( 'Anyone can ask for a copy of their data, for a correction or for deletion. The form checks the e-mail address, so you know who is writing. Link the page in your footer and privacy policy.', 'opengdpr' ) } />
		{ admin.shop && <PublicForm which="withdrawal" info={ data.pages.withdrawal } reload={ reload } title={ __( 'Withdrawal from a purchase', 'opengdpr' ) } pageTitle={ __( 'Withdraw from a purchase', 'opengdpr' ) } what={ __( 'Customers can cancel an online purchase within 14 days without giving a reason. Since 19 June 2026 shops that sell to consumers in the EU must offer it on the site, without a login.', 'opengdpr' ) } /> }
	</div>
);

/* Settings */

function RequestSettings( { values, types } ) {
	const d = useDraft( values, ( draft ) => post( '/settings/requests', draft ) );
	const s = d.draft;
	const set = ( key ) => ( v ) => d.setDraft( ( x ) => ( { ...x, [ key ]: v } ) );
	const rights = Object.entries( types ).filter( ( [ k ] ) => k !== 'withdrawal' && k !== 'complaint' );
	const days = ( list, current ) => [ ...new Set( [ ...list, current ] ) ].sort( ( a, b ) => a - b ).map( ( n ) => ( { value: n, label: sprintf( _n( '%d day', '%d days', n, 'opengdpr' ), n ) } ) );
	const years = { 0: __( 'Forever', 'opengdpr' ), 365: __( '1 year', 'opengdpr' ), 730: __( '2 years', 'opengdpr' ), 1825: __( '5 years', 'opengdpr' ), 3650: __( '10 years', 'opengdpr' ) };
	return (
		<Fragment>
			<Section title={ __( 'Privacy requests', 'opengdpr' ) }>
				<div className="og-stack">
					<Switch label={ __( 'Accept requests through the site', 'opengdpr' ) } checked={ s.enabled } onChange={ set( 'enabled' ) } />
					<Switch label={ __( 'Let registered users manage their privacy in their account', 'opengdpr' ) } help={ __( 'They see their consents, take them back and send requests without confirming their e-mail again.', 'opengdpr' ) } checked={ s.account_tab } onChange={ set( 'account_tab' ) } />
					<fieldset className="og-checks">
						<legend>{ __( 'What people can ask for', 'opengdpr' ) }</legend>
						<div>{ rights.map( ( [ k, label ] ) => <Check key={ k } label={ label } checked={ s.types.includes( k ) } onChange={ ( on ) => set( 'types' )( rights.map( ( r ) => r[ 0 ] ).filter( ( t ) => ( t === k ? on : s.types.includes( t ) ) ) ) } /> ) }</div>
						<p className="og-field__help">{ __( 'Leave them all on if you are unsure. The last one matters only if software decides about people without a human, for example on credit.', 'opengdpr' ) }</p>
					</fieldset>
				</div>
			</Section>
			{ admin.shop && (
				<Section title={ __( 'Withdrawal from purchases', 'opengdpr' ) }>
					<div className="og-stack">
						<Switch label={ __( 'Let customers cancel a purchase online', 'opengdpr' ) } help={ __( 'Required for shops that sell to consumers in the EU. Turn it off only if you sell to companies, or if everything you sell is excluded from withdrawal.', 'opengdpr' ) } checked={ s.withdrawal_enabled } onChange={ set( 'withdrawal_enabled' ) } />
						{ !! s.withdrawal_enabled && (
							<Fragment>
								<Switch label={ __( 'Allow returning only some products of an order', 'opengdpr' ) } checked={ s.withdrawal_partial } onChange={ set( 'withdrawal_partial' ) } />
								<Switch label={ __( 'Link it at the bottom of every page', 'opengdpr' ) } help={ __( 'The law wants it easy to find for the whole withdrawal period.', 'opengdpr' ) } checked={ s.withdrawal_footer } onChange={ set( 'withdrawal_footer' ) } />
								<Switch label={ __( 'Link it in the order e-mails', 'opengdpr' ) } checked={ s.withdrawal_emails } onChange={ set( 'withdrawal_emails' ) } />
								<Switch label={ __( 'Say on the product page when a product cannot be returned', 'opengdpr' ) } help={ __( 'Customers must know it before they buy.', 'opengdpr' ) } checked={ s.withdrawal_product_note } onChange={ set( 'withdrawal_product_note' ) } />
								<Switch label={ __( 'Mark the order with its own status', 'opengdpr' ) } help={ __( 'The order moves to "Withdrawal requested", so you find it in the order list.', 'opengdpr' ) } checked={ s.withdrawal_status } onChange={ set( 'withdrawal_status' ) } />
								<div className="og-grid"><Select label={ __( 'Longest delivery time', 'opengdpr' ) } value={ s.withdrawal_transit_days } onChange={ ( v ) => set( 'withdrawal_transit_days' )( Number( v ) ) } options={ days( [ 0, 3, 5, 7, 10, 14, 21, 30, 60 ], s.withdrawal_transit_days ) } help={ __( 'The 14 days start when the parcel arrives. We add this time after shipping, so the function never closes too early.', 'opengdpr' ) } /></div>
							</Fragment>
						) }
					</div>
				</Section>
			) }
			<Section title={ __( 'E-mails and storage', 'opengdpr' ) }>
				<div className="og-grid">
					<Text label={ __( 'Tell me about new requests at', 'opengdpr' ) } type="email" optional value={ s.notify_email } onChange={ set( 'notify_email' ) } help={ __( 'Empty: the e-mail in your business details.', 'opengdpr' ) } />
					<Select label={ __( 'Remind me before the deadline', 'opengdpr' ) } value={ s.reminder_days } onChange={ ( v ) => set( 'reminder_days' )( Number( v ) ) } options={ days( [ 3, 5, 7, 10, 14 ], s.reminder_days ) } />
					<Select label={ __( 'Keep closed requests for', 'opengdpr' ) } value={ s.retention_days } onChange={ ( v ) => set( 'retention_days' )( Number( v ) ) } options={ [ 365, 730, 1825, 3650, 0, ...( years[ s.retention_days ] ? [] : [ s.retention_days ] ) ].map( ( n ) => ( { value: n, label: years[ n ] || sprintf( _n( '%d day', '%d days', n, 'opengdpr' ), n ) } ) ) } />
				</div>
			</Section>
			<SaveBar dirty={ d.dirty } saving={ d.saving } onSave={ d.save } onDiscard={ d.discard } />
		</Fragment>
	);
}

const SettingsTab = ( { types } ) => {
	const state = useLoad( '/settings' );
	return <Loaded state={ state } lines={ 6 }>{ ( s ) => <RequestSettings values={ s.values.requests } types={ types } /> }</Loaded>;
};

/* Page */

const fromAddress = () => Number( new URLSearchParams( window.location.search ).get( 'request' ) ) || 0;

export function Requests() {
	const [ tab, setTab ] = useTab( 'inbox' );
	const [ open, setOpen ] = useState( fromAddress );
	const [ adding, setAdding ] = useState( false );
	const [ data, setData ] = useState( null );
	const first = useLoad( '/requests', { status: 'open' } );
	const info = data || first.data;

	useEffect( () => {
		const on = () => setOpen( fromAddress() );
		window.addEventListener( 'popstate', on );
		return () => window.removeEventListener( 'popstate', on );
	}, [] );
	const show = ( id ) => {
		const url = new URL( window.location.href );
		url.searchParams.delete( 'request' );
		url.hash = '';
		if ( id ) {
			url.searchParams.set( 'request', id );
		}
		window.history.pushState( null, '', url );
		window.scrollTo( 0, 0 );
		setAdding( false );
		setData( null );
		setOpen( id );
		if ( ! id ) {
			first.reload();
		}
	};
	const refresh = async () => {
		setData( null );
		await first.reload();
	};

	if ( open ) {
		return <Detail key={ open } id={ open } onBack={ () => show( 0 ) } channels={ info ? info.channels : {} } />;
	}
	return (
		<Page
			title={ __( 'Requests', 'opengdpr' ) }
			intro={ __( 'What people ask about their data and purchases, and by when you must answer.', 'opengdpr' ) }
			actions={ info && <Button icon="plus" onClick={ () => setAdding( true ) }>{ __( 'Enter a request', 'opengdpr' ) }</Button> }
		>
			<Tabs
				label={ __( 'Requests', 'opengdpr' ) }
				value={ tab }
				onChange={ setTab }
				tabs={ [
					{ id: 'inbox', label: __( 'Inbox', 'opengdpr' ), icon: 'inbox', count: info ? info.counts.open : 0 },
					{ id: 'form', label: admin.shop ? __( 'Public forms', 'opengdpr' ) : __( 'Public form', 'opengdpr' ), icon: 'form' },
					{ id: 'settings', label: __( 'Settings', 'opengdpr' ), icon: 'gear' },
				] }
			/>
			<Loaded state={ data ? { data } : first } lines={ 5 }>
				{ ( d ) => ( tab === 'form' ? <Forms data={ d } reload={ refresh } />
					: tab === 'settings' ? <SettingsTab types={ d.types } />
						: <Inbox initial={ d } onData={ setData } onOpen={ show } onAdd={ () => setAdding( true ) } setTab={ setTab } /> ) }
			</Loaded>
			{ adding && info && <Add types={ info.types } channels={ info.channels } onClose={ () => setAdding( false ) } onSaved={ show } /> }
		</Page>
	);
}
