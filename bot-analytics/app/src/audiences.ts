import type {Audience} from './apiTypes.ts';

interface AudienceText {
	label: string;
	description: string;
	/** Whole class names, so that Tailwind finds them. */
	background: string;
	fill: string;
}

export const audienceTexts: Record<Audience, AudienceText> = {
	people: {
		label: 'People',
		description: 'Everybody in a web browser.',
		background: 'bg-people',
		fill: 'fill-people',
	},
	ai_agents: {
		label: 'AI agents',
		description: 'Look something up right now, because their user asked about it.',
		background: 'bg-ai-agents',
		fill: 'fill-ai-agents',
	},
	ai_search: {
		label: 'AI search',
		description: 'Index pages, so that AI assistants can find them later.',
		background: 'bg-ai-search',
		fill: 'fill-ai-search',
	},
	ai_training: {
		label: 'AI training',
		description: 'Collect pages to train models on.',
		background: 'bg-ai-training',
		fill: 'fill-ai-training',
	},
	other_bots: {
		label: 'Other bots',
		description: 'Search engines, SEO tools and other crawlers that say who they are.',
		background: 'bg-other-bots',
		fill: 'fill-other-bots',
	},
	scripts: {
		label: 'Scripts',
		description: 'curl, HTTP libraries and clients that may be anyone.',
		background: 'bg-scripts',
		fill: 'fill-scripts',
	},
};

export const aiAudiences: readonly Audience[] = ['ai_agents', 'ai_search', 'ai_training'];
