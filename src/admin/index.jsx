import { h, Fragment, createRoot } from './wp';
import { Toasts } from './ui';
import { stay } from './ui/stay';
import { Overview } from './pages/overview';
import { Setup } from './pages/setup';
import { Design } from './pages/design';
import { Services } from './pages/services';
import { Connect } from './pages/connect';
import { Advertising } from './pages/advertising';
import { Codes } from './pages/codes';
import { Consents } from './pages/consents';
import { Documents } from './pages/documents';
import { Requests } from './pages/requests';
import { Records } from './pages/records';
import { Settings } from './pages/settings';

const pages = {
	'wpog': Overview,
	'wpog-setup': Setup,
	'wpog-design': Design,
	'wpog-services': Services,
	'wpog-connect': Connect,
	'wpog-advertising': Advertising,
	'wpog-codes': Codes,
	'wpog-consents': Consents,
	'wpog-documents': Documents,
	'wpog-requests': Requests,
	'wpog-records': Records,
	'wpog-settings': Settings,
};

const root = document.getElementById( 'wpog-app' );
const Current = pages[ window.wpogAdmin.page ];
if ( root && Current ) {
	stay();
	createRoot( root ).render( <Fragment><Current /><Toasts /></Fragment> );
}
