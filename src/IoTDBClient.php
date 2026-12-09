<?php

declare(strict_types=1);

namespace IoTDB\Client;

use InvalidArgumentException;
use JsonException;
use Throwable;

final class IoTDBClient
{
    private readonly Transport $transport;
    private readonly string $baseUrl;

    public function __construct(
        string $baseUrl,
        private readonly string $username,
        private readonly string $password,
        private readonly Model $model = Model::TREE,
        private readonly int $treeApiVersion = 2,
        private readonly ?string $database = null,
        private readonly int $timeoutSeconds = 10,
        ?Transport $transport = null,
    ) {
        $parts = parse_url($baseUrl);
        if (!is_array($parts)
            || !isset($parts['scheme'], $parts['host'])
            || !in_array(strtolower($parts['scheme']), ['http', 'https'], true)
            || isset($parts['user'])
            || isset($parts['pass'])
            || isset($parts['query'])
            || isset($parts['fragment'])) {
            throw new InvalidArgumentException('baseUrl must be an absolute HTTP URL without embedded credentials or query parameters.');
        }
        if ($username === '' || $timeoutSeconds < 1 || $timeoutSeconds > 300) {
            throw new InvalidArgumentException('username and a timeout between 1 and 300 seconds are required.');
        }
        if ($model === Model::TREE && !in_array($treeApiVersion, [1, 2], true)) {
            throw new InvalidArgumentException('Tree API version must be 1 or 2.');
        }
        if ($database !== null && $database === '') {
            throw new InvalidArgumentException('database cannot be empty when provided.');
        }

        $this->baseUrl = rtrim($baseUrl, '/');
        $this->transport = $transport ?? new StreamTransport();
    }

    public function query(string $sql, ?int $rowLimit = null): array
    {
        if ($sql === '' || trim($sql) !== $sql) {
            throw new InvalidArgumentException('sql must be non-empty and have no surrounding whitespace.');
        }

        $rowLimit ??= 1000;
        if ($rowLimit < 1 || $rowLimit > 100000) {
            throw new InvalidArgumentException('rowLimit must be between 1 and 100000.');
        }

        $payload = ['sql' => $sql];
        if ($this->model === Model::TABLE) {
            if ($this->database !== null) {
                $payload['database'] = $this->database;
            }
            $payload['row_limit'] = $rowLimit;
        } else {
            $payload[$this->treeApiVersion === 1 ? 'rowLimit' : 'row_limit'] = $rowLimit;
        }

        return $this->post($this->route('query'), $payload);
    }

    public function execute(string $sql): array
    {
        if ($sql === '' || trim($sql) !== $sql) {
            throw new InvalidArgumentException('sql must be non-empty and have no surrounding whitespace.');
        }

        $payload = ['sql' => $sql];
        if ($this->model === Model::TABLE && $this->database !== null) {
            $payload['database'] = $this->database;
        }

        return $this->post($this->route('nonQuery'), $payload);
    }

    public function insertTablet(array $batch): array
    {
        $timestamps = $batch['timestamps'] ?? null;
        $rows = $batch['values'] ?? null;
        $types = $batch['dataTypes'] ?? null;
        if (!is_array($timestamps) || !array_is_list($timestamps) || !is_array($rows) || !array_is_list($rows)
            || !is_array($types) || !array_is_list($types) || count($timestamps) !== count($rows)) {
            throw new InvalidArgumentException('timestamps, values and dataTypes must be aligned lists.');
        }

        foreach ($timestamps as $timestamp) {
            if (!is_int($timestamp)) {
                throw new InvalidArgumentException('timestamps must contain integer epoch values.');
            }
        }

        if ($this->model === Model::TABLE) {
            $table = $batch['table'] ?? null;
            $columnNames = $batch['columnNames'] ?? null;
            $categories = $batch['columnCategories'] ?? null;
            if (!is_array($categories) || !array_is_list($categories)) {
                throw new InvalidArgumentException('Table columnCategories must be a list.');
            }
            $this->validateColumns($table, $columnNames, $types, $rows, $categories);
            $payload = [
                'timestamps' => $timestamps,
                'column_names' => $columnNames,
                'column_categories' => array_map('strtoupper', $categories),
                'data_types' => $types,
                'values' => $rows,
                'table' => $table,
            ];
            if ($this->database !== null) {
                $payload['database'] = $this->database;
            }

            return $this->post('/rest/table/v1/insertTablet', $payload);
        }

        $device = $batch['device'] ?? null;
        $measurements = $batch['measurements'] ?? null;
        $this->validateColumns($device, $measurements, $types, $rows);
        $vectors = [];
        foreach (array_keys($measurements) as $columnIndex) {
            $vectors[] = array_column($rows, $columnIndex);
        }
        $aligned = $batch['isAligned'] ?? false;
        if (!is_bool($aligned)) {
            throw new InvalidArgumentException('isAligned must be boolean.');
        }

        if ($this->treeApiVersion === 1) {
            $payload = [
                'timestamps' => $timestamps,
                'measurements' => $measurements,
                'dataTypes' => $types,
                'values' => $vectors,
                'isAligned' => $aligned,
                'deviceId' => $device,
            ];
        } else {
            $payload = [
                'timestamps' => $timestamps,
                'measurements' => $measurements,
                'data_types' => $types,
                'values' => $vectors,
                'is_aligned' => $aligned,
                'device' => $device,
            ];
        }

        return $this->post($this->route('insertTablet'), $payload);
    }

    private function validateColumns(mixed $target, mixed $columns, mixed $types, array $rows, mixed $categories = null): void
    {
        if (!is_string($target) || $target === '' || !is_array($columns) || !array_is_list($columns)
            || !is_array($types) || !array_is_list($types) || count($columns) === 0 || count($columns) !== count($types)) {
            throw new InvalidArgumentException('The target, columns and dataTypes must describe at least one column.');
        }
        if ($categories !== null && (!is_array($categories) || !array_is_list($categories) || count($categories) !== count($columns))) {
            throw new InvalidArgumentException('columnCategories must match columnNames.');
        }

        foreach ($columns as $column) {
            if (!is_string($column) || $column === '') {
                throw new InvalidArgumentException('Column names must be non-empty strings.');
            }
        }
        foreach ($types as $type) {
            if (!is_string($type) || $type === '') {
                throw new InvalidArgumentException('dataTypes must contain non-empty strings.');
            }
        }
        foreach ($rows as $row) {
            if (!is_array($row) || !array_is_list($row) || count($row) !== count($columns)) {
                throw new InvalidArgumentException('Every tablet row must contain one value per column.');
            }
        }
        if ($categories !== null) {
            foreach ($categories as $category) {
                if (!is_string($category) || !in_array(strtoupper($category), ['TAG', 'ATTRIBUTE', 'FIELD'], true)) {
                    throw new InvalidArgumentException('columnCategories may contain only TAG, ATTRIBUTE and FIELD.');
                }
            }
        }
    }

    private function route(string $operation): string
    {
        return $this->model === Model::TABLE
            ? '/rest/table/v1/' . $operation
            : '/rest/v' . $this->treeApiVersion . '/' . $operation;
    }

    private function post(string $path, array $payload): array
    {
        try {
            $body = json_encode($payload, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        } catch (JsonException $exception) {
            throw new InvalidArgumentException('Request payload could not be encoded.', 0, $exception);
        }

        try {
            $response = $this->transport->send('POST', $this->baseUrl . $path, [
                'Accept' => 'application/json',
                'Authorization' => 'Basic ' . base64_encode($this->username . ':' . $this->password),
                'Content-Type' => 'application/json',
            ], $body, $this->timeoutSeconds);
        } catch (Throwable $exception) {
            throw new RestException('The REST request failed.', null, null, [], $exception);
        }

        try {
            $decoded = json_decode($response->body, true, 512, JSON_THROW_ON_ERROR);
        } catch (JsonException $exception) {
            throw new RestException('The REST response was not valid JSON.', $response->statusCode, null, [], $exception);
        }
        if (!is_array($decoded)) {
            throw new RestException('The REST response must be a JSON object.', $response->statusCode);
        }

        $serverCode = isset($decoded['code']) && is_numeric($decoded['code']) ? (int) $decoded['code'] : null;
        if ($response->statusCode < 200 || $response->statusCode >= 300 || ($serverCode !== null && !in_array($serverCode, [0, 200], true))) {
            throw new RestException((string) ($decoded['message'] ?? 'The server rejected the request.'), $response->statusCode, $serverCode, $decoded);
        }

        return $decoded;
    }
}
