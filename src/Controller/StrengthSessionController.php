<?php

namespace App\Controller;

use App\Entity\Routine;
use App\Entity\WorkoutSession;
use App\Entity\WorkoutSet;
use App\Repository\RoutineRepository;
use App\Repository\WorkoutSessionRepository;
use App\Repository\WorkoutSetRepository;
use App\Strength\NewSessionPayload;
use App\Strength\RoutineNamePayload;
use App\Strength\SessionInfoPayload;
use App\Strength\SetPayload;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Attribute\MapRequestPayload;
use Symfony\Component\Routing\Attribute\Route;

/**
 * Séances de musculation : créer une séance (vide ou depuis une routine), y ajouter des séries,
 * la compléter (durée, notes), l'enregistrer comme routine.
 *
 * Flux d'une action : Request → #[MapRequestPayload] (lit et valide le formulaire) → contrôleur
 * (vérifie le CSRF et que la séance appartient bien à l'utilisateur) → base de données → redirection.
 */
final class StrengthSessionController extends AbstractAppController
{
    #[Route('/sport/muscu/seance', name: 'app_session_create', methods: ['POST'])]
    public function create(
        Request $request,
        #[MapRequestPayload] NewSessionPayload $payload,
        RoutineRepository $routines,
        EntityManagerInterface $em,
    ): RedirectResponse {
        $this->requireCsrf($request);
        $user = $this->user();
        $date = $this->parseDate($payload->date);

        // Départ depuis une routine : on copie ses exercices en séries (à ajuster ou supprimer ensuite).
        $routine = ctype_digit($payload->routine) && (int) $payload->routine > 0 ? $routines->findOwned((int) $payload->routine, $user) : null;

        $session = new WorkoutSession($user, $date, trim($payload->name) !== '' ? $payload->name : ($routine?->getName() ?? ''));
        $em->persist($session);
        if ($routine !== null) {
            foreach ($routine->getExercises() as $exercise) {
                for ($i = 0; $i < $exercise['sets']; ++$i) {
                    $em->persist((new WorkoutSet($user, $date, $exercise['exercise'], $exercise['reps'], $exercise['weightKg']))->inSession($session));
                }
            }
        }
        $em->flush();

        $this->addFlash('success', $routine !== null ? 'Séance créée depuis la routine : ajustez les séries si besoin.' : 'Séance créée : ajoutez vos exercices.');

        return $this->redirectToRoute('app_session_show', ['id' => $session->getId()]);
    }

    #[Route('/sport/muscu/seance/{id}', name: 'app_session_show', requirements: ['id' => '\d+'], methods: ['GET'])]
    public function show(int $id, WorkoutSessionRepository $sessions, WorkoutSetRepository $sets): Response
    {
        $user = $this->user();
        $session = $sessions->findOwned($id, $user) ?? throw $this->createNotFoundException();

        // Séries regroupées par exercice, dans l'ordre de saisie.
        $groups = [];
        $last = null;
        foreach ($session->getSets() as $set) {
            $groups[$set->getExercise()][] = $set;
            $last = $set;
        }

        return $this->render('sport/session.html.twig', [
            'session' => $session,
            'groups' => $groups,
            'last' => $last,
            'exercises' => $sets->findExerciseNames($user),
            'tab' => 'strength',
        ]);
    }

    #[Route('/sport/muscu/seance/{id}/serie', name: 'app_session_add_set', requirements: ['id' => '\d+'], methods: ['POST'])]
    public function addSet(
        int $id,
        Request $request,
        #[MapRequestPayload] SetPayload $payload,
        WorkoutSessionRepository $sessions,
        EntityManagerInterface $em,
    ): RedirectResponse {
        $this->requireCsrf($request);
        $user = $this->user();
        $session = $sessions->findOwned($id, $user) ?? throw $this->createNotFoundException();

        $exercise = trim($payload->exercise);
        $reps = ctype_digit($payload->reps) ? (int) $payload->reps : 0;
        $kg = $this->parseKg($payload->weight);
        $series = ctype_digit($payload->series) ? max(1, min(10, (int) $payload->series)) : 1;

        if ($exercise === '' || $reps < 1 || $reps > 100 || $kg === null || $kg > 1000) {
            $this->addFlash('error', 'Série invalide : vérifiez l\'exercice, les répétitions (1–100) et la charge.');
        } else {
            for ($i = 0; $i < $series; ++$i) {
                $em->persist((new WorkoutSet($user, $session->getPerformedOn(), $exercise, $reps, $kg))->inSession($session));
            }
            $em->flush();
            $this->addFlash('success', $series > 1 ? "$series séries ajoutées." : 'Série ajoutée.');
        }

        return $this->redirectToRoute('app_session_show', ['id' => $session->getId()]);
    }

    #[Route('/sport/muscu/seance/{id}/serie/{setId}/supprimer', name: 'app_session_delete_set', requirements: ['id' => '\d+', 'setId' => '\d+'], methods: ['POST'])]
    public function deleteSet(int $id, int $setId, Request $request, WorkoutSessionRepository $sessions, WorkoutSetRepository $sets, EntityManagerInterface $em): RedirectResponse
    {
        $this->requireCsrf($request);
        $user = $this->user();
        $session = $sessions->findOwned($id, $user) ?? throw $this->createNotFoundException();

        // On filtre par utilisateur ET par séance : impossible de supprimer la série d'un autre ou d'une autre séance.
        $set = $sets->findOneBy(['id' => $setId, 'user' => $user, 'session' => $session]);
        if ($set !== null) {
            $em->remove($set);
            $em->flush();
        }

        return $this->redirectToRoute('app_session_show', ['id' => $session->getId()]);
    }

    #[Route('/sport/muscu/seance/{id}/infos', name: 'app_session_info', requirements: ['id' => '\d+'], methods: ['POST'])]
    public function info(int $id, Request $request, #[MapRequestPayload] SessionInfoPayload $payload, WorkoutSessionRepository $sessions, EntityManagerInterface $em): RedirectResponse
    {
        $this->requireCsrf($request);
        $session = $sessions->findOwned($id, $this->user()) ?? throw $this->createNotFoundException();

        $duration = ctype_digit($payload->duration) && $payload->duration !== '' ? (int) $payload->duration : null;
        $session->setInfo($payload->name, $duration, $payload->notes);
        $em->flush();
        $this->addFlash('success', 'Séance mise à jour.');

        return $this->redirectToRoute('app_session_show', ['id' => $session->getId()]);
    }

    #[Route('/sport/muscu/seance/{id}/supprimer', name: 'app_session_delete', requirements: ['id' => '\d+'], methods: ['POST'])]
    public function delete(int $id, Request $request, WorkoutSessionRepository $sessions, EntityManagerInterface $em): RedirectResponse
    {
        $this->requireCsrf($request);
        $session = $sessions->findOwned($id, $this->user());
        if ($session !== null) {
            $em->remove($session); // les séries de la séance sont supprimées par la base (ON DELETE CASCADE)
            $em->flush();
            $this->addFlash('success', 'Séance supprimée.');
        }

        return $this->redirectToRoute('app_strength');
    }

    #[Route('/sport/muscu/seance/{id}/routine', name: 'app_session_save_routine', requirements: ['id' => '\d+'], methods: ['POST'])]
    public function saveRoutine(int $id, Request $request, #[MapRequestPayload] RoutineNamePayload $payload, WorkoutSessionRepository $sessions, EntityManagerInterface $em): RedirectResponse
    {
        $this->requireCsrf($request);
        $user = $this->user();
        $session = $sessions->findOwned($id, $user) ?? throw $this->createNotFoundException();

        // Par exercice : nombre de séries, et répétitions/charge de la dernière série (la plus récente fait foi).
        $perExercise = [];
        foreach ($session->getSets() as $set) {
            $name = $set->getExercise();
            $perExercise[$name] = [
                'exercise' => $name,
                'sets' => ($perExercise[$name]['sets'] ?? 0) + 1,
                'reps' => $set->getReps(),
                'weightKg' => $set->getWeightKg(),
            ];
        }

        if ($perExercise === []) {
            $this->addFlash('error', 'Ajoutez au moins une série avant d\'enregistrer la routine.');
        } else {
            $em->persist(new Routine($user, trim($payload->name) !== '' ? $payload->name : $session->getName(), array_values($perExercise)));
            $em->flush();
            $this->addFlash('success', 'Routine enregistrée : vous la retrouvez dans l\'onglet Musculation.');
        }

        return $this->redirectToRoute('app_session_show', ['id' => $session->getId()]);
    }

    #[Route('/sport/muscu/routine/{id}/supprimer', name: 'app_routine_delete', requirements: ['id' => '\d+'], methods: ['POST'])]
    public function deleteRoutine(int $id, Request $request, RoutineRepository $routines, EntityManagerInterface $em): RedirectResponse
    {
        $this->requireCsrf($request);
        $routine = $routines->findOwned($id, $this->user());
        if ($routine !== null) {
            $em->remove($routine);
            $em->flush();
            $this->addFlash('success', 'Routine supprimée.');
        }

        return $this->redirectToRoute('app_strength');
    }

    /** Date facultative : aujourd'hui par défaut, jamais dans le futur ni au-delà de 1 an en arrière. */
    private function parseDate(string $raw): \DateTimeImmutable
    {
        $today = new \DateTimeImmutable('today');
        $date = \DateTimeImmutable::createFromFormat('!Y-m-d', $raw);

        return $date === false || $date > $today || $date < $today->modify('-1 year') ? $today : $date;
    }

    /** « 82,5 » ou « 82.5 » → 82.5. Retourne null si ce n'est pas un nombre valide et positif ou nul. */
    private function parseKg(string $raw): ?float
    {
        $raw = str_replace(',', '.', trim($raw));
        if ($raw === '' || !is_numeric($raw)) {
            return null;
        }
        $kg = (float) $raw;

        return is_finite($kg) && $kg >= 0 ? $kg : null;
    }
}
