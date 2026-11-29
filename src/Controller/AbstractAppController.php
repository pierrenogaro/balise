<?php

namespace App\Controller;

use App\Entity\User;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;

/** Base commune : accès à l'utilisateur et vérification CSRF. */
abstract class AbstractAppController extends AbstractController
{
    protected function user(): User
    {
        $user = $this->getUser();
        if (!$user instanceof User) {
            throw $this->createAccessDeniedException();
        }

        return $user;
    }

    /**
     * Vérifie le jeton CSRF (formulaire : champ _token ; fetch : en-tête X-CSRF-Token).
     * Il protège contre les requêtes envoyées à ton insu depuis un autre site.
     */
    protected function requireCsrf(Request $request): void
    {
        $token = $request->headers->get('X-CSRF-Token') ?? $request->request->getString('_token');
        if (!$this->isCsrfTokenValid('app', (string) $token)) {
            throw new AccessDeniedHttpException('Jeton CSRF invalide.');
        }
    }
}
