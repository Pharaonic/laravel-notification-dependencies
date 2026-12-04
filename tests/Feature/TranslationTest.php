<?php

declare(strict_types=1);

namespace Pharaonic\Laravel\NotificationDependencies\Tests\Feature;

use Illuminate\Support\Facades\App;
use InvalidArgumentException;
use Pharaonic\Laravel\NotificationDependencies\Tests\Fixtures\Notifications\DependentNotification;
use Pharaonic\Laravel\NotificationDependencies\Tests\Fixtures\Order;
use Pharaonic\Laravel\NotificationDependencies\Tests\TestCase;

class TranslationTest extends TestCase
{
    public function test_english_and_arabic_have_the_same_messages_and_placeholders(): void
    {
        $english = $this->lines('en');
        $arabic = $this->lines('ar');

        $this->assertSame(array_keys($english), array_keys($arabic));

        foreach ($english as $key => $line) {
            $this->assertSame($this->placeholders($line), $this->placeholders($arabic[$key]), $key);
        }
    }

    public function test_messages_follow_the_current_locale(): void
    {
        App::setLocale('ar');
        $this->assertSame(
            'لا يمكن أن يعتمد الإشعار على نموذج ['.Order::class.'] غير محفوظ. احفظه أولًا.',
            $this->unsavedDependencyMessage()
        );

        App::setLocale('en');
        $this->assertSame(
            'A notification cannot depend on an unsaved ['.Order::class.'] model. Save it first.',
            $this->unsavedDependencyMessage()
        );
    }

    public function test_literal_artisan_commands_survive_the_replacements(): void
    {
        $this->assertStringContainsString(
            '"php artisan notifications:table"',
            trans('notification-dependencies::messages.notifications_table_missing', ['notifications' => 'notifications'])
        );
    }

    public function test_the_application_can_override_a_message(): void
    {
        // Where vendor:publish --tag=notification-dependencies-translations puts them.
        $created = [];
        $directory = $this->app->resourcePath('lang');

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
            $this->assertSame('Save the '.Order::class.' first.', $this->unsavedDependencyMessage());
        } finally {
            unlink($file);

            foreach (array_reverse($created) as $path) {
                rmdir($path);
            }
        }
    }

    private function unsavedDependencyMessage(): string
    {
        try {
            (new DependentNotification)->dependsOn(new Order);
        } catch (InvalidArgumentException $e) {
            return $e->getMessage();
        }

        $this->fail('An unsaved dependency was accepted.');
    }

    /**
     * @return array<string, string>
     */
    private function lines(string $locale): array
    {
        /** @var array<string, string> $lines */
        $lines = require dirname(__DIR__, 2).'/resources/lang/'.$locale.'/messages.php';

        return $lines;
    }

    /**
     * @return array<int, string>
     */
    private function placeholders(string $line): array
    {
        preg_match_all('/(?<![\w:]):[a-z_]+/', $line, $matches);
        $found = array_values(array_unique($matches[0]));
        sort($found);

        return $found;
    }
}
