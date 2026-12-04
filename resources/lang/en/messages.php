<?php

declare(strict_types=1);

return [
    'dependency_without_trait' => 'A notification can only depend on a model that uses :trait, so its deletion deletes the notification. Add it to [:model], or set pharaonic.notification-dependencies.all_models to true.',
    'unsaved_dependency' => 'A notification cannot depend on an unsaved [:model] model. Save it first.',
    'dependencies_not_array' => ':notification::dependencies() must return an array of models.',
    'dependency_not_model' => ':notification::dependencies() must only return Eloquent models, got [:type].',
    'invalid_key' => 'A notification can only depend on a [:model] model with an integer or non-empty string primary key.',
    'type_too_long' => 'The morph type of the [:model] dependency is longer than :limit characters.',
    'key_too_long' => 'The primary key of the [:model] dependency is longer than :limit characters.',
    'notification_without_key' => 'The stored notification has no usable primary key.',
    'notification_on_other_connection' => 'The notification was stored on the [:connection] connection, but dependencies are only purged on [:expected], the connection of :class. A notifiable with its own connection is not supported.',
    'stored_notification_missing' => 'The database channel did not return the stored notification for [:notification], so its dependencies cannot be linked to it.',
    'notifications_table_missing' => 'pharaonic/laravel-notification-dependencies needs the [:notifications] table first. Run "php artisan notifications:table", then "php artisan vendor:publish --tag=notification-dependencies-migrations" so this migration runs after that table is created, and migrate again.',
    'table_exists' => 'The [:table] table already exists, so pharaonic/laravel-notification-dependencies cannot create it. Set pharaonic.notification-dependencies.table to another name, or move the existing table out of the way.',
];
