<?php

declare(strict_types=1);

namespace Bench;

/** Sends requests to PHP-FPM as a web server does: one connection for each. */
final readonly class FastCgi
{
    public function __construct(
        private string $socket,
    ) {}

    /** @param array{string, string, string, string, string} $request Method, URI, body, API key and request id. */
    public static function encode(array $request, string $script): string
    {
        [$method, $uri, $body, $key, $id] = $request;
        $parameters = '';

        foreach ([
            'GATEWAY_INTERFACE' => 'CGI/1.1',
            'SERVER_PROTOCOL' => 'HTTP/1.1',
            'SERVER_NAME' => 'shop.test',
            'REMOTE_ADDR' => '127.0.0.1',
            'REQUEST_METHOD' => $method,
            'REQUEST_URI' => $uri,
            'QUERY_STRING' => explode('?', $uri)[1] ?? '',
            'SCRIPT_NAME' => '/index.php',
            'SCRIPT_FILENAME' => $script,
            'CONTENT_TYPE' => 'application/json',
            'CONTENT_LENGTH' => (string) \strlen($body),
            'HTTP_HOST' => 'shop.test',
            'HTTP_ACCEPT' => 'application/json',
            'HTTP_X_API_KEY' => $key,
            'HTTP_X_REQUEST_ID' => $id,
        ] as $name => $value) {
            $parameters .= pack('NN', \strlen($name) | 0x8000_0000, \strlen($value) | 0x8000_0000) . $name . $value;
        }

        return self::record(1, "\0\1\0\0\0\0\0\0") . self::record(4, $parameters) . self::record(4, '') . ($body === '' ? '' : self::record(5, $body)) . self::record(5, '');
    }

    /** @return array{int, string} The nanoseconds from the connection to the last byte, and what came. */
    public function send(string $request): array
    {
        $start = hrtime(true);
        $stream = $this->open($request);
        $answer = stream_get_contents($stream);
        $elapsed = hrtime(true) - $start;
        fclose($stream);

        return [$elapsed, self::output((string) $answer)];
    }

    /**
     * Sends the requests with this many connections always open.
     *
     * @param list<string> $requests
     *
     * @return list<array{int, string}> As send() gives them, in the order in which they ended.
     */
    public function sendTogether(array $requests, int $connections): array
    {
        $open = $started = $received = $ended = [];
        $next = 0;

        while (\count($ended) < \count($requests)) {
            while (\count($open) < $connections && isset($requests[$next])) {
                $started[$next] = hrtime(true);
                $open[$next] = $this->open($requests[$next]);
                stream_set_blocking($open[$next], false);
                $received[$next++] = '';
            }

            $ready = $open;
            $none = null;
            stream_select($ready, $none, $none, 10) ?: throw new \RuntimeException('PHP-FPM stopped answering.');

            foreach ($ready as $i => $stream) {
                $received[$i] .= stream_get_contents($stream);

                if (feof($stream)) {
                    $ended[] = [hrtime(true) - $started[$i], self::output($received[$i])];
                    fclose($stream);
                    unset($open[$i], $received[$i]);
                }
            }
        }

        return $ended;
    }

    /** @return resource */
    private function open(string $request)
    {
        $stream = stream_socket_client("unix://{$this->socket}") ?: throw new \RuntimeException('PHP-FPM does not accept the connection.');
        fwrite($stream, $request);

        return $stream;
    }

    private static function record(int $type, string $content): string
    {
        return pack('CCnnCx', 1, $type, 1, \strlen($content), 0) . $content;
    }

    /** The headers and the body, without the records that carried them. */
    private static function output(string $answer): string
    {
        $output = '';

        for ($at = 0; $at < \strlen($answer); $at += 8 + $record['length'] + $record['padding']) {
            $record = unpack('Cversion/Ctype/nid/nlength/Cpadding', $answer, $at);
            $content = substr($answer, $at + 8, $record['length']);
            $output .= match ($record['type']) {
                6 => $content,
                7 => throw new \RuntimeException("PHP-FPM says: {$content}"),
                default => '',
            };
        }

        return $output;
    }
}
