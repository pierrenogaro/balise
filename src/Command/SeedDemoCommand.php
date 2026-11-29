<?php

namespace App\Command;

use App\Health\DemoDataSeeder;
use App\Repository\UserRepository;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

#[AsCommand(name: 'app:seed-demo', description: 'Remplit l\'app avec 90 jours de données fictives (efface tes données santé !)')]
final class SeedDemoCommand extends Command
{
    public function __construct(private readonly UserRepository $users, private readonly DemoDataSeeder $seeder)
    {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this->addOption('yes', 'y', InputOption::VALUE_NONE, 'Ne pas demander de confirmation');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        $user = $this->users->findOneBy([]);
        if ($user === null) {
            $io->error('Crée d\'abord un compte : php bin/console app:create-user ton@email.fr');

            return Command::FAILURE;
        }
        if (!$input->getOption('yes') && !$io->confirm('Ceci EFFACE les données santé, séances, repas et séries déjà en base. Continuer ?', false)) {
            return Command::SUCCESS;
        }

        $this->seeder->seed($user);
        $io->success('Données de démonstration créées.');

        return Command::SUCCESS;
    }
}
