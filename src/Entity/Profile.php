<?php

namespace App\Entity;

use App\Enum\CoachTone;
use App\Enum\Goal;
use App\Repository\ProfileRepository;
use Doctrine\ORM\Mapping as ORM;

/** Profil sportif : poids, objectifs, ton du coach. */
#[ORM\Entity(repositoryClass: ProfileRepository::class)]
class Profile
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\OneToOne]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    private User $user;

    #[ORM\Column(nullable: true)]
    private ?float $weightKg = null;

    /** Cible personnelle utilisée lorsque la montre ne fournit pas de score de sommeil. */
    #[ORM\Column(options: ['default' => 8.0])]
    private float $sleepTargetHours = 8.0;

    #[ORM\Column(enumType: Goal::class)]
    private Goal $goal = Goal::Maintain;

    /** Objectif précis en texte libre, ex. « UTMB CCC en août ». */
    #[ORM\Column(length: 255, nullable: true)]
    private ?string $targetEvent = null;

    #[ORM\Column(enumType: CoachTone::class)]
    private CoachTone $coachTone = CoachTone::Motivating;

    /** ID athlète Intervals.icu (pas secret : de la forme i123456). */
    #[ORM\Column(length: 32, nullable: true)]
    private ?string $intervalsAthleteId = null;

    /** Clé API Intervals.icu CHIFFRÉE (voir SecretBox). Jamais en clair en base. */
    #[ORM\Column(type: 'text', nullable: true)]
    private ?string $intervalsApiKeyEnc = null;

    /** Clé API du fournisseur d'IA choisi (Anthropic, OpenAI, Gemini, Mistral), CHIFFRÉE. */
    #[ORM\Column(type: 'text', nullable: true)]
    private ?string $aiApiKeyEnc = null;

    #[ORM\Column(length: 32, options: ['default' => 'anthropic'])]
    private string $aiProvider = 'anthropic';

    /** Nom du modèle choisi (vide = modèle par défaut du fournisseur). */
    #[ORM\Column(length: 80, nullable: true)]
    private ?string $aiModel = null;

    /** Bilan quotidien automatique (utilise la clé d'IA de l'utilisateur) : désactivé par défaut. */
    #[ORM\Column(options: ['default' => false])]
    private bool $dailyReportEnabled = false;

    /** Objectif d'eau choisi par l'utilisateur, en ml (null = calculé automatiquement d'après le poids et le sport). */
    #[ORM\Column(nullable: true)]
    private ?int $waterGoalMl = null;

    public function getWaterGoalMl(): ?int { return $this->waterGoalMl; }
    public function setWaterGoalMl(?int $ml): static { $this->waterGoalMl = $ml; return $this; }

    public function __construct(User $user) { $this->user = $user; }

    public function isDailyReportEnabled(): bool { return $this->dailyReportEnabled; }
    public function setDailyReportEnabled(bool $v): static { $this->dailyReportEnabled = $v; return $this; }

    public function getIntervalsAthleteId(): ?string { return $this->intervalsAthleteId; }
    public function setIntervalsAthleteId(?string $id): static { $this->intervalsAthleteId = $id !== null && trim($id) !== '' ? mb_substr(trim($id), 0, 32) : null; return $this; }
    public function getIntervalsApiKeyEnc(): ?string { return $this->intervalsApiKeyEnc; }
    public function setIntervalsApiKeyEnc(?string $v): static { $this->intervalsApiKeyEnc = $v; return $this; }
    public function getAiApiKeyEnc(): ?string { return $this->aiApiKeyEnc; }
    public function setAiApiKeyEnc(?string $v): static { $this->aiApiKeyEnc = $v; return $this; }
    public function getAiProvider(): \App\Coach\AiProvider { return \App\Coach\AiProvider::tryFrom($this->aiProvider) ?? \App\Coach\AiProvider::Anthropic; }
    public function setAiProvider(\App\Coach\AiProvider $p): static { $this->aiProvider = $p->value; return $this; }
    public function getAiModel(): ?string { return $this->aiModel; }
    public function setAiModel(?string $m): static { $m = $m !== null ? trim($m) : ''; $this->aiModel = $m !== '' ? mb_substr($m, 0, 80) : null; return $this; }
    public function hasIntervalsKey(): bool { return $this->intervalsApiKeyEnc !== null; }
    public function hasAiKey(): bool { return $this->aiApiKeyEnc !== null; }

    public function getUser(): User { return $this->user; }
    public function getWeightKg(): ?float { return $this->weightKg; }
    public function setWeightKg(?float $w): static { $this->weightKg = $w; return $this; }
    public function getSleepTargetHours(): float { return $this->sleepTargetHours; }
    public function setSleepTargetHours(float $hours): static { $this->sleepTargetHours = $hours; return $this; }
    public function getGoal(): Goal { return $this->goal; }
    public function setGoal(Goal $g): static { $this->goal = $g; return $this; }
    public function getTargetEvent(): ?string { return $this->targetEvent; }
    public function setTargetEvent(?string $t): static { $this->targetEvent = $t !== null && trim($t) !== '' ? trim($t) : null; return $this; }
    public function getCoachTone(): CoachTone { return $this->coachTone; }
    public function setCoachTone(CoachTone $t): static { $this->coachTone = $t; return $this; }
}
