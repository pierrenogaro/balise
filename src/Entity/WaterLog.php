<?php

namespace App\Entity;

use App\Repository\WaterLogRepository;
use Doctrine\ORM\Mapping as ORM;

/**
 * Une prise d'eau : « 250 ml à 14 h 20 ». Le total du jour est la somme des prises du jour.
 *
 * Analogie : un carnet où l'on coche chaque verre. On garde l'heure de chaque ajout pour pouvoir annuler
 * une erreur et pour que le coach voie comment on boit dans la journée.
 */
#[ORM\Entity(repositoryClass: WaterLogRepository::class)]
#[ORM\Index(columns: ['user_id', 'drank_at'])]
class WaterLog
{
    /** Garde-fous : une prise entre 50 ml et 3 L (au-delà, c'est une faute de frappe). */
    public const MIN_ML = 50;
    public const MAX_ML = 3000;

    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    private User $user;

    #[ORM\Column(type: 'datetime_immutable')]
    private \DateTimeImmutable $drankAt;

    #[ORM\Column]
    private int $amountMl;

    public function __construct(User $user, int $amountMl, ?\DateTimeImmutable $drankAt = null)
    {
        $this->user = $user;
        $this->amountMl = max(self::MIN_ML, min(self::MAX_ML, $amountMl));
        $this->drankAt = $drankAt ?? new \DateTimeImmutable();
    }

    public function getId(): ?int { return $this->id; }
    public function getDrankAt(): \DateTimeImmutable { return $this->drankAt; }
    public function getAmountMl(): int { return $this->amountMl; }
}
