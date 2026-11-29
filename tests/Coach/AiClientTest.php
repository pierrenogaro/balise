<?php

namespace App\Tests\Coach;

use App\Coach\AiClient;
use App\Coach\AiConfig;
use App\Coach\AiException;
use App\Coach\AiProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;

/** Vérifie que chaque fournisseur reçoit SON format de requête et que ses réponses (complètes ou en flux) sont bien lues. */
final class AiClientTest extends TestCase
{
    /** @var array<string, mixed> dernière requête vue par le faux serveur */
    private array $seen = [];

    private function client(MockResponse $response): AiClient
    {
        return new AiClient(new MockHttpClient(function (string $method, string $url, array $options) use ($response) {
            $this->seen = ['method' => $method, 'url' => $url, 'headers' => implode("\n", $options['headers'] ?? []), 'body' => json_decode($options['body'] ?? '{}', true)];

            return $response;
        }));
    }

    private function cfg(AiProvider $p, string $model = 'test-model'): AiConfig
    {
        return new AiConfig($p, 'KEY1234567890ABCDEF', $model);
    }

    public function testAnthropicCompleteRequestAndResponse(): void
    {
        $ai = $this->client(new MockResponse(json_encode(['content' => [['type' => 'text', 'text' => 'Bonjour']]])));
        $out = $ai->complete($this->cfg(AiProvider::Anthropic), [['type' => 'text', 'text' => 'Règles', 'cache_control' => ['type' => 'ephemeral']]], [['role' => 'user', 'content' => 'Salut']]);

        self::assertSame('Bonjour', $out);
        self::assertSame('https://api.anthropic.com/v1/messages', $this->seen['url']);
        self::assertStringContainsString('x-api-key: KEY1234567890ABCDEF', $this->seen['headers']);
        self::assertStringContainsString('anthropic-version', $this->seen['headers']);
        self::assertSame('Règles', $this->seen['body']['system'][0]['text']);
        self::assertSame(1024, $this->seen['body']['max_tokens']);
    }

    public function testOpenAiRequestFlattensSystemAndConvertsImages(): void
    {
        $ai = $this->client(new MockResponse(json_encode(['choices' => [['message' => ['content' => 'Salut']]]])));
        $messages = [['role' => 'user', 'content' => [
            ['type' => 'image', 'source' => ['type' => 'base64', 'media_type' => 'image/jpeg', 'data' => 'QUJD']],
            ['type' => 'text', 'text' => 'Repas'],
        ]]];
        $out = $ai->complete($this->cfg(AiProvider::OpenAI, 'gpt-4o'), [['type' => 'text', 'text' => 'A'], ['type' => 'text', 'text' => 'B']], $messages, 300);

        self::assertSame('Salut', $out);
        self::assertSame('https://api.openai.com/v1/chat/completions', $this->seen['url']);
        self::assertStringContainsString('Authorization: Bearer KEY1234567890ABCDEF', $this->seen['headers']);
        self::assertSame(['role' => 'system', 'content' => "A\n\nB"], $this->seen['body']['messages'][0]);
        self::assertSame('data:image/jpeg;base64,QUJD', $this->seen['body']['messages'][1]['content'][0]['image_url']['url']);
        self::assertSame(300, $this->seen['body']['max_completion_tokens']);
        self::assertArrayNotHasKey('max_tokens', $this->seen['body']);
    }

    public function testMistralUsesOpenAiFormatWithMaxTokens(): void
    {
        $ai = $this->client(new MockResponse(json_encode(['choices' => [['message' => ['content' => 'ok']]]])));
        $ai->complete($this->cfg(AiProvider::Mistral, 'mistral-large-latest'), 'Système', [['role' => 'user', 'content' => 'Q']], 200);

        self::assertSame('https://api.mistral.ai/v1/chat/completions', $this->seen['url']);
        self::assertSame(200, $this->seen['body']['max_tokens']);
        self::assertArrayNotHasKey('max_completion_tokens', $this->seen['body']);
    }

    public function testGeminiStreamRequestAndParsing(): void
    {
        $sse = "data: ".json_encode(['candidates' => [['content' => ['parts' => [['text' => 'Bon']]]]]])."\n\n"
            ."data: ".json_encode(['candidates' => [['content' => ['parts' => [['text' => 'jour']]]]]])."\r\n\r\n";
        $ai = $this->client(new MockResponse($sse));
        $messages = [['role' => 'user', 'content' => 'Q'], ['role' => 'assistant', 'content' => 'R'], ['role' => 'user', 'content' => 'Q2']];
        $text = implode('', iterator_to_array($ai->stream($this->cfg(AiProvider::Gemini, 'gemini-x'), 'Sys', $messages), false));

        self::assertSame('Bonjour', $text);
        self::assertStringContainsString('/models/gemini-x:streamGenerateContent?alt=sse', $this->seen['url']);
        self::assertStringContainsString('x-goog-api-key: KEY1234567890ABCDEF', $this->seen['headers']);
        self::assertStringNotContainsString('KEY1234567890ABCDEF', $this->seen['url'], 'La clé ne doit jamais apparaître dans l\'URL.');
        self::assertSame('model', $this->seen['body']['contents'][1]['role']);
        self::assertSame('Sys', $this->seen['body']['system_instruction']['parts'][0]['text']);
    }

    public function testOpenAiStreamIgnoresDoneMarker(): void
    {
        $sse = 'data: '.json_encode(['choices' => [['delta' => ['content' => 'A']]]])."\n\n"
            .'data: '.json_encode(['choices' => [['delta' => ['content' => 'B']]]])."\n\n"
            ."data: [DONE]\n\n";
        $out = implode('', iterator_to_array($this->client(new MockResponse($sse))->stream($this->cfg(AiProvider::OpenAI), 'S', [['role' => 'user', 'content' => 'Q']]), false));
        self::assertSame('AB', $out);
    }

    public function testAnthropicStreamParsing(): void
    {
        $sse = "event: content_block_delta\ndata: ".json_encode(['type' => 'content_block_delta', 'delta' => ['type' => 'text_delta', 'text' => 'Hé']])."\n\n"
            ."event: message_stop\ndata: ".json_encode(['type' => 'message_stop'])."\n\n";
        $out = implode('', iterator_to_array($this->client(new MockResponse($sse))->stream($this->cfg(AiProvider::Anthropic), 'S', [['role' => 'user', 'content' => 'Q']]), false));
        self::assertSame('Hé', $out);
    }

    public function testEmptyStreamIsAnError(): void
    {
        $this->expectException(AiException::class);
        iterator_to_array($this->client(new MockResponse("data: [DONE]\n\n"))->stream($this->cfg(AiProvider::OpenAI), 'S', [['role' => 'user', 'content' => 'Q']]), false);
    }

    public function testHttpErrorsNameTheProvider(): void
    {
        foreach ([[401, 'refusée'], [429, 'Trop de requêtes'], [404, 'Modèle introuvable'], [400, 'refusée par']] as [$code, $needle]) {
            try {
                $this->client(new MockResponse('{}', ['http_code' => $code]))->complete($this->cfg(AiProvider::OpenAI), 'S', [['role' => 'user', 'content' => 'Q']]);
                self::fail("HTTP $code aurait dû lever une exception");
            } catch (AiException $e) {
                self::assertStringContainsString($needle, $e->userMessage);
                self::assertStringContainsString('OpenAI', $e->userMessage);
            }
        }
    }

    public function testInvalidModelNameIsRejectedBeforeAnyRequest(): void
    {
        $this->expectException(AiException::class);
        $this->client(new MockResponse('{}'))->complete($this->cfg(AiProvider::Gemini, '../../evil?x=1'), 'S', [['role' => 'user', 'content' => 'Q']]);
    }

    public function testProviderKeyPatternsAndCapabilities(): void
    {
        self::assertSame(1, preg_match(AiProvider::Anthropic->keyPattern(), 'sk-ant-api03-abcdefghijklmnop'));
        self::assertSame(0, preg_match(AiProvider::Anthropic->keyPattern(), 'sk-proj-abcdefghijklmnop'));
        self::assertSame(1, preg_match(AiProvider::OpenAI->keyPattern(), 'sk-proj-abcdefghijklmnop'));
        self::assertSame(0, preg_match(AiProvider::OpenAI->keyPattern(), 'cle avec espaces'));
        self::assertFalse(AiProvider::Mistral->supportsVision());
        self::assertTrue(AiProvider::Gemini->supportsVision());
    }
}
