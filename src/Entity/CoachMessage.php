<?php

namespace App\Entity;

use App\Repository\CoachMessageRepository;
use Doctrine\ORM\Mapping as ORM;

/** Message d'une conversation avec le coach, conservé à la demande de l'utilisateur. */
#[ORM\Entity(repositoryClass: CoachMessageRepository::class)]
class CoachMessage
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    private User $user;

    #[ORM\Column(length: 9)]
    private string $role;

    #[ORM\Column(type: 'text')]
    private string $content;

    #[ORM\Column(type: 'datetime_immutable')]
    private \DateTimeImmutable $createdAt;

    public function __construct(User $user, string $role, string $content)
    {
        if (!in_array($role, ['user', 'assistant'], true)) {
            throw new \InvalidArgumentException('Rôle de message invalide.');
        }

        $this->user = $user;
        $this->role = $role;
        $this->content = $content;
        $this->createdAt = new \DateTimeImmutable();
    }

    public function getRole(): string { return $this->role; }
    public function getContent(): string { return $this->content; }
    public function getCreatedAt(): \DateTimeImmutable { return $this->createdAt; }
}
