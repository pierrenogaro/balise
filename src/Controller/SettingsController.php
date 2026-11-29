<?php

namespace App\Controller;

use App\Account\AccountEraser;
use App\Account\AccountExporter;
use App\Enum\CoachTone;
use App\Enum\Goal;
use App\Intervals\IntervalsClientInterface;
use App\Intervals\IntervalsException;
use App\Repository\ProfileRepository;
use App\Repository\SyncStateRepository;
use App\Repository\UserRepository;
use App\Security\CredentialsProvider;
use App\Security\SecretBox;
use App\Account\AccountEraser as Eraser;
use App\Health\DataCoverage;
use App\Health\WeightResolver;
use App\Coach\AiProvider;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Core\Authentication\Token\Storage\TokenStorageInterface;

/**
 * Réglages : profil sportif, connexions (clés API), compte, et droits RGPD
 * (rectification, export, effacement).
 */
final class SettingsController extends AbstractAppController
{
    #[Route('/reglages', name: 'app_settings', methods: ['GET'])]
    public function index(ProfileRepository $profiles, SyncStateRepository $syncStates, DataCoverage $coverage, WeightResolver $weightResolver): Response
    {
        $user = $this->user();

        return $this->render('settings/index.html.twig', [
            'profile' => $profiles->getOrCreate($user),
            // Le poids réellement utilisé par Balise (montre ou profil) et sa source : on ne laisse plus deviner.
            'weight' => $weightResolver->resolve($user),
            'sync' => $syncStates->findOneBy(['user' => $user]),
            'goals' => Goal::cases(),
            'providers' => AiProvider::cases(),
            'coverage' => $coverage->compute($user),
            'tones' => CoachTone::cases(),
            'me' => $user,
        ]);
    }

    /** Profil sportif : poids, objectifs, ton du coach. */
    #[Route('/reglages', name: 'app_settings_save', methods: ['POST'])]
    public function save(Request $request, ProfileRepository $profiles, EntityManagerInterface $em): RedirectResponse
    {
        $this->requireCsrf($request);
        $profile = $profiles->getOrCreate($this->user());
        $r = $request->request;

        $weightRaw = trim(str_replace(',', '.', $r->getString('weight')));
        $weight = $weightRaw === '' ? null : (float) $weightRaw;
        if ($weight !== null && ($weight < 30 || $weight > 250)) {
            $this->addFlash('error', 'Le poids doit être compris entre 30 et 250 kg.');

            return $this->redirectToRoute('app_settings');
        }

        $sleepTargetRaw = trim(str_replace(',', '.', $r->getString('sleep_target_hours')));
        $sleepTarget = $sleepTargetRaw === '' ? $profile->getSleepTargetHours() : (float) $sleepTargetRaw;
        if ($sleepTarget < 4 || $sleepTarget > 12) {
            $this->addFlash('error', 'L\'objectif de sommeil doit être compris entre 4 et 12 heures.');

            return $this->redirectToRoute('app_settings');
        }

        // Objectif d'eau : vide = calcul automatique (poids + sport), sinon un nombre de ml raisonnable.
        $waterRaw = trim($r->getString('water_goal_ml'));
        $waterGoal = null;
        if ($waterRaw !== '') {
            if (!ctype_digit($waterRaw) || (int) $waterRaw < 500 || (int) $waterRaw > 6000) {
                $this->addFlash('error', 'L\'objectif d\'eau doit être compris entre 500 et 6 000 ml (ou laissé vide pour un calcul automatique).');

                return $this->redirectToRoute('app_settings');
            }
            $waterGoal = (int) $waterRaw;
        }

        $this->user()->setFirstName($r->getString('first_name'));
        $profile->setWeightKg($weight)
            ->setWaterGoalMl($waterGoal)
            ->setSleepTargetHours($sleepTarget)
            ->setGoal(Goal::tryFrom($r->getString('goal')) ?? $profile->getGoal())
            ->setCoachTone(CoachTone::tryFrom($r->getString('tone')) ?? $profile->getCoachTone())
            ->setTargetEvent(mb_substr($r->getString('target_event'), 0, 255));
        $em->flush();
        $this->addFlash('success', 'Profil enregistré.');

        return $this->redirectToRoute('app_settings');
    }

    /**
     * Enregistre (ou modifie) les clés API. Un champ « clé » laissé vide CONSERVE la clé actuelle :
     * on n'affiche jamais une clé enregistrée, même à son propriétaire.
     */
    #[Route('/reglages/connexions', name: 'app_settings_connections', methods: ['POST'])]
    public function connections(
        Request $request,
        ProfileRepository $profiles,
        SyncStateRepository $syncStates,
        SecretBox $box,
        EntityManagerInterface $em,
        Eraser $eraser,
    ): RedirectResponse {
        $this->requireCsrf($request);
        $user = $this->user();
        $profile = $profiles->getOrCreate($user);
        $r = $request->request;
        $messages = [];

        $athlete = trim($r->getString('intervals_athlete_id'));
        $intervalsKey = trim($r->getString('intervals_api_key'));
        $aiKey = trim($r->getString('ai_api_key'));
        $aiProvider = AiProvider::tryFrom($r->getString('ai_provider', $profile->getAiProvider()->value)) ?? $profile->getAiProvider();
        $aiModel = trim($r->getString('ai_model'));

        if ($athlete !== '') {
            if (!preg_match('/^i?\d{3,12}$/', $athlete)) {
                $this->addFlash('error', 'ID athlète invalide : il ressemble à i123456.');

                return $this->redirectToRoute('app_settings');
            }
            $newAthlete = ctype_digit($athlete) ? 'i'.$athlete : $athlete;
            // Autre compte Intervals : on purge l'ancien cache pour ne pas mélanger deux personnes.
            if ($profile->getIntervalsAthleteId() !== null && $profile->getIntervalsAthleteId() !== $newAthlete) {
                $eraser->eraseSyncedData($user);
            }
            $profile->setIntervalsAthleteId($newAthlete);
        }
        if ($intervalsKey !== '') {
            if (!preg_match('/^[A-Za-z0-9_\-]{8,128}$/', $intervalsKey)) {
                $this->addFlash('error', 'Clé API Intervals.icu invalide (caractères inattendus).');

                return $this->redirectToRoute('app_settings');
            }
            $profile->setIntervalsApiKeyEnc($box->encrypt($intervalsKey));
            $syncStates->getOrCreate($user); // la prochaine ouverture déclenchera une synchro
            $messages[] = 'Clé Intervals.icu enregistrée.';
        }
        // Fournisseur d'IA, modèle et clé.
        if ($aiModel !== '' && !preg_match('/^[A-Za-z0-9._\-:]{1,80}$/', $aiModel)) {
            $this->addFlash('error', 'Nom de modèle invalide (lettres, chiffres, points et tirets uniquement).');

            return $this->redirectToRoute('app_settings');
        }
        if ($aiProvider !== $profile->getAiProvider() && $aiKey === '' && $profile->hasAiKey()) {
            // L'ancienne clé appartient à l'ancien fournisseur : elle ne marcherait pas avec le nouveau.
            $this->addFlash('error', 'Vous changez de fournisseur d\'IA : saisissez aussi la clé API de ce nouveau fournisseur.');

            return $this->redirectToRoute('app_settings');
        }
        if ($aiKey !== '') {
            if (!preg_match($aiProvider->keyPattern(), $aiKey)) {
                $this->addFlash('error', 'Clé API invalide pour '.$aiProvider->label().' (elle ressemble à « '.$aiProvider->keyHint().' »).');

                return $this->redirectToRoute('app_settings');
            }
            $profile->setAiApiKeyEnc($box->encrypt($aiKey));
            $messages[] = 'Clé d\'IA enregistrée.';
        }
        $profile->setAiProvider($aiProvider)->setAiModel($aiModel);
        $em->flush();

        // Une modification d'identifiants remet le compteur de synchro à zéro pour resynchroniser tout de suite.
        if ($intervalsKey !== '' || $athlete !== '') {
            $state = $syncStates->findOneBy(['user' => $user]);
            if ($state !== null) {
                $em->remove($state);
                $em->flush();
            }
        }

        $this->addFlash('success', $messages === [] ? 'Connexions mises à jour.' : implode(' ', $messages).' Utilisez « Tester la connexion » pour vérifier.');

        return $this->redirectToRoute('app_settings');
    }

    /** Supprime une clé enregistrée (Intervals.icu ou Claude). */
    #[Route('/reglages/connexions/{service}/supprimer', name: 'app_settings_connection_delete', methods: ['POST'], requirements: ['service' => 'intervals|ai'])]
    public function deleteConnection(string $service, Request $request, ProfileRepository $profiles, EntityManagerInterface $em): RedirectResponse
    {
        $this->requireCsrf($request);
        $profile = $profiles->getOrCreate($this->user());
        if ($service === 'intervals') {
            $profile->setIntervalsApiKeyEnc(null)->setIntervalsAthleteId(null);
            $this->addFlash('success', 'Connexion Intervals.icu supprimée. Vos données déjà synchronisées restent visibles : vous pouvez les effacer plus bas.');
        } else {
            $profile->setAiApiKeyEnc(null);
            $this->addFlash('success', 'Clé d\'IA supprimée : le coach et l\'analyse de repas sont désactivés.');
        }
        $em->flush();

        return $this->redirectToRoute('app_settings');
    }

    #[Route('/reglages/tester-intervals', name: 'app_settings_test', methods: ['POST'])]
    public function testConnection(Request $request, IntervalsClientInterface $intervals, CredentialsProvider $credentials): JsonResponse
    {
        $this->requireCsrf($request);
        $creds = $credentials->intervalsFor($this->user());
        if ($creds === null) {
            return new JsonResponse(['ok' => false, 'message' => (new IntervalsException(IntervalsException::NOT_CONFIGURED, ''))->userMessage()]);
        }
        try {
            $name = $intervals->testConnection($creds);

            return new JsonResponse(['ok' => true, 'message' => 'Connexion réussie'.($name ? ' : '.$name : '').'.']);
        } catch (IntervalsException $e) {
            return new JsonResponse(['ok' => false, 'message' => $e->userMessage()]);
        }
    }

    /** Changement d'e-mail et/ou de mot de passe. Exige le mot de passe actuel. */
    #[Route('/reglages/compte', name: 'app_settings_account', methods: ['POST'])]
    public function account(Request $request, UserPasswordHasherInterface $hasher, UserRepository $users, EntityManagerInterface $em): RedirectResponse
    {
        $this->requireCsrf($request);
        $user = $this->user();
        $r = $request->request;

        if (!$hasher->isPasswordValid($user, $r->getString('current_password'))) {
            $this->addFlash('error', 'Mot de passe actuel incorrect.');

            return $this->redirectToRoute('app_settings');
        }

        $email = mb_strtolower(trim($r->getString('email')));
        $newPassword = $r->getString('new_password');
        $changed = [];

        if ($email !== '' && $email !== $user->getEmail()) {
            $taken = $users->findOneBy(['email' => $email]);
            if (!filter_var($email, FILTER_VALIDATE_EMAIL) || mb_strlen($email) > 180 || $taken !== null) {
                $this->addFlash('error', 'Cette adresse e-mail est invalide ou indisponible.');

                return $this->redirectToRoute('app_settings');
            }
            $user->setEmail($email);
            $changed[] = 'e-mail';
        }
        if ($newPassword !== '') {
            if (mb_strlen($newPassword) < 12 || $newPassword !== $r->getString('new_password_confirm')) {
                $this->addFlash('error', 'Nouveau mot de passe : 12 caractères minimum, et les deux saisies doivent correspondre.');

                return $this->redirectToRoute('app_settings');
            }
            $user->setPassword($hasher->hashPassword($user, $newPassword));
            $changed[] = 'mot de passe';
        }

        if ($changed === []) {
            $this->addFlash('error', 'Rien à modifier.');
        } else {
            $em->flush();
            $this->addFlash('success', 'Compte mis à jour ('.implode(' et ', $changed).').');
        }

        return $this->redirectToRoute('app_settings');
    }

    /** Export de toutes les données (portabilité, RGPD art. 20) en JSON. */
    #[Route('/reglages/export', name: 'app_settings_export', methods: ['GET'])]
    public function export(AccountExporter $exporter): Response
    {
        $json = json_encode($exporter->export($this->user()), JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
        $response = new Response($json);
        $response->headers->set('Content-Type', 'application/json; charset=UTF-8');
        $response->headers->set('Content-Disposition', 'attachment; filename="balise-export-'.date('Y-m-d').'.json"');
        $response->headers->set('Cache-Control', 'no-store');

        return $response;
    }

    /** Efface les données de santé mais conserve le compte. */
    #[Route('/reglages/effacer-donnees', name: 'app_settings_erase_data', methods: ['POST'])]
    public function eraseData(Request $request, AccountEraser $eraser): RedirectResponse
    {
        $this->requireCsrf($request);
        $eraser->eraseHealthData($this->user());
        $this->addFlash('success', 'Vos données de santé, repas, séries, poids et objectif ont été effacés, et Intervals.icu a été déconnecté. Reconnectez-le quand vous voulez.');

        return $this->redirectToRoute('app_settings');
    }

    /** Suppression définitive du compte (RGPD art. 17). Exige le mot de passe et une confirmation explicite. */
    #[Route('/reglages/supprimer-compte', name: 'app_settings_delete_account', methods: ['POST'])]
    public function deleteAccount(
        Request $request,
        AccountEraser $eraser,
        UserPasswordHasherInterface $hasher,
        TokenStorageInterface $tokens,
    ): RedirectResponse {
        $this->requireCsrf($request);
        $user = $this->user();

        if (!$hasher->isPasswordValid($user, $request->request->getString('password')) || $request->request->getString('confirm') !== 'SUPPRIMER') {
            $this->addFlash('error', 'Suppression annulée : mot de passe incorrect ou confirmation « SUPPRIMER » manquante.');

            return $this->redirectToRoute('app_settings');
        }

        $eraser->deleteAccount($user);
        // On ferme la session : l'utilisateur n'existe plus.
        $tokens->setToken(null);
        $request->getSession()->invalidate();
        $request->getSession()->getFlashBag()->add('success', 'Votre compte et toutes vos données ont été supprimés définitivement.');

        return $this->redirectToRoute('app_home');
    }
}
