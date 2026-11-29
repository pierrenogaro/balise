<?php

namespace App\Admin;

use App\Kernel;
use Doctrine\DBAL\Connection;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * Les chiffres de l'interface d'administration, lus en SQL.
 *
 * Règle de confidentialité : on ne compte et on ne date que des COMPTES et de l'ACTIVITÉ (combien de repas,
 * quand la dernière connexion…). Jamais le CONTENU de santé (mesures, repas, messages du coach, clés API).
 * Analogie : un gérant d'immeuble voit combien de locataires il y a et s'ils sont à jour, pas ce qu'ils ont chez eux.
 */
final class AdminStats
{
    /** Tables dont on affiche le NOMBRE de lignes (liste fermée : aucun nom de table ne vient de l'utilisateur). */
    private const VOLUME_TABLES = [
        'wellness_day' => 'Jours de santé synchronisés',
        'activity' => 'Séances (montre)',
        'workout_session' => 'Séances de musculation',
        'workout_set' => 'Séries de musculation',
        'routine' => 'Routines',
        'meal' => 'Repas',
        'water_log' => 'Prises d\'eau',
        'habit' => 'Habitudes',
        'habit_log' => 'Jours d\'habitudes cochés',
        'daily_report' => 'Bilans du jour',
        'coach_message' => 'Messages du coach',
    ];

    private const SORTS = ['inscription', 'email', 'connexion', 'activite'];

    public function __construct(
        private readonly Connection $db,
        #[Autowire('%kernel.environment%')] private readonly string $environment,
        #[Autowire('%kernel.debug%')] private readonly bool $debug,
        #[Autowire('%env(bool:REGISTRATION_OPEN)%')] private readonly bool $registrationOpen,
    ) {
    }

    private static function sql(\DateTimeImmutable $d): string
    {
        return $d->format('Y-m-d H:i:s');
    }

    /**
     * @return array<string, int|string|null>
     */
    public function overview(?\DateTimeImmutable $now = null): array
    {
        $now ??= new \DateTimeImmutable();
        $accounts = $this->db->fetchAssociative(
            'SELECT COUNT(*) AS total,
                    COUNT(*) FILTER (WHERE created_at >= :d7) AS new7,
                    COUNT(*) FILTER (WHERE created_at >= :d30) AS new30,
                    COUNT(*) FILTER (WHERE last_seen_at >= :today) AS active_today,
                    COUNT(*) FILTER (WHERE last_seen_at >= :d7) AS active7,
                    COUNT(*) FILTER (WHERE last_seen_at >= :d30) AS active30,
                    COUNT(*) FILTER (WHERE last_login_at IS NULL) AS never_logged,
                    COUNT(*) FILTER (WHERE disabled_at IS NOT NULL) AS disabled,
                    COUNT(*) FILTER (WHERE roles::text LIKE \'%ROLE_ADMIN%\') AS admins
             FROM "user"',
            ['d7' => self::sql($now->modify('-7 days')), 'd30' => self::sql($now->modify('-30 days')), 'today' => self::sql($now->setTime(0, 0))],
        ) ?: [];
        $connections = $this->db->fetchAssociative(
            'SELECT COUNT(*) FILTER (WHERE intervals_api_key_enc IS NOT NULL) AS intervals,
                    COUNT(*) FILTER (WHERE ai_api_key_enc IS NOT NULL) AS ai,
                    COUNT(*) FILTER (WHERE daily_report_enabled) AS reports
             FROM profile',
        ) ?: [];
        $sync = $this->db->fetchAssociative('SELECT COUNT(*) FILTER (WHERE status = \'error\') AS sync_errors, MAX(last_synced_at) AS last_sync FROM sync_state') ?: [];

        return [...array_map('intval', $accounts), ...array_map('intval', $connections), 'sync_errors' => (int) ($sync['sync_errors'] ?? 0), 'last_sync' => $sync['last_sync'] ?? null, 'registration_open' => (int) $this->registrationOpen];
    }

    /** @return array<string, array{label: string, count: int}> */
    public function volumes(): array
    {
        $out = [];
        foreach (self::VOLUME_TABLES as $table => $label) {
            $out[$table] = ['label' => $label, 'count' => (int) $this->db->fetchOne("SELECT COUNT(*) FROM $table")];
        }

        return $out;
    }

    /**
     * Inscriptions par jour sur la période (un 0 pour les jours sans inscription : c'est une vraie valeur ici).
     *
     * @return array{values: list<float>, labels: list<string>}
     */
    public function signupsPerDay(int $days = 30, ?\DateTimeImmutable $today = null): array
    {
        $today = ($today ?? new \DateTimeImmutable('today'))->setTime(0, 0);
        $since = $today->modify('-'.($days - 1).' days');
        $perDay = $this->db->fetchAllKeyValue('SELECT created_at::date::text AS d, COUNT(*) FROM "user" WHERE created_at >= :since GROUP BY d', ['since' => self::sql($since)]);

        $values = $labels = [];
        for ($i = $days - 1; $i >= 0; --$i) {
            $date = $today->modify("-$i days");
            $values[] = (float) ($perDay[$date->format('Y-m-d')] ?? 0);
            $labels[] = $date->format('d/m');
        }

        return ['values' => $values, 'labels' => $labels];
    }

    /**
     * Liste paginée des utilisateurs, avec recherche (e-mail ou prénom) et tri.
     *
     * @return array{rows: list<array<string, mixed>>, total: int, pages: int, page: int, sort: string}
     */
    public function users(string $query, string $sort, int $page, int $perPage = 25): array
    {
        $sort = in_array($sort, self::SORTS, true) ? $sort : 'inscription';
        $order = match ($sort) {
            'email' => 'u.email ASC',
            'connexion' => 'u.last_login_at DESC NULLS LAST, u.id DESC',
            'activite' => 'u.last_seen_at DESC NULLS LAST, u.id DESC',
            default => 'u.created_at DESC, u.id DESC',
        };

        $params = [];
        $where = '';
        $query = trim($query);
        if ($query !== '') {
            $where = 'WHERE LOWER(u.email) LIKE :q OR LOWER(COALESCE(u.first_name, \'\')) LIKE :q';
            $params['q'] = '%'.mb_strtolower(addcslashes($query, '%_\\')).'%';
        }

        $total = (int) $this->db->fetchOne("SELECT COUNT(*) FROM \"user\" u $where", $params);
        $pages = max(1, (int) ceil($total / $perPage));
        $page = max(1, min($page, $pages));

        $rows = $this->db->fetchAllAssociative(
            "SELECT u.id, u.email, u.first_name, u.created_at, u.last_login_at, u.last_seen_at, u.disabled_at,
                    (u.roles::text LIKE '%ROLE_ADMIN%') AS is_admin,
                    (p.intervals_api_key_enc IS NOT NULL) AS has_intervals,
                    (p.ai_api_key_enc IS NOT NULL) AS has_ai,
                    s.status AS sync_status, s.last_synced_at
             FROM \"user\" u
             LEFT JOIN profile p ON p.user_id = u.id
             LEFT JOIN sync_state s ON s.user_id = u.id
             $where ORDER BY $order LIMIT :limit OFFSET :offset",
            [...$params, 'limit' => $perPage, 'offset' => ($page - 1) * $perPage],
        );

        return ['rows' => array_map($this->hydrateDates(...), $rows), 'total' => $total, 'pages' => $pages, 'page' => $page, 'sort' => $sort];
    }

    /**
     * La fiche d'un compte : infos de compte, connexions, et NOMBRE d'éléments par type (jamais leur contenu).
     *
     * @return array{account: array<string, mixed>, counts: array<string, array{label: string, count: int}>}|null
     */
    public function userDetail(int $id): ?array
    {
        $account = $this->db->fetchAssociative(
            'SELECT u.id, u.email, u.first_name, u.created_at, u.last_login_at, u.last_seen_at, u.disabled_at,
                    u.terms_accepted_at, u.health_consent_at, (u.roles::text LIKE \'%ROLE_ADMIN%\') AS is_admin,
                    (p.intervals_api_key_enc IS NOT NULL) AS has_intervals, (p.ai_api_key_enc IS NOT NULL) AS has_ai,
                    p.ai_provider, p.daily_report_enabled,
                    s.status AS sync_status, s.last_synced_at, s.last_error
             FROM "user" u
             LEFT JOIN profile p ON p.user_id = u.id
             LEFT JOIN sync_state s ON s.user_id = u.id
             WHERE u.id = :id',
            ['id' => $id],
        );
        if ($account === false) {
            return null;
        }

        $counts = [];
        foreach (self::VOLUME_TABLES as $table => $label) {
            // habit_log n'a pas de colonne user_id : on passe par l'habitude.
            $sql = $table === 'habit_log'
                ? 'SELECT COUNT(*) FROM habit_log l JOIN habit h ON h.id = l.habit_id WHERE h.user_id = :id'
                : "SELECT COUNT(*) FROM $table WHERE user_id = :id";
            $counts[$table] = ['label' => $label, 'count' => (int) $this->db->fetchOne($sql, ['id' => $id])];
        }

        return ['account' => $this->hydrateDates($account), 'counts' => $counts];
    }

    /** Nombre d'administrateurs ACTIFS (non suspendus) : on ne retire jamais le dernier. */
    public function activeAdminCount(): int
    {
        return (int) $this->db->fetchOne('SELECT COUNT(*) FROM "user" WHERE roles::text LIKE \'%ROLE_ADMIN%\' AND disabled_at IS NULL');
    }

    /**
     * @return array<string, mixed>
     */
    public function system(): array
    {
        $lastSync = $this->db->fetchOne('SELECT MAX(last_synced_at) FROM sync_state');
        $connected = (int) $this->db->fetchOne('SELECT COUNT(*) FROM profile WHERE intervals_api_key_enc IS NOT NULL');

        return [
            'php' => PHP_VERSION,
            'symfony' => Kernel::VERSION,
            'environment' => $this->environment,
            'debug' => $this->debug,
            'timezone' => date_default_timezone_get(),
            'server_time' => new \DateTimeImmutable(),
            'registration_open' => $this->registrationOpen,
            'db_version' => (string) $this->db->fetchOne('SHOW server_version'),
            'db_size' => (int) $this->db->fetchOne('SELECT pg_database_size(current_database())'),
            'migrations' => (int) $this->db->fetchOne('SELECT COUNT(*) FROM doctrine_migration_versions'),
            'queues' => $this->db->fetchAllKeyValue('SELECT queue_name, COUNT(*) FROM messenger_messages GROUP BY queue_name'),
            'last_sync' => $lastSync ? new \DateTimeImmutable((string) $lastSync) : null,
            'connected_users' => $connected,
            'tables' => $this->db->fetchAllAssociative('SELECT relname AS name, n_live_tup AS rows, pg_total_relation_size(relid) AS size FROM pg_stat_user_tables ORDER BY size DESC LIMIT 12'),
        ];
    }

    /**
     * @param array<string, mixed> $row
     *
     * @return array<string, mixed>
     */
    private function hydrateDates(array $row): array
    {
        foreach (['created_at', 'last_login_at', 'last_seen_at', 'disabled_at', 'terms_accepted_at', 'health_consent_at', 'last_synced_at'] as $key) {
            if (array_key_exists($key, $row)) {
                $row[$key] = $row[$key] !== null ? new \DateTimeImmutable((string) $row[$key]) : null;
            }
        }

        return $row;
    }
}
