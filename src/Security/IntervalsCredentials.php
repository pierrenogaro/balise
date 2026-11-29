<?php

namespace App\Security;

/** Clés API d'un utilisateur, déchiffrées en mémoire le temps d'une requête (jamais loguées, jamais envoyées au navigateur). */
final readonly class IntervalsCredentials
{
    public function __construct(
        #[\SensitiveParameter] public string $apiKey,
        public string $athleteId,
    ) {
    }

    /** « 123456 » devient « i123456 » (l'API attend le préfixe i). */
    public function athlete(): string
    {
        $id = trim($this->athleteId);

        return ctype_digit($id) ? 'i'.$id : $id;
    }
}
