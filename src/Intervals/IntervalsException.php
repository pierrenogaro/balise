<?php

namespace App\Intervals;

/** Erreur lors d'un appel à Intervals.icu, avec un type lisible pour l'interface. */
final class IntervalsException extends \RuntimeException
{
    public const NOT_CONFIGURED = 'not_configured';
    public const INVALID_KEY = 'invalid_key';
    public const NOT_FOUND = 'not_found';
    public const UNAVAILABLE = 'unavailable';

    public function __construct(public readonly string $kind, string $message, ?\Throwable $previous = null)
    {
        parent::__construct($message, 0, $previous);
    }

    /** Message à afficher à l'utilisateur (en français, sans détail technique). */
    public function userMessage(): string
    {
        return match ($this->kind) {
            self::NOT_CONFIGURED => 'Intervals.icu n\'est pas connecté : ajoutez votre clé API dans Réglages → Connexions.',
            self::INVALID_KEY => 'Clé API Intervals.icu refusée. Vérifiez-la dans Intervals.icu (Paramètres → Paramètres développeur), puis mettez-la à jour dans Réglages → Connexions.',
            self::NOT_FOUND => 'Athlète introuvable : vérifiez votre ID athlète dans Réglages → Connexions (de la forme i123456).',
            default => 'Intervals.icu est momentanément indisponible. Réessayez dans quelques minutes.',
        };
    }
}
