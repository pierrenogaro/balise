<?php

namespace App\Entity;

use App\Repository\ActivityRepository;
use Doctrine\ORM\Mapping as ORM;

/** Cache d'une séance Intervals.icu. Champ null = donnée indisponible. */
#[ORM\Entity(repositoryClass: ActivityRepository::class)]
#[ORM\UniqueConstraint(name: 'uniq_activity_user_ext', columns: ['user_id', 'external_id'])]
class Activity
{
    /** Regroupement par grandes familles pour les graphiques. */
    public const CATEGORY_RUN = 'run';
    public const CATEGORY_HIKE = 'hike';
    public const CATEGORY_STRENGTH = 'strength';
    public const CATEGORY_OTHER = 'other';

    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    private User $user;

    #[ORM\Column(length: 64)]
    private string $externalId;

    #[ORM\Column(type: 'datetime_immutable')]
    private \DateTimeImmutable $startedAt;

    #[ORM\Column(length: 64)]
    private string $type = 'Other';

    #[ORM\Column(length: 255, nullable: true)] private ?string $name = null;
    #[ORM\Column(nullable: true)] private ?int $movingTime = null;
    #[ORM\Column(nullable: true)] private ?float $distance = null;
    #[ORM\Column(nullable: true)] private ?float $elevationGain = null;
    #[ORM\Column(nullable: true)] private ?float $avgHr = null;
    #[ORM\Column(nullable: true)] private ?float $trainingLoad = null;
    #[ORM\Column(nullable: true)] private ?float $calories = null;

    /** Origine rapportée par Intervals.icu (ex. STRAVA). */
    #[ORM\Column(length: 32, nullable: true)]
    private ?string $source = null;

    /** Vrai si la séance vient de Strava : Intervals.icu n'en donne alors que la date. */
    #[ORM\Column]
    private bool $stravaLimited = false;

    public function __construct(User $user, string $externalId, \DateTimeImmutable $startedAt)
    {
        $this->user = $user;
        $this->externalId = $externalId;
        $this->startedAt = $startedAt;
    }

    public function getExternalId(): string { return $this->externalId; }
    public function getStartedAt(): \DateTimeImmutable { return $this->startedAt; }
    public function getType(): string { return $this->type; }
    public function getName(): ?string { return $this->name; }
    public function getMovingTime(): ?int { return $this->movingTime; }
    public function getDistance(): ?float { return $this->distance; }
    public function getElevationGain(): ?float { return $this->elevationGain; }
    public function getAvgHr(): ?float { return $this->avgHr; }
    public function getTrainingLoad(): ?float { return $this->trainingLoad; }
    public function getCalories(): ?float { return $this->calories; }
    public function getSource(): ?string { return $this->source; }
    public function isStravaLimited(): bool { return $this->stravaLimited; }

    public function getCategory(): string
    {
        return match ($this->type) {
            'Run', 'TrailRun', 'VirtualRun' => self::CATEGORY_RUN,
            'Hike', 'Walk' => self::CATEGORY_HIKE,
            'WeightTraining', 'Workout', 'Crossfit' => self::CATEGORY_STRENGTH,
            default => self::CATEGORY_OTHER,
        };
    }

    public function hydrate(array $d): static
    {
        $num = static fn ($v) => is_numeric($v) ? (float) $v : null;
        $this->type = (string) ($d['type'] ?? 'Other');
        $this->name = isset($d['name']) ? mb_substr((string) $d['name'], 0, 255) : null;
        $this->movingTime = isset($d['moving_time']) && is_numeric($d['moving_time']) ? (int) $d['moving_time'] : null;
        $this->distance = $num($d['distance'] ?? null);
        // Une distance à 0 (musculation, séance sans GPS) n'est pas une mesure : on la traite comme absente.
        if ($this->distance !== null && $this->distance <= 0) {
            $this->distance = null;
        }
        $this->elevationGain = $num($d['total_elevation_gain'] ?? null);
        $this->avgHr = $num($d['average_heartrate'] ?? null);
        $this->trainingLoad = $num($d['icu_training_load'] ?? null);
        $this->calories = $num($d['calories'] ?? null);
        $this->source = isset($d['source']) ? (string) $d['source'] : null;
        // Intervals.icu marque ces séances avec _note / source STRAVA et ne renvoie que la date.
        $this->stravaLimited = $this->source === 'STRAVA'
            || (isset($d['_note']) && stripos((string) $d['_note'], 'strava') !== false);

        return $this;
    }
}
