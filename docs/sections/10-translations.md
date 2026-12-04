## Translations

Every message the package throws is translated, in English and Arabic, and follows the application's current locale. Messages are looked up when they are thrown, so a locale switch in a long-running worker applies at once. A message missing from the current locale falls back to English.

### Publishing

Publish the language files to change their wording or add a language:

```bash title="Terminal" no-line-numbers
php artisan vendor:publish --tag=notification-dependencies-translations
```

They are published to `lang/vendor/notification-dependencies/{locale}/messages.php`, under the application's `lang_path()`. Keep the `:placeholders` of each message, such as `:model`.

```php title="lang/vendor/notification-dependencies/en/messages.php"
return [
    'unsaved_dependency' => 'Save the :model before the notification depends on it.',
];
```

A published file only needs the messages you change: the others still come from the package.

### Messages

| Key | When |
| --- | --- |
| `dependency_without_trait` | A dependency doesn't use `HasDependentNotifications`, and `all_models` is off. |
| `unsaved_dependency` | A dependency isn't saved. |
| `dependencies_not_array` | `dependencies()` doesn't return an array. |
| `dependency_not_model` | `dependencies()` returns something other than a model. |
| `invalid_key` | A dependency has no integer or non-empty string key. |
| `type_too_long` | A dependency's morph type is longer than 191 characters. |
| `key_too_long` | A dependency's key is longer than 191 characters. |
| `notification_without_key` | The stored notification has no usable key. |
| `notification_on_other_connection` | The notification was stored on another connection. |
| `stored_notification_missing` | The database channel didn't return the stored notification. |
| `notifications_table_missing` | The migration runs before the `notifications` table exists. |
| `table_exists` | The migration runs over another table with the same name. |
