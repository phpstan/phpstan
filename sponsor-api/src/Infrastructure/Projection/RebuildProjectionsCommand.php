<?php declare(strict_types = 1);

namespace App\Infrastructure\Projection;

use App\Infrastructure\Database\Transaction;
use Patchlevel\EventSourcing\Store\Criteria\Criteria;
use Patchlevel\EventSourcing\Store\Criteria\StreamCriterion;
use Patchlevel\EventSourcing\Store\StreamStore;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Style\SymfonyStyle;
use Symfony\Component\DependencyInjection\Attribute\AutowireIterator;

/** One transaction per stream, because Aurora DSQL limits a transaction to 3,000 changed rows and five minutes. */
#[AsCommand('app:projections:rebuild', 'Rebuilds all projections from the recorded events')]
final readonly class RebuildProjectionsCommand
{
    /** @param iterable<Projector> $projectors */
    public function __construct(
        private StreamStore $store,
        private Transaction $transaction,
        #[AutowireIterator(Projector::class)]
        private iterable $projectors,
    )
    {
    }

    public function __invoke(SymfonyStyle $io): int
    {
        $streams = $this->store->streams();
        foreach ($streams as $stream) {
            $this->transaction->run(fn () => $this->rebuild($stream));
        }

        $io->success(sprintf('Rebuilt the projections of %d streams.', count($streams)));

        return Command::SUCCESS;
    }

    private function rebuild(string $stream): void
    {
        foreach ($this->projectors as $projector) {
            $projector->reset($stream);
        }

        foreach ($this->store->load(new Criteria(new StreamCriterion($stream))) as $message) {
            foreach ($this->projectors as $projector) {
                $projector->project($message);
            }
        }
    }
}
