<?php

namespace App\Entity;

use App\Repository\WellnessDayRepository;
use Doctrine\ORM\Mapping as ORM;

/**
 * Cache d'un jour de données santé venant d'Intervals.icu.
 * RÈGLE : un champ null = donnée indisponible (jamais 0).
 */
#[ORM\Entity(repositoryClass: WellnessDayRepository::class)]
#[ORM\UniqueConstraint(name: 'uniq_wellness_user_day', columns: ['user_id', 'day'])]
class WellnessDay
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    private User $user;

    #[ORM\Column(type: 'date_immutable')]
    private \DateTimeImmutable $day;

    #[ORM\Column(nullable: true)] private ?int $sleepSecs = null;
    #[ORM\Column(nullable: true)] private ?float $sleepScore = null;
    #[ORM\Column(nullable: true)] private ?float $hrv = null;
    #[ORM\Column(nullable: true)] private ?float $restingHr = null;
    #[ORM\Column(nullable: true)] private ?float $avgSleepingHr = null;
    #[ORM\Column(nullable: true)] private ?float $spo2 = null;
    #[ORM\Column(nullable: true)] private ?int $steps = null;
    #[ORM\Column(nullable: true)] private ?float $weight = null;

    public function __construct(User $user, \DateTimeImmutable $day)
    {
        $this->user = $user;
        $this->day = $day->setTime(0, 0);
    }

    public function getDay(): \DateTimeImmutable { return $this->day; }
    public function getSleepSecs(): ?int { return $this->sleepSecs; }
    public function getSleepHours(): ?float { return $this->sleepSecs !== null ? $this->sleepSecs / 3600 : null; }
    public function getSleepScore(): ?float { return $this->sleepScore; }
    public function getHrv(): ?float { return $this->hrv; }
    public function getRestingHr(): ?float { return $this->restingHr; }
    public function getAvgSleepingHr(): ?float { return $this->avgSleepingHr; }
    public function getSpo2(): ?float { return $this->spo2; }
    public function getSteps(): ?int { return $this->steps; }
    public function getWeight(): ?float { return $this->weight; }

    /** Remplit l'entité à partir d'un objet JSON Intervals.icu. */
    public function hydrate(array $d): static
    {
        // Un 0 renvoyé par l'API signifie « pas de mesure » pour ces champs : on le traite comme absent.
        $num = static fn ($v) => is_numeric($v) && (float) $v > 0 ? (float) $v : null;
        $this->sleepSecs = isset($d['sleepSecs']) && is_numeric($d['sleepSecs']) && $d['sleepSecs'] > 0 ? (int) $d['sleepSecs'] : null;
        $this->sleepScore = $num($d['sleepScore'] ?? null);
        $this->hrv = $num($d['hrv'] ?? null);
        $this->restingHr = $num($d['restingHR'] ?? null);
        $this->avgSleepingHr = $num($d['avgSleepingHR'] ?? null);
        $this->spo2 = $num($d['spO2'] ?? null);
        $this->steps = isset($d['steps']) && is_numeric($d['steps']) ? (int) $d['steps'] : null;
        $this->weight = $num($d['weight'] ?? null);

        return $this;
    }
}
