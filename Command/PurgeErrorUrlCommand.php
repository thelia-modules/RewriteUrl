<?php

namespace RewriteUrl\Command;

use Propel\Runtime\ActiveQuery\Criteria;
use RewriteUrl\Model\RewriteurlErrorUrlQuery;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

/**
 * Deletes the 404 recorded in the error url report that have not been hit for a while.
 *
 * Urls attached to a rewriting rule are kept: they are the ones an administrator has
 * handled. The referers go with their url (ON DELETE CASCADE).
 */
#[AsCommand(
    name: 'rewriteurl:purge-error-urls',
    description: 'Delete the recorded 404 not hit for N days (url attached to a rule are kept)'
)]
class PurgeErrorUrlCommand extends Command
{
    private const DEFAULT_DAYS = 90;

    protected function configure(): void
    {
        $this
            ->addOption('days', null, InputOption::VALUE_REQUIRED, 'Delete the urls last hit more than this many days ago', (string) self::DEFAULT_DAYS)
            ->addOption('dry-run', null, InputOption::VALUE_NONE, 'Only count the rows, delete nothing')
        ;
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);

        $days = filter_var($input->getOption('days'), FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);

        if (false === $days) {
            $io->error('--days must be a positive integer.');

            return Command::INVALID;
        }

        $query = RewriteurlErrorUrlQuery::create()
            ->filterByRewriteurlRuleId(null, Criteria::ISNULL)
            ->filterByUpdatedAt(new \DateTimeImmutable("-$days days"), Criteria::LESS_THAN)
        ;

        if ($input->getOption('dry-run')) {
            $io->success(sprintf('%d url(s) would be deleted (not hit for %d days). Nothing deleted.', $query->count(), $days));

            return Command::SUCCESS;
        }

        $io->success(sprintf('%d url(s) deleted (not hit for %d days).', $query->delete(), $days));

        return Command::SUCCESS;
    }
}
