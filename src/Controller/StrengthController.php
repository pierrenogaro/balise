<?php

namespace App\Controller;

use App\Chart\ChartBuilder;
use App\Entity\WorkoutSet;
use App\Repository\RoutineRepository;
use App\Repository\WorkoutSessionRepository;
use App\Repository\WorkoutSetRepository;
use App\Scoring\OneRepMax;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

/** Onglet Muscu : journal des séries, 1RM estimé (Epley), progression. */
final class StrengthController extends AbstractAppController
{
    #[Route('/sport/muscu', name: 'app_strength', methods: ['GET'])]
    public function index(
        Request $request,
        WorkoutSetRepository $repo,
        WorkoutSessionRepository $sessionRepo,
        RoutineRepository $routineRepo,
        ChartBuilder $charts,
    ): Response {
        $user = $this->user();
        $today = new \DateTimeImmutable('today');
        $sets = $repo->findSince($user, $today->modify('-120 days'));

        // Meilleur 1RM estimé par exercice et par jour.
        $perExercise = [];
        foreach ($sets as $s) {
            $day = $s->getPerformedOn()->format('Y-m-d');
            if ($s->getWeightKg() <= 0) {
                continue; // poids du corps : pas de 1RM estimable avec une charge nulle
            }
            $rm = OneRepMax::epley($s->getWeightKg(), $s->getReps());
            $perExercise[$s->getExercise()][$day] = max($perExercise[$s->getExercise()][$day] ?? 0, $rm);
        }

        $summary = [];
        foreach ($perExercise as $exercise => $days) {
            ksort($days);
            $values = array_values($days);
            $summary[] = [
                'exercise' => $exercise,
                'best' => max($values),
                'last' => end($values),
                'delta' => count($values) > 1 ? end($values) - $values[0] : null,
                'sessions' => count($values),
            ];
        }
        usort($summary, static fn ($a, $b) => $b['sessions'] <=> $a['sessions']);

        // Exercice affiché dans le graphique : celui du paramètre, sinon le plus pratiqué.
        $selected = $request->query->getString('exercise');
        if (!isset($perExercise[$selected])) {
            $selected = $summary[0]['exercise'] ?? '';
        }
        $chart = null;
        if ($selected !== '' && count($perExercise[$selected]) >= 2) {
            ksort($perExercise[$selected]);
            $labels = array_map(static fn ($d) => date('d/m', strtotime($d)), array_keys($perExercise[$selected]));
            $vals = array_values($perExercise[$selected]);
            $chart = $charts->sized(fn (int $w, int $h) => $charts->line($vals, $labels, null, ' kg', $w, $h), 1100, 240);
        }

        // Séries rapides (saisies sans séance), groupées par jour : les autres se voient dans leur séance.
        $journal = [];
        foreach (array_reverse($sets) as $s) {
            if ($s->getSession() === null) {
                $journal[$s->getPerformedOn()->format('Y-m-d')][] = $s;
            }
        }

        // Résumé de progression sur 28 jours : séances (jours distincts), volume soulevé (reps × kg), exercices favoris.
        $since28 = $today->modify('-27 days');
        $days28 = [];
        $volume28 = 0.0;
        $count = [];
        foreach ($sets as $s) {
            if ($s->getPerformedOn() >= $since28) {
                $days28[$s->getPerformedOn()->format('Y-m-d')] = true;
                $volume28 += $s->getReps() * $s->getWeightKg();
            }
            $count[$s->getExercise()] = ($count[$s->getExercise()] ?? 0) + 1;
        }
        arsort($count);

        return $this->render('sport/strength.html.twig', [
            'sessions28' => count($days28),
            'volume28' => $volume28,
            'favorites' => array_slice(array_keys($count), 0, 4),
            'summary' => $summary,
            'selected' => $selected,
            'chart' => $chart,
            'journal' => array_slice($journal, 0, 10, true),
            'sessions' => $sessionRepo->findRecent($user, 8),
            'routines' => $routineRepo->findForUser($user),
            'exercises' => $repo->findExerciseNames($user),
            'recent' => $this->distinctRecent($repo->findRecent($user, 60)),
            'tab' => 'strength',
            'today' => $today,
        ]);
    }

    #[Route('/sport/muscu/serie', name: 'app_strength_add', methods: ['POST'])]
    public function add(Request $request, EntityManagerInterface $em): RedirectResponse
    {
        $this->requireCsrf($request);
        $exercise = trim($request->request->getString('exercise'));
        $reps = $request->request->getInt('reps');
        $kg = (float) str_replace(',', '.', $request->request->getString('weight'));
        $series = max(1, min(10, $request->request->getInt('series', 1)));

        // Date facultative : aujourd'hui par défaut, jamais dans le futur ni au-delà de 1 an en arrière.
        $today = new \DateTimeImmutable('today');
        $date = \DateTimeImmutable::createFromFormat('!Y-m-d', $request->request->getString('date'));
        if ($date === false || $date > $today || $date < $today->modify('-1 year')) {
            $date = $today;
        }

        if ($exercise === '' || $reps < 1 || $reps > 100 || !is_finite($kg) || $kg < 0 || $kg > 1000) {
            $this->addFlash('error', 'Série invalide : vérifie l\'exercice, les répétitions (1–100) et la charge.');
        } else {
            for ($i = 0; $i < $series; ++$i) {
                $em->persist(new WorkoutSet($this->user(), $date, $exercise, $reps, $kg));
            }
            $em->flush();
            $this->addFlash('success', $series > 1 ? "$series séries ajoutées." : 'Série ajoutée.');
        }

        return $this->redirectToRoute('app_strength', ['exercise' => $exercise]);
    }

    #[Route('/sport/muscu/serie/{id}/supprimer', name: 'app_strength_delete', methods: ['POST'], requirements: ['id' => '\d+'])]
    public function delete(int $id, Request $request, WorkoutSetRepository $repo, EntityManagerInterface $em): RedirectResponse
    {
        $this->requireCsrf($request);
        // On filtre par utilisateur : impossible de supprimer la série d'un autre.
        $set = $repo->findOneBy(['id' => $id, 'user' => $this->user()]);
        if ($set !== null) {
            $em->remove($set);
            $em->flush();
        }

        return $this->redirectToRoute('app_strength');
    }

    /**
     * Séries récentes distinctes (exercice + reps + charge) pour « refaire en un geste ».
     *
     * @param WorkoutSet[] $sets
     *
     * @return WorkoutSet[]
     */
    private function distinctRecent(array $sets): array
    {
        $seen = [];
        $out = [];
        foreach ($sets as $s) {
            $key = $s->getExercise().'|'.$s->getReps().'|'.$s->getWeightKg();
            if (isset($seen[$key])) {
                continue;
            }
            $seen[$key] = true;
            $out[] = $s;
            if (count($out) >= 6) {
                break;
            }
        }

        return $out;
    }
}
