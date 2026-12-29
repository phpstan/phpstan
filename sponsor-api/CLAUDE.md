# Sponsor API

Direct sponsorships for phpstan.org/sponsor: a Symfony app for AWS Lambda, event-sourced with patchlevel/event-sourcing on Doctrine DBAL and Amazon Aurora DSQL.

## Code rules

- `declare(strict_types = 1)`, final classes, `readonly` where possible, SOLID. Compose instead of inheriting; only extend what a library requires (aggregates, migrations, DBAL classes).
- Collaborators come through the constructor. No static state, container access, or work in constructors. Services create value objects, never the other way round.
- Code is organized by domain (`src/Sponsorship`, `src/Vat`, ...), not by class type. Put a new class into the domain that owns its behavior. `src/Infrastructure` holds what no domain owns.
- Keep business logic apart from wiring. Logic is pure: the time, VIES's answer and Stripe's data come in as arguments, DTOs and events go out.
- Only business logic has unit tests, with 100 % coverage and 100 MSI. Wiring is excluded by the suffixes in `phpunit.xml` and `infection.json5`, and has integration tests.
- Otherwise follow https://symfony.com/doc/current/best_practices.html.

## Events

- Events cannot change after launch. Never put personal data into one; refer to it by ID.
- `SponsorshipStatus` is the state machine of a sponsorship: its table lists which events may happen in which status. The aggregate and the portal projection both go through it, so an event that is not listed can be neither recorded nor read. Ask `allows()` instead of comparing statuses. Cancelled goes back to active only by `SponsorshipResumed`, before the last paid day.
- Save through `Transaction::run()`. Load the aggregate inside it, because the work runs again after a conflict. Never call another service inside it.
- A projection is a pure function from a row and an event to a row. Its `Projector` runs in the same transaction as the events. `app:projections:rebuild` must give the same rows.
- Nothing may depend on the global order of events (`event_store.id`). Aurora DSQL has no lock that would guarantee it.

## Aurora DSQL

`src/Infrastructure/Dsql` is our own DBAL driver. It does not generate schemas, so write migrations in SQL: one DDL statement each `addSql()`, `CREATE INDEX ASYNC` on DSQL, and `isTransactional()` returning false, because DSQL allows one DDL statement in a transaction. After migrating, run `app:database:wait-for-indexes`.

The `test` environment uses PostgreSQL. The `dsql` environment runs the same integration tests on a real cluster.

## Commands

```sh
composer install
bin/console doctrine:migrations:migrate -n           # APP_ENV=test
vendor/bin/phpunit                                   # DATABASE_* point to PostgreSQL
vendor/bin/phpunit --testsuite=Unit --coverage-clover=build/coverage.xml && bin/check-coverage build/coverage.xml
vendor/bin/infection --threads=max                  # after cache:warmup, as PHPStan below
vendor/bin/phpunit --testsuite=Sandbox               # needs STRIPE_* of a sandbox after app:stripe:set-up, and FAKTUROID_* of a test account
APP_ENV=test bin/console cache:warmup && vendor/bin/phpstan   # also finds dead code
vendor/bin/composer-dependency-analyser
vendor/bin/phpcs
bin/generate-api-types                               # the TypeScript side of the API's DTOs
```

## Stripe

The account is shared with PHPStan Pro. Everything we create there carries `StripeCatalog::METADATA`. Prices come from `Plan`, never from Stripe. Which payment methods a sponsorship accepts is decided in `StripeSignupClient` and shown by the form.

The local webhook forwarder must not run during the `Sandbox` tests: the API behind it uses the same database and would handle the same payments.

An invoice marked as paid outside Stripe in the Dashboard counts as a bank transfer. `app:one-time-payments:abandon` runs every day and voids the invoices of one-time sponsorships that nobody has paid for a day. Stripe gives up on a first subscription payment by itself.

## Webhooks

`StripeWebhookController` checks the signature, drops what is not ours and queues a message that holds only an ID. The handler loads the current object from Stripe, because webhooks repeat and arrive in any order, and a pure `*Recorder` brings our aggregates in line with it. A fact that an aggregate already knows records no event, so handling a message again is always safe. Keep it that way: there is no list of handled events.

When one step has to follow another, its handler dispatches the next message after its own transaction, whether or not it recorded anything. A message that failed halfway is delivered again and then reaches the next step.

Everything after a webhook goes through the queue. Each message belongs to a group (`MessageGroup`), and the queue handles one message of a group at a time:

- `IssueInvoice` and `IssueCreditNote` are grouped by payment and `SyncTransfer` by sponsorship, because Fakturoid would accept two invoices for one payment. A new message that creates something in Fakturoid needs a group too.
- Messages that bring us in line with Stripe share one group. Many of them do not know their sponsorship.
- Any other message waits only for an equal one, because `EmailClient::sendOnce()` cannot tell that the same email is being sent right now.

A failed message is repeated every 3 minutes for half an hour, holds up its group meanwhile, and then goes to the dead-letter queue. Outside production `MESSENGER_TRANSPORT_DSN` is `sync://`, which has no groups, so run the local API with a single worker (no `PHP_CLI_SERVER_WORKERS`).

## Accounts

A visitor confirms their email with a code before paying (`EmailConfirmation`, a plain table, because there is no sponsor yet). The right code registers the `Sponsor`, so an account may have no sponsorship. An address with an account gets a sign-in link instead, and the API answers the same in both cases. Keep it that way: nobody may find out who has an account.

`Access` holds the links and sessions of a sponsor, as hashes. A `Token` in a link or in the cookie names its sponsor, so checking it loads one stream. `SessionAuthenticator` treats an expired session as none. Controllers ask for `#[CurrentUser] SignedInSponsor`, nullable when the page is public too.

The rate limiters in `rate_limiter.yaml` count in the database. Consume them wherever a visitor can make us send an email or call Stripe.

## Before a renewal

VIES has to confirm a VAT ID before every payment without VAT. A confirmation counts for 14 days.

- `app:renewals:check` runs every day. It checks the VAT IDs of the sponsorships that renew within 14 days, and emails the sponsor once when VAT will be added: right away when the VAT ID is not registered, 7 days before the payment when VIES does not answer.
- It also sends one more email for each renewal through Stripe (`RenewalNotice`): that the card will have expired by then, or that an annual sponsorship renews. The latter is left out while the VAT notice speaks about the same payment. A bank may replace a card without a webhook that we get, so the check asks Stripe for the current card first.
- Stripe drafts the invoice of a renewal an hour before charging it. `StripeRenewalDraftedHandler` then checks again and sets the VAT of the draft and of the subscription.

A bank may want the sponsor to confirm a renewal. Stripe then waits and does not try again, so the sponsorship is overdue like after a declined card.

`tests/Sandbox/RenewalTest.php` goes through all that with a Stripe test clock.

## Changes of tier and frequency

`Sponsorship::change()` decides what kind of change it is, and `ChangeHandler` carries it out in Stripe.

- We may change the price of a subscription in the Stripe Dashboard too, which `Sponsorship::changedInStripe()` records. Let Stripe charge the difference. A downgrade that leaves a credit there is not supported: the invoice paid from the credit is refused.
- An upgrade is paid now. Stripe calculates it: the new price for the rest of the period, less the unused time of the old plan. The billing day stays, so the month that is already paid becomes the first one of a year. The time counts from midnight UTC (`Period::changeCountsFrom()`), so that the preview and the charge are the same to the cent. The plan changes once the payment arrives. Stripe forgets an unpaid upgrade after 23 hours, and the next attempt voids it.
- Everything else starts at the renewal, through a subscription schedule. So does an upgrade on the last day, or one for less than €1, because Stripe cannot charge less than €0.50. A schedule removes the VAT unless each phase repeats the tax rates, and blocks cancelling while it is attached, so `StripeRenewalClient::setVat()` releases it once the renewal is drafted.
- VAT may be added in the middle of a period but is removed only at a renewal (`VatTreatment::afterPayingAs()`).

`tests/Sandbox/ChangeTest.php` goes through all that with a Stripe test clock, and compares what was charged with its own calculation.

## Amounts

`Tier::monthlyPrice()` is the lowest price of a tier. The sponsor may choose any whole amount from it up to the next tier (`Plan::isOffered()`), so the price is a part of the `Plan`, and a sponsor keeps theirs when a tier gets more expensive. More money for the same tier is an upgrade, less is a downgrade.

## Cancelling and resuming

A cancelled sponsorship runs until the end of the paid period, and until then the sponsor can resume it (`CancellationHandler`).

- A card that has not paid for the renewal leaves no paid period to run, so cancelling ends the sponsorship at once. The unpaid invoice is voided first, because Stripe goes on charging it after the subscription ends.
- A bank transfer runs to the end of the year if that year is paid. The sync pauses the generator, activates it again after resuming, and deletes it after the last day. If the year is not paid, the sync ends the sponsorship at once.
- We may also cancel and resume in the Stripe Dashboard. `customer.subscription.updated` comes after the portal's own calls too, so `StripeCatalog::CANCELLED_BY` on the subscription says that it was the sponsor.
- `SendEndingEmail` may be dispatched whenever something could have ended. `Sponsorship::ending()` decides whether there is anything to say.

`tests/Sandbox/CancellationTest.php` goes through that with a Stripe test clock.

## Invoices

`IssueInvoiceHandler` runs once a payment arrived. It issues the Fakturoid invoice, marks it as paid, writes its number to the Stripe invoice for the payout report of PHPStan Pro, and saves the PDF to `invoices.storage` (S3 in production, `var/invoices` elsewhere). `Invoice::nextTask()` says where to go on after an interruption. Fakturoid accepts two invoices with the same `custom_id`, so messages about one payment must never run at the same time.

## Bank transfers

An annual sponsorship from Bronze up can be paid by bank transfer in the SEPA countries (`BankTransfer`). Stripe never hears about it. The sponsorship is active at once, and a recurring generator in Fakturoid issues a proforma invoice every year. When we mark it as paid there, Fakturoid issues the invoice, dated by the day of payment.

- `SyncTransferHandler` does everything: it creates the generator, issues the extra proforma invoice for an upgrade, records what happened to them and to the invoices that followed, sends the emails, and tells the generator about another tier or VAT. It runs after each change in the portal, and `app:transfers:sync` runs it for every running transfer once a day. Repeating it changes nothing, but two must not run for one sponsorship at the same time.
- Every yearly proforma invoice copies the `custom_id` of its generator, which is the ID of the sponsorship. The one for an upgrade has `TransferUpgrade::reference()`. The invoice copies it again, so only `document_type` and `related_id` tell the two apart. The payment is named after the proforma invoice, and the `Invoice` aggregate holds the invoice.
- The tags of a proforma invoice say its tier and VAT, and the sync reads them back. Do not rename them.
- An unpaid proforma invoice makes the sponsorship overdue but never ends it. We end it by deleting the generator in Fakturoid. The sponsor is then told that the payment has not arrived.
- When a sponsorship ends, the sync cancels what is still unpaid. Cancelling a proforma invoice by hand, or marking it as uncollectible, stops the reminders.
- To take back a payment matched by mistake, delete the invoice in Fakturoid. That opens the proforma invoice again, and the next payment gets another invoice.
- Fakturoid would repeat last year's VAT, so in the 14 days before each proforma invoice the sync asks VIES and updates the generator.

`tests/Sandbox/TransferTest.php` goes through all that. The test account allows one recurring generator at a time, so no other test may create one.

## Emails

`TeamEmail` tells us in plain text about new, cancelled and ended sponsorships, about disputes to answer, and about logos to place.

`emails/` is a Maizzle project that builds the Twig templates in `templates/emails`, which are not committed. A pure class such as `PaymentEmail` decides the content, its handler sends it. `EmailId` is made of what the email is about, so that repeating a message does not send it again. A button for something in the Billing tab links to `{{ manage_url }}#billing`. `<SponsorEmail terms>` links to the terms, for the emails that confirm a new sponsorship. Add every new email to `tests/Email/SampleEmailsTest.php` and `emails/visual-tests/emails.spec.ts`.

`emails/fonts/inter.woff2` is embedded in every email, so it has only Latin characters and the weights 400 to 700. Gmail cuts messages over 102 KB. Clients without web fonts, such as Gmail and Outlook, show the next font of `--font-sans`. It was made with fonttools from `inter-latin-wght-normal.woff2` of `@fontsource-variable/inter`:

```sh
fonttools varLib.instancer inter-latin-wght-normal.woff2 wght=400:700 -o inter.ttf
pyftsubset inter.ttf --unicodes=U+0020-007E,U+00A0-00FF,U+2013,U+2014,U+2018,U+2019,U+201C,U+201D,U+2026,U+20AC --layout-features=kern,liga,calt,ccmp,mark --flavor=woff2 --output-file=emails/fonts/inter.woff2
```

```sh
cd emails && npm ci && npm run build
MAILER_DSN=smtp://127.0.0.1:1025 vendor/bin/phpunit --testsuite=Email     # to a running Mailpit
npm run test:visual                                                      # in emails/
```

The committed screenshots come from CI, because text is rendered differently elsewhere. When an email changes, take them from the `email-screenshots` artifact of the failed `Emails` job.

## Billing details and invoices in the portal

- `BillingHandler` saves new details, asks VIES about the VAT ID and tells Stripe. The address in them changes separately, because it signs the sponsor in.
- **The country and the VAT ID cannot change while a card payment is due.** Stripe has already put the VAT on that invoice, and ours takes the current details when it is issued.
- `EmailChangeController` sends a link to the new address, and the old one stays in use until the link is opened. An address with another account gets the "You already have an account" email, and the API answers the same.
- `AccountRepository::save()` keeps an address with its current owner without an error, because a rebuild goes through old addresses too. Whoever records the event checks `find()` in the same transaction.
- `PortalInvoice` is one row per payment or credit note. The row of a payment is filled from the `payment-` and the `invoice-` stream in any order, because a rebuild reads one stream after another. The portal lists it once it is paid and has a number.
- `InvoicePdfController` sends the PDF from our storage to its sponsor only. Bref needs `BREF_BINARY_RESPONSES=1` for it.

## The payment method

`PaymentMethodHandler` makes the card or the IBAN that the browser saved the default one of the Stripe subscription, and pays for an overdue renewal with it. Paying an invoice in another way does not change the default by itself. `StripeSubscriptionChangedHandler` records which one pays, also after a signup and after a change in the Dashboard.

## SEPA Direct Debit

Annual sponsorships can be paid by debit in the countries of `SepaDebit`, up to its limit. A debit takes days to arrive or fail, and nothing can stop it or change what it pays for. `DebitSent` marks that time, in which the sponsor can neither change nor cancel.

- **We send the debits of renewals and upgrades ourselves**, with `auto_advance` off. When a debit that Stripe sent by itself fails, Stripe cancels the subscription within seconds, and the sponsor could not pay in another way. `StripeRenewalClient::collectDebit()` does it once the VAT of the drafted renewal is set.
- A first debit that fails abandons the sponsorship. A failed one for an upgrade brings back the old plan, which Stripe has already replaced (`GiveUpDebitHandler`).
- A failed renewal is overdue until the sponsor pays in the portal. `app:renewals:end-unpaid` runs every day and ends the sponsorship after 30 days, unless Stripe still tries to charge a card.
- An upgrade in the last 14 days waits for the renewal, because the debit might not arrive in time.
- When a debit arrives, Stripe makes its account the default again. `StripePaymentMethodClient::useFor()` turns that off for a sponsor who chose another one in the meantime.

`tests/Sandbox/DebitTest.php` goes through that. Stripe's test IBANs answer within half a minute, in real time even on a test clock.

## Refunds and disputes

We refund in the Stripe Dashboard. `StripeMoneyReturnedHandler` loads all refunds and disputes of the payment and records them.

- Every refund and every lost dispute gets a credit note, whose `custom_id` is the ID of the refund or the dispute. Fakturoid corrects an invoice only once, so the second one is an ordinary invoice with a negative amount.
- A refund keeps the sponsorship running. A lost dispute ends it and its subscription. Banks return a SEPA debit without a dispute that we could win, so Stripe reports it as lost right away.
- A refund that fails after it succeeded is logged as an error, because we have to return the money in another way. Its credit note stays.
- The refund of a debit that is still on its way is recorded after the debit arrives.

`tests/Sandbox/ReturnTest.php` goes through that.

## BACKERS.md and logos

Nobody is listed before they say under which name, after paying on /sponsor or in the portal (`ListingHandler`). The name and the link are personal data, so `ListingNameChanged` points to a row of `listing_details`.

- `GET /backers` is public. It lists the sponsors with a running monthly or annual sponsorship, so whoever stops paying disappears by themselves.
- `.github/workflows/sponsors.yml` passes its answer to `bin/update-backers` every day, once the repository variable `SPONSOR_API_URL` is set. The script escapes what the sponsors wrote and fills the `direct-*` markers of `BACKERS.md`. It has to run without Composer and on an older PHP.
- A logo (`Logo`) is saved to `logos.storage` (S3 in production, `var/logos` elsewhere) and emailed to us, and we place it by hand. `LogoSubmitted` holds its path. A replaced logo stays in the storage. Sending the current logo again changes nothing.
- An SVG may contain scripts, so look at it before publishing it, and only use it in `<img>`. `LogoController` shows it to its sponsor only, with a `Content-Security-Policy` that stops the scripts. Bref needs `BREF_BINARY_RESPONSES=1` for it, as for the PDFs.

## The form and the portal

`website/src/js/SponsorForm*` is the form on /sponsor, and `SponsorPortal*` is /sponsor/manage. `website/src/sponsor-terms.md` has the terms and the privacy notice. They describe what the app does, so a change of prices, renewals, cancelling, refunds or stored data may have to change them too. All of it exists only when the website is built with `SPONSOR_API_URL`. To try it, run the API on port 8000 with `STRIPE_SECRET_KEY` and `STRIPE_PUBLISHABLE_KEY` of a sandbox, `MAILER_DSN` of a Mailpit and `WEBSITE_URL` for the links in emails, then in `website/`:

```sh
SPONSOR_API_URL=/sponsor-api npm run build && SPONSOR_API_URL=/sponsor-api npx vite preview --config vite.config.js
```

`SponsorshipStatus.tsx` is the first panel of the portal. Its badge says whether the sponsorship is active, and every state that is not simply active also says whether the sponsorship still runs and what to do. A new status or a new kind of payment needs its case there.

Controllers take a DTO through `#[MapRequestPayload]` and return one through `#[Serialize]`; the classes that are only returned end with `Response`. `bin/generate-api-types` turns the routes and their DTOs into `website/src/js/sponsorApiTypes.ts`, and `callSponsorApi()` accepts nothing else. Run it after changing either, CI fails when the file is out of date.

In browser scripts, wait until the Pay button stops moving before clicking it. Stripe's fields resize after they are filled, and Playwright then clicks into Stripe's iframe instead.

`website/src/js/sponsorPrices.ts` repeats the prices and VAT rules to show them. `SignupHandler` refuses a signup whose total differs.

## Infrastructure

`infra/` is an AWS CDK app in TypeScript for `eu-west-1`. It follows the conventions of `website/infra`.

| Stack | Holds |
| --- | --- |
| `PhpstanOrgSponsorsData` | The production cluster with its daily backups, and the buckets with invoice PDFs and logos |
| `PhpstanOrgSponsorsApi` | The Lambda functions, their queue, `sponsor-api.phpstan.org`, the daily commands and the alarms |
| `PhpstanOrgSponsorsTest` | The cluster and invoice bucket for tests, and the role GitHub Actions uses for them |

The `dsql` CI job runs once the repository variable `SPONSORS_TEST_DATABASE_HOST` holds the `Endpoint` output of the test stack.

### Deployment

The `Deploy` job of `.github/workflows/sponsor-api.yml` deploys every push to `2.4.x` that passed the other jobs, once the repository variable `SPONSOR_API_DEPLOY` is `true`. The package needs the built emails, `composer install --no-dev` and a warm `prod` cache, so do not deploy from a development checkout.

Before the first deploy:

1. Create the SecureStrings listed as `secrets` in `infra/lib/api-stack.ts` in Parameter Store in `eu-west-1`, under `/phpstan-org/sponsors/`. Every function fails to start while one of them is missing. After changing one, deploy again or wait until Lambda replaces the running functions.
2. The value of `STRIPE_WEBHOOK_SECRET` comes from a webhook endpoint for `https://sponsor-api.phpstan.org/stripe/webhook` with the events of `StripeWebhook::EVENTS`.

After it, confirm the email from AWS that subscribes you to the alarms, and create the products and the VAT rate in Stripe with `app:stripe:set-up`.

- `bin/migrate.php` migrates the database before the functions get the new code. The old code still runs then, so a migration must not break it: remove a column one deploy after the code stops using it.
- A rebuild is not a part of it. Run `app:projections:rebuild` by hand after a deploy that changes a projection.
- Any command runs in the console function:

```sh
aws lambda invoke --region eu-west-1 --function-name phpstan-org-sponsors-console --cli-binary-format raw-in-base64-out --payload '"app:stripe:set-up"' /dev/stdout
```

An alarm about `FailedMessages` means that a message is in the dead-letter queue. The log of the worker says why. Once that is fixed, start a redrive of the queue in the SQS console. Repeating a message is always safe.
