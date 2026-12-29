// Generated from the classes in sponsor-api by sponsor-api/bin/generate-api-types. Do not edit.

export interface AccountResponse {
	billing: BillingDetails;
	paymentMethod: PaymentMethodResponse | null;
	sponsorships: SponsorshipResponse[];
	transferDueOn: string | null;
	invoices: InvoiceResponse[];
	listing: ListingResponse;
}

export interface BillingDetails {
	name: string;
	email: string;
	street: string;
	city: string;
	postalCode: string;
	country: string;
	vatId: string | null;
}

export interface BillingSavedResponse {
	renewal: Price | null;
}

export interface ChangePayload {
	plan: Plan;
	expectedTotal: number | null;
}

export interface ChangePricesResponse {
	now: UpgradePrice | null;
	renewal: Price;
}

export type Collection = 'stripe' | 'bank-transfer';

export interface ConfirmEmailPayload {
	code: string;
	billing: BillingDetails;
}

export interface EmailConfirmationResponse {
	id: string;
}

export interface EmailPayload {
	email: string;
}

export type Frequency = 'monthly' | 'annual';

export interface InvoiceResponse {
	id: string;
	number: string;
	paidOn: string;
	total: number;
	hasPdf: boolean;
	isCreditNote: boolean;
}

export interface ListingDetails {
	name: string;
	url: string | null;
}

export interface ListingResponse {
	details: ListingDetails | null;
	logoSentAt: string | null;
}

export interface LogoPayload {
	content: string;
}

export interface PaymentMethodFormResponse {
	clientSecret: string;
	due: number | null;
}

export interface PaymentMethodResponse {
	type: PaymentMethodType;
	label: string;
}

export type PaymentMethodType = 'card' | 'sepa-debit' | 'bank-transfer';

export interface PaymentResponse {
	clientSecret: string | null;
}

export interface Plan {
	tier: Tier;
	frequency: Frequency;
	price: number;
}

export interface Price {
	net: number;
	vat: number;
	total: number;
}

export interface SignInPayload {
	token: string;
}

export interface Signup {
	billing: BillingDetails;
	plan: Plan | null;
	oneTimeAmount: number | null;
	expectedTotal: number;
	method: PaymentMethodType;
}

export interface SignupFormAccountResponse {
	billing: BillingDetails;
	isSponsoring: boolean;
	lastPlan: Plan | null;
}

export interface SignupFormResponse {
	country: string | null;
	account: SignupFormAccountResponse | null;
	stripePublishableKey: string;
}

export interface SponsorshipResponse {
	plan: Plan | null;
	netPrice: number;
	status: SponsorshipStatus;
	paidUntil: string | null;
	scheduledPlan: Plan | null;
	collection: Collection | null;
	isDebitSent: boolean;
	requestedPlan: Plan | null;
	endedOn: string | null;
}

export type SponsorshipStatus = 'started' | 'pending' | 'active' | 'overdue' | 'cancelled' | 'ended' | 'abandoned';

export type Tier = 'individual-developer' | 'small-team' | 'bronze-company' | 'silver-company' | 'gold-company';

export interface UpgradePrice {
	price: Price;
	unused: number;
	paidUntil: string;
}

export interface VatIdResponse {
	answer: ViesAnswer;
}

export type ViesAnswer = 'registered' | 'not-registered' | 'unavailable';

export interface SponsorApi {
	'DELETE /account/listing': {request: undefined; response: undefined};
	'DELETE /session': {request: undefined; response: undefined};
	'DELETE /sponsorship/cancellation': {request: undefined; response: undefined};
	'DELETE /sponsorship/change': {request: undefined; response: undefined};
	'GET /account': {request: undefined; response: AccountResponse};
	'GET /account/logo': {request: undefined; response: undefined};
	[path: `GET /invoices/${string}/pdf`]: {request: undefined; response: undefined};
	'GET /signup-form': {request: undefined; response: SignupFormResponse};
	[path: `GET /sponsorship/change/${string}/${string}/${string}`]: {request: undefined; response: ChangePricesResponse};
	[path: `GET /vat-ids/${string}/${string}`]: {request: undefined; response: VatIdResponse};
	'POST /account/email': {request: EmailPayload; response: undefined};
	'POST /account/logo': {request: LogoPayload; response: undefined};
	'POST /email-confirmations': {request: EmailPayload; response: EmailConfirmationResponse};
	[path: `POST /email-confirmations/${string}`]: {request: ConfirmEmailPayload; response: undefined};
	'POST /session': {request: SignInPayload; response: undefined};
	'POST /sign-in-links': {request: EmailPayload; response: undefined};
	'POST /sponsorship/cancellation': {request: undefined; response: undefined};
	'POST /sponsorship/change': {request: ChangePayload; response: PaymentResponse};
	'POST /sponsorship/payment-method': {request: undefined; response: PaymentMethodFormResponse};
	'POST /sponsorships': {request: Signup; response: PaymentResponse};
	'PUT /account/billing': {request: BillingDetails; response: BillingSavedResponse};
	'PUT /account/email': {request: SignInPayload; response: undefined};
	'PUT /account/listing': {request: ListingDetails; response: undefined};
	'PUT /sponsorship/payment-method': {request: undefined; response: PaymentResponse};
}
