<?php

namespace App\Entity;

use App\Repository\SyncStateRepository;
use Doctrine\ORM\Mapping as ORM;

/** Où en est la synchro avec Intervals.icu ? */
#[ORM\Entity(repositoryClass: SyncStateRepository::class)]
class SyncState
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\OneToOne]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    private User $user;

    #[ORM\Column(type: 'datetime_immutable', nullable: true)]
    private ?\DateTimeImmutable $lastSyncedAt = null;

    /** Dernière tentative (réussie ou non) : évite de relancer en boucle une synchro en échec. */
    #[ORM\Column(type: 'datetime_immutable', nullable: true)]
    private ?\DateTimeImmutable $lastAttemptAt = null;

    /** ok | error */
    #[ORM\Column(length: 16, nullable: true)]
    private ?string $status = null;

    #[ORM\Column(length: 500, nullable: true)]
    private ?string $lastError = null;

    public function __construct(User $user) { $this->user = $user; }

    public function getLastSyncedAt(): ?\DateTimeImmutable { return $this->lastSyncedAt; }
    public function getLastAttemptAt(): ?\DateTimeImmutable { return $this->lastAttemptAt; }
    public function getStatus(): ?string { return $this->status; }
    public function getLastError(): ?string { return $this->lastError; }

    public function markOk(): void
    {
        $this->lastSyncedAt = $this->lastAttemptAt = new \DateTimeImmutable();
        $this->status = 'ok';
        $this->lastError = null;
    }

    public function markError(string $message): void
    {
        $this->lastAttemptAt = new \DateTimeImmutable();
        $this->status = 'error';
        $this->lastError = mb_substr($message, 0, 500);
    }

    public function isStale(int $minutes = 15): bool
    {
        return $this->lastAttemptAt === null || $this->lastAttemptAt < new \DateTimeImmutable("-{$minutes} minutes");
    }
}
