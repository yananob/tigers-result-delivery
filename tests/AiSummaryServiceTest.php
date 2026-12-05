<?php

namespace Tests;

use App\AiSummaryService;
use GuzzleHttp\Client;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Middleware;
use GuzzleHttp\Psr7\Response;
use PHPUnit\Framework\TestCase;

class AiSummaryServiceTest extends TestCase
{
    private string|false $originalApiKey;

    protected function setUp(): void
    {
        $this->originalApiKey = getenv('GEMINI_API_KEY_TIGERS_RESULT_DELIVERY');
        putenv('GEMINI_API_KEY_TIGERS_RESULT_DELIVERY=test-api-key');
    }

    protected function tearDown(): void
    {
        if ($this->originalApiKey === false) {
            putenv('GEMINI_API_KEY_TIGERS_RESULT_DELIVERY');
        } else {
            putenv('GEMINI_API_KEY_TIGERS_RESULT_DELIVERY=' . $this->originalApiKey);
        }
    }

    public function testAPIキーがない場合に例外を投げること(): void
    {
        putenv('GEMINI_API_KEY_TIGERS_RESULT_DELIVERY');

        $this->expectException(\RuntimeException::class);
        (new AiSummaryService())->summarize([], []);
    }

    public function testGeminiAPIへ要約リクエストを送信すること(): void
    {
        $history = [];
        $handler = HandlerStack::create(new MockHandler([
            new Response(200, [], json_encode([
                'candidates' => [[
                    'content' => [
                        'parts' => [['text' => '試合の要約']],
                    ],
                ]],
            ], JSON_THROW_ON_ERROR)),
        ]));
        $handler->push(Middleware::history($history));
        $service = new AiSummaryService(new Client(['handler' => $handler]));

        $result = $service->summarize(['得点プレー'], ['本塁打'], ['責任投手']);

        $this->assertSame('試合の要約', $result);
        $this->assertCount(1, $history);
        $request = $history[0]['request'];
        $this->assertSame(
            '/v1beta/models/gemini-3.5-flash-lite:generateContent',
            $request->getUri()->getPath(),
        );
        $this->assertSame('test-api-key', $request->getHeaderLine('x-goog-api-key'));
        $requestBody = json_decode((string) $request->getBody(), true, 512, JSON_THROW_ON_ERROR);
        $this->assertSame('user', $requestBody['contents'][0]['role']);
        $this->assertStringContainsString('得点プレー', $requestBody['contents'][0]['parts'][0]['text']);
    }

    public function testBuildPrompt(): void
    {
        $service = new AiSummaryService();
        $reflector = new \ReflectionClass(AiSummaryService::class);
        $method = $reflector->getMethod('buildPrompt');
        $method->setAccessible(true);

        $scoringPlays = ['1回大山適時打'];
        $homeRuns = ['佐藤輝1号'];
        $pitcherResults = ['勝：才木'];

        $prompt = $method->invoke($service, $scoringPlays, $homeRuns, $pitcherResults);

        $this->assertStringContainsString('「です・ます」調', $prompt);
        $this->assertStringContainsString('「〜あった」「〜だった」「〜した」「〜である」などの常体', $prompt);
        $this->assertStringContainsString('勝投手など、提供された情報に存在しない項目や内容についての言及', $prompt);
        $this->assertStringContainsString('誰が行ったプレーか', $prompt);
        $this->assertStringContainsString('放った。', $prompt);
        $this->assertStringContainsString('成功した。', $prompt);
        $this->assertStringContainsString('広げた。', $prompt);
        $this->assertStringContainsString('挙げた。', $prompt);
        $this->assertStringContainsString('収めた。', $prompt);
    }
}
