<?php

namespace App\Security;

use App\Coach\AiConfig;
use App\Entity\User;
use App\Repository\ProfileRepository;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/** Donne les clés API (déchiffrées) d'un utilisateur, ou null s'il n'en a pas enregistré. */
final class CredentialsProvider
{
    public function __construct(
        private readonly ProfileRepository $profiles,
        private readonly SecretBox $box,
        #[Autowire('%env(ANTHROPIC_MODEL_COACH)%')] private readonly string $anthropicCoachModel,
        #[Autowire('%env(ANTHROPIC_MODEL_MEAL)%')] private readonly string $anthropicMealModel,
    ) {
    }

    public function intervalsFor(User $user): ?IntervalsCredentials
    {
        $profile = $this->profiles->findOneBy(['user' => $user]);
        $key = $this->box->decrypt($profile?->getIntervalsApiKeyEnc());
        $athlete = trim((string) $profile?->getIntervalsAthleteId());

        return ($key !== null && $key !== '' && $athlete !== '') ? new IntervalsCredentials($key, $athlete) : null;
    }

    /**
     * Configuration d'IA de l'utilisateur (fournisseur + clé + modèle) pour un usage : « coach » ou « meal ».
     * Modèle : celui choisi par l'utilisateur ; sinon le modèle par défaut du fournisseur.
     */
    public function aiFor(User $user, string $purpose = 'coach'): ?AiConfig
    {
        $profile = $this->profiles->findOneBy(['user' => $user]);
        $key = $this->box->decrypt($profile?->getAiApiKeyEnc());
        if ($profile === null || $key === null || $key === '') {
            return null;
        }
        $provider = $profile->getAiProvider();
        $model = $profile->getAiModel()
            ?? $provider->defaultModel($purpose)
            ?? ($purpose === 'meal' ? $this->anthropicMealModel : $this->anthropicCoachModel);

        return new AiConfig($provider, $key, $model);
    }
}
