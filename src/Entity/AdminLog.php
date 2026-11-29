<?php

namespace App\Entity;

use App\Repository\AdminLogRepository;
use Doctrine\ORM\Mapping as ORM;

/**
 * Le journal des actions d'administration (qui a fait quoi, sur quel compte, quand).
 *
 * Les e-mails sont recopiés en texte : le journal reste lisible même si l'admin ou le compte concerné
 * est supprimé ensuite (c'est tout l'intérêt d'un journal d'audit).
 */
#[ORM\Entity(repositoryClass: AdminLogRepository::class)]
#[ORM\Index(columns: ['created_at'])]
class AdminLog
{
    public const ACTION_SUSPEND = 'suspension';
    public const ACTION_REACTIVATE = 'réactivation';
    public const ACTION_PROMOTE = 'promotion admin';
    public const ACTION_DEMOTE = 'retrait admin';
    public const ACTION_DELETE = 'suppression de compte';

    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\Column(length: 180)]
    private string $adminEmail;

    #[ORM\Column(length: 40)]
    private string $action;

    #[ORM\Column(length: 180, nullable: true)]
    private ?string $targetEmail;

    #[ORM\Column(type: 'datetime_immutable')]
    private \DateTimeImmutable $createdAt;

    public function __construct(string $adminEmail, string $action, ?string $targetEmail)
    {
        $this->adminEmail = $adminEmail;
        $this->action = $action;
        $this->targetEmail = $targetEmail;
        $this->createdAt = new \DateTimeImmutable();
    }

    public function getId(): ?int { return $this->id; }
    public function getAdminEmail(): string { return $this->adminEmail; }
    public function getAction(): string { return $this->action; }
    public function getTargetEmail(): ?string { return $this->targetEmail; }
    public function getCreatedAt(): \DateTimeImmutable { return $this->createdAt; }
}
