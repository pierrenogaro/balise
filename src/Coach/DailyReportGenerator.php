<?php

namespace App\Coach;

use App\Entity\DailyReport;
use App\Entity\User;
use App\Health\HealthSnapshotFactory;
use App\Repository\ActivityRepository;
use App\Repository\DailyReportRepository;
use App\Hydration\HydrationTracker;
use App\Nutrition\EnergyBalanceCalculator;
use App\Repository\ProfileRepository;
use App\Security\CredentialsProvider;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Log\LoggerInterface;

/**
 * Fabrique le « bilan du jour ».
 *  - Avec une clé d'IA : l'IA rédige le bilan à partir des données récentes (même contexte que le coach).
 *  - Sans clé, ou si l'IA échoue : un bilan simple écrit par des RÈGLES (gratuit, jamais d'invention).
 * Un seul bilan par utilisateur et par jour (régénérable à la demande).
 */
class DailyReportGenerator
{
    public function __construct(
        private readonly EntityManagerInterface $em,
        private readonly DailyReportRepository $reports,
        private readonly CredentialsProvider $credentials,
        private readonly AiClient $ai,
        private readonly CoachContextBuilder $context,
        private readonly HealthSnapshotFactory $snapshots,
        private readonly ActivityRepository $activities,
        private readonly EnergyBalanceCalculator $energy,
        private readonly HydrationTracker $hydration,
        private readonly ProfileRepository $profiles,
        private readonly LoggerInterface $logger,
    ) {
    }

    /**
     * @param bool $useAi false = bilan par règles uniquement (aucune donnée envoyée à un fournisseur d'IA)
     * @param bool $force true = remplace le bilan existant du jour
     */
    public function generate(User $user, bool $useAi = true, bool $force = false): DailyReport
    {
        $today = new \DateTimeImmutable('today');
        $existing = $this->reports->findOneByDay($user, $today);
        if ($existing !== null && !$force) {
            return $existing;
        }

        $content = null;
        $source = DailyReport::SOURCE_RULES;
        $config = $useAi ? $this->credentials->aiFor($user, 'coach') : null;
        if ($config !== null) {
            try {
                $tone = $this->profiles->getOrCreate($user)->getCoachTone();
                $system = [
                    ['type' => 'text', 'text' => CoachPrompts::coachRules($tone)."\n\n".CoachPrompts::dailyReportTask(), 'cache_control' => ['type' => 'ephemeral']],
                    ['type' => 'text', 'text' => $this->context->build($user)],
                ];
                $text = trim($this->ai->complete($config, $system, [['role' => 'user', 'content' => 'Rédigez mon bilan du jour.']], 700));
                if ($text !== '') {
                    $content = $text;
                    $source = DailyReport::SOURCE_AI;
                }
            } catch (AiException $e) {
                // On ne perd pas le bilan pour autant : repli sur la version par règles.
                $this->logger->warning('Bilan IA indisponible, repli sur les règles : '.$e->userMessage);
            }
        }
        $content ??= $this->rulesReport($user);

        $report = $existing ?? new DailyReport($user, $today);
        $report->update($content, $source);
        $this->em->persist($report);
        $this->em->flush();

        return $report;
    }

    /** Bilan écrit par des règles : factuel, sans interprétation médicale, « n/a » plutôt qu'une invention. */
    public function rulesReport(User $user): string
    {
        $snap = $this->snapshots->create($user);
        $today = new \DateTimeImmutable('today');
        $yesterday = $today->modify('-1 day');
        $lines = [];

        if ($snap->score->score === null) {
            $lines[] = '**Forme** : pas assez de données récentes pour calculer un score. Vérifiez que votre montre a bien synchronisé avec Intervals.icu.';
        } else {
            $lines[] = sprintf('**Forme** : %d/100 (%s).', $snap->score->score, mb_strtolower($snap->score->verdictLabel()));
        }

        $w = $snap->todayWellness;
        if ($w !== null) {
            $when = $snap->nightSynced ? 'cette nuit' : 'nuit du '.$w->getDay()->format('d/m');
            $parts = [];
            if ($w->getSleepHours() !== null) {
                $avg = $snap->sleepAvg28Hours;
                $parts[] = sprintf('sommeil %s h%s', number_format($w->getSleepHours(), 1, ',', ''), $avg !== null ? sprintf(' (moyenne %s h)', number_format($avg, 1, ',', '')) : '');
            }
            if ($w->getHrv() !== null) {
                $parts[] = sprintf('VFC %d ms%s', round($w->getHrv()), $snap->hrvAvg28 !== null ? sprintf(' (moyenne %d)', round($snap->hrvAvg28)) : '');
            }
            if ($w->getRestingHr() !== null) {
                $parts[] = sprintf('FC de repos %d bpm%s', round($w->getRestingHr()), $snap->restingHrAvg28 !== null ? sprintf(' (moyenne %d)', round($snap->restingHrAvg28)) : '');
            }
            if ($parts !== []) {
                $lines[] = '**Récupération** ('.$when.') : '.implode(', ', $parts).'.';
            }
        }

        $yesterdayActs = array_filter($this->activities->findSince($user, $yesterday), static fn ($a) => $a->getStartedAt()->format('Y-m-d') === $yesterday->format('Y-m-d'));
        if ($yesterdayActs === []) {
            $lines[] = '**Hier** : aucune séance enregistrée.';
        } else {
            $descr = array_map(static function ($a) {
                $bits = [$a->getName() ?? $a->getType()];
                if ($a->getMovingTime() !== null) { $bits[] = sprintf('%d min', round($a->getMovingTime() / 60)); }
                if ($a->getDistance() !== null && $a->getDistance() > 0) { $bits[] = number_format($a->getDistance() / 1000, 1, ',', '').' km'; }
                if ($a->getCalories() !== null) { $bits[] = sprintf('%d kcal brûlées', round($a->getCalories())); }
                return implode(', ', $bits);
            }, $yesterdayActs);
            $lines[] = '**Hier** : '.implode(' ; ', $descr).'.';
        }

        // Alimentation d'hier : apports (kcal et macros) et, si on connaît le poids, l'écart avec la dépense estimée.
        $food = $this->energy->forDay($user, $yesterday);
        if ($food->mealCount > 0) {
            $line = sprintf(
                '**Repas d\'hier** : %d repas, environ %d kcal (P %d g · G %d g · L %d g)',
                $food->mealCount,
                $food->eatenKcal,
                round($food->protein),
                round($food->carbs),
                round($food->fat),
            );
            if ($food->expenditureKcal() !== null) {
                $line .= sprintf(' pour une dépense estimée de %d kcal (base + séances) : écart de %+d kcal', $food->expenditureKcal(), $food->balanceKcal());
            }
            $lines[] = $line.' (estimations).';
        }

        // Eau d'hier face à l'objectif.
        $water = $this->hydration->forDay($user, $yesterday);
        if ($water->totalMl > 0) {
            $lines[] = sprintf(
                '**Eau d\'hier** : %s L sur un objectif de %s L%s.',
                number_format($water->totalMl / 1000, 2, ',', ''),
                number_format($water->goalMl / 1000, 2, ',', ''),
                $water->isReached() ? ' (atteint)' : '',
            );
        }

        $rec = $snap->recommendation;
        $lines[] = sprintf('**Aujourd\'hui** : %s%s.', $rec->title, $rec->duration !== '' ? ' ('.$rec->duration.')' : '');

        return implode("\n", array_map(static fn ($l) => '- '.$l, $lines));
    }
}
