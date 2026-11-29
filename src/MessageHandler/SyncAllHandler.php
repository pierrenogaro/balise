<?php

namespace App\MessageHandler;

use App\Health\SyncService;
use App\Intervals\IntervalsException;
use App\Message\SyncAllMessage;
use App\Repository\UserRepository;
use App\Security\CredentialsProvider;
use Psr\Log\LoggerInterface;
use Symfony\Component\Messenger\Attribute\AsMessageHandler;

#[AsMessageHandler]
final class SyncAllHandler
{
    public function __construct(
        private readonly UserRepository $users,
        private readonly SyncService $sync,
        private readonly CredentialsProvider $credentials,
        private readonly LoggerInterface $logger,
    ) {
    }

    public function __invoke(SyncAllMessage $message): void
    {
        foreach ($this->users->findAll() as $user) {
            if ($this->credentials->intervalsFor($user) === null) {
                continue; // cet utilisateur n'a pas encore branché Intervals.icu
            }
            try {
                $this->sync->sync($user);
            } catch (IntervalsException $e) {
                // L'erreur est déjà mémorisée dans SyncState ; on la journalise sans planter le worker.
                $this->logger->warning('Synchro Intervals.icu échouée : '.$e->kind);
            } catch (\Throwable $e) {
                // Un utilisateur en échec ne doit jamais empêcher la synchro des suivants.
                $this->logger->error('Synchro inattendue en échec : '.$e::class);
            }
        }
    }
}
