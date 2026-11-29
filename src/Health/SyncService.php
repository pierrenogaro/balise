<?php

namespace App\Health;

use App\Entity\Activity;
use App\Entity\User;
use App\Entity\WellnessDay;
use App\Intervals\IntervalsClientInterface;
use App\Intervals\IntervalsException;
use App\Repository\ActivityRepository;
use App\Repository\SyncStateRepository;
use App\Repository\WellnessDayRepository;
use App\Security\CredentialsProvider;
use Doctrine\ORM\EntityManagerInterface;

/**
 * Copie les données Intervals.icu dans notre base (le « cache »).
 * Les écrans lisent toujours ce cache : ils restent rapides même si Intervals.icu est lent.
 */
final class SyncService
{
    /** On resynchronise les 90 derniers jours à chaque passage (peu coûteux, corrige les mises à jour tardives). */
    private const WINDOW_DAYS = 90;

    public function __construct(
        private readonly IntervalsClientInterface $client,
        private readonly CredentialsProvider $credentials,
        private readonly EntityManagerInterface $em,
        private readonly WellnessDayRepository $wellnessRepo,
        private readonly ActivityRepository $activityRepo,
        private readonly SyncStateRepository $stateRepo,
    ) {
    }

    /**
     * @return bool true si la synchro a eu lieu ; false si une autre synchro de ce même utilisateur est déjà en cours
     *
     * @throws IntervalsException si la synchro échoue (l'erreur est aussi mémorisée dans SyncState)
     */
    public function sync(User $user): bool
    {
        $creds = $this->credentials->intervalsFor($user);
        if ($creds === null) {
            throw new IntervalsException(IntervalsException::NOT_CONFIGURED, 'Intervals.icu non configuré');
        }

        // Verrou PostgreSQL par utilisateur : le site web et le worker ne peuvent pas synchroniser
        // le même compte en même temps (sinon : doublons / erreurs d'unicité). Il fonctionne entre conteneurs.
        $conn = $this->em->getConnection();
        $lockKey = crc32('balise-sync-'.$user->getId());
        if (!$conn->fetchOne('SELECT pg_try_advisory_lock(?)', [$lockKey])) {
            return false;
        }

        try {
            $state = $this->stateRepo->getOrCreate($user);
            try {
                $to = new \DateTimeImmutable('today');
                $from = $to->modify('-'.self::WINDOW_DAYS.' days');

                foreach ($this->client->fetchWellness($creds, $from, $to) as $row) {
                    $this->upsertWellness($user, $row);
                }
                foreach ($this->client->fetchActivities($creds, $from, $to->modify('+1 day')) as $row) {
                    $this->upsertActivity($user, $row);
                }

                $state->markOk();
                $this->em->flush();
            } catch (IntervalsException $e) {
                $state->markError($e->userMessage());
                $this->em->flush();
                throw $e;
            }

            return true;
        } finally {
            $conn->executeQuery('SELECT pg_advisory_unlock(?)', [$lockKey]);
        }
    }

    /** @param array<string, mixed> $row */
    private function upsertWellness(User $user, array $row): void
    {
        $date = isset($row['id']) ? \DateTimeImmutable::createFromFormat('!Y-m-d', substr((string) $row['id'], 0, 10)) : false;
        if ($date === false) {
            return; // ligne sans date exploitable
        }

        $entity = $this->wellnessRepo->findOneByDay($user, $date) ?? new WellnessDay($user, $date);
        $entity->hydrate($row);
        $this->em->persist($entity);
        $this->em->flush();
    }

    /** @param array<string, mixed> $row */
    private function upsertActivity(User $user, array $row): void
    {
        $id = isset($row['id']) ? (string) $row['id'] : '';
        $start = isset($row['start_date_local']) ? date_create_immutable((string) $row['start_date_local']) : false;
        if ($id === '' || $start === false) {
            return;
        }

        $entity = $this->activityRepo->findOneByExternalId($user, $id) ?? new Activity($user, $id, $start);
        $entity->hydrate($row);
        $this->em->persist($entity);
        $this->em->flush();
    }
}
