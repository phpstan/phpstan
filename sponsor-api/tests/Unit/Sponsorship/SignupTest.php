<?php declare(strict_types = 1);

namespace App\Tests\Unit\Sponsorship;

use App\Payment\PaymentMethodType;
use App\Sponsor\BillingDetails;
use App\Sponsorship\BankTransfer;
use App\Sponsorship\Frequency;
use App\Sponsorship\Plan;
use App\Sponsorship\SepaDebit;
use App\Sponsorship\Signup;
use App\Sponsorship\Tier;
use App\Tests\TestPlan;
use LogicException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Validator\Validation;

#[CoversClass(Signup::class)]
#[CoversClass(BillingDetails::class)]
#[CoversClass(Plan::class)]
#[CoversClass(Tier::class)]
#[CoversClass(Frequency::class)]
#[UsesClass(BankTransfer::class)]
#[UsesClass(SepaDebit::class)]
final class SignupTest extends TestCase
{
    public function testNetAmount(): void
    {
        self::assertSame(1200_00, self::signup(TestPlan::of(Tier::BronzeCompany, Frequency::Annual), null)->netAmount());
        self::assertSame(75_00, self::signup(null, 75_00)->netAmount());
    }

    public function testNothingToPayFor(): void
    {
        $this->expectException(LogicException::class);
        self::signup(null, null)->netAmount();
    }

    #[DataProvider('signups')]
    public function testValidation(Signup $signup, ?string $invalidField): void
    {
        $fields = [];
        foreach (Validation::createValidatorBuilder()->enableAttributeMapping()->getValidator()->validate($signup) as $violation) {
            $fields[] = $violation->getPropertyPath();
        }

        self::assertSame($invalidField === null ? [] : [$invalidField], $fields);
    }

    /** @return iterable<string, array{Signup, ?string}> */
    public static function signups(): iterable
    {
        $plan = TestPlan::of(Tier::SmallTeam, Frequency::Monthly);

        yield 'plan' => [self::signup($plan, null), null];
        yield 'neither' => [self::signup(null, null), ''];
        yield 'both' => [self::signup($plan, 50_00), ''];
        yield 'smallest amount' => [self::signup(null, 5_00), null];
        yield 'too little' => [self::signup(null, 4_00), 'oneTimeAmount'];
        yield 'largest amount' => [self::signup(null, 100_000_00), null];
        yield 'too much' => [self::signup(null, 100_001_00), 'oneTimeAmount'];
        yield 'not whole euros' => [self::signup(null, 50_50), 'oneTimeAmount'];
        yield 'Kosovo' => [self::signup($plan, null, ['country' => 'XK']), null];
        yield 'unknown country' => [self::signup($plan, null, ['country' => 'XX']), 'billing.country'];
        yield 'no country' => [self::signup($plan, null, ['country' => '']), 'billing.country'];
        yield 'invalid email' => [self::signup($plan, null, ['email' => 'nobody']), 'billing.email'];

        // the lengths of the columns in personal_data
        foreach (['name' => 200, 'street' => 200, 'city' => 100, 'postalCode' => 20, 'vatId' => 32] as $field => $length) {
            yield "longest $field" => [self::signup($plan, null, [$field => str_repeat('1', $length)]), null];
            yield "too long $field" => [self::signup($plan, null, [$field => str_repeat('1', $length + 1)]), "billing.$field"];
            yield "blank $field" => [self::signup($plan, null, [$field => ' ']), "billing.$field"];
        }

        $domain = '@' . str_repeat(str_repeat('a', 60) . '.', 3) . 'example';
        yield 'longest email' => [self::signup($plan, null, ['email' => str_repeat('a', 254 - strlen($domain)) . $domain]), null];
        yield 'too long email' => [self::signup($plan, null, ['email' => str_repeat('a', 255 - strlen($domain)) . $domain]), 'billing.email'];
    }

    #[DataProvider('methods')]
    public function testMethod(bool $isAvailable, PaymentMethodType $method, ?Plan $plan, string $country): void
    {
        self::assertSame($isAvailable, self::signup($plan, $plan === null ? 50_00 : null, ['country' => $country], $method)->isMethodAvailable());
    }

    /** @return iterable<string, array{bool, PaymentMethodType, ?Plan, string}> */
    public static function methods(): iterable
    {
        $silver = TestPlan::of(Tier::SilverCompany, Frequency::Annual);

        yield 'card' => [true, PaymentMethodType::Card, null, 'US'];
        yield 'transfer' => [true, PaymentMethodType::BankTransfer, $silver, 'CZ'];
        yield 'transfer from outside SEPA' => [false, PaymentMethodType::BankTransfer, $silver, 'US'];
        yield 'one-time transfer' => [false, PaymentMethodType::BankTransfer, null, 'CZ'];
        yield 'debit' => [true, PaymentMethodType::SepaDebit, $silver, 'DE'];
        yield 'debit where it is not common' => [false, PaymentMethodType::SepaDebit, $silver, 'CZ'];
        yield 'one-time debit' => [false, PaymentMethodType::SepaDebit, null, 'DE'];
    }

    /** @param array{name?: string, email?: string, street?: string, city?: string, postalCode?: string, country?: string, vatId?: string} $billing */
    private static function signup(?Plan $plan, ?int $oneTimeAmount, array $billing = [], PaymentMethodType $method = PaymentMethodType::Card): Signup
    {
        return new Signup(new BillingDetails(
            $billing['name'] ?? 'Name',
            $billing['email'] ?? 'name@example.com',
            $billing['street'] ?? 'Street 1',
            $billing['city'] ?? 'City',
            $billing['postalCode'] ?? '10115',
            $billing['country'] ?? 'DE',
            $billing['vatId'] ?? null,
        ), $plan, $oneTimeAmount, 0, $method);
    }
}
