<?php

namespace App\Entity;

use App\Repository\DailyReportRepository;
use Doctrine\ORM\Mapping as ORM;

/** Le « bilan du jour » d'un utilisateur : un texte court, généré par l'IA ou par des règles simples. */
#[ORM\Entity(repositoryClass: DailyReportRepository::class)]
#[ORM\UniqueConstraint(name: 'uniq_report_user_day', columns: ['user_id', 'day'])]
class DailyReport
{
    public const SOURCE_AI = 'ai';
    public const SOURCE_RULES = 'rules';

    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    private User $user;

    #[ORM\Column(type: 'date_immutable')]
    private \DateTimeImmutable $day;

    #[ORM\Column(type: 'text')]
    private string $content = '';

    #[ORM\Column(length: 8)]
    private string $source = self::SOURCE_RULES;

    #[ORM\Column(type: 'datetime_immutable')]
    private \DateTimeImmutable $createdAt;

    public function __construct(User $user, \DateTimeImmutable $day)
    {
        $this->user = $user;
        $this->day = $day->setTime(0, 0);
        $this->createdAt = new \DateTimeImmutable();
    }

    public function getDay(): \DateTimeImmutable { return $this->day; }
    public function getContent(): string { return $this->content; }
    public function getSource(): string { return $this->source; }
    public function isAi(): bool { return $this->source === self::SOURCE_AI; }
    public function getCreatedAt(): \DateTimeImmutable { return $this->createdAt; }

    public function update(string $content, string $source): static
    {
        $this->content = mb_substr(trim($content), 0, 4000);
        $this->source = $source === self::SOURCE_AI ? self::SOURCE_AI : self::SOURCE_RULES;
        $this->createdAt = new \DateTimeImmutable();

        return $this;
    }
}
