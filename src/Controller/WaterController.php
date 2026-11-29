<?php

namespace App\Controller;

use App\Entity\WaterLog;
use App\Hydration\WaterPayload;
use App\Repository\WaterLogRepository;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Attribute\MapRequestPayload;
use Symfony\Component\Routing\Attribute\Route;

/**
 * Suivi de l'eau : ajouter une prise (boutons rapides ou quantité libre) et annuler une erreur.
 *
 * Flux : formulaire → #[MapRequestPayload] → contrôleur (CSRF + vérification de la quantité) → base → retour sur la page d'origine.
 */
final class WaterController extends AbstractAppController
{
    #[Route('/eau', name: 'app_water_add', methods: ['POST'])]
    public function add(Request $request, #[MapRequestPayload] WaterPayload $payload, EntityManagerInterface $em): RedirectResponse
    {
        $this->requireCsrf($request);

        $ml = ctype_digit($payload->amount) ? (int) $payload->amount : 0;
        if ($ml < WaterLog::MIN_ML || $ml > WaterLog::MAX_ML) {
            $this->addFlash('error', sprintf('Quantité invalide : entre %d ml et %d ml (3 litres).', WaterLog::MIN_ML, WaterLog::MAX_ML));
        } else {
            $em->persist(new WaterLog($this->user(), $ml));
            $em->flush();
        }

        return $this->back($payload->from);
    }

    #[Route('/eau/{id}/supprimer', name: 'app_water_delete', methods: ['POST'], requirements: ['id' => '\d+'])]
    public function delete(int $id, Request $request, WaterLogRepository $repo, EntityManagerInterface $em): RedirectResponse
    {
        $this->requireCsrf($request);
        // On filtre par utilisateur : impossible de supprimer la prise d'un autre.
        $log = $repo->findOwned($id, $this->user());
        if ($log !== null) {
            $em->remove($log);
            $em->flush();
        }

        return $this->back($request->request->getString('from'));
    }

    private function back(string $from): RedirectResponse
    {
        return $this->redirectToRoute($from === 'today' ? 'app_today' : 'app_nutrition');
    }
}
