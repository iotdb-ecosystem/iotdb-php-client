<?php

declare(strict_types=1);

namespace IoTDB\Client;

use RuntimeException;

final class StreamTransport implements Transport
{
    public function send(string $method, string $url, array $headers, string $body, int $timeoutSeconds): HttpResponse
    {
        $formattedHeaders = [];
        foreach ($headers as $name => $value) {
            $formattedHeaders[] = $name . ': ' . $value;
        }

        $context = stream_context_create([
            'http' => [
                'method' => $method,
                'header' => implode("\r\n", $formattedHeaders),
                'content' => $body,
                'timeout' => $timeoutSeconds,
                'ignore_errors' => true,
            ],
        ]);

        $responseBody = @file_get_contents($url, false, $context);
        if ($responseBody === false) {
            throw new RuntimeException('The REST request could not be completed.');
        }

        $statusLine = $http_response_header[0] ?? '';
        if (!preg_match('/\s(\d{3})\s/', $statusLine, $matches)) {
            throw new RuntimeException('The REST response did not include an HTTP status.');
        }

        return new HttpResponse((int) $matches[1], $responseBody);
    }
}
