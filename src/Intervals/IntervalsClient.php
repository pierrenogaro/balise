<?php

namespace App\Intervals;

use App\Security\IntervalsCredentials;
use Symfony\Contracts\HttpClient\Exception\ExceptionInterface;
use Symfony\Contracts\HttpClient\HttpClientInterface;

/**
 * Client de l'API Intervals.icu.
 *
 * Authentification : HTTP Basic, utilisateur « API_KEY », mot de passe = la clé de l'utilisateur.
 * Ce client ne garde aucune clé : elle lui est passée à chaque appel (chaque utilisateur a la sienne).
 */
final class IntervalsClient implements IntervalsClientInterface
{
    private const BASE_URL = 'https://intervals.icu/api/v1';

    public function __construct(private readonly HttpClientInterface $httpClient)
    {
    }

    public function fetchWellness(IntervalsCredentials $c, \DateTimeImmutable $from, \DateTimeImmutable $to): array
    {
        return $this->get($c, '/athlete/'.rawurlencode($c->athlete()).'/wellness', [
            'oldest' => $from->format('Y-m-d'),
            'newest' => $to->format('Y-m-d'),
        ]);
    }

    public function fetchActivities(IntervalsCredentials $c, \DateTimeImmutable $from, \DateTimeImmutable $to): array
    {
        return $this->get($c, '/athlete/'.rawurlencode($c->athlete()).'/activities', [
            'oldest' => $from->format('Y-m-d'),
            'newest' => $to->format('Y-m-d'),
        ]);
    }

    public function testConnection(IntervalsCredentials $c): ?string
    {
        $data = $this->get($c, '/athlete/'.rawurlencode($c->athlete()).'/profile');
        $name = $data['athlete']['name'] ?? $data['name'] ?? null;

        return is_string($name) ? $name : null;
    }

    /** @return array<mixed> */
    private function get(IntervalsCredentials $c, string $path, array $query = []): array
    {
        try {
            $response = $this->httpClient->request('GET', self::BASE_URL.$path, [
                'auth_basic' => ['API_KEY', trim($c->apiKey)],
                'query' => $query,
                'timeout' => 15,
            ]);
            $status = $response->getStatusCode();

            return match (true) {
                $status === 401, $status === 403 => throw new IntervalsException(IntervalsException::INVALID_KEY, 'Clé refusée'),
                $status === 404 => throw new IntervalsException(IntervalsException::NOT_FOUND, 'Athlète introuvable'),
                $status >= 400 => throw new IntervalsException(IntervalsException::UNAVAILABLE, "HTTP $status"),
                default => $response->toArray(),
            };
        } catch (ExceptionInterface $e) {
            // Réseau coupé, timeout, JSON invalide… on ne laisse pas fuiter le détail.
            throw new IntervalsException(IntervalsException::UNAVAILABLE, 'Intervals.icu injoignable', $e);
        }
    }
}
