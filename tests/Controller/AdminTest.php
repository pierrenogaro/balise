<?php

namespace App\Tests\Controller;

use App\Admin\AdminStats;
use App\Entity\CoachMessage;
use App\Entity\Meal;
use App\Entity\User;
use App\Repository\ProfileRepository;
use App\Repository\UserRepository;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;

/**
 * L'interface d'administration : accès réservé, chiffres, confidentialité, suspension, suppression, journal.
 * Chaque test crée ses propres comptes (ils sont supprimés après) : il ne touche à aucune donnée existante.
 */
final class AdminTest extends WebTestCase
{
    private const PASSWORD = 'correct horse battery staple';
    private KernelBrowser $client;
    /** @var list<string> */
    private array $emails = [];

    protected function setUp(): void
    {
        $this->client = static::createClient();
    }

    protected function tearDown(): void
    {
        $em = static::getContainer()->get(EntityManagerInterface::class);
        $em->clear();
        foreach ($this->emails as $email) {
            if ($user = static::getContainer()->get(UserRepository::class)->findOneBy(['email' => $email])) {
                $em->remove($user);
            }
        }
        $em->flush();
        // Le journal d'audit n'est pas lié aux comptes (il survit à leur suppression) : on le nettoie ici.
        $em->getConnection()->executeStatement("DELETE FROM admin_log WHERE admin_email LIKE '%@example.test'");
        parent::tearDown();
    }

    private function createUser(bool $admin = false, string $prefix = 'adm'): User
    {
        $email = $prefix.'-'.bin2hex(random_bytes(4)).'@example.test';
        $this->emails[] = $email;
        $user = (new User())->setEmail($email)->recordConsents()->setAdmin($admin);
        $user->setPassword(static::getContainer()->get(UserPasswordHasherInterface::class)->hashPassword($user, self::PASSWORD));
        $em = static::getContainer()->get(EntityManagerInterface::class);
        $em->persist($user);
        $em->flush();

        return $user;
    }

    private function em(): EntityManagerInterface
    {
        return static::getContainer()->get(EntityManagerInterface::class);
    }

    private function reload(User $user): User
    {
        $this->em()->clear();

        return static::getContainer()->get(UserRepository::class)->find($user->getId());
    }

    /** @return iterable<string, array{0: string}> */
    public static function adminPages(): iterable
    {
        foreach (['/admin', '/admin/utilisateurs', '/admin/journal', '/admin/systeme'] as $url) {
            yield $url => [$url];
        }
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('adminPages')]
    public function testAnonymousVisitorsAreSentToLogin(string $url): void
    {
        $this->client->request('GET', $url);
        self::assertResponseRedirects('/login');
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('adminPages')]
    public function testOrdinaryUsersAreForbidden(string $url): void
    {
        $this->client->loginUser($this->createUser(admin: false));
        $this->client->request('GET', $url);
        self::assertResponseStatusCodeSame(403);
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('adminPages')]
    public function testAdminsCanOpenEveryPage(string $url): void
    {
        $this->client->loginUser($this->createUser(admin: true));
        $this->client->request('GET', $url);
        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('main', 'Administration');
        self::assertSelectorTextContains('main', 'ne sont pas accessibles');
    }

    public function testOnlyAdminsSeeTheAdminLink(): void
    {
        $this->client->loginUser($this->createUser(admin: false));
        $this->client->request('GET', '/app');
        self::assertSelectorNotExists('header a[href="/admin"]');

        $this->client->loginUser($this->createUser(admin: true));
        $this->client->request('GET', '/app');
        self::assertSelectorExists('header a[href="/admin"]');
    }

    public function testOverviewCountsAccountsAndSuspensions(): void
    {
        $stats = static::getContainer()->get(AdminStats::class);
        $before = $stats->overview();

        $this->createUser(admin: true);
        $suspended = $this->createUser();
        $suspended->disable();
        $this->em()->flush();

        $after = $stats->overview();

        self::assertSame($before['total'] + 2, $after['total']);
        self::assertSame($before['new7'] + 2, $after['new7']);
        self::assertSame($before['admins'] + 1, $after['admins']);
        self::assertSame($before['disabled'] + 1, $after['disabled']);
        self::assertSame($before['never_logged'] + 2, $after['never_logged']);
    }

    public function testUserListSearchSortAndPagination(): void
    {
        $prefix = 'srch'.bin2hex(random_bytes(3));
        $stats = static::getContainer()->get(AdminStats::class);
        foreach (range(1, 3) as $_) {
            $this->createUser(prefix: $prefix);
        }
        $this->createUser(prefix: 'other');

        $page1 = $stats->users($prefix, 'email', 1, 2);
        self::assertSame(3, $page1['total'], 'La recherche ne ramène que les 3 comptes au préfixe unique.');
        self::assertSame(2, $page1['pages']);
        self::assertCount(2, $page1['rows']);
        self::assertCount(1, $stats->users($prefix, 'email', 2, 2)['rows']);
        self::assertSame('inscription', $stats->users($prefix, 'nimporte-quoi', 1)['sort'], 'Un tri inconnu retombe sur le tri par défaut.');
        self::assertSame(2, $stats->users($prefix, 'email', 99, 2)['page'] , 'Une page trop grande retombe sur la dernière.');
        self::assertSame(0, $stats->users($prefix.'%', 'email', 1)['total'], 'Le % saisi est cherché tel quel, pas comme un joker SQL.');

        // Et via la page : la recherche passe par l'adresse.
        $this->client->loginUser($this->createUser(admin: true));
        $this->client->request('GET', '/admin/utilisateurs?q='.$prefix);
        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('main', '3 comptes pour');
        $this->client->request('GET', '/admin/utilisateurs?q=introuvable-'.bin2hex(random_bytes(4)));
        self::assertSelectorTextContains('main', 'Aucun compte ne correspond');
    }

    /** L'admin voit des NOMBRES, jamais le contenu de santé ni les clés API. */
    public function testUserDetailShowsCountsButNeverHealthContentOrKeys(): void
    {
        $target = $this->createUser();
        $this->em()->persist((new Meal($target, 'Repas ultra secret', new \DateTimeImmutable('today 08:00')))->setMacros(500, 20.0, 60.0, 10.0, 'Conseil ultra secret'));
        $this->em()->persist(new CoachMessage($target, 'user', 'Message du coach ultra secret'));
        static::getContainer()->get(ProfileRepository::class)->getOrCreate($target)->setIntervalsAthleteId('i999')->setIntervalsApiKeyEnc('cle-api-ultra-secrete');
        $this->em()->flush();

        $this->client->loginUser($this->createUser(admin: true));
        $this->client->request('GET', '/admin/utilisateurs/'.$target->getId());
        self::assertResponseIsSuccessful();
        $html = (string) $this->client->getResponse()->getContent();

        self::assertSelectorTextContains('main', $target->getEmail());
        self::assertSelectorTextContains('main', 'Repas');
        self::assertSelectorTextContains('main', 'connecté'); // Intervals : on sait seulement qu'une clé existe
        foreach (['Repas ultra secret', 'Conseil ultra secret', 'Message du coach ultra secret', 'cle-api-ultra-secrete', 'i999'] as $secret) {
            self::assertStringNotContainsString($secret, $html, "« $secret » ne doit jamais apparaître dans l'administration.");
        }
    }

    public function testSuspendedAccountIsLoggedOutAndCannotLogInUntilReactivated(): void
    {
        $admin = $this->createUser(admin: true);
        $target = $this->createUser();

        // Le compte cible est connecté : ça marche.
        $this->client->loginUser($target);
        $this->client->request('GET', '/app');
        self::assertResponseIsSuccessful();

        // L'admin le suspend via la fiche (formulaire avec jeton CSRF).
        $this->client->loginUser($admin);
        $crawler = $this->client->request('GET', '/admin/utilisateurs/'.$target->getId());
        $this->client->submit($crawler->selectButton('Suspendre le compte')->form());
        self::assertTrue($this->reload($target)->isDisabled());

        // Sa session en cours est coupée à la page suivante...
        $this->client->loginUser($this->reload($target));
        $this->client->request('GET', '/app');
        self::assertResponseRedirects('/login');

        // ... et il ne peut plus se reconnecter, avec un message clair.
        $this->client->restart();
        $crawler = $this->client->request('GET', '/login');
        $this->client->submit($crawler->selectButton('Se connecter')->form(['_username' => $target->getEmail(), '_password' => self::PASSWORD]));
        $this->client->followRedirect();
        self::assertSelectorTextContains('main', 'Ce compte est suspendu');

        // Réactivé, il se reconnecte, et sa dernière connexion est enregistrée.
        $this->client->loginUser($admin);
        $crawler = $this->client->request('GET', '/admin/utilisateurs/'.$target->getId());
        $this->client->submit($crawler->selectButton('Réactiver le compte')->form());
        self::assertFalse($this->reload($target)->isDisabled());

        $this->client->restart();
        $crawler = $this->client->request('GET', '/login');
        $this->client->submit($crawler->selectButton('Se connecter')->form(['_username' => $target->getEmail(), '_password' => self::PASSWORD]));
        self::assertResponseRedirects('/app');
        self::assertNotNull($this->reload($target)->getLastLoginAt(), 'La connexion est datée.');
    }

    public function testAdminCannotSuspendDemoteOrDeleteThemselves(): void
    {
        $admin = $this->createUser(admin: true);
        $this->client->loginUser($admin);
        $crawler = $this->client->request('GET', '/admin/utilisateurs/'.$admin->getId());
        self::assertSelectorTextContains('main', 'C\'est votre propre compte');
        self::assertSelectorNotExists('form[action$="/suspendre"]', 'Aucun bouton sur son propre compte.');

        // Même en forçant la requête (avec un jeton valide pris sur la fiche d'un AUTRE compte), le serveur refuse.
        $other = $this->createUser();
        $crawler = $this->client->request('GET', '/admin/utilisateurs/'.$other->getId());
        $token = $crawler->filter('input[name="_token"]')->first()->attr('value');
        foreach (['suspendre', 'admin'] as $action) {
            $this->client->request('POST', "/admin/utilisateurs/{$admin->getId()}/$action", ['_token' => $token]);
        }
        $this->client->request('POST', '/admin/utilisateurs/'.$admin->getId().'/supprimer', ['_token' => $token, 'confirm' => $admin->getEmail()]);

        $reloaded = $this->reload($admin);
        self::assertNotNull($reloaded);
        self::assertFalse($reloaded->isDisabled());
        self::assertTrue($reloaded->isAdmin());
    }

    public function testPromoteAndDemoteAreLoggedInTheAuditJournal(): void
    {
        $admin = $this->createUser(admin: true);
        $target = $this->createUser();
        $this->client->loginUser($admin);

        $crawler = $this->client->request('GET', '/admin/utilisateurs/'.$target->getId());
        $this->client->submit($crawler->selectButton('Nommer administrateur')->form());
        self::assertTrue($this->reload($target)->isAdmin());

        $crawler = $this->client->request('GET', '/admin/utilisateurs/'.$target->getId());
        $this->client->submit($crawler->selectButton('Retirer le rôle administrateur')->form());
        self::assertFalse($this->reload($target)->isAdmin());

        $this->client->request('GET', '/admin/journal');
        self::assertSelectorTextContains('main', 'promotion admin');
        self::assertSelectorTextContains('main', 'retrait admin');
        self::assertSelectorTextContains('main', $admin->getEmail());
        self::assertSelectorTextContains('main', $target->getEmail());
    }

    public function testDeleteNeedsTheExactEmailAndRemovesAllData(): void
    {
        $admin = $this->createUser(admin: true);
        $target = $this->createUser();
        $this->em()->persist((new Meal($target, 'Repas', new \DateTimeImmutable('today 08:00')))->setMacros(500, 20.0, 60.0, 10.0, null));
        $this->em()->flush();
        $targetId = $target->getId();
        $count = fn (string $table): int => (int) $this->em()->getConnection()->fetchOne("SELECT COUNT(*) FROM $table WHERE user_id = ?", [$targetId]);

        $this->client->loginUser($admin);
        $crawler = $this->client->request('GET', '/admin/utilisateurs/'.$targetId);
        $form = $crawler->filter('form[action$="/supprimer"]')->form(['confirm' => 'pas-le-bon@example.test']);
        $this->client->submit($form);
        $this->client->followRedirect();
        self::assertSelectorTextContains('main', 'Confirmation incorrecte');
        self::assertSame(1, $count('meal'), 'Rien n\'est supprimé avec une mauvaise confirmation.');

        $crawler = $this->client->request('GET', '/admin/utilisateurs/'.$targetId);
        $this->client->submit($crawler->filter('form[action$="/supprimer"]')->form(['confirm' => strtoupper($target->getEmail())]));
        self::assertResponseRedirects('/admin/utilisateurs');
        self::assertSame(0, $count('meal'), 'Les données partent avec le compte.');
        self::assertSame(0, (int) $this->em()->getConnection()->fetchOne('SELECT COUNT(*) FROM "user" WHERE id = ?', [$targetId]));

        $this->client->request('GET', '/admin/journal');
        self::assertSelectorTextContains('main', 'suppression de compte');
        self::assertSelectorTextContains('main', $target->getEmail(), 'Le journal garde l\'e-mail même après la suppression du compte.');
    }

    public function testLastSeenIsRecordedAndThrottled(): void
    {
        $user = $this->createUser();
        $this->client->loginUser($user);

        $this->client->request('GET', '/app');
        $first = $this->reload($user)->getLastSeenAt();
        self::assertNotNull($first, 'La première page ouverte enregistre la dernière activité.');

        $this->em()->getConnection()->executeStatement('UPDATE "user" SET last_seen_at = :t WHERE id = :id', ['t' => (new \DateTimeImmutable('-1 minute'))->format('Y-m-d H:i:s'), 'id' => $user->getId()]);
        $recent = $this->reload($user)->getLastSeenAt();
        $this->client->loginUser($this->reload($user));
        $this->client->request('GET', '/app');
        self::assertEquals($recent, $this->reload($user)->getLastSeenAt(), 'Moins de 5 minutes : pas de nouvelle écriture en base.');

        $this->em()->getConnection()->executeStatement('UPDATE "user" SET last_seen_at = :t WHERE id = :id', ['t' => (new \DateTimeImmutable('-10 minutes'))->format('Y-m-d H:i:s'), 'id' => $user->getId()]);
        $this->client->loginUser($this->reload($user));
        $this->client->request('GET', '/app');
        self::assertGreaterThan(new \DateTimeImmutable('-2 minutes'), $this->reload($user)->getLastSeenAt(), 'Après 5 minutes, la dernière activité est mise à jour.');
    }

    public function testSetAdminCommandGrantsAndRevokesTheRole(): void
    {
        $user = $this->createUser();
        $application = new \Symfony\Bundle\FrameworkBundle\Console\Application(static::bootKernel());
        $tester = new \Symfony\Component\Console\Tester\CommandTester($application->find('app:set-admin'));

        self::assertSame(0, $tester->execute(['email' => strtoupper($user->getEmail())]));
        self::assertTrue($this->reload($user)->isAdmin());
        self::assertContains('ROLE_USER', $this->reload($user)->getRoles(), 'ROLE_USER reste toujours présent.');

        self::assertSame(0, $tester->execute(['email' => $user->getEmail(), '--revoke' => true]));
        self::assertFalse($this->reload($user)->isAdmin());

        self::assertSame(1, $tester->execute(['email' => 'inconnu-'.bin2hex(random_bytes(3)).'@example.test']));
        self::assertStringContainsString('Aucun compte', $tester->getDisplay());
    }

    public function testDisplayFiltersAgoAndBytes(): void
    {
        $twig = static::getContainer()->get('twig');
        $render = static fn (string $tpl, array $vars = []): string => $twig->createTemplate($tpl)->render($vars);

        self::assertSame('jamais', $render('{{ d|ago }}', ['d' => null]));
        self::assertSame('à l\'instant', $render('{{ d|ago|raw }}', ['d' => new \DateTimeImmutable('-10 seconds')]));
        self::assertSame('il y a 5 min', $render('{{ d|ago }}', ['d' => new \DateTimeImmutable('-5 minutes')]));
        self::assertSame('il y a 3 h', $render('{{ d|ago }}', ['d' => new \DateTimeImmutable('-3 hours')]));
        self::assertSame('il y a 4 j', $render('{{ d|ago }}', ['d' => new \DateTimeImmutable('-4 days')]));
        self::assertSame('512 o', $render('{{ 512|bytes }}'));
        self::assertSame('1,5 Ko', $render('{{ 1536|bytes }}'));
        self::assertSame('2,0 Mo', $render('{{ 2097152|bytes }}'));
    }
}
