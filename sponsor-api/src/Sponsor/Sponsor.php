<?php declare(strict_types = 1);

namespace App\Sponsor;

use App\Sponsor\Event\BillingDetailsChanged;
use App\Sponsor\Event\CardUpdatedByBank;
use App\Sponsor\Event\EmailChanged;
use App\Sponsor\Event\EmailChangeRequested;
use App\Sponsor\Event\MandateRevoked;
use App\Sponsor\Event\PaymentMethodChanged;
use App\Sponsor\Event\SponsorErased;
use App\Sponsor\Event\SponsorRegistered;
use App\Sponsor\Event\StripeCustomerLinked;
use App\Sponsor\Event\VatIdChecked;
use App\Vat\VatTreatment;
use App\Vat\ViesAnswer;
use DateTimeImmutable;
use LogicException;
use Patchlevel\EventSourcing\Aggregate\BasicAggregateRoot;
use Patchlevel\EventSourcing\Attribute\Aggregate;
use Patchlevel\EventSourcing\Attribute\Apply;
use Patchlevel\EventSourcing\Attribute\Id;

/** What the sponsor asks for is refused with SponsorRefused when not allowed. What Stripe and VIES report is recorded once. */
#[Aggregate('sponsor')]
final class Sponsor extends BasicAggregateRoot
{
    /** VIES can be down on the day of a payment, so an answer from the days before it counts too. */
    public const string VAT_ID_CONFIRMATION_LASTS = '14 days';

    private const string EMAIL_LINK_LASTS = '+24 hours';

    #[Id]
    private SponsorId $id;

    private PersonalDataId $detailsId;

    private string $country;

    /** When VIES last confirmed the VAT ID in the current details. */
    private ?DateTimeImmutable $vatIdConfirmedAt = null;

    private ?string $stripeCustomerId = null;

    private ?PaymentMethod $paymentMethod = null;

    /** Null once the mandate is revoked, and for cards. */
    private ?string $validMandate = null;

    private ?EmailChangeRequested $emailChange = null;

    private bool $erased = false;

    public static function register(SponsorId $id, PersonalDataId $detailsId, string $country): self
    {
        $self = new self();
        $self->recordThat(new SponsorRegistered($id, $detailsId, $country));

        return $self;
    }

    /** The current billing details, in PersonalDataRepository. */
    public function detailsId(): PersonalDataId
    {
        return $this->detailsId;
    }

    /** Null before the first payment. */
    public function stripeCustomerId(): ?string
    {
        return $this->stripeCustomerId;
    }

    public function linkStripeCustomer(string $stripeCustomerId): void
    {
        if ($this->stripeCustomerId === $stripeCustomerId) {
            return;
        }

        if ($this->stripeCustomerId !== null) {
            throw new LogicException('The sponsor already has another Stripe customer.');
        }

        $this->recordThat(new StripeCustomerLinked($stripeCustomerId));
    }

    public function changeBillingDetails(PersonalDataId $detailsId, string $country): void
    {
        $this->assertNotErased();
        $this->recordThat(new BillingDetailsChanged($detailsId, $country));
    }

    /** An answer about details that were replaced in the meantime says nothing about the current VAT ID. */
    public function vatIdChecked(PersonalDataId $detailsId, bool $registered, DateTimeImmutable $checkedAt, ?string $consultationNumber): void
    {
        if (!$this->erased && $detailsId->toString() === $this->detailsId->toString()) {
            $this->recordThat(new VatIdChecked($detailsId, $registered, $checkedAt, $consultationNumber));
        }
    }

    /** Whether VIES knew the VAT ID in the current details shortly before the payment. */
    public function isVatIdConfirmed(DateTimeImmutable $paymentAt): bool
    {
        return $this->vatIdConfirmedAt !== null && $this->vatIdConfirmedAt >= $paymentAt->modify('-' . self::VAT_ID_CONFIRMATION_LASTS);
    }

    /** Without a confirmed VAT ID, we charge VAT. */
    public function vatTreatment(DateTimeImmutable $paymentAt): VatTreatment
    {
        return VatTreatment::decide($this->country, $this->isVatIdConfirmed($paymentAt) ? ViesAnswer::Registered : null);
    }

    /** Replaces an earlier request, whose link then stops working. */
    public function requestEmailChange(PersonalDataId $emailId, string $linkHash, DateTimeImmutable $now): void
    {
        $this->assertNotErased();
        $this->recordThat(new EmailChangeRequested($emailId, $linkHash, $now->modify(self::EMAIL_LINK_LASTS)));
    }

    /** Where the new address is, in PersonalDataRepository. */
    public function requestedEmailId(string $linkHash, DateTimeImmutable $now): PersonalDataId
    {
        if ($this->emailChange === null || !hash_equals($this->emailChange->linkHash, $linkHash) || $now >= $this->emailChange->expiresAt) {
            throw new SponsorRefused('The link is no longer valid.');
        }

        return $this->emailChange->emailId;
    }

    /** @param PersonalDataId $detailsId the current details with the new address */
    public function confirmEmailChange(string $linkHash, PersonalDataId $detailsId, DateTimeImmutable $now): void
    {
        $this->requestedEmailId($linkHash, $now);
        $this->recordThat(new EmailChanged($detailsId));
    }

    /** Null before the first payment by card. */
    public function paymentMethod(): ?PaymentMethod
    {
        return $this->paymentMethod;
    }

    public function paymentMethodChanged(PaymentMethod $paymentMethod): void
    {
        if (!$this->erased && $this->paymentMethod?->stripeId !== $paymentMethod->stripeId) {
            $this->recordThat(new PaymentMethodChanged($paymentMethod));
        }
    }

    public function cardUpdatedByBank(PaymentMethod $card): void
    {
        if ($this->erased || $this->paymentMethod?->stripeId !== $card->stripeId) {
            return;
        }

        $known = [$this->paymentMethod->lastFour, $this->paymentMethod->expiryMonth, $this->paymentMethod->expiryYear];
        if ($known !== [$card->lastFour, $card->expiryMonth, $card->expiryYear]) {
            $this->recordThat(new CardUpdatedByBank($card));
        }
    }

    public function mandateRevoked(string $mandateReference): void
    {
        if ($this->validMandate === $mandateReference) {
            $this->recordThat(new MandateRevoked($mandateReference));
        }
    }

    /** The caller makes sure that no sponsorship is running. */
    public function erase(DateTimeImmutable $now): void
    {
        if (!$this->erased) {
            $this->recordThat(new SponsorErased($now));
        }
    }

    private function assertNotErased(): void
    {
        if ($this->erased) {
            throw new SponsorRefused('The data of this sponsor was deleted.');
        }
    }

    #[Apply]
    protected function applyRegistered(SponsorRegistered $event): void
    {
        $this->id = $event->id;
        $this->detailsId = $event->detailsId;
        $this->country = $event->country;
    }

    #[Apply]
    protected function applyStripeCustomerLinked(StripeCustomerLinked $event): void
    {
        $this->stripeCustomerId = $event->stripeCustomerId;
    }

    #[Apply]
    protected function applyBillingDetailsChanged(BillingDetailsChanged $event): void
    {
        $this->detailsId = $event->detailsId;
        $this->country = $event->country;
        $this->vatIdConfirmedAt = null;
    }

    #[Apply]
    protected function applyVatIdChecked(VatIdChecked $event): void
    {
        $this->vatIdConfirmedAt = $event->registered ? $event->checkedAt : null;
    }

    #[Apply]
    protected function applyEmailChangeRequested(EmailChangeRequested $event): void
    {
        $this->emailChange = $event;
    }

    #[Apply]
    protected function applyEmailChanged(EmailChanged $event): void
    {
        $this->detailsId = $event->detailsId;
        $this->emailChange = null;
    }

    #[Apply]
    protected function applyPaymentMethodChanged(PaymentMethodChanged $event): void
    {
        $this->paymentMethod = $event->paymentMethod;
        $this->validMandate = $event->paymentMethod->mandateReference;
    }

    #[Apply]
    protected function applyCardUpdatedByBank(CardUpdatedByBank $event): void
    {
        $this->paymentMethod = $event->card;
    }

    #[Apply(MandateRevoked::class)]
    protected function applyMandateRevoked(): void
    {
        $this->validMandate = null;
    }

    #[Apply(SponsorErased::class)]
    protected function applyErased(): void
    {
        $this->erased = true;
        $this->emailChange = null;
        $this->validMandate = null;
    }
}
