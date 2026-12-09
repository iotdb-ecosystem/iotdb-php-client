<?php

declare(strict_types=1);

use IoTDB\Client\HttpResponse;
use IoTDB\Client\IoTDBClient;
use IoTDB\Client\Model;
use IoTDB\Client\RestException;
use IoTDB\Client\Transport;

require __DIR__ . '/../src/Model.php';
require __DIR__ . '/../src/HttpResponse.php';
require __DIR__ . '/../src/Transport.php';
require __DIR__ . '/../src/StreamTransport.php';
require __DIR__ . '/../src/RestException.php';
require __DIR__ . '/../src/IoTDBClient.php';

final class FakeTransport implements Transport
{
    public array $calls = [];

    public function __construct(private array $responses = [])
    {
    }

    public function send(string $method, string $url, array $headers, string $body, int $timeoutSeconds): HttpResponse
    {
        $this->calls[] = compact('method', 'url', 'headers', 'body', 'timeoutSeconds');

        return array_shift($this->responses) ?? new HttpResponse(200, '{"code":200,"values":[]}');
    }
}

function same(mixed $expected, mixed $actual, string $message): void
{
    if ($expected !== $actual) {
        throw new RuntimeException($message . "\nExpected: " . var_export($expected, true) . "\nActual: " . var_export($actual, true));
    }
}

function fails(callable $callback, string $class): void
{
    try {
        $callback();
    } catch (Throwable $exception) {
        if ($exception instanceof $class) {
            return;
        }
        throw $exception;
    }

    throw new RuntimeException('Expected exception: ' . $class);
}

$treeV1Transport = new FakeTransport();
$treeV1 = new IoTDBClient('http://localhost:18080', 'user', 'secret', Model::TREE, 1, transport: $treeV1Transport);
$treeV1->query('SELECT s1 FROM root.db.device', 5);
$treeV1Call = $treeV1Transport->calls[0];
same('http://localhost:18080/rest/v1/query', $treeV1Call['url'], 'Tree v1 query route');
same(['sql' => 'SELECT s1 FROM root.db.device', 'rowLimit' => 5], json_decode($treeV1Call['body'], true), 'Tree v1 query payload');
same('Basic ' . base64_encode('user:secret'), $treeV1Call['headers']['Authorization'], 'Basic authentication header');

$treeV2Transport = new FakeTransport();
$treeV2 = new IoTDBClient('http://localhost:18080', 'user', 'secret', Model::TREE, 2, transport: $treeV2Transport);
$treeV2->insertTablet([
    'device' => 'root.db.device',
    'measurements' => ['temperature', 'status'],
    'dataTypes' => ['DOUBLE', 'INT32'],
    'timestamps' => [1000, 2000],
    'values' => [[21.5, 1], [22.0, 2]],
]);
$treeV2Payload = json_decode($treeV2Transport->calls[0]['body'], true);
same('http://localhost:18080/rest/v2/insertTablet', $treeV2Transport->calls[0]['url'], 'Tree v2 tablet route');
same('root.db.device', $treeV2Payload['device'], 'Tree v2 device mapping');
same([[21.5, 22], [1, 2]], $treeV2Payload['values'], 'Tree v2 row-to-column tablet mapping');

$tableTransport = new FakeTransport();
$table = new IoTDBClient('http://localhost:18080', 'user', 'secret', Model::TABLE, 2, 'metrics', transport: $tableTransport);
$table->query('SELECT * FROM readings', 12);
$tablePayload = json_decode($tableTransport->calls[0]['body'], true);
same('http://localhost:18080/rest/table/v1/query', $tableTransport->calls[0]['url'], 'Table query route');
same(['sql' => 'SELECT * FROM readings', 'database' => 'metrics', 'row_limit' => 12], $tablePayload, 'Table query payload');

$table->insertTablet([
    'table' => 'readings',
    'columnNames' => ['site', 'value'],
    'columnCategories' => ['TAG', 'FIELD'],
    'dataTypes' => ['STRING', 'DOUBLE'],
    'timestamps' => [1000],
    'values' => [['north', 22.5]],
]);
$tableInsertCall = $tableTransport->calls[1];
$tableInsertPayload = json_decode($tableInsertCall['body'], true);
same('http://localhost:18080/rest/table/v1/insertTablet', $tableInsertCall['url'], 'Table tablet route');
same(['TAG', 'FIELD'], $tableInsertPayload['column_categories'], 'Table categories mapping');
same('metrics', $tableInsertPayload['database'], 'Table database selection');
fails(fn () => $table->insertTablet([
    'table' => 'readings',
    'columnNames' => ['value'],
    'dataTypes' => ['DOUBLE'],
    'timestamps' => [1000],
    'values' => [[22.5]],
]), InvalidArgumentException::class);

$errorClient = new IoTDBClient('http://localhost:18080', 'user', 'secret', transport: new FakeTransport([
    new HttpResponse(500, '{"code":500,"message":"request failed"}'),
]));
fails(fn () => $errorClient->query('SELECT * FROM root.db.device'), RestException::class);
fails(fn () => $table->query(''), InvalidArgumentException::class);

echo "PASS: 6 protocol and validation groups\n";
