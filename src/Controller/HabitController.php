<?php

namespace App\Controller;

use App\Entity\Habit;
use App\Entity\HabitLog;
use App\Habit\AddHabitPayload;
use App\Habit\HabitCatalog;
use App\Habit\HabitTracker;
use App\Habit\ToggleHabitPayload;
use App\Repository\HabitLogRepository;
use App\Repository\HabitRepository;
use App\Security\CredentialsProvider;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Attribute\MapRequestPayload;
use Symfony\Component\Routing\Attribute\Route;

/**
 * Habitudes du quotidien : une liste à cocher chaque jour, avec la série de jours d'affilée,
 * un catalogue de suggestions (pourquoi + exemple) et des conseils personnalisés de l'IA.
 */
final class HabitController extends AbstractAppController
{
    /** Garde-fou : au-delà, une liste d'habitudes n'est plus tenable (kaizen : peu, mais chaque jour). */
    private const MAX_HABITS = 20;

    #[Route('/habitudes', name: 'app_habits', methods: ['GET'])]
    public function index(HabitTracker $tracker, CredentialsProvider $credentials): Response
    {
        $user = $this->user();
        $statuses = $tracker->overview($user);

        // Suggestions : celles du catalogue que l'utilisateur n'a pas déjà ajoutées.
        $added = array_filter(array_map(static fn ($s) => $s->habit->getCatalogKey(), $statuses));
        $suggestions = array_values(array_filter(HabitCatalog::all(), static fn ($c) => !in_array($c->key, $added, true)));

        return $this->render('habits/index.html.twig', [
            'statuses' => $statuses,
            'suggestions' => $suggestions,
            'aiConfigured' => $credentials->aiFor($user) !== null,
            'maxHabits' => self::MAX_HABITS,
        ]);
    }

    #[Route('/habitudes', name: 'app_habit_add', methods: ['POST'])]
    public function add(Request $request, #[MapRequestPayload] AddHabitPayload $payload, HabitRepository $habits, EntityManagerInterface $em): RedirectResponse
    {
        $this->requireCsrf($request);
        $user = $this->user();
        $existing = $habits->findForUser($user);

        if (count($existing) >= self::MAX_HABITS) {
            $this->addFlash('error', sprintf('Vous suivez déjà %d habitudes : retirez-en une avant d\'en ajouter, mieux vaut peu d\'habitudes tenues chaque jour.', self::MAX_HABITS));

            return $this->redirectToRoute('app_habits');
        }

        $catalogHabit = $payload->key !== '' ? HabitCatalog::find($payload->key) : null;
        if ($catalogHabit !== null) {
            if (array_filter($existing, static fn (Habit $h) => $h->getCatalogKey() === $catalogHabit->key) !== []) {
                $this->addFlash('error', 'Cette habitude est déjà dans votre liste.');

                return $this->redirectToRoute('app_habits');
            }
            $em->persist(new Habit($user, $catalogHabit->name, $catalogHabit->key));
        } elseif (trim($payload->name) !== '') {
            $em->persist(new Habit($user, $payload->name));
        } else {
            $this->addFlash('error', 'Choisissez une suggestion ou écrivez le nom de votre habitude.');

            return $this->redirectToRoute('app_habits');
        }
        $em->flush();
        $this->addFlash('success', 'Habitude ajoutée. Cochez-la chaque jour : une série de jours d\'affilée se construit pas à pas.');

        return $this->redirectToRoute('app_habits');
    }

    /** Coche ou décoche une habitude pour un jour (aujourd'hui par défaut, ou l'un des 6 jours précédents). */
    #[Route('/habitudes/{id}/jour', name: 'app_habit_toggle', methods: ['POST'], requirements: ['id' => '\d+'])]
    public function toggle(int $id, Request $request, #[MapRequestPayload] ToggleHabitPayload $payload, HabitRepository $habits, HabitLogRepository $logs, EntityManagerInterface $em): RedirectResponse
    {
        $this->requireCsrf($request);
        $habit = $habits->findOwned($id, $this->user());
        if ($habit !== null) {
            $day = $this->parseDay($payload->day);
            $log = $logs->findOneForDay($habit, $day);
            if ($log !== null) {
                $em->remove($log);
            } else {
                $em->persist(new HabitLog($habit, $day));
            }
            $em->flush();
        }

        return $this->redirectToRoute($payload->from === 'today' ? 'app_today' : 'app_habits');
    }

    #[Route('/habitudes/{id}/supprimer', name: 'app_habit_delete', methods: ['POST'], requirements: ['id' => '\d+'])]
    public function delete(int $id, Request $request, HabitRepository $habits, EntityManagerInterface $em): RedirectResponse
    {
        $this->requireCsrf($request);
        $habit = $habits->findOwned($id, $this->user());
        if ($habit !== null) {
            $em->remove($habit); // ses jours « faits » sont supprimés par la base (ON DELETE CASCADE)
            $em->flush();
            $this->addFlash('success', 'Habitude retirée.');
        }

        return $this->redirectToRoute('app_habits');
    }

    /** Jour demandé : aujourd'hui par défaut ; on accepte aujourd'hui et les 6 jours précédents, jamais le futur. */
    private function parseDay(string $raw): \DateTimeImmutable
    {
        $today = new \DateTimeImmutable('today');
        $day = \DateTimeImmutable::createFromFormat('!Y-m-d', $raw);

        return $day === false || $day > $today || $day < $today->modify('-6 days') ? $today : $day;
    }
}
