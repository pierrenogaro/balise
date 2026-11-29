<?php

namespace App\Tests\Security;

use App\Security\SecretBox;
use PHPUnit\Framework\TestCase;

final class SecretBoxTest extends TestCase
{
    public function testRoundTrip(): void
    {
        $box = new SecretBox('a-long-secret-for-tests');
        $encrypted = $box->encrypt('sk-ant-super-secret-key');

        self::assertNotSame('sk-ant-super-secret-key', $encrypted);
        self::assertStringNotContainsString('super-secret', $encrypted);
        self::assertSame('sk-ant-super-secret-key', $box->decrypt($encrypted));
    }

    public function testEncryptionIsRandomised(): void
    {
        $box = new SecretBox('a-long-secret-for-tests');
        self::assertNotSame($box->encrypt('same'), $box->encrypt('same'));
    }

    public function testWrongSecretCannotDecrypt(): void
    {
        $encrypted = (new SecretBox('secret-one'))->encrypt('value');
        self::assertNull((new SecretBox('secret-two'))->decrypt($encrypted));
    }

    public function testTamperedDataIsRejected(): void
    {
        $box = new SecretBox('secret');
        $raw = base64_decode($box->encrypt('value'));
        $raw[strlen($raw) - 1] = $raw[strlen($raw) - 1] ^ "\x01"; // on altère 1 bit
        self::assertNull($box->decrypt(base64_encode($raw)));
    }

    public function testGarbageAndEmptyInput(): void
    {
        $box = new SecretBox('secret');
        self::assertNull($box->decrypt(null));
        self::assertNull($box->decrypt(''));
        self::assertNull($box->decrypt('not base64 !!!'));
        self::assertNull($box->decrypt(base64_encode('short')));
    }

    public function testEmptySecretIsRefused(): void
    {
        $this->expectException(\LogicException::class);
        new SecretBox('');
    }
}
