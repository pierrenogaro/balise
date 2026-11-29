<?php

namespace App\Entity;

use App\Repository\WorkoutSessionRepository;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\ORM\Mapping as ORM;

/**
 * Une séance de musculation : un nom, une date, et les séries réalisées.
 *
 * Analogie : la page d'un carnet d'entraînement. Chaque série (WorkoutSet) y est rattachée ;
 * si on supprime la séance, ses séries partent avec elle (ON DELETE CASCADE en base).
 */
#[ORM\Entity(repositoryClass: WorkoutSessionRepository::class)]
#[ORM\Index(columns: ['user_id', 'performed_on'])]
class WorkoutSession
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    private User $user;

    #[ORM\Column(type: 'date_immutable')]
    private \DateTimeImmutable $performedOn;

    #[ORM\Column(length: 120)]
    private string $name;

    #[ORM\Column(nullable: true)]
    private ?int $durationMinutes = null;

    #[ORM\Column(length: 1000, nullable: true)]
    private ?string $notes = null;

    #[ORM\Column(type: 'datetime_immutable')]
    private \DateTimeImmutable $createdAt;

    /** @var Collection<int, WorkoutSet> */
    #[ORM\OneToMany(targetEntity: WorkoutSet::class, mappedBy: 'session')]
    #[ORM\OrderBy(['id' => 'ASC'])]
    private Collection $sets;

    public function __construct(User $user, \DateTimeImmutable $performedOn, string $name)
    {
        $this->user = $user;
        $this->performedOn = $performedOn->setTime(0, 0);
        $this->name = self::cleanName($name, $performedOn);
        $this->createdAt = new \DateTimeImmutable();
        $this->sets = new ArrayCollection();
    }

    public function getId(): ?int { return $this->id; }
    public function getUser(): User { return $this->user; }
    public function getPerformedOn(): \DateTimeImmutable { return $this->performedOn; }
    public function getName(): string { return $this->name; }
    public function getDurationMinutes(): ?int { return $this->durationMinutes; }
    public function getNotes(): ?string { return $this->notes; }

    /** @return Collection<int, WorkoutSet> */
    public function getSets(): Collection { return $this->sets; }

    /** Nom, durée (minutes) et notes : les infos modifiables après coup. */
    public function setInfo(string $name, ?int $durationMinutes, ?string $notes): static
    {
        $this->name = self::cleanName($name, $this->performedOn);
        $this->durationMinutes = $durationMinutes !== null && $durationMinutes > 0 ? min($durationMinutes, 600) : null;
        $notes = $notes === null ? null : trim($notes);
        $this->notes = $notes === null || $notes === '' ? null : mb_substr($notes, 0, 1000);

        return $this;
    }

    /** Volume soulevé (répétitions × charge) de la séance. */
    public function volume(): float
    {
        $volume = 0.0;
        foreach ($this->sets as $set) {
            $volume += $set->getReps() * $set->getWeightKg();
        }

        return $volume;
    }

    /** @return list<string> noms des exercices de la séance, dans l'ordre où ils apparaissent */
    public function exerciseNames(): array
    {
        $names = [];
        foreach ($this->sets as $set) {
            $names[$set->getExercise()] = true;
        }

        return array_keys($names);
    }

    /** Un nom vide devient « Séance du jj/mm » : une séance n'est jamais anonyme. */
    private static function cleanName(string $name, \DateTimeImmutable $date): string
    {
        $name = mb_substr(trim($name), 0, 120);

        return $name === '' ? 'Séance du '.$date->format('d/m') : $name;
    }
}
