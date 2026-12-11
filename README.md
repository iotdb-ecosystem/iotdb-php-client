# Typed PHP REST Client

A dependency-free PHP client for the IoTDB REST interfaces. It routes Tree SQL through REST v1 or v2 and Table SQL through Table REST v1.

## Requirements

- PHP 8.1 or newer
- JSON support

## Install

```sh
composer require iotdbeco/iotdb-php-client
```

## Usage

```php
use IoTDB\Client\IoTDBClient;
use IoTDB\Client\Model;

$client = new IoTDBClient(
    baseUrl: getenv('IOTDB_REST_URL'),
    username: getenv('IOTDB_USERNAME'),
    password: getenv('IOTDB_PASSWORD'),
    model: Model::TREE,
    treeApiVersion: 2,
);

$rows = $client->query('SELECT temperature FROM root.factory.line1 LIMIT 100', 100);
```

For Table, set `model: Model::TABLE` and optionally provide the database name. The client selects the matching endpoint and payload format. Tablet writes accept rows in timestamp order and convert Tree rows to the column vectors expected by that API.

## Validation

```sh
composer test
```

The test suite uses an injected transport and does not require a running server. Configure TLS at the HTTP endpoint in production; provide credentials through a secret store or environment variables.

## Provenance

This project is the Apache IoTDB counterpart of [`Yurunsoft/php-tdengine`](https://github.com/Yurunsoft/php-tdengine), a TDengine connector integration. The upstream is AGPL-3.0 and is not incorporated, so this is an independent implementation written for Apache IoTDB and referenced for scope and behaviour only; no upstream code is included.
