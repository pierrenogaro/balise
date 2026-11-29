<?php

namespace App\Command;

use App\Repository\UserRepository;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

/**
 * Donne (ou retire avec --revoke) le rôle administrateur à un compte existant.
 * C'est la porte d'entrée du tout premier admin : l'interface /admin n'existe que pour ceux qui l'ont.
 */
#[AsCommand(name: 'app:set-admin', description: 'Donne le rôle administrateur à un compte (ou le retire avec --revoke)')]
final class SetAdminCommand extends Command
{
    public function __construct(
        private readonly UserRepository $users,
        private readonly EntityManagerInterface $em,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this->addArgument('email', InputArgument::REQUIRED, 'E-mail du compte')
            ->addOption('revoke', null, InputOption::VALUE_NONE, 'Retirer le rôle administrateur au lieu de le donner');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        $email = mb_strtolower(trim((string) $input->getArgument('email')));
        $user = $this->users->findOneBy(['email' => $email]);
        if ($user === null) {
            $io->error("Aucun compte avec l'e-mail $email.");

            return Command::FAILURE;
        }

        $revoke = (bool) $input->getOption('revoke');
        $user->setAdmin(!$revoke);
        $this->em->flush();
        $io->success($revoke ? "$email n'est plus administrateur." : "$email est maintenant administrateur.");

        return Command::SUCCESS;
    }
}
