<?php

namespace Odenis\AppKit\Tests;

use Illuminate\Support\Facades\DB;
use Odenis\AppKit\AppKit;
use Odenis\AppKit\Lang\LangFiles;
use Odenis\AppKit\Lang\LangOverride;
use Odenis\AppKit\Testing\AppSchema;

class LangCommandsTest extends TestCase
{
    use AppSchema;

    private const CHOICES = ['Mantener el editado', 'Tomar el nuevo', 'Decidir después'];

    private string $root;
    private string $packageDir;
    private array $screen = ['key' => 'user_chat', 'location' => 'modules/user', 'name' => 'user_chat'];

    protected function setUp(): void
    {
        parent::setUp();
        $this->createAppSchema();
        DB::table('components')->insert(['key' => 'user_chat', 'name' => 'user_chat', 'location' => 'modules/user', 'created_by' => 'seed']);

        $this->root = sys_get_temp_dir() . '/appkit-repo-' . uniqid();
        $this->packageDir = sys_get_temp_dir() . '/appkit-pkg-' . uniqid();
        config(['app.public_folder' => "{$this->root}/public"]);
        AppKit::registerPackage('odenis/chat-laravel', $this->packageDir);
        $this->package(['meta' => ['title' => 'Chat'], 'labels' => ['online' => 'En línea']]);
    }

    protected function tearDown(): void
    {
        foreach ([$this->root, $this->packageDir] as $dir) {
            if (is_dir($dir)) {
                exec('rm -rf ' . escapeshellarg($dir));
            }
        }
        parent::tearDown();
    }

    private function package(array $content): void
    {
        @mkdir("{$this->packageDir}/es", 0777, true);
        file_put_contents("{$this->packageDir}/es/user_chat.json", json_encode($content));
    }

    private function conflict(): void
    {
        LangFiles::save($this->screen, 'es', ['meta' => ['title' => 'Chat'], 'labels' => ['online' => 'Conectado']]);
        $this->package(['meta' => ['title' => 'Chat'], 'labels' => ['online' => 'Activo']]);
    }

    public function test_without_conflicts_it_says_so(): void
    {
        $this->artisan('lang:conflicts --list')->expectsOutputToContain('No hay conflictos')->assertSuccessful();
    }

    public function test_the_list_fails_while_there_are_conflicts(): void
    {
        $this->conflict();

        $this->artisan('lang:conflicts --list')->expectsOutputToContain('labels.online')->assertFailed();
    }

    public function test_without_an_interactive_terminal_nobody_decides(): void
    {
        $this->conflict();

        $this->artisan('lang:conflicts', ['--no-interaction' => true])->assertFailed();

        $this->assertSame('En línea', LangOverride::sole()->base);
    }

    public function test_someone_keeps_the_edit_takes_the_new_text_or_leaves_it_for_later(): void
    {
        $this->conflict();
        $this->artisan('lang:conflicts')->expectsChoice('¿Qué texto queda?', 'Decidir después', self::CHOICES)
            ->expectsOutputToContain('1 quedan pendientes')->assertSuccessful();
        $this->assertCount(1, LangFiles::conflicts($this->screen, 'es'));

        $this->artisan('lang:conflicts')->expectsChoice('¿Qué texto queda?', 'Mantener el editado', self::CHOICES)->assertSuccessful();
        $this->assertSame('Activo', LangOverride::sole()->base);

        $this->package(['meta' => ['title' => 'Chat'], 'labels' => ['online' => 'Disponible']]);
        $this->artisan('lang:conflicts')->expectsChoice('¿Qué texto queda?', 'Tomar el nuevo', self::CHOICES)->assertSuccessful();
        $this->assertSame(0, LangOverride::count());
    }

    private function git(string ...$args): void
    {
        exec('git -C ' . escapeshellarg($this->root) . ' ' . implode(' ', array_map('escapeshellarg', $args)) . ' 2>&1', $out, $code);
        $this->assertSame(0, $code, implode("\n", $out));
    }

    public function test_without_git_a_copy_of_the_lang_folder_as_in_git_is_the_reference(): void
    {
        $path = "{$this->root}/public/lang/es/modules/user/user_chat.json";
        $basePath = "{$this->root}/base/es/modules/user/user_chat.json";
        foreach ([$path, $basePath] as $file) {
            mkdir(dirname($file), 0777, true);
        }
        file_put_contents($basePath, json_encode(['es' => ['meta' => ['title' => 'Chat de la app']]]));
        file_put_contents($path, json_encode(['es' => ['meta' => ['title' => 'Editado en el servidor']]]));

        $this->artisan('lang:import-overrides')->expectsOutputToContain('--base')->assertFailed();
        $this->artisan('lang:import-overrides', ['--base' => "{$this->root}/base", '--force' => true])->assertSuccessful();

        $this->assertSame('Editado en el servidor', LangOverride::sole()->value);
        $this->assertSame('Chat de la app', LangOverride::sole()->base);
        $this->assertSame(['es' => ['meta' => ['title' => 'Chat de la app']]], json_decode(file_get_contents($path), true));
    }

    public function test_the_edits_made_on_the_server_files_become_overrides(): void
    {
        $path = "{$this->root}/public/lang/es/modules/user/user_chat.json";
        mkdir(dirname($path), 0777, true);
        file_put_contents($path, json_encode(['es' => ['meta' => ['title' => 'Chat de la app']]]));
        $this->git('init', '-q');
        $this->git('-c', 'user.email=t@t', '-c', 'user.name=t', 'add', '.');
        $this->git('-c', 'user.email=t@t', '-c', 'user.name=t', 'commit', '-qm', 'base');
        file_put_contents($path, json_encode(['es' => ['meta' => ['title' => 'Editado en el servidor']]]));

        $this->artisan('lang:import-overrides')->expectsOutputToContain('Editado en el servidor')->assertSuccessful();
        $this->assertSame(0, LangOverride::count());

        $this->artisan('lang:import-overrides --force')->assertSuccessful();

        $override = LangOverride::sole();
        $this->assertSame(['meta.title', 'Editado en el servidor', 'Chat de la app'], [$override->key, $override->value, $override->base]);
        $this->assertSame(['es' => ['meta' => ['title' => 'Chat de la app']]], json_decode(file_get_contents($path), true));
        $this->assertSame('Editado en el servidor', LangFiles::read($this->screen, 'es')['meta']['title']);
        $this->artisan('lang:import-overrides')->expectsOutputToContain('no hay nada que importar')->assertSuccessful();
    }
}
