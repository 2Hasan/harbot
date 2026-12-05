<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Plugins\PluginRegistry;
use Illuminate\Console\Command;
use Illuminate\Support\Str;

class PluginMake extends Command
{
    protected $signature = 'plugin:make {slug : Lowercase letters and digits, 2 to 30 characters} {--name= : The Arabic name shown in the panel}';

    protected $description = 'Create a new plugin folder with a working skeleton';

    public function handle(PluginRegistry $registry): int
    {
        $slug = (string) $this->argument('slug');

        if (preg_match('/^[a-z][a-z0-9]{1,29}$/', $slug) !== 1) {
            $this->components->error('The slug must be 2 to 30 lowercase letters and digits, starting with a letter.');

            return self::FAILURE;
        }

        if (in_array($slug, config()->array('plugins.reserved_slugs', []), true)) {
            $this->components->error(sprintf('The slug "%s" is reserved.', $slug));

            return self::FAILURE;
        }

        $directory = config()->string('plugins.path').DIRECTORY_SEPARATOR.$slug;

        if (is_dir($directory)) {
            $this->components->error(sprintf('A plugin folder already exists at %s.', $directory));

            return self::FAILURE;
        }

        $studly = Str::studly($slug);
        $main = $studly.'Plugin';
        $name = (string) ($this->option('name') ?: $studly);

        mkdir($directory.DIRECTORY_SEPARATOR.'src', 0777, true);

        $manifest = [
            'name' => $name,
            'slug' => $slug,
            'description' => 'وصف الإضافة',
            'version' => '1.0.0',
            'requires' => '^1.0',
            'namespace' => 'Plugins\\'.$studly.'\\',
            'main' => $main,
            'commands' => ['ping' => 'اختبار الاستجابة'],
            'default_enabled' => false,
        ];

        file_put_contents(
            $directory.DIRECTORY_SEPARATOR.'plugin.json',
            json_encode($manifest, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR)."\n",
        );

        file_put_contents($directory.DIRECTORY_SEPARATOR.'src'.DIRECTORY_SEPARATOR.$main.'.php', $this->stub($studly, $main));

        file_put_contents($directory.DIRECTORY_SEPARATOR.'README.md', "# {$name}\n\nإضافة جديدة. عدّل هذا الملف لوصف ما تفعله.\n");

        $registry->forget();

        $this->components->info('Created the plugin folder: '.$directory);

        return self::SUCCESS;
    }

    private function stub(string $studly, string $main): string
    {
        return <<<PHP
        <?php

        namespace Plugins\\{$studly};

        use App\\Plugins\\Contracts\\BotPlugin;
        use App\\Plugins\\PluginContext;
        use SergiX44\\Nutgram\\Nutgram;

        final class {$main} implements BotPlugin
        {
            public function commands(): array
            {
                return [
                    'ping' => 'اختبار الاستجابة',
                ];
            }

            public function register(Nutgram \$bot, PluginContext \$context): void
            {
                \$bot->onCommand('ping', function (Nutgram \$bot): void {
                    \$bot->sendMessage('pong');
                });
            }
        }

        PHP;
    }
}
