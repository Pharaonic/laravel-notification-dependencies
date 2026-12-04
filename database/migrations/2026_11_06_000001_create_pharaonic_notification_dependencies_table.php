<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Notifications\DatabaseNotification;
use Illuminate\Support\Facades\Schema;
use Pharaonic\Laravel\NotificationDependencies\Models\NotificationDependency;
use Pharaonic\Laravel\NotificationDependencies\Support\MessageTranslator;

/**
 * One row per stored database notification and model it depends on.
 * Deleting the notification deletes its rows through the foreign key.
 */
class CreatePharaonicNotificationDependenciesTable extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        $name = (new NotificationDependency)->getTable();
        $notifications = (new DatabaseNotification)->getTable();

        if (! Schema::hasTable($notifications)) {
            throw new RuntimeException(MessageTranslator::get('notifications_table_missing', ['notifications' => $notifications]));
        }

        if (Schema::hasTable($name)) {
            // Created by this migration when it ran from the package, before
            // the application published it under a later name.
            if (Schema::hasColumns($name, ['notification_id', 'dependable_type', 'dependable_id'])) {
                return;
            }

            throw new RuntimeException(MessageTranslator::get('table_exists', ['table' => $name]));
        }

        Schema::create($name, function (Blueprint $table) use ($name, $notifications) {
            $table->bigIncrements('id');
            $table->uuid('notification_id');
            $table->string('dependable_type', 191);
            $table->string('dependable_id', 191);
            $table->timestamps();

            // Leads with notification_id, so it also serves the foreign key.
            $table->unique(['notification_id', 'dependable_type', 'dependable_id'], $name.'_notification_dependable_unique');
            // Finds the links of a deleted model.
            $table->index(['dependable_type', 'dependable_id'], $name.'_dependable_index');

            $table->foreign('notification_id', $name.'_notification_id_foreign')
                ->references('id')
                ->on($notifications)
                ->onDelete('cascade');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists((new NotificationDependency)->getTable());
    }
}
