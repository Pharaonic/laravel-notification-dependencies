<?php

declare(strict_types=1);

return [
    /*
    |--------------------------------------------------------------------------
    | Dependency table
    |--------------------------------------------------------------------------
    |
    | The table that links stored database notifications to the models they
    | depend on. The package migration creates it with this name. Changing
    | it after the migration ran does not rename the existing table.
    |
    */

    'table' => 'notification_dependencies',

    /*
    |--------------------------------------------------------------------------
    | Events
    |--------------------------------------------------------------------------
    |
    | Dispatch DependentNotificationsDeleted after the notifications of a
    | deleted model are deleted and the transaction commits. Turn this off
    | to dispatch none; Model::withoutDependentNotificationEvents()
    | suppresses them for one call.
    |
    */

    'events' => true,

    /*
    |--------------------------------------------------------------------------
    | All models
    |--------------------------------------------------------------------------
    |
    | When false, a notification can only depend on models that use
    | HasDependentNotifications, and only their deletion is checked. When
    | true, any model can be a dependency without the trait, at the cost of
    | one indexed lookup on every Eloquent model deletion in the application.
    |
    */

    'all_models' => false,

    /*
    |--------------------------------------------------------------------------
    | Cleanup on soft delete
    |--------------------------------------------------------------------------
    |
    | When true, soft deleting a dependency deletes its database
    | notifications, and restoring it does not bring them back. When false,
    | they stay, and a soft-deleted dependency still counts as existing.
    | Unlike most Pharaonic packages, the default is true: this package
    | exists to remove notifications about models that are gone.
    |
    | The former name, delete_on_soft_delete, is still read: when a config
    | published before this option existed sets it, its value is used.
    |
    */

    'cleanup_on_soft_delete' => true,

    /*
    |--------------------------------------------------------------------------
    | Cleanup on force delete
    |--------------------------------------------------------------------------
    |
    | When true, permanently deleting a dependency (forceDelete(), or
    | delete() on a model without SoftDeletes) deletes its database
    | notifications. When false, they are kept.
    |
    */

    'cleanup_on_force_delete' => true,
];
