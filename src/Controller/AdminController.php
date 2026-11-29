<?php

namespace App\Controller;

use App\Account\AccountEraser;
use App\Admin\AdminAuditor;
use App\Admin\AdminStats;
use App\Admin\ConfirmEmailPayload;
use App\Chart\ChartBuilder;
use App\Entity\AdminLog;
use App\Entity\User;
use App\Repository\AdminLogRepository;
use App\Repository\UserRepository;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Attribute\MapRequestPayload;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/**
 * Interface d'administration, faite à la main : tableau de bord, utilisateurs, journal, système.
 *
 * Deux verrous : security.yaml (access_control ^/admin) ET #[IsGranted] ci-dessous.
 * Confidentialité : l'admin voit les comptes et l'activité, jamais le contenu de santé (voir AdminStats).
 * Flux d'une action : formulaire → CSRF → règles de protection → base → journal d'audit → redirection.
 */
#[IsGranted(User::ROLE_ADMIN)]
final class AdminController extends AbstractAppController
{
    public function __construct(
        private readonly AdminStats $stats,
        private readonly AdminAuditor $auditor,
        private readonly UserRepository $users,
        private readonly EntityManagerInterface $em,
    ) {
    }

    #[Route('/admin', name: 'app_admin', methods: ['GET'])]
    public function dashboard(ChartBuilder $charts): Response
    {
        $signups = $this->stats->signupsPerDay(30);

        return $this->render('admin/dashboard.html.twig', [
            'o' => $this->stats->overview(),
            'volumes' => $this->stats->volumes(),
            'signupCharts' => $charts->sized(fn (int $w, int $h) => $charts->line($signups['values'], $signups['labels'], null, '', $w, $h), 1100, 240),
            'signupTotal' => (int) array_sum($signups['values']),
            'tab' => 'dashboard',
        ]);
    }

    #[Route('/admin/utilisateurs', name: 'app_admin_users', methods: ['GET'])]
    public function list(Request $request): Response
    {
        $q = $request->query->getString('q');
        $result = $this->stats->users($q, $request->query->getString('tri'), $request->query->getInt('page', 1));

        return $this->render('admin/users.html.twig', [...$result, 'q' => $q, 'me' => $this->user(), 'tab' => 'users']);
    }

    #[Route('/admin/utilisateurs/{id}', name: 'app_admin_user', requirements: ['id' => '\d+'], methods: ['GET'])]
    public function show(int $id): Response
    {
        $detail = $this->stats->userDetail($id) ?? throw $this->createNotFoundException();

        return $this->render('admin/user.html.twig', [...$detail, 'me' => $this->user(), 'tab' => 'users']);
    }

    /** Suspend un compte (il ne peut plus se connecter, sa session est coupée) ou le réactive. */
    #[Route('/admin/utilisateurs/{id}/suspendre', name: 'app_admin_user_suspend', requirements: ['id' => '\d+'], methods: ['POST'])]
    public function toggleSuspend(int $id, Request $request): RedirectResponse
    {
        $this->requireCsrf($request);
        $target = $this->users->find($id) ?? throw $this->createNotFoundException();
        $admin = $this->user();

        if ($target->getId() === $admin->getId()) {
            $this->addFlash('error', 'Vous ne pouvez pas suspendre votre propre compte.');

            return $this->redirectToRoute('app_admin_user', ['id' => $id]);
        }
        if ($target->isAdmin() && !$target->isDisabled() && $this->stats->activeAdminCount() <= 1) {
            $this->addFlash('error', 'Impossible : c\'est le dernier administrateur actif.');

            return $this->redirectToRoute('app_admin_user', ['id' => $id]);
        }

        if ($target->isDisabled()) {
            $target->enable();
            $action = AdminLog::ACTION_REACTIVATE;
            $this->addFlash('success', 'Compte réactivé.');
        } else {
            $target->disable();
            $action = AdminLog::ACTION_SUSPEND;
            $this->addFlash('success', 'Compte suspendu : il ne peut plus se connecter.');
        }
        $this->em->flush();
        $this->auditor->record($admin, $action, $target->getEmail());

        return $this->redirectToRoute('app_admin_user', ['id' => $id]);
    }

    /** Donne ou retire le rôle administrateur. */
    #[Route('/admin/utilisateurs/{id}/admin', name: 'app_admin_user_admin', requirements: ['id' => '\d+'], methods: ['POST'])]
    public function toggleAdmin(int $id, Request $request): RedirectResponse
    {
        $this->requireCsrf($request);
        $target = $this->users->find($id) ?? throw $this->createNotFoundException();
        $admin = $this->user();

        if ($target->isAdmin() && $target->getId() === $admin->getId()) {
            $this->addFlash('error', 'Vous ne pouvez pas vous retirer vous-même le rôle administrateur : demandez à un autre administrateur.');

            return $this->redirectToRoute('app_admin_user', ['id' => $id]);
        }
        if ($target->isAdmin() && $this->stats->activeAdminCount() <= 1) {
            $this->addFlash('error', 'Impossible : c\'est le dernier administrateur actif.');

            return $this->redirectToRoute('app_admin_user', ['id' => $id]);
        }

        $makeAdmin = !$target->isAdmin();
        $target->setAdmin($makeAdmin);
        $this->em->flush();
        $this->auditor->record($admin, $makeAdmin ? AdminLog::ACTION_PROMOTE : AdminLog::ACTION_DEMOTE, $target->getEmail());
        $this->addFlash('success', $makeAdmin ? 'Ce compte est maintenant administrateur.' : 'Rôle administrateur retiré.');

        return $this->redirectToRoute('app_admin_user', ['id' => $id]);
    }

    /** Supprime définitivement un compte et TOUTES ses données (comme le fait l'utilisateur dans ses réglages). */
    #[Route('/admin/utilisateurs/{id}/supprimer', name: 'app_admin_user_delete', requirements: ['id' => '\d+'], methods: ['POST'])]
    public function delete(int $id, Request $request, #[MapRequestPayload] ConfirmEmailPayload $payload, AccountEraser $eraser): RedirectResponse
    {
        $this->requireCsrf($request);
        $target = $this->users->find($id) ?? throw $this->createNotFoundException();
        $admin = $this->user();

        if ($target->getId() === $admin->getId()) {
            $this->addFlash('error', 'Vous ne pouvez pas supprimer votre propre compte depuis l\'administration : utilisez vos réglages.');

            return $this->redirectToRoute('app_admin_user', ['id' => $id]);
        }
        if ($target->isAdmin() && !$target->isDisabled() && $this->stats->activeAdminCount() <= 1) {
            $this->addFlash('error', 'Impossible : c\'est le dernier administrateur actif.');

            return $this->redirectToRoute('app_admin_user', ['id' => $id]);
        }
        // Confirmation : l'admin doit retaper l'e-mail exact (évite de supprimer le mauvais compte d'un clic).
        if (mb_strtolower(trim($payload->confirm)) !== $target->getEmail()) {
            $this->addFlash('error', 'Confirmation incorrecte : retapez exactement l\'e-mail du compte pour le supprimer.');

            return $this->redirectToRoute('app_admin_user', ['id' => $id]);
        }

        $email = $target->getEmail();
        $eraser->deleteAccount($target);
        $this->auditor->record($admin, AdminLog::ACTION_DELETE, $email);
        $this->addFlash('success', "Le compte $email et toutes ses données ont été supprimés.");

        return $this->redirectToRoute('app_admin_users');
    }

    #[Route('/admin/journal', name: 'app_admin_log', methods: ['GET'])]
    public function log(AdminLogRepository $logs): Response
    {
        return $this->render('admin/log.html.twig', ['logs' => $logs->findRecent(100), 'tab' => 'log']);
    }

    #[Route('/admin/systeme', name: 'app_admin_system', methods: ['GET'])]
    public function system(): Response
    {
        return $this->render('admin/system.html.twig', ['s' => $this->stats->system(), 'o' => $this->stats->overview(), 'tab' => 'system']);
    }
}
