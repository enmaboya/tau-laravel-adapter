<?php

declare(strict_types=1);

namespace Tau\Actions;

use Generator;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;
use Symfony\Component\HttpFoundation\StreamedResponse;

final class ProxyServerFunctionAction
{
    private const HOP_HEADERS = [
        'connection', 'keep-alive', 'proxy-authenticate', 'proxy-authorization',
        'te', 'trailer', 'transfer-encoding', 'upgrade', 'content-length',
    ];

    public function __construct(private readonly ResolveRendererEndpointAction $resolveRendererEndpoint) {}

    public function handle(Request $request): StreamedResponse
    {
        $headers = $this->forwardHeaders($request->headers->all());
        unset($headers['host'], $headers['x-tau-assets']);

        $headers['x-tau-url'] = [$request->fullUrl()];
        $headers['accept-encoding'] = ['identity'];

        try {
            $upstream = Http::withHeaders($headers)
                ->connectTimeout(2)
                ->timeout((int) config('tau.timeout'))
                ->withOptions(['stream' => true, 'allow_redirects' => false])
                ->send($request->method(), $this->resolveRendererEndpoint->handle()['url'].$request->getRequestUri(), [
                    'body' => $request->getContent(),
                ]);
        } catch (ConnectionException $exception) {
            report($exception);

            abort(502, 'Tau renderer is unavailable.');
        }

        $response = $upstream->toPsrResponse();
        $body = $response->getBody();

        return response()->stream(static function () use ($body): Generator {
            try {
                while (! $body->eof() && ! connection_aborted()) {
                    $part = $body->read(8192);

                    if ($part !== '') {
                        yield $part;
                    }
                }
            } finally {
                $body->close();
            }
        }, $response->getStatusCode(), $this->forwardHeaders($response->getHeaders()));
    }

    /**
     * @param  array<string, list<string>>  $headers
     * @return array<string, list<string>>
     */
    private function forwardHeaders(array $headers): array
    {
        $headers = array_change_key_case($headers);
        $named = explode(',', implode(',', $headers['connection'] ?? []));
        $named = array_map(static fn (string $name): string => strtolower(trim($name)), $named);

        return array_diff_key($headers, array_flip([...self::HOP_HEADERS, ...$named]));
    }
}
