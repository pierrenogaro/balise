<?php

namespace App\Admin;

use Symfony\Component\Validator\Constraints as Assert;

/** Formulaire de suppression d'un compte : l'admin doit retaper l'e-mail du compte pour confirmer. */
final readonly class ConfirmEmailPayload
{
    public function __construct(
        #[Assert\Length(max: 180)]
        public string $confirm = '',
    ) {
    }
}
