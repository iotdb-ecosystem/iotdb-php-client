<?php

declare(strict_types=1);

namespace IoTDB\Client;

interface Transport
{
    public function send(string $method, string $url, array $headers, string $body, int $timeoutSeconds): HttpResponse;
}
