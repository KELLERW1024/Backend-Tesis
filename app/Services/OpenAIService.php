<?php 
namespace App\Services;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Facades\Http;

class OpenAIService
{
    private string $url = 'https://api.openai.com/v1/responses';

    public function __construct(
        protected TokenUsageService $tokenUsageService,
    ) {}

    // Cliente para llamar a OpenAI. Si la conexión falla (corte breve de internet o de DNS),
    // reintenta 3 veces esperando 1, 2 y 4 segundos. Cada intento espera hasta 90 segundos.
    private function client(): PendingRequest
    {
        return Http::withToken(config('services.openai.key'))
            ->timeout(90)
            ->retry([1000, 2000, 4000], 0, fn ($exception) => $exception instanceof ConnectionException);
    }

    public function chat(array|string $input, array $options = []): string
    {
        $response = $this->client()
            ->post($this->url, [
                'model' => 'gpt-4.1-mini',
                'input' => $input,
                'text' => [
                    'format' => [
                        'type' => 'json_object'
                    ]
                ],
                ...$options,
            ]);

        if ($response->failed()) {
            throw new \Exception(
                $response->body()
            );
        }

        // Tokens consumidos por el usuario (user_token_quota)
        $this->tokenUsageService->record($response->json('usage'));

        return $response->json()['output'][0]['content'][0]['text']
            ?? throw new \Exception('Sin respuesta');
    }

    // $options reemplaza parámetros de la llamada; por ejemplo, ['model' => 'gpt-4.1']
    public function json(string $prompt, array $options = []): array
    {
        $response = $this->client()
            ->post($this->url, [
                'model' => 'gpt-4.1-mini',
                'input' => $prompt,
                'text' => [
                    'format' => [
                        'type' => 'json_object'
                    ]
                ],
                ...$options,
            ]);

        if ($response->failed()) {
            throw new \Exception($response->body());
        }

        // Tokens consumidos por el usuario (user_token_quota)
        $this->tokenUsageService->record($response->json('usage'));

        $content = $response->json()['output'][0]['content'][0]['text']
            ?? '{}';

        return json_decode($content, true);
    }

    /**
     * Varios json() a la vez (en paralelo). Devuelve [clave => respuesta]; una llamada que falla se repite sola,
     * con los reintentos de json(), y si vuelve a fallar queda en null.
     */
    public function jsonMany(array $prompts, array $options = []): array
    {
        if (!$prompts) {
            return [];
        }

        $responses = Http::pool(fn (\Illuminate\Http\Client\Pool $pool) => array_map(
            fn ($key) => $pool->as((string) $key)
                ->withToken(config('services.openai.key'))
                ->timeout(90)
                ->post($this->url, [
                    'model' => 'gpt-4.1-mini',
                    'input' => $prompts[$key],
                    'text' => ['format' => ['type' => 'json_object']],
                    ...$options,
                ]),
            array_keys($prompts)
        ));

        $results = [];
        foreach ($prompts as $key => $prompt) {
            $response = $responses[(string) $key] ?? null;

            if ($response instanceof \Illuminate\Http\Client\Response && $response->successful()) {
                $this->tokenUsageService->record($response->json('usage'));
                $results[$key] = json_decode($response->json()['output'][0]['content'][0]['text'] ?? '{}', true);
                continue;
            }

            try {
                $results[$key] = $this->json($prompt, $options);
            } catch (\Throwable $e) {
                $results[$key] = null;
            }
        }

        return $results;
    }

    public function imageInputStringOutput(string $prompt, string $image): string
    {
        $response = $this->client()
            ->post($this->url, [
                'model' => 'gpt-4.1-mini',

                'input' => [
                    [
                        'role' => 'user',
                        'content' => [
                            [
                                'type' => 'input_text',
                                'text' => $prompt,
                            ],
                            [
                                'type' => 'input_image',
                                'image_url' => $image,
                            ]
                        ],
                    ],
                ],

                'text' => [
                    'format' => [
                        'type' => 'text'
                    ]
                ]
            ]);

        if ($response->failed()) {
            throw new \Exception($response->body());
        }

        // Tokens consumidos por el usuario (user_token_quota)
        $this->tokenUsageService->record($response->json('usage'));

        $content = $response->json()['output'][0]['content'][0]['text'] ?? '{}';

        return $content;
    }

    public function webSearch(string $prompt, array $domains): array
    {
        $response = $this->client()
            ->timeout(120)
            ->post($this->url, [
                'model' => config('services.sources.search_model', 'gpt-5-mini'),
                'reasoning' => ['effort' => 'low'],
                'tools' => [[
                    'type' => 'web_search',
                    'filters' => ['allowed_domains' => array_values($domains)],
                ]],
                'input' => $prompt,
            ]);

        if ($response->failed()) {
            throw new \Exception($response->body());
        }

        // Tokens consumidos por el usuario (user_token_quota)
        $this->tokenUsageService->record($response->json('usage'));

        $text = '';
        $citations = [];

        foreach ($response->json('output') ?? [] as $item) {
            if (($item['type'] ?? '') !== 'message') {
                continue;
            }

            foreach ($item['content'] ?? [] as $content) {
                $text .= $content['text'] ?? '';

                foreach ($content['annotations'] ?? [] as $annotation) {
                    if (($annotation['type'] ?? '') === 'url_citation' && !empty($annotation['url'])) {
                        $citations[] = ['url' => $annotation['url'], 'title' => $annotation['title'] ?? ''];
                    }
                }
            }
        }

        return ['text' => $text, 'citations' => $citations];
    }

    // Metodo que limpia lo obtenido en el archivo excel
    public function inputCadenaOutputString(string $content): string
    {
        $data = json_decode($content, true);

        if (json_last_error() !== JSON_ERROR_NONE) {
            return trim($content);
        }

        $texts = [];

        $extract = function ($item) use (&$extract, &$texts) {
            if (is_array($item)) {
                foreach ($item as $value) {
                    $extract($value);
                }
            } elseif (is_string($item) && trim($item) !== '') {
                $texts[] = trim($item);
            }
        };

        $extract($data);

        return implode("\n\n", $texts);
    }
}