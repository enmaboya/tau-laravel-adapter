<?php

declare(strict_types=1);

namespace Tau;

use Closure;
use Generator;
use LengthException;
use RuntimeException;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Tau\Actions\ResolveRendererEndpointAction;
use Throwable;

final class StreamRenderer
{
    private const MAX_MESSAGE_BYTES = 1024 * 1024;

    private const PAGE_HEADERS = ['Cache-Control' => 'private, no-store', 'Vary' => 'Accept'];

    private const NDJSON_MEDIA_TYPE = 'application/x-ndjson';

    public function __construct(private readonly ResolveRendererEndpointAction $resolveRendererEndpoint) {}

    /**
     * @param  array<string, mixed>  $props
     */
    public function render(array $props): StreamedResponse
    {
        $request = request();
        $initial = [];
        $deferred = [];

        foreach ($props as $key => $value) {
            if ($value instanceof Closure) {
                $deferred[$key] = $value;
            } else {
                $initial[$key] = $value;
            }
        }

        $init = $this->encode(StreamMessageType::INIT, [
            'version' => 1,
            'props' => (object) $initial,
            'pending' => array_map(strval(...), array_keys($deferred)),
        ]);

        if ($request->isMethod('HEAD')) {
            return new StreamedResponse(null, 200, [...self::PAGE_HEADERS, 'Content-Type' => 'text/html; charset=UTF-8']);
        }

        $messages = $this->messages($init, $deferred);

        if (in_array(self::NDJSON_MEDIA_TYPE, $request->getAcceptableContentTypes(), true)) {
            return response()->stream(
                callback: static fn (): Generator => yield from $messages,
                status: 200,
                headers: [
                    ...self::PAGE_HEADERS,
                    'Content-Type' => self::NDJSON_MEDIA_TYPE.'; charset=UTF-8',
                    'X-Tau-Page' => '1',
                ],
            );
        }

        $rendererEndpoint = $this->resolveRendererEndpoint->handle();
        $upstreamHeaders = ['X-Tau-URL: '.$request->fullUrl()];

        if ($rendererEndpoint['assets'] !== null) {
            $upstreamHeaders[] = 'X-Tau-Assets: '.$rendererEndpoint['assets'];
        }

        try {
            $renderer = new SsrStream($rendererEndpoint['url'].'/_tau/render', $upstreamHeaders, $messages);
        } catch (RuntimeException $exception) {
            if (isset($renderer)) {
                $renderer->close();
            }

            report($exception);

            abort(502, 'Tau renderer is unavailable.');
        }

        return response()->stream(
            callback: static function () use ($renderer): Generator {
                yield from $renderer->html();
            },
            status: $renderer->status(),
            headers: ['content-type' => 'text/html; charset=UTF-8', ...$renderer->headers(), ...self::PAGE_HEADERS]
        );
    }

    /**
     * @param  array<string, Closure>  $deferred
     * @return Generator<int, string>
     */
    private function messages(string $init, array $deferred): Generator
    {
        yield $init;

        foreach ($deferred as $key => $task) {
            if (connection_aborted()) {
                return;
            }

            try {
                yield $this->encode(StreamMessageType::RESOLVE, [
                    'key' => (string) $key,
                    'value' => $task(),
                ]);
            } catch (Throwable $exception) {
                report($exception);

                yield $this->encode(StreamMessageType::REJECT, [
                    'key' => (string) $key,
                    'error' => ['message' => 'Laravel could not load a deferred value'],
                ]);
            }
        }

        yield $this->encode(StreamMessageType::END);
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    private function encode(StreamMessageType $type, array $payload = []): string
    {
        $json = json_encode(['type' => $type] + $payload, JSON_THROW_ON_ERROR | JSON_INVALID_UTF8_SUBSTITUTE);

        if (strlen($json) > self::MAX_MESSAGE_BYTES) {
            throw new LengthException('Tau stream message exceeds the size limit.');
        }

        return $json."\n";
    }
}
