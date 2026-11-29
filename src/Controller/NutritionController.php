<?php

namespace App\Controller;

use App\Coach\AiException;
use App\Coach\MealAnalyzer;
use App\Entity\Meal;
use App\Health\WeightResolver;
use App\Hydration\HydrationTracker;
use App\Nutrition\EnergyBalanceCalculator;
use App\Nutrition\MealTimePayload;
use App\Repository\ActivityRepository;
use App\Repository\WaterLogRepository;
use App\Repository\MealRepository;
use App\Repository\ProfileRepository;
use App\Scoring\NutritionTargetCalculator;
use App\Security\CredentialsProvider;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Attribute\MapRequestPayload;
use Symfony\Component\RateLimiter\RateLimiterFactoryInterface;
use Symfony\Component\Routing\Attribute\Route;

/** Nutrition : repas estimés par l'IA (texte ou photo), total du jour vs objectif. */
final class NutritionController extends AbstractAppController
{
    private const MAX_PHOTO_BYTES = 6_000_000;

    #[Route('/nutrition', name: 'app_nutrition', methods: ['GET'])]
    public function index(
        MealRepository $meals,
        ProfileRepository $profiles,
        ActivityRepository $activities,
        NutritionTargetCalculator $calculator,
        CredentialsProvider $credentials,
        WeightResolver $weightResolver,
        EnergyBalanceCalculator $energy,
        HydrationTracker $hydration,
        WaterLogRepository $waterLogs,
    ): Response {
        $user = $this->user();
        $today = new \DateTimeImmutable('today');
        $profile = $profiles->getOrCreate($user);
        // Poids actuel : la montre s'il est récent, sinon le profil (la source est affichée sur la page).
        $weight = $weightResolver->resolve($user);

        // Dépense des séances du jour : somme des calories connues (null → indisponible, pas 0).
        $activityKcal = 0.0;
        $known = false;
        foreach ($activities->findSince($user, $today) as $a) {
            if ($a->getCalories() !== null) {
                $activityKcal += $a->getCalories();
                $known = true;
            }
        }

        $todayMeals = $meals->findForDay($user, $today);
        $totals = ['kcal' => 0, 'protein' => 0.0, 'carbs' => 0.0, 'fat' => 0.0];
        foreach ($todayMeals as $m) {
            $totals['kcal'] += $m->getKcal();
            $totals['protein'] += $m->getProtein();
            $totals['carbs'] += $m->getCarbs();
            $totals['fat'] += $m->getFat();
        }

        return $this->render('nutrition/index.html.twig', [
            'targets' => $calculator->calculate($weight->kg, $profile->getGoal(), $activityKcal),
            'weight' => $weight,
            // Bilan d'énergie du jour : mangé, brûlé en séances, dépense estimée et écart.
            'energy' => $energy->forDay($user, $today),
            // Eau du jour : bu, objectif, et les prises (pour pouvoir annuler une erreur).
            'water' => $hydration->forDay($user, $today),
            'waterEntries' => $waterLogs->findForDay($user, $today),
            'activityKnown' => $known,
            'meals' => $todayMeals,
            'totals' => $totals,
            'recent' => $meals->findRecentDistinct($user),
            'profile' => $profile,
            // Sans clé d'IA, impossible d'estimer un repas : on le dit avant que l'utilisateur clique.
            'aiConfigured' => $credentials->aiFor($user, 'meal') !== null,
        ]);
    }

    /** Analyse un repas (texte et/ou photo) avec Claude. Renvoie du JSON. */
    #[Route('/nutrition/analyser', name: 'app_nutrition_analyze', methods: ['POST'])]
    public function analyze(Request $request, MealAnalyzer $analyzer, RateLimiterFactoryInterface $aiLimiter, CredentialsProvider $credentials): JsonResponse
    {
        $this->requireCsrf($request);
        $config = $credentials->aiFor($this->user(), 'meal');
        if ($config === null) {
            return new JsonResponse(['error' => 'Ajoutez votre clé API d\'IA dans Réglages → Connexions pour analyser un repas.'], 409);
        }
        $limit = $aiLimiter->create((string) $this->user()->getId())->consume();
        if (!$limit->isAccepted()) {
            return new JsonResponse(['error' => 'Limite de requêtes IA atteinte. Réessayez un peu plus tard.'], 429);
        }

        $description = trim($request->request->getString('description'));
        if (mb_strlen($description) > 500) {
            return new JsonResponse(['error' => 'Description trop longue (500 caractères maximum).'], 422);
        }

        $imageB64 = $imageType = null;
        $photo = $request->files->get('photo');
        if ($photo !== null) {
            // On ne fait pas confiance au type annoncé par le navigateur : on lit le vrai type du fichier.
            $realType = $photo->isValid() ? (new \finfo(FILEINFO_MIME_TYPE))->file($photo->getPathname()) : false;
            if ($realType === false || !in_array($realType, MealAnalyzer::ALLOWED_IMAGE_TYPES, true)) {
                return new JsonResponse(['error' => 'Photo non reconnue (JPEG, PNG ou WebP uniquement).'], 422);
            }
            if ($photo->getSize() > self::MAX_PHOTO_BYTES) {
                return new JsonResponse(['error' => 'Photo trop lourde (6 Mo maximum).'], 422);
            }
            $imageB64 = base64_encode((string) file_get_contents($photo->getPathname()));
            $imageType = $realType;
        }
        if ($imageB64 !== null && !$config->provider->supportsVision()) {
            return new JsonResponse(['error' => $config->provider->label().' ne sait pas analyser les photos dans Balise : décrivez votre repas en texte, ou choisissez un fournisseur compatible dans Réglages → Connexions.'], 422);
        }
        if ($description === '' && $imageB64 === null) {
            return new JsonResponse(['error' => 'Décrivez votre repas ou prenez-le en photo.'], 422);
        }

        try {
            return new JsonResponse(['meal' => $analyzer->analyze($config, $description, $imageB64, $imageType)->toArray()]);
        } catch (AiException $e) {
            return new JsonResponse(['error' => $e->userMessage], 502);
        }
    }

    /** Enregistre un repas (après confirmation de l'estimation, éventuellement corrigée). */
    #[Route('/nutrition/repas', name: 'app_nutrition_add', methods: ['POST'])]
    public function add(Request $request, EntityManagerInterface $em): RedirectResponse
    {
        $this->requireCsrf($request);
        $r = $request->request;
        $name = trim($r->getString('name'));
        $kcal = $r->getInt('kcal');
        if ($name === '' || $kcal < 0 || $kcal > 5000) {
            $this->addFlash('error', 'Repas invalide.');

            return $this->redirectToRoute('app_nutrition');
        }

        // Chaque macro doit être un nombre fini entre 0 et 1000 g (« 1e999 » donnerait l'infini et casserait l'export).
        $macros = [];
        foreach (['protein', 'carbs', 'fat'] as $key) {
            $value = (float) $r->get($key, 0);
            if (!is_finite($value) || $value < 0 || $value > 1000) {
                $this->addFlash('error', 'Repas invalide : les protéines, glucides et lipides doivent être compris entre 0 et 1000 g.');

                return $this->redirectToRoute('app_nutrition');
            }
            $macros[$key] = $value;
        }

        // Jour et heure du repas : saisis par l'utilisateur (par défaut : maintenant).
        $eatenAt = $this->parseEatenAt($r->getString('eaten_on'), $r->getString('eaten_time'));

        $meal = (new Meal($this->user(), $name, $eatenAt))->setMacros(
            $kcal,
            $macros['protein'],
            $macros['carbs'],
            $macros['fat'],
            ($advice = trim($r->getString('advice'))) !== '' ? mb_substr($advice, 0, 500) : null,
        );
        $em->persist($meal);
        $em->flush();

        return $this->redirectToRoute('app_nutrition');
    }

    /** « Rajouter en un geste » : copie un repas récent à l'instant présent. */
    #[Route('/nutrition/repas/{id}/repeter', name: 'app_nutrition_repeat', methods: ['POST'], requirements: ['id' => '\d+'])]
    public function repeat(int $id, Request $request, MealRepository $repo, EntityManagerInterface $em): RedirectResponse
    {
        $this->requireCsrf($request);
        $source = $repo->findOneBy(['id' => $id, 'user' => $this->user()]);
        if ($source !== null) {
            $em->persist((new Meal($this->user(), $source->getName(), new \DateTimeImmutable()))
                ->setMacros($source->getKcal(), $source->getProtein(), $source->getCarbs(), $source->getFat(), $source->getAdvice()));
            $em->flush();
        }

        return $this->redirectToRoute('app_nutrition');
    }

    /** Change l'heure d'un repas (le jour reste le même). */
    #[Route('/nutrition/repas/{id}/heure', name: 'app_nutrition_time', methods: ['POST'], requirements: ['id' => '\d+'])]
    public function changeTime(int $id, Request $request, #[MapRequestPayload] MealTimePayload $payload, MealRepository $repo, EntityManagerInterface $em): RedirectResponse
    {
        $this->requireCsrf($request);
        // On filtre par utilisateur : impossible de modifier le repas d'un autre.
        $meal = $repo->findOneBy(['id' => $id, 'user' => $this->user()]);
        if ($meal === null) {
            return $this->redirectToRoute('app_nutrition');
        }

        if (\DateTimeImmutable::createFromFormat('!H:i', $payload->time) === false) {
            $this->addFlash('error', 'Heure invalide : utilisez le format HH:MM, par exemple 12:30.');
        } else {
            $meal->setEatenAt($this->parseEatenAt($meal->getEatenAt()->format('Y-m-d'), $payload->time));
            $em->flush();
            $this->addFlash('success', 'Heure du repas modifiée.');
        }

        return $this->redirectToRoute('app_nutrition');
    }

    /**
     * Date et heure d'un repas saisies par l'utilisateur : jamais dans le futur, jamais plus de 30 jours en arrière.
     * Sans heure valide : maintenant (si c'est aujourd'hui) ou midi.
     */
    private function parseEatenAt(string $date, string $time): \DateTimeImmutable
    {
        $now = new \DateTimeImmutable();
        $today = $now->setTime(0, 0);
        $day = \DateTimeImmutable::createFromFormat('!Y-m-d', $date);
        if ($day === false || $day > $today || $day < $today->modify('-30 days')) {
            $day = $today;
        }

        $clock = \DateTimeImmutable::createFromFormat('!H:i', $time);
        if ($clock === false) {
            return $day == $today ? $now : $day->setTime(12, 0);
        }
        $eatenAt = $day->setTime((int) $clock->format('H'), (int) $clock->format('i'));

        return $eatenAt > $now ? $now : $eatenAt;
    }

    #[Route('/nutrition/repas/{id}/supprimer', name: 'app_nutrition_delete', methods: ['POST'], requirements: ['id' => '\d+'])]
    public function delete(int $id, Request $request, MealRepository $repo, EntityManagerInterface $em): RedirectResponse
    {
        $this->requireCsrf($request);
        $meal = $repo->findOneBy(['id' => $id, 'user' => $this->user()]);
        if ($meal !== null) {
            $em->remove($meal);
            $em->flush();
        }

        return $this->redirectToRoute('app_nutrition');
    }
}
