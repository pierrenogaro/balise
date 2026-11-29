<?php

namespace App\Command;

use App\Health\SyncService;
use App\Intervals\IntervalsException;
use App\Repository\UserRepository;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

#[AsCommand(name: 'app:sync', description: 'Synchronise les données depuis Intervals.icu')]
final class SyncCommand extends Command
{
    public function __construct(private readonly UserRepository $users, private readonly SyncService $sync)
    {
        parent::__construct();
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        $failed = false;
        foreach ($this->users->findAll() as $user) {
            try {
                $done = $this->sync->sync($user);
                $io->success(($done ? 'Synchro terminée pour ' : 'Synchro déjà en cours pour ').$user->getUserIdentifier());
            } catch (IntervalsException $e) {
                if ($e->kind === IntervalsException::NOT_CONFIGURED) {
                    $io->note('Ignoré (Intervals.icu non connecté) : '.$user->getUserIdentifier());
                    continue; // un compte sans clé ne bloque pas les autres
                }
                $io->error($user->getUserIdentifier().' : '.$e->userMessage());
                $failed = true;
            }
        }

        return $failed ? Command::FAILURE : Command::SUCCESS;
    }
}
