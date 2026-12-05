<?php

namespace App;

use GuzzleHttp\Client;
use GuzzleHttp\ClientInterface;
use Monolog\Logger;

/**
 * Gemini API を使用して試合結果を要約するサービス
 */
class AiSummaryService
{
    private const DEFAULT_MODEL = 'gemini-3.5-flash-lite';

    private ClientInterface $client;
    private Logger $logger;

    public function __construct(?ClientInterface $client = null)
    {
        $this->logger = LoggerFactory::getLogger();
        $this->client = $client ?? new Client();
        $this->logger->info('Gemini クライアントを初期化しました');
    }

    /**
     * 試合情報を要約する
     *
     * @param array $scoringPlays スコアプレー
     * @param array $homeRuns 本塁打
     * @param array $pitcherResults 責任投手
     * @return string|null 要約結果
     */
    public function summarize(array $scoringPlays, array $homeRuns, array $pitcherResults = []): ?string
    {
        $apiKey = AppConfig::getGeminiApiKey();
        $prompt = $this->buildPrompt($scoringPlays, $homeRuns, $pitcherResults);
        $requestBody = [
            'systemInstruction' => [
                'parts' => [[
                    'text' => 'あなたはプロのスポーツニュースキャスターです。落ち着いたトーンで、正確かつ分かりやすく試合のハイライトを伝えてください。',
                ]],
            ],
            'contents' => [[
                'role' => 'user',
                'parts' => [['text' => $prompt]],
            ]],
        ];
        $this->logger->info('Gemini API リクエストを送信します', [
            'model' => self::DEFAULT_MODEL,
            'request' => $requestBody,
        ]);

        try {
            $response = $this->client->request(
                'POST',
                'https://generativelanguage.googleapis.com/v1beta/models/' . self::DEFAULT_MODEL . ':generateContent',
                [
                    'headers' => [
                        'Content-Type' => 'application/json',
                        'x-goog-api-key' => $apiKey,
                    ],
                    'json' => $requestBody,
                ],
            );
            $responseBody = json_decode((string) $response->getBody(), true);
            $responseParts = $responseBody['candidates'][0]['content']['parts'] ?? null;

            if (!is_array($responseParts)) {
                $this->logger->warning('Gemini API のレスポンスにコンテンツが含まれていません');
                return null;
            }

            $summary = trim(implode('', array_map(
                static fn (array $part): string => is_string($part['text'] ?? null) ? $part['text'] : '',
                array_filter($responseParts, 'is_array'),
            )));
            if ($summary === '') {
                $this->logger->warning('Gemini API から空の要約が返却されました');
                return null;
            }

            $this->logger->info('AI 要約が完了しました');
            return $summary;
        } catch (\Throwable $e) {
            $this->logger->error('Gemini API でエラーが発生しました', ['error' => $e->getMessage()]);
            return null;
        }
    }

    private function buildPrompt(array $scoringPlays, array $homeRuns, array $pitcherResults): string
    {
        $scoringPlaysStr = implode("\n", $scoringPlays);
        $homeRunsStr = implode("\n", $homeRuns);
        $pitcherResultsStr = implode("\n", $pitcherResults);

        return <<<EOT
以下のプロ野球の試合情報を元に、落ち着いたスポーツニュース風のハイライトレポートを250文字程度で作成してください。

作成のポイント：
- **文体は「です・ます」調（敬体）ではなく、必ず「〜あった」「〜だった」「〜した」「〜である」などの常体（である調・だ調）で記述してください。**
- 勝投手など、提供された情報に存在しない項目や内容についての言及（「勝投手は不明」「勝投手の情報はなし」などと書くこと、または他から推測して補完すること）は一切不要です。提供された情報に存在する内容のみを使用してレポートを構成してください。
- プロのニュースキャスターが冷静に淡々と説明するような、正確で分かりやすい文章にしてください。
- **「！」や「？」などの記号は一切使用せず、句読点のみで構成してください。**
- 見出しやタイトルは含めず、本文のみを作成してください。
- 各プレーについて、情報がある場合は誰が行ったプレーか（打者や投手など）が明確に伝わるように記述してください（情報がない場合は不明なままで構いません）。
- 活躍した選手の名前をできるだけ多く含め、どのようなプレーだったか記述してください。
- **必ず提供された【試合情報】に含まれる選手名のみを使用してください。情報にない選手を推測で出したり、過去の記憶から補完したりしないでください。**
- 150文字ではなく、250文字程度の十分なボリュームで作成してください。

サンプル：
阪神は2点を追う5回、大山がレフト前へ同点の2点適時打を放った。続く6回には近本がライト線への適時三塁打を放ち、勝ち越しに成功した。さらに7回には佐藤輝がバックスクリーンへの本塁打を放ち、リードを広げた。投げては先発の才木が7回を2失点に抑える好投で今季5勝目を挙げた。終盤は岩崎、ゲラと繋ぐ継投で巨人の反撃を許さず、勝利を収めた。

【試合情報】
■スコアプレー
{$scoringPlaysStr}

■本塁打
{$homeRunsStr}

■責任投手
{$pitcherResultsStr}
EOT;
    }
}
