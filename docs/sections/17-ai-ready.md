## AI Ready

Laravel Notification Dependencies is AI ready. It ships [Laravel Boost](https://laravel.com/docs/boost) resources, so the coding agent in your application (Claude Code, Cursor, Codex, Copilot, Gemini CLI, Junie…) knows how to use the package.

### Install

With Laravel Boost in your application, run:

```bash title="Terminal" no-line-numbers
php artisan boost:install
```

Boost finds the package's guideline and skill in `vendor/` and adds them for the agents you choose. After updating the package, refresh them with:

```bash title="Terminal" no-line-numbers
php artisan boost:update
```

### What the Agent Learns

| Resource | Loaded | Covers |
| --- | --- | --- |
| Guideline (`resources/boost/guidelines/core.blade.php`) | In every session | The two traits, `dependsOn()`, what triggers the cleanup, soft deletes and the event |
| Skill `notification-dependencies-development` | When the agent works on dependent notifications | Setup, every option, the relation, the model, queued notifications, the event, pitfalls and testing |

### Which Boost Installs What

On Laravel 11.45.3 or later, Boost 2 (PHP 8.2+) installs the guideline and the skill. Boost 1 (1.8+) installs the guideline only.

:::tip Keep Them Current
Add `@php artisan boost:update --ansi` to your Composer `post-update-cmd` scripts so the agent always matches the installed release.
:::
