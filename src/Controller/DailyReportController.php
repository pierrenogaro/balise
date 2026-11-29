<?php

namespace App\Controller;

use App\Coach\DailyReportGenerator;
use App\Repository\ProfileRepository;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\RateLimiter\RateLimiterFactoryInterface;
use Symfony\Component\Routing\Attribute\Route;

/** Bilan du jour : génération à la demande, et activation du bilan automatique du matin. */
final class DailyReportController extends AbstractAppController
{
    /** Génère (ou régénère) le bilan du jour. Renvoie du JSON pour la carte de l'écran Aujourd'hui. */
    #[Route('/bilan', name: 'app_report_generate', methods: ['POST'])]
    public function generate(Request $request, DailyReportGenerator $generator, RateLimiterFactoryInterface $aiLimiter): JsonResponse
    {
        $this->requireCsrf($request);
        $user = $this->user();
        if (!$aiLimiter->create((string) $user->getId())->consume()->isAccepted()) {
            return new JsonResponse(['error' => 'Limite de requêtes atteinte. Réessayez un peu plus tard.'], 429);
        }

        $report = $generator->generate($user, true, $request->request->getBoolean('force'));

        return new JsonResponse([
            'text' => $report->getContent(),
            'source' => $report->getSource(),
            'label' => $report->isAi() ? 'Rédigé par votre IA' : 'Bilan automatique (sans IA)',
            'day' => $report->getDay()->format('d/m/Y'),
        ]);
    }

    /** Active ou désactive le bilan automatique du matin (désactivé par défaut). */
    #[Route('/reglages/preferences', name: 'app_settings_preferences', methods: ['POST'])]
    public function preferences(Request $request, ProfileRepository $profiles, EntityManagerInterface $em): RedirectResponse
    {
        $this->requireCsrf($request);
        $profile = $profiles->getOrCreate($this->user());
        $profile->setDailyReportEnabled($request->request->getBoolean('daily_report'));
        $em->flush();
        $this->addFlash('success', $profile->isDailyReportEnabled() ? 'Bilan quotidien activé : il sera rédigé chaque matin vers 7 h 30.' : 'Bilan quotidien automatique désactivé.');

        return $this->redirectToRoute('app_settings', ['_fragment' => 'preferences']);
    }
}
