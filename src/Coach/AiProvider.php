<?php

namespace App\Coach;

/**
 * Fournisseurs d'IA acceptés. La liste est FIXE (pas d'URL saisie par l'utilisateur) :
 * sinon un utilisateur pourrait faire appeler n'importe quel serveur (y compris interne) par ton serveur (faille SSRF).
 *
 * Analogie : trois « prises » différentes (styles d'API) et quatre marques d'appareils qui s'y branchent.
 */
enum AiProvider: string
{
    case Anthropic = 'anthropic';
    case OpenAI = 'openai';
    case Gemini = 'gemini';
    case Mistral = 'mistral';

    public function label(): string
    {
        return match ($this) {
            self::Anthropic => 'Anthropic (Claude)',
            self::OpenAI => 'OpenAI (ChatGPT)',
            self::Gemini => 'Google (Gemini)',
            self::Mistral => 'Mistral AI',
        };
    }

    /** Format d'API : anthropic | openai (aussi utilisé par Mistral) | gemini */
    public function style(): string
    {
        return match ($this) {
            self::Anthropic => 'anthropic',
            self::OpenAI, self::Mistral => 'openai',
            self::Gemini => 'gemini',
        };
    }

    public function baseUrl(): string
    {
        return match ($this) {
            self::Anthropic => 'https://api.anthropic.com/v1/messages',
            self::OpenAI => 'https://api.openai.com/v1/chat/completions',
            self::Mistral => 'https://api.mistral.ai/v1/chat/completions',
            self::Gemini => 'https://generativelanguage.googleapis.com/v1beta/models',
        };
    }

    /** Modèles proposés par défaut (modifiables par l'utilisateur : les noms évoluent). Anthropic : voir ANTHROPIC_MODEL_* dans .env. */
    public function defaultModel(string $purpose): ?string
    {
        return match ($this) {
            self::Anthropic => null,
            self::OpenAI => $purpose === 'meal' ? 'gpt-4o-mini' : 'gpt-4o',
            self::Gemini => 'gemini-2.0-flash',
            self::Mistral => $purpose === 'meal' ? 'mistral-small-latest' : 'mistral-large-latest',
        };
    }

    /** Le fournisseur sait-il lire une photo de repas ? (Mistral : texte seul dans Balise.) */
    public function supportsVision(): bool
    {
        return $this !== self::Mistral;
    }

    public function keyPattern(): string
    {
        return match ($this) {
            self::Anthropic => '/^sk-ant-[A-Za-z0-9_\-]{16,300}$/',
            default => '/^[A-Za-z0-9_\-.]{16,300}$/',
        };
    }

    public function keyHint(): string
    {
        return match ($this) {
            self::Anthropic => 'sk-ant-…',
            self::OpenAI => 'sk-…',
            self::Gemini => 'AIza…',
            self::Mistral => 'Votre clé API Mistral',
        };
    }

    public function consoleUrl(): string
    {
        return match ($this) {
            self::Anthropic => 'https://console.anthropic.com',
            self::OpenAI => 'https://platform.openai.com/api-keys',
            self::Gemini => 'https://aistudio.google.com/apikey',
            self::Mistral => 'https://console.mistral.ai',
        };
    }
}
