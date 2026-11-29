<?php

namespace App\Coach;

/** Configuration d'IA d'un utilisateur pour un usage donné : fournisseur, clé (déchiffrée en mémoire) et modèle. */
final readonly class AiConfig
{
    public function __construct(
        public AiProvider $provider,
        #[\SensitiveParameter] public string $apiKey,
        public string $model,
    ) {
    }
}
