import '@fontsource-variable/inter';
import './app.css';
import ko from '@tko/build.reference';
import {mount} from '../../../website/src/js/tsx.ts';
import {Access} from './Access.ts';
import {AccessPage} from './AccessPage.tsx';
import {Analytics} from './Analytics.ts';
import {Box} from './Box.tsx';
import {Dropdown} from './Dropdown.tsx';
import {Layout} from './Layout.tsx';
import {TrafficChart} from './TrafficChart.tsx';

Box.register();
Dropdown.register();
TrafficChart.register();

const access = new Access();
mount('app', (
	<div>
		{ko.pureComputed(() => access.state() === 'signed_in' ? Layout(new Analytics(() => access.restart()), access) : AccessPage(access))}
	</div>
));
