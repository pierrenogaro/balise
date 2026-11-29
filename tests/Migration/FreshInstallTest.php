<?php

namespace App\Tests\Migration;

use PHPUnit\Framework\TestCase;
use Symfony\Component\Process\Process;

/**
 * Une installation NEUVE doit migrer sans erreur et donner un schéma identique aux entités.
 *
 * Pourquoi ce test : en dev, la base se construit petit à petit et cache les migrations qui ne marchent
 * que dans cet ordre-là. Un jour, la production (base vierge) plantait au démarrage à cause d'une migration
 * qui renommait l'index d'une table créée plus tard. Ici on rejoue TOUTES les migrations sur une base vide.
 *
 * La base jetable s'appelle balise_test + le jeton TEST_TOKEN (cf. config/packages/doctrine.yaml, when@test).
 */
final class FreshInstallTest extends TestCase
{
    private const TOKEN = 'freshinstall';

    /** @param list<string> $args */
    private function console(array $args): Process
    {
        $process = new Process(['php', 'bin/console', ...$args, '--env=test', '--no-interaction'], dirname(__DIR__, 2), ['TEST_TOKEN' => self::TOKEN, 'APP_ENV' => 'test']);
        $process->setTimeout(120);
        $process->run();

        return $process;
    }

    protected function tearDown(): void
    {
        $this->console(['doctrine:database:drop', '--force', '--if-exists']);
    }

    public function testAllMigrationsRunOnAnEmptyDatabaseAndMatchTheEntities(): void
    {
        $this->console(['doctrine:database:drop', '--force', '--if-exists']);
        $create = $this->console(['doctrine:database:create']);
        self::assertTrue($create->isSuccessful(), 'Création de la base jetable : '.$create->getErrorOutput().$create->getOutput());

        $migrate = $this->console(['doctrine:migrations:migrate']);
        self::assertTrue($migrate->isSuccessful(), "Les migrations doivent passer sur une base vierge :\n".$migrate->getOutput().$migrate->getErrorOutput());

        $validate = $this->console(['doctrine:schema:validate']);
        self::assertTrue($validate->isSuccessful(), "Le schéma migré doit correspondre aux entités :\n".$validate->getOutput());
    }
}
