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
	'liberonda-privacy': Overview,
	'liberonda-privacy-setup': Setup,
	'liberonda-privacy-design': Design,
	'liberonda-privacy-services': Services,
	'liberonda-privacy-connect': Connect,
	'liberonda-privacy-advertising': Advertising,
	'liberonda-privacy-codes': Codes,
	'liberonda-privacy-consents': Consents,
	'liberonda-privacy-documents': Documents,
	'liberonda-privacy-requests': Requests,
	'liberonda-privacy-records': Records,
	'liberonda-privacy-settings': Settings,
};

const root = document.getElementById( 'lbp-app' );
const Current = pages[ window.liberondaPrivacyAdmin.page ];
if ( root && Current ) {
	stay();
	createRoot( root ).render( <Fragment><Current /><Toasts /></Fragment> );
}
