<?php

namespace App\Controller;

use App\Health\SyncService;
use App\Intervals\IntervalsException;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Routing\Attribute\Route;

/** Déclenche une synchro Intervals.icu (appelée à l'ouverture de l'app si le cache est périmé). */
final class SyncController extends AbstractAppController
{
    #[Route('/sync', name: 'app_sync', methods: ['POST'])]
    public function __invoke(Request $request, SyncService $sync): JsonResponse
    {
        $this->requireCsrf($request);
        try {
            // false = une autre synchro de ce compte est déjà en cours : rien à faire.
            return new JsonResponse(['status' => $sync->sync($this->user()) ? 'ok' : 'busy']);
        } catch (IntervalsException $e) {
            return new JsonResponse(['status' => 'error', 'kind' => $e->kind, 'message' => $e->userMessage()]);
        }
    }
}
