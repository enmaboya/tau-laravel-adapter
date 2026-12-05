<?php

declare(strict_types=1);

namespace Tau;

use CurlHandle;
use CurlMultiHandle;
use Generator;
use RuntimeException;

final class SsrStream
{
    private const HEADERS_TIMEOUT = 5;

    private const READ_INTERVAL = 0.015;

    private const FLUSH_WINDOW = 0.075;

    private CurlHandle $request;

    private CurlMultiHandle $transfer;

    private string $upload;

    private string $html = '';

    /** @var array<string, list<string>> */
    private array $headers = [];

    private bool $headersReady = false;

    private bool $uploadFinished = false;

    private bool $closed = false;

    private int $activeTransferCount = 1;

    private ?float $pausedAt = null;

    private ?float $receivedAt = null;

    /**
     * @param  list<string>  $headers
     * @param  Generator<int, string>  $messages
     */
    public function __construct(string $url, array $headers, private readonly Generator $messages)
    {
        if (! function_exists('curl_multi_init')) {
            throw new RuntimeException('Tau SSR requires PHP cURL.');
        }

        $this->upload = $messages->current();

        $request = curl_init($url);

        if ($request === false) {
            throw new RuntimeException('Could not initialize the Tau renderer connection.');
        }

        $this->request = $request;
        $this->transfer = curl_multi_init();

        curl_setopt_array($this->request, [
            CURLOPT_UPLOAD => true,
            CURLOPT_CUSTOMREQUEST => 'POST',
            CURLOPT_HTTP_VERSION => CURL_HTTP_VERSION_1_1,
            CURLOPT_HTTPHEADER => [...$headers, 'Content-Type: application/x-ndjson', 'Expect:'],
            CURLOPT_CONNECTTIMEOUT => 2,
            CURLOPT_TIMEOUT => (int) config('tau.timeout'),
            CURLOPT_NOPROXY => '*',
            CURLOPT_HEADERFUNCTION => $this->receiveHeader(...),
            CURLOPT_READFUNCTION => $this->readUploadChunk(...),
            CURLOPT_WRITEFUNCTION => $this->receiveHtmlChunk(...),
        ]);

        curl_multi_add_handle($this->transfer, $this->request);
    }

    public function __destruct()
    {
        $this->close();
    }

    public function status(): int
    {
        $deadline = microtime(true) + self::HEADERS_TIMEOUT;

        do {
            $this->pump();
            $status = (int) curl_getinfo($this->request, CURLINFO_RESPONSE_CODE);

            if ($status >= 200 && $this->headersReady) {
                return $status;
            }

            $this->wait();
        } while ($this->activeTransferCount > 0 && microtime(true) < $deadline);

        $this->close();

        throw new RuntimeException('The Tau renderer did not send response headers in time.');
    }

    /** @return array<string, list<string>> */
    public function headers(): array
    {
        return $this->headers;
    }

    /** @return Generator<int, string> */
    public function html(): Generator
    {
        $shellSent = false;
        $nextUploadAt = 0.0;

        try {
            while (true) {
                if ($this->receivedAt !== null && $this->html !== '') {
                    $part = $this->html;
                    $this->html = '';
                    $shellSent = true;
                    $nextUploadAt = $this->receivedAt + self::READ_INTERVAL;

                    yield $part;
                }

                if ($this->activeTransferCount === 0 || connection_aborted()) {
                    return;
                }

                $now = microtime(true);

                if ($shellSent && $this->pausedAt !== null && $now >= max($nextUploadAt, $this->pausedAt + self::FLUSH_WINDOW)) {
                    // Drain ready HTML before running another synchronous PHP callback.
                    $this->messages->next();
                    $this->uploadFinished = ! $this->messages->valid();
                    $this->upload = $this->messages->current() ?? '';
                    $this->pausedAt = null;
                    curl_pause($this->request, CURLPAUSE_CONT);
                }

                $this->wait();
                $this->pump();
            }
        } finally {
            $this->close();
        }
    }

    public function close(): void
    {
        if (! $this->closed && isset($this->transfer, $this->request)) {
            curl_multi_remove_handle($this->transfer, $this->request);
            curl_reset($this->request);
            $this->closed = true;
        }
    }

    private function receiveHeader(CurlHandle $_, string $line): int
    {
        if (str_starts_with($line, 'HTTP/')) {
            $this->headers = [];
            $this->headersReady = false;
        } elseif ($line === "\r\n") {
            $this->headersReady = true;
        } elseif (str_contains($line, ':')) {
            [$name, $value] = explode(':', $line, 2);
            $name = strtolower($name);

            if (in_array($name, ['content-type', 'location', 'set-cookie', 'link'], true)) {
                $this->headers[$name][] = trim($value);
            }
        }

        return strlen($line);
    }

    private function readUploadChunk(CurlHandle $_, mixed $__, int $length): string|int
    {
        if ($this->upload !== '') {
            $part = substr($this->upload, 0, $length);
            $this->upload = substr($this->upload, strlen($part));

            return $part;
        }

        if ($this->uploadFinished) {
            return '';
        }

        $this->pausedAt = microtime(true);

        return CURL_READFUNC_PAUSE;
    }

    private function receiveHtmlChunk(CurlHandle $_, string $part): int
    {
        $this->html .= $part;
        $this->receivedAt = microtime(true);

        return strlen($part);
    }

    private function pump(): void
    {
        if (curl_multi_exec($this->transfer, $this->activeTransferCount) !== CURLM_OK) {
            throw new RuntimeException('The Tau renderer connection failed.');
        }

        if ($this->activeTransferCount === 0) {
            $result = curl_multi_info_read($this->transfer);

            if ($result !== false && $result['result'] !== CURLE_OK) {
                throw new RuntimeException('The Tau renderer connection failed: '.curl_error($this->request));
            }
        }
    }

    private function wait(): void
    {
        if ($this->activeTransferCount > 0 && curl_multi_select($this->transfer, self::READ_INTERVAL) === -1) {
            usleep(1000);
        }
    }
}
