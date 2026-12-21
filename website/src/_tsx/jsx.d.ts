// Attributes Kita Html's JSX types are missing.
declare global {
	namespace JSX {
		interface HtmlVideoTag {
			playsinline?: boolean;
		}
	}
}

export {};
