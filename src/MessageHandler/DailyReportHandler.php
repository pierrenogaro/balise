<?php

namespace App\MessageHandler;

use App\Coach\DailyReportGenerator;
use App\Message\DailyReportMessage;
use App\Repository\ProfileRepository;
use Psr\Log\LoggerInterface;
use Symfony\Component\Messenger\Attribute\AsMessageHandler;

#[AsMessageHandler]
final class DailyReportHandler
{
    public function __construct(
        private readonly ProfileRepository $profiles,
        private readonly DailyReportGenerator $generator,
        private readonly LoggerInterface $logger,
    ) {
    }

    public function __invoke(DailyReportMessage $message): void
    {
        // Seuls les utilisateurs qui ont ACTIVÉ l'option reçoivent un bilan automatique (consentement à l'envoi quotidien à l'IA).
        foreach ($this->profiles->findBy(['dailyReportEnabled' => true]) as $profile) {
            try {
                $this->generator->generate($profile->getUser());
            } catch (\Throwable $e) {
                // Un utilisateur en échec ne doit jamais empêcher le bilan des suivants.
                $this->logger->error('Bilan quotidien en échec : '.$e::class);
            }
        }
    }
}
