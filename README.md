# Doctrine Shard Manager

Symfony-бандл для поддержки шардинга на основе Doctrine ORM и DBAL.

Поддерживаются стратегии: `hash`, `range`, `composite`.
Позволяет прозрачно переключаться между базами данных (или схемами) в зависимости от ключа шардирования.

---

## 🚀 Возможности

- Шардинг по ключу (`userId`, `clientId`, и т.п.)
- Стратегии: `Hash`, `Range`, `Composite`
- Автоматическое определение шарда через атрибут `#[Sharding]` или конфигурацию
- Переключение `Connection` и `EntityManager` через `ShardContext`
- Поддержка `tagged_iterator` для подключения пользовательских стратегий
- Встраивание в Doctrine `Repository` без изменения логики бизнес-кода

---

## 🛠 Установка

```bash
composer require elrise/doctrine-shard-manager
````

Зарегистрируйте бандл (если вы не используете Symfony Flex):

```php
// config/bundles.php
return [
    Elrise\Bundle\DoctrineShardManager\ElriseDoctrineShardManagerBundle::class => ['all' => true],
];
```

---

## ⚙️ Конфигурация

Пример конфигурации `config/packages/doctrine_shard.yaml`:

```yaml
doctrine_shard:
  shard_ranges:
    - { min: 0, max: 999, shard: 'shard_0' }

  sharding_configs:
    App\Entity\User:
      strategy: hash
      key: userId
      shardCount: 4

  connections:
    shard_0: '@doctrine.dbal.connection.shard_0'
    shard_1: '@doctrine.dbal.connection.shard_1'

  entity_managers:
    shard_0: '@doctrine.orm.shard_0_entity_manager'
    shard_1: '@doctrine.orm.shard_1_entity_manager'
```

---

## 🧩 Атрибут шардирования (альтернатива конфигу)

```php
use Elrise\Bundle\DoctrineShardManager\Attribute\Sharding;

#[Sharding(
    strategy: 'hash',
    key: 'userId',
    shardCount: 4
)]
class User
{
    // ...
}
```

---

## 📦 Примеры использования

### Через `ShardContext`:

```php
$this->shardContext->withKey($userId, function(EntityManagerInterface $em, string $shardId) {
    $user = $em->getRepository(User::class)->find($userId);
});
```

### В `ShardedRepository`:

```php
$userRepo = $this->shardedRepository;
$users = $userRepo->findBy(['userId' => 123]);
```

---

## 📌 Важно

* `shard_ranges` должен быть **массивом**, даже если у вас только один шард.
* `sharding_configs` можно не указывать, если вы используете `#[Sharding]` в entity.
* `connections` и `entity_managers` передаются как **имена сервисов** (`@doctrine.orm...`), но определяются через **параметры**.

---

## 📄 Лицензия

MIT

---

## 👨‍💻 Авторы

Разработка и архитектура: **Мы** 😎 (ты и я, товарищ)

```

---

Если хочешь — добавлю английскую версию (`README.en.md`), пример с Docker или демо-проект.
Готов финализировать как полноценный open-source модуль.
```
