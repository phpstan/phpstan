<?php declare(strict_types = 1);

namespace App\Tests\Integration;

use App\Infrastructure\Database\Transaction;
use App\Kernel;
use App\Sponsor\SponsorId;
use App\Sponsorship\Frequency;
use App\Sponsorship\Period;
use App\Sponsorship\Plan;
use App\Sponsorship\PortalSponsorship;
use App\Sponsorship\PortalSponsorshipRepository;
use App\Sponsorship\Sponsorship;
use App\Sponsorship\SponsorshipId;
use App\Sponsorship\SponsorshipStatus;
use App\Sponsorship\Tier;
use DateTimeImmutable;
use Doctrine\DBAL\Connection;
use Patchlevel\EventSourcing\Repository\Repository;
use Patchlevel\EventSourcing\Repository\RepositoryManager;
use PHPUnit\Framework\Attributes\CoversNothing;
use RuntimeException;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Console\Tester\CommandTester;
use Symfony\Component\DependencyInjection\ContainerInterface;

/** What the app relies on patchlevel, Doctrine and the database for. */
#[CoversNothing]
final class SavingEventsTest extends KernelTestCase
{
    private SponsorshipId $id;

    protected function setUp(): void
    {
        $connection = self::connection();
        $connection->executeStatement('DELETE FROM event_store');
        $connection->executeStatement('DELETE FROM portal_sponsorship');

        $this->id = SponsorshipId::generate();
        self::transaction()->run(function (): void {
            self::repository()->save(Sponsorship::start($this->id, SponsorId::generate(), self::plan(Tier::BronzeCompany)));
        });
    }

    public function testSavesEventsAndProjectionTogether(): void
    {
        self::pay($this->id, self::period(1));

        self::assertSame(['sponsorship.started', 'sponsorship.activated'], self::recordedEvents());
        self::assertSame(SponsorshipStatus::Active, $this->portal()->status);
        self::assertEquals(self::period(1)->end, $this->portal()->paidUntil);
    }

    public function testFailureLeavesNothingBehind(): void
    {
        try {
            self::transaction()->run(function (): void {
                $sponsorship = self::repository()->load($this->id);
                $sponsorship->periodPaid(self::period(1));
                self::repository()->save($sponsorship);

                throw new RuntimeException('Something after the events failed.');
            });
            self::fail('The exception was swallowed.');
        } catch (RuntimeException $e) {
            self::assertSame('Something after the events failed.', $e->getMessage());
        }

        self::assertSame(['sponsorship.started'], self::recordedEvents());
        self::assertSame(SponsorshipStatus::Started, $this->portal()->status);

        self::pay($this->id, self::period(1));
        self::assertSame(['sponsorship.started', 'sponsorship.activated'], self::recordedEvents());
    }

    public function testSimultaneousChangeIsDecidedAgain(): void
    {
        self::pay($this->id, self::period(1));
        self::assertNotNull(self::$kernel);
        $other = new Kernel(self::$kernel->getEnvironment(), self::$kernel->isDebug());
        $other->boot();
        $otherContainer = $other->getContainer()->get('test.service_container');
        self::assertInstanceOf(ContainerInterface::class, $otherContainer);

        $attempts = 0;
        self::transaction()->run(function () use (&$attempts, $otherContainer): void {
            $attempts++;
            $sponsorship = self::repository()->load($this->id);
            if ($attempts === 1) {
                self::pay($this->id, self::period(2), $otherContainer);
            }

            $sponsorship->periodPaid(self::period(2));
            $sponsorship->change(self::plan(Tier::SmallTeam));
            self::repository()->save($sponsorship);
        });

        self::assertSame(2, $attempts);
        // the second attempt saw that the period had been paid
        self::assertSame(
            ['sponsorship.started', 'sponsorship.activated', 'sponsorship.renewed', 'sponsorship.change_scheduled'],
            self::recordedEvents(),
        );
        self::assertEquals(self::plan(Tier::SmallTeam), $this->portal()->scheduledPlan);
    }

    public function testRebuildGivesTheSameProjection(): void
    {
        self::pay($this->id, self::period(1));
        $before = $this->portal();
        self::connection()->executeStatement("UPDATE portal_sponsorship SET status = 'ended', net_price = 1");

        self::assertNotNull(self::$kernel);
        new CommandTester(new Application(self::$kernel)->find('app:projections:rebuild'))->execute([]);

        self::assertEquals($before, $this->portal());
    }

    private static function pay(SponsorshipId $id, Period $period, ?ContainerInterface $container = null): void
    {
        self::transaction($container)->run(static function () use ($id, $period, $container): void {
            $sponsorship = self::repository($container)->load($id);
            $sponsorship->periodPaid($period);
            self::repository($container)->save($sponsorship);
        });
    }

    /** @return list<mixed> */
    private static function recordedEvents(): array
    {
        return self::connection()->fetchFirstColumn('SELECT event_name FROM event_store ORDER BY playhead');
    }

    private function portal(): PortalSponsorship
    {
        $repository = self::getContainer()->get(PortalSponsorshipRepository::class);
        self::assertInstanceOf(PortalSponsorshipRepository::class, $repository);
        $sponsorship = $repository->find($this->id->toString());
        self::assertNotNull($sponsorship);

        return $sponsorship;
    }

    private static function connection(): Connection
    {
        $connection = self::getContainer()->get(Connection::class);
        self::assertInstanceOf(Connection::class, $connection);

        return $connection;
    }

    private static function transaction(?ContainerInterface $container = null): Transaction
    {
        $transaction = ($container ?? self::getContainer())->get(Transaction::class);
        self::assertInstanceOf(Transaction::class, $transaction);

        return $transaction;
    }

    /** @return Repository<Sponsorship> */
    private static function repository(?ContainerInterface $container = null): Repository
    {
        $manager = ($container ?? self::getContainer())->get('test.repository_manager');
        self::assertInstanceOf(RepositoryManager::class, $manager);

        return $manager->get(Sponsorship::class);
    }

    private static function plan(Tier $tier): Plan
    {
        return new Plan($tier, Frequency::Monthly);
    }

    private static function period(int $month): Period
    {
        return new Period(
            new DateTimeImmutable(sprintf('2027-%02d-01T00:00:00Z', $month)),
            new DateTimeImmutable(sprintf('2027-%02d-01T00:00:00Z', $month + 1)),
        );
    }
}
