# PHP REST 类型化客户端

这是一个无第三方依赖的 PHP 客户端：树模型可选 REST v1/v2，表模型使用 Table REST v1，并提供查询、非查询语句与批量 tablet 写入。

## 环境要求

- PHP 8.1 或更高版本
- 启用 JSON 扩展

## 安装

```sh
composer require iotdbeco/iotdb-php-client
```

## 使用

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

表模型通过 `Model::TABLE` 选择，也可传入默认数据库名。客户端会按模型选择 endpoint 和请求格式。批量写入按时间戳顺序接收行数据，并在树模型下转换为接口所需的列向量。

## 测试

```sh
composer test
```

测试通过注入传输层运行，不依赖在线服务。生产环境请在 HTTP endpoint 配置 TLS，并使用环境变量或密钥管理服务提供凭据。

## 上游来源

本项目是 [`Yurunsoft/php-tdengine`](https://github.com/Yurunsoft/php-tdengine) 的 Apache IoTDB 对应实现，该上游是面向 TDengine 的数据管道集成。上游采用 AGPL-3.0 协议且未被引入本项目，因此本项目是面向 Apache IoTDB 独立编写的实现，仅参考上游的功能范围与行为，不含上游代码。
