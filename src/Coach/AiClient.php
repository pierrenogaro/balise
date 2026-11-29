<?php

namespace App\Coach;

use Symfony\Contracts\HttpClient\Exception\ExceptionInterface;
use Symfony\Contracts\HttpClient\HttpClientInterface;
use Symfony\Contracts\HttpClient\ResponseInterface;

/**
 * Client « multi-fournisseurs » : Anthropic, OpenAI, Mistral (même format qu'OpenAI) et Google Gemini.
 * La clé de l'utilisateur reste côté serveur. Deux modes : réponse complète, ou flux (streaming).
 *
 * Format interne des messages (style Anthropic) :
 *   ['role' => 'user'|'assistant', 'content' => string | list<bloc>]
 *   bloc texte : ['type' => 'text', 'text' => '…']
 *   bloc image : ['type' => 'image', 'source' => ['type' => 'base64', 'media_type' => 'image/jpeg', 'data' => '…']]
 * Chaque fournisseur reçoit ensuite SON format.
 */
class AiClient
{
    private const ANTHROPIC_VERSION = '2023-06-01';

    public function __construct(private readonly HttpClientInterface $httpClient)
    {
    }

    /**
     * @param string|list<array{type: string, text: string, cache_control?: array<string, string>}> $system
     * @param list<array{role: string, content: string|list<array<string, mixed>>}>                  $messages
     */
    public function complete(AiConfig $config, string|array $system, array $messages, int $maxTokens = 1024): string
    {
        $response = $this->request($config, $system, $messages, $maxTokens, false);

        try {
            $data = $response->toArray(false);
        } catch (ExceptionInterface $e) {
            throw new AiException('Le service IA est momentanément indisponible.', $e);
        }
        $this->assertOk($config, $response->getStatusCode());

        return $this->textFromPayload($config->provider->style(), $data);
    }

    /**
     * @param string|list<array{type: string, text: string, cache_control?: array<string, string>}> $system
     * @param list<array{role: string, content: string|list<array<string, mixed>>}>                  $messages
     *
     * @return \Generator<int, string>
     */
    public function stream(AiConfig $config, string|array $system, array $messages, int $maxTokens = 1500): \Generator
    {
        $response = $this->request($config, $system, $messages, $maxTokens, true);
        $style = $config->provider->style();

        try {
            $status = $response->getStatusCode();
            if ($status >= 400) {
                $this->assertOk($config, $status);
            }

            $buffer = '';
            $got = false;
            foreach ($this->httpClient->stream($response) as $chunk) {
                // Normalise les fins de ligne (certains serveurs envoient \r\n).
                $buffer .= str_replace("\r\n", "\n", $chunk->getContent());
                while (($pos = strpos($buffer, "\n\n")) !== false) {
                    $event = substr($buffer, 0, $pos);
                    $buffer = substr($buffer, $pos + 2);
                    $text = $this->textFromEvent($style, $event);
                    if ($text !== null && $text !== '') {
                        $got = true;
                        yield $text;
                    }
                }
            }
        } catch (ExceptionInterface $e) {
            throw new AiException('La connexion avec le service IA a été interrompue.', $e);
        }
        if (!$got) {
            throw new AiException('Le coach n\'a pas renvoyé de réponse. Réessayez dans un instant.');
        }
    }

    // ───────────────────────── Requêtes ─────────────────────────

    private function request(AiConfig $config, string|array $system, array $messages, int $maxTokens, bool $stream): ResponseInterface
    {
        $provider = $config->provider;
        $model = $config->model;
        if (!preg_match('/^[A-Za-z0-9._\-:]{1,80}$/', $model)) {
            throw new AiException('Nom de modèle invalide : vérifiez-le dans Réglages → Connexions.');
        }
        $key = trim($config->apiKey);

        [$url, $headers, $json] = match ($provider->style()) {
            'anthropic' => [
                $provider->baseUrl(),
                ['x-api-key' => $key, 'anthropic-version' => self::ANTHROPIC_VERSION],
                ['model' => $model, 'max_tokens' => $maxTokens, 'system' => $system, 'messages' => $messages, 'stream' => $stream],
            ],
            'openai' => [
                $provider->baseUrl(),
                ['Authorization' => 'Bearer '.$key],
                $this->openAiBody($provider, $model, $system, $messages, $maxTokens, $stream),
            ],
            default => [ // gemini
                $provider->baseUrl().'/'.rawurlencode($model).($stream ? ':streamGenerateContent?alt=sse' : ':generateContent'),
                ['x-goog-api-key' => $key],
                $this->geminiBody($system, $messages, $maxTokens),
            ],
        };

        try {
            return $this->httpClient->request('POST', $url, ['headers' => $headers, 'json' => $json, 'timeout' => 60]);
        } catch (ExceptionInterface $e) {
            throw new AiException('Le service IA est injoignable.', $e);
        }
    }

    /** @return array<string, mixed> */
    private function openAiBody(AiProvider $provider, string $model, string|array $system, array $messages, int $maxTokens, bool $stream): array
    {
        $out = [['role' => 'system', 'content' => $this->flattenSystem($system)]];
        foreach ($messages as $m) {
            if (is_string($m['content'])) {
                $out[] = ['role' => $m['role'], 'content' => $m['content']];
                continue;
            }
            $parts = [];
            foreach ($m['content'] as $block) {
                if (($block['type'] ?? '') === 'image') {
                    $parts[] = ['type' => 'image_url', 'image_url' => ['url' => 'data:'.$block['source']['media_type'].';base64,'.$block['source']['data']]];
                } else {
                    $parts[] = ['type' => 'text', 'text' => (string) ($block['text'] ?? '')];
                }
            }
            $out[] = ['role' => $m['role'], 'content' => $parts];
        }
        $body = ['model' => $model, 'messages' => $out, 'stream' => $stream];
        // OpenAI (modèles récents) attend max_completion_tokens ; Mistral attend max_tokens.
        $body[$provider === AiProvider::OpenAI ? 'max_completion_tokens' : 'max_tokens'] = $maxTokens;

        return $body;
    }

    /** @return array<string, mixed> */
    private function geminiBody(string|array $system, array $messages, int $maxTokens): array
    {
        $contents = [];
        foreach ($messages as $m) {
            $parts = [];
            foreach (is_string($m['content']) ? [['type' => 'text', 'text' => $m['content']]] : $m['content'] as $block) {
                $parts[] = ($block['type'] ?? '') === 'image'
                    ? ['inline_data' => ['mime_type' => $block['source']['media_type'], 'data' => $block['source']['data']]]
                    : ['text' => (string) ($block['text'] ?? '')];
            }
            $contents[] = ['role' => $m['role'] === 'assistant' ? 'model' : 'user', 'parts' => $parts];
        }

        return [
            'system_instruction' => ['parts' => [['text' => $this->flattenSystem($system)]]],
            'contents' => $contents,
            'generationConfig' => ['maxOutputTokens' => $maxTokens],
        ];
    }

    /** Les fournisseurs hors Anthropic reçoivent le prompt système en une seule chaîne. */
    private function flattenSystem(string|array $system): string
    {
        if (is_string($system)) {
            return $system;
        }

        return implode("\n\n", array_map(static fn ($b) => (string) ($b['text'] ?? ''), $system));
    }

    // ───────────────────────── Réponses ─────────────────────────

    /** @param array<string, mixed> $data */
    private function textFromPayload(string $style, array $data): string
    {
        $text = '';
        if ($style === 'anthropic') {
            foreach ($data['content'] ?? [] as $block) {
                if (($block['type'] ?? '') === 'text') {
                    $text .= $block['text'];
                }
            }
        } elseif ($style === 'openai') {
            $c = $data['choices'][0]['message']['content'] ?? '';
            $text = is_string($c) ? $c : '';
        } else {
            foreach ($data['candidates'][0]['content']['parts'] ?? [] as $p) {
                $text .= (string) ($p['text'] ?? '');
            }
        }

        return $text;
    }

    /** Extrait le texte d'un événement SSE, selon le fournisseur (sinon null). */
    private function textFromEvent(string $style, string $event): ?string
    {
        foreach (explode("\n", $event) as $line) {
            if (!str_starts_with($line, 'data:')) {
                continue;
            }
            $raw = trim(substr($line, 5));
            if ($raw === '' || $raw === '[DONE]') {
                continue;
            }
            $p = json_decode($raw, true);
            if (!is_array($p)) {
                continue;
            }
            if (($p['type'] ?? '') === 'error' || isset($p['error'])) {
                throw new AiException('Le service IA a renvoyé une erreur. Réessayez dans un instant.');
            }

            return match ($style) {
                'anthropic' => ($p['type'] ?? '') === 'content_block_delta' && ($p['delta']['type'] ?? '') === 'text_delta' ? (string) $p['delta']['text'] : null,
                'openai' => is_string($p['choices'][0]['delta']['content'] ?? null) ? $p['choices'][0]['delta']['content'] : null,
                default => $this->textFromPayload('gemini', $p) ?: null,
            };
        }

        return null;
    }

    private function assertOk(AiConfig $config, int $status): void
    {
        if ($status < 400) {
            return;
        }
        $who = $config->provider->label();
        throw new AiException(match (true) {
            $status === 401 || $status === 403 => "Clé API refusée par $who : vérifiez-la dans Réglages → Connexions.",
            $status === 429 => "Trop de requêtes (ou quota atteint) chez $who. Réessayez dans une minute.",
            $status === 404 => "Modèle introuvable chez $who : vérifiez le nom du modèle dans Réglages → Connexions.",
            $status === 400 => "Requête refusée par $who (crédit épuisé, modèle incompatible ou requête invalide) : vérifiez votre compte.",
            default => "Le service IA ($who) est momentanément indisponible.",
        });
    }
}
