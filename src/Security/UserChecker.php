<?php

namespace App\Security;

use App\Entity\User;
use Symfony\Component\Security\Core\Authentication\Token\TokenInterface;
use Symfony\Component\Security\Core\Exception\CustomUserMessageAccountStatusException;
use Symfony\Component\Security\Core\User\UserCheckerInterface;
use Symfony\Component\Security\Core\User\UserInterface;

/**
 * Le « videur » de la connexion : un compte suspendu par un administrateur ne peut plus se connecter.
 * (Les sessions déjà ouvertes sont coupées par ActivityTracker à la page suivante.)
 */
final class UserChecker implements UserCheckerInterface
{
    public const SUSPENDED_MESSAGE = 'Ce compte est suspendu. Contactez l\'administrateur du site.';

    public function checkPreAuth(UserInterface $user): void
    {
        if ($user instanceof User && $user->isDisabled()) {
            throw new CustomUserMessageAccountStatusException(self::SUSPENDED_MESSAGE);
        }
    }

    public function checkPostAuth(UserInterface $user, ?TokenInterface $token = null): void
    {
    }
}
