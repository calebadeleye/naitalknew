<?php

namespace App\Services\NaiGrowth;

use Illuminate\Http\Client\RequestException;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use RuntimeException;
use Throwable;

class GeminiClient
{
    // Each round is one model call; a function-calling turn takes at least two
    // (the call, then the reply to its result). Prospecting takes more — check
    // the shops, then draft the emails, then reply — so allow 6, which still
    // guarantees the loop below terminates.
    private const MAX_TOOL_ROUNDS = 8;

    /**
     * Cloudflare drops a request after 100s, and the owner then sees only a
     * bare "request failed". Past this many seconds no more tools run and
     * the model must answer with what it has.
     */
    private const TIME_BUDGET_SECONDS = 70;

    private const SEARCH_UNAVAILABLE_KEY = 'naigrowth.gemini.search_unavailable';

    /**
     * @param  array<int, array{role: string, content: string}>  $history
     * @param  array<int, array>  $tools  Gemini Tool entries, e.g. [['functionDeclarations' => [...]], ['googleSearch' => (object) []]]
     * @param  (callable(string, array): array)|null  $toolHandler  Executes one tool call, returns its result array, or throws.
     * @return array{reply: string, actions: array<int, array{tool: string, args: array, summary: string, result: array}>, sources: array<int, array{title: ?string, uri: ?string}>}
     */
    public function generateReply(
        string $systemPrompt,
        array $history,
        string $userMessage,
        array $tools = [],
        ?callable $toolHandler = null,
    ): array {
        $apiKey = (string) config('services.gemini.key');

        if ($apiKey === '') {
            throw new RuntimeException('GEMINI_API_KEY is not configured.');
        }

        $contents = collect($history)
            ->push(['role' => 'user', 'content' => $userMessage])
            ->map(fn (array $turn) => [
                'role' => $turn['role'] === 'assistant' ? 'model' : 'user',
                'parts' => [['text' => $turn['content']]],
            ])
            ->all();

        $actions = [];
        $startedAt = now();
        $outOfTime = fn (): bool => $startedAt->diffInSeconds(now(), true) >= self::TIME_BUDGET_SECONDS;

        for ($round = 0; $round < self::MAX_TOOL_ROUNDS; $round++) {
            // Last round, or out of time: the model may not call tools any more,
            // so it reports what it has instead of the whole reply failing.
            $finalRound = $round === self::MAX_TOOL_ROUNDS - 1 || $outOfTime();
            $response = $this->call($apiKey, $systemPrompt, $contents, $tools, $finalRound);
            $parts = $response->json('candidates.0.content.parts') ?? [];
            $functionCalls = array_values(array_filter($parts, fn (array $part) => isset($part['functionCall'])));

            if ($functionCalls === [] || ! $toolHandler) {
                $reply = $response->json('candidates.0.content.parts.0.text');

                if (! is_string($reply) || $reply === '') {
                    throw new RuntimeException('Gemini returned an empty reply.');
                }

                return ['reply' => $reply, 'actions' => $actions, 'sources' => $this->extractSources($response)];
            }

            $contents[] = ['role' => 'model', 'parts' => $parts];
            $responseParts = [];

            foreach ($functionCalls as $part) {
                $name = (string) $part['functionCall']['name'];
                $args = (array) ($part['functionCall']['args'] ?? []);

                if ($outOfTime()) {
                    $responseParts[] = ['functionResponse' => ['name' => $name, 'response' => ['error' => 'Not run: this reply is out of time. Report what you have so far and tell the owner to ask again for the rest.']]];

                    continue;
                }

                try {
                    $result = $toolHandler($name, $args);
                    $actions[] = ['tool' => $name, 'args' => $args, 'summary' => $result['summary'] ?? 'Action completed.', 'result' => $result];
                    $responseParts[] = ['functionResponse' => ['name' => $name, 'response' => $result]];
                } catch (Throwable $exception) {
                    $responseParts[] = ['functionResponse' => ['name' => $name, 'response' => ['error' => $exception->getMessage()]]];
                }
            }

            $contents[] = ['role' => 'user', 'parts' => $responseParts];
        }

        // Still asking for tools after the last round: report what was done
        // rather than throwing away the work (drafts are already saved).
        if ($actions === []) {
            throw new RuntimeException('NaiGrowth could not finish responding after several tool calls — please try again.');
        }

        $done = collect($actions)->map(fn (array $action) => '- '.$action['summary'])->implode("\n");

        return [
            'reply' => "I ran out of steps before I could write my summary. Here is what I did:\n\n{$done}\n\nAsk me to continue for the rest.",
            'actions' => $actions,
            'sources' => [],
        ];
    }

    /**
     * Google Search grounding sources for this turn, if any. Best-effort: an
     * unexpected shape here just means no source chips render, never a
     * failed reply -- sources are supplementary evidence, not correctness
     * -critical.
     *
     * @return array<int, array{title: ?string, uri: ?string}>
     */
    private function extractSources(Response $response): array
    {
        $chunks = $response->json('candidates.0.groundingMetadata.groundingChunks');

        if (! is_array($chunks)) {
            return [];
        }

        return collect($chunks)
            ->filter(fn ($chunk) => is_array($chunk))
            ->map(fn (array $chunk) => [
                'title' => $chunk['web']['title'] ?? null,
                'uri' => $chunk['web']['uri'] ?? null,
            ])
            ->filter(fn (array $source) => $source['uri'])
            ->values()
            ->all();
    }

    private function call(string $apiKey, string $systemPrompt, array $contents, array $tools, bool $noToolCalls = false): Response
    {
        $model = (string) config('services.gemini.model');

        // A free key never gets web search; asking anyway costs a refused call
        // every round. Remembered for an hour, then tried again.
        if (Cache::get(self::SEARCH_UNAVAILABLE_KEY)) {
            $tools = array_values(array_filter($tools, fn (array $tool) => ! array_key_exists('googleSearch', $tool)));
        }

        $payload = [
            'system_instruction' => ['parts' => [['text' => $systemPrompt]]],
            'contents' => $contents,
        ];

        if ($tools !== []) {
            $payload['tools'] = $tools;

            if ($noToolCalls) {
                $payload['toolConfig'] = ['functionCallingConfig' => ['mode' => 'NONE']];
            }
        }

        $response = Http::baseUrl('https://generativelanguage.googleapis.com/v1beta')
            ->withHeaders(['x-goog-api-key' => $apiKey])
            // NaiGrowth's system prompt plus the injected facts block is long, and a
            // full business-analysis reply routinely takes 20-25s to generate — the
            // default 30s client timeout has been observed cutting that close.
            ->timeout(60)
            // Google answers 503 "high demand" in short spikes; one quiet retry
            // usually gets through instead of showing the owner an error.
            ->retry(2, 2000, fn ($exception) => $exception instanceof RequestException && $exception->response->status() === 503, throw: false)
            ->post("/models/{$model}:generateContent", $payload);

        // Google Search grounding has no free-tier quota, so on a free API key every
        // request that offers it comes back 429 even though the same request
        // without it would succeed. Answer without web search rather than not at
        // all; once billing is on, the first attempt succeeds and search is back.
        $withoutSearch = array_values(array_filter($tools, fn (array $tool) => ! array_key_exists('googleSearch', $tool)));

        if ($response->status() === 429 && count($withoutSearch) < count($tools)) {
            Cache::put(self::SEARCH_UNAVAILABLE_KEY, true, now()->addHour());

            return $this->call($apiKey, $systemPrompt, $contents, $withoutSearch, $noToolCalls);
        }

        if ($response->failed()) {
            throw new RuntimeException($response->json('error.message') ?? 'Gemini request failed.');
        }

        return $response;
    }
}
