import $ from 'jquery';
import ko from '@tko/build.reference';
import {initMainMenu} from './MainMenu';
import {mountComponent} from './tsx';

$(async () => {
	ko.options.deferUpdates = true;

	initMainMenu();

	// Imported only for the form, because @stripe/stripe-js contacts Stripe as soon as it is imported.
	if (document.getElementById('sponsor-form') !== null) {
		const {SponsorFormViewModel} = await import('./SponsorFormViewModel');
		mountComponent('sponsor-form', SponsorFormViewModel);
	}

	if (document.getElementById('sponsor-portal') !== null) {
		const {SponsorPortalViewModel} = await import('./SponsorPortalViewModel');
		mountComponent('sponsor-portal', SponsorPortalViewModel);
	}
});
