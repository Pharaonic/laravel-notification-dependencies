<?php

declare(strict_types=1);

use Illuminate\Support\Facades\App;
use Pharaonic\Laravel\NotificationDependencies\Tests\Fixtures\Notifications\DependentNotification;
use Pharaonic\Laravel\NotificationDependencies\Tests\Fixtures\Order;

test('english and arabic have the same messages and placeholders', function () {
    $english = translationLines('en');
    $arabic = translationLines('ar');

    $this->assertSame(array_keys($english), array_keys($arabic));

    foreach ($english as $key => $line) {
        $this->assertSame(translationPlaceholders($line), translationPlaceholders($arabic[$key]), $key);
    }
});

test('messages follow the current locale', function () {
    App::setLocale('ar');
    $this->assertSame(
        'لا يمكن أن يعتمد الإشعار على نموذج ['.Order::class.'] غير محفوظ. احفظه أولًا.',
        unsavedDependencyMessage()
    );

    App::setLocale('en');
    $this->assertSame(
        'A notification cannot depend on an unsaved ['.Order::class.'] model. Save it first.',
        unsavedDependencyMessage()
    );
});

test('literal artisan commands survive the replacements', function () {
    $this->assertStringContainsString(
        '"php artisan notifications:table"',
        trans('notification-dependencies::messages.notifications_table_missing', ['notifications' => 'notifications'])
    );
});

test('the application can override a message', function () {
    // Where vendor:publish --tag=notification-dependencies-translations puts them.
    $created = [];
    $directory = lang_path();

    if (! is_dir($directory)) {
        mkdir($directory);
        $created[] = $directory;
    }

    foreach (['vendor', 'notification-dependencies', 'en'] as $segment) {
        $directory .= '/'.$segment;

        if (! is_dir($directory)) {
            mkdir($directory);
            $created[] = $directory;
        }
    }

    $file = $directory.'/messages.php';
    file_put_contents($file, "<?php\n\nreturn ['unsaved_dependency' => 'Save the :model first.'];\n");

    try {
        $this->assertSame('Save the '.Order::class.' first.', unsavedDependencyMessage());
    } finally {
        unlink($file);

        foreach (array_reverse($created) as $path) {
            rmdir($path);
        }
    }
});

function unsavedDependencyMessage(): string
{
    try {
        (new DependentNotification)->dependsOn(new Order);
    } catch (InvalidArgumentException $e) {
        return $e->getMessage();
    }

    throw new RuntimeException('An unsaved dependency was accepted.');
}

/**
 * @return array<string, string>
 */
function translationLines(string $locale): array
{
    /** @var array<string, string> $lines */
    $lines = require dirname(__DIR__, 2).'/resources/lang/'.$locale.'/messages.php';

    return $lines;
}

/**
 * @return array<int, string>
 */
function translationPlaceholders(string $line): array
{
    preg_match_all('/(?<![\w:]):[a-z_]+/', $line, $matches);
    $found = array_values(array_unique($matches[0]));
    sort($found);

    return $found;
}
