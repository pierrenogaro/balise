<?php

namespace App\Security;

use App\Entity\User;
use Doctrine\DBAL\Connection;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpKernel\Event\RequestEvent;
use Symfony\Component\HttpKernel\KernelEvents;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Component\Security\Http\Event\LoginSuccessEvent;

/**
 * Retient QUAND chaque utilisateur s'est connecté et a été vu pour la dernière fois (page « Utilisateurs » de l'admin),
 * et coupe la session d'un compte suspendu.
 *
 * La « dernière activité » n'est écrite qu'au plus toutes les 5 minutes : on évite une écriture en base à chaque page.
 */
final class ActivityTracker
{
    private const THROTTLE = '-5 minutes';

    public function __construct(
        private readonly Connection $db,
        private readonly Security $security,
        private readonly UrlGeneratorInterface $urls,
    ) {
    }

    #[AsEventListener]
    public function onLogin(LoginSuccessEvent $event): void
    {
        $user = $event->getUser();
        if (!$user instanceof User) {
            return;
        }
        $now = (new \DateTimeImmutable())->format('Y-m-d H:i:s');
        $this->db->executeStatement('UPDATE "user" SET last_login_at = :now, last_seen_at = :now WHERE id = :id', ['now' => $now, 'id' => $user->getId()]);
    }

    /** Après le pare-feu (priorité 8) : l'utilisateur connecté est déjà connu. */
    #[AsEventListener(event: KernelEvents::REQUEST, priority: -10)]
    public function onRequest(RequestEvent $event): void
    {
        if (!$event->isMainRequest()) {
            return;
        }
        $user = $this->security->getUser();
        if (!$user instanceof User) {
            return;
        }

        // Compte suspendu pendant qu'il était connecté : on ferme sa session tout de suite.
        if ($user->isDisabled()) {
            $this->security->logout(false);
            $event->setResponse(new RedirectResponse($this->urls->generate('app_login')));

            return;
        }

        $seen = $user->getLastSeenAt();
        if ($seen !== null && $seen > new \DateTimeImmutable(self::THROTTLE)) {
            return;
        }
        $this->db->executeStatement('UPDATE "user" SET last_seen_at = :now WHERE id = :id', ['now' => (new \DateTimeImmutable())->format('Y-m-d H:i:s'), 'id' => $user->getId()]);
    }
}
