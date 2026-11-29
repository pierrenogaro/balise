<?php

namespace App\Command;

use App\Entity\User;
use App\Repository\UserRepository;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Question\Question;
use Symfony\Component\Console\Style\SymfonyStyle;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;

/**
 * Crée (ou met à jour) l'unique compte de connexion.
 * Il n'y a volontairement PAS de page d'inscription : personne d'autre ne peut se créer un compte.
 */
#[AsCommand(name: 'app:create-user', description: 'Crée ou met à jour le compte de connexion')]
final class CreateUserCommand extends Command
{
    public function __construct(
        private readonly UserRepository $users,
        private readonly EntityManagerInterface $em,
        private readonly UserPasswordHasherInterface $hasher,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this->addArgument('email', InputArgument::REQUIRED, 'E-mail de connexion')
            ->addArgument('password', InputArgument::OPTIONAL, 'Mot de passe (demandé en saisie masquée si absent)');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        $email = mb_strtolower(trim((string) $input->getArgument('email')));
        $password = $input->getArgument('password');

        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $io->error('E-mail invalide.');

            return Command::FAILURE;
        }
        if ($password === null) {
            $question = (new Question('Mot de passe (12 caractères minimum) : '))->setHidden(true);
            $password = $io->askQuestion($question);
        }
        if (!is_string($password) || mb_strlen($password) < 12) {
            $io->error('Le mot de passe doit faire au moins 12 caractères.');

            return Command::FAILURE;
        }

        $user = $this->users->findOneBy(['email' => $email]) ?? (new User())->setEmail($email);
        $user->setPassword($this->hasher->hashPassword($user, $password));
        $this->em->persist($user);
        $this->em->flush();

        $io->success("Compte prêt pour $email.");

        return Command::SUCCESS;
    }
}
