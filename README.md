<p align="center"><a href="https://pharaonic.dev/packages/laravel/notification-dependencies" target="_blank"><img src="https://raw.githubusercontent.com/Pharaonic/laravel-notification-dependencies/develop/docs/cover.webp"></a></p>

<p align="center">
  <a href="https://php.net" target="_blank"><img src="https://img.shields.io/static/v1?label=PHP&message=8.2%20|%208.3%20|%208.4%20|%208.5&color=blue&style=flat-square" alt="PHP Version : 8.2 | 8.3 | 8.4 | 8.5"></a>
  <a href="https://laravel.com" target="_blank"><img src="https://img.shields.io/static/v1?label=Laravel&message=12.x&color=F05340&style=flat-square" alt="Laravel Version : 12.x"></a>
  <img src="https://img.shields.io/static/v1?label=License&message=MIT&color=brightgreen&style=flat-square" alt="License">
  <img src="https://github.com/Pharaonic/laravel-notification-dependencies/actions/workflows/build.yml/badge.svg?branch=12.x" alt="Build">
  <br>
  <a href="https://packagist.org/packages/Pharaonic/laravel-notification-dependencies" target="_blank"><img src="https://img.shields.io/static/v1?label=Packagist&message=pharaonic/laravel-notification-dependencies&color=blue&logo=packagist&logoColor=white" alt="Source"></a>
  <a href="https://packagist.org/packages/pharaonic/laravel-notification-dependencies" target="_blank"><img src="https://poser.pugx.org/pharaonic/laravel-notification-dependencies/v" alt="Packagist Version"></a>
  <a href="https://packagist.org/packages/pharaonic/laravel-notification-dependencies" target="_blank"><img src="https://poser.pugx.org/pharaonic/laravel-notification-dependencies/downloads" alt="Packagist Downloads"></a>
  <a href="https://pharaonic.dev/packages/laravel/notification-dependencies#ai-ready" target="_blank"><img src="https://img.shields.io/static/v1?label=AI%20Ready&message=Laravel%20Boost&color=8B5CF6&style=flat-square" alt="AI Ready: Laravel Boost"></a>
</p>

<h3 align="center">Keep database notifications relevant: attach them to Eloquent models and delete them as soon as any of those models is deleted.</h3>
<br>

The `12.x` line supports Laravel 12 on PHP 8.2, 8.3, 8.4 and 8.5.

## Installation

The package links rows of Laravel's own `notifications` table, so that table has to exist first:

```bash
# Only if the application has no notifications table yet:
php artisan notifications:table
php artisan migrate

composer require pharaonic/laravel-notification-dependencies:^12.0
php artisan vendor:publish --tag=notification-dependencies-migrations
php artisan migrate
```

The service provider is registered automatically. The migration is published under the current date, so it runs after the `notifications` migration, even on a fresh database, and `migrate` creates the `notification_dependencies` table. Publish the configuration when you need to change it:

```bash
php artisan vendor:publish --tag=notification-dependencies-config
```

## Usage

Add `HasDependentNotifications` to the models a notification can depend on, and `HasDependencies` to the notification. The notification is deleted as soon as any of its dependencies is deleted:

```php
use Illuminate\Database\Eloquent\Model;
use Illuminate\Notifications\Notification;
use Pharaonic\Laravel\NotificationDependencies\Concerns\HasDependencies;
use Pharaonic\Laravel\NotificationDependencies\Concerns\HasDependentNotifications;

class Order extends Model
{
    use HasDependentNotifications;
}

class OrderCommented extends Notification
{
    use HasDependencies;

    public function via($notifiable)
    {
        return ['database'];
    }
}

$user->notify((new OrderCommented)->dependsOn($order, $comment));

$comment->delete(); // the notification is deleted too
```

## Documentation

Full documentation: [Laravel Notification Dependencies Documentation](https://pharaonic.dev/packages/laravel/notification-dependencies).

## Support & Security

See [SUPPORT.md](SUPPORT.md) and [SECURITY.md](SECURITY.md). Contributions are welcome; see [CONTRIBUTING.md](CONTRIBUTING.md).

## License

MIT. See [LICENSE](LICENSE).
