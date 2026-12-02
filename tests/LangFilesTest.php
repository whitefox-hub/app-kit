<?php

namespace Odenis\AppKit\Tests;

use Odenis\AppKit\AppKit;
use Odenis\AppKit\Lang\LangFiles;
use Odenis\AppKit\Lang\LangOverride;

class LangFilesTest extends TestCase
{
    private string $publicFolder;
    private string $packageDir;

    private array $screen = ['key' => 'user_chat', 'location' => 'modules/user', 'name' => 'user_chat'];
    private array $header = ['key' => 'header', 'location' => 'layouts', 'name' => 'header'];

    protected function setUp(): void
    {
        parent::setUp();
        $this->publicFolder = sys_get_temp_dir() . '/appkit-public-' . uniqid();
        $this->packageDir = sys_get_temp_dir() . '/appkit-pkg-' . uniqid();
        config(['app.public_folder' => $this->publicFolder]);
        AppKit::registerPackage('odenis/chat-laravel', $this->packageDir, ['chat_widget']);

        $this->package('user_chat', ['meta' => ['title' => 'Chat'], 'labels' => ['online' => 'En línea', 'offline' => 'Desconectado']]);
        $this->package('header', ['system_notifications' => ['contact_added' => 'Nuevo contacto']]);
        $this->app(['buttons' => ['logout' => 'Salir'], 'system_notifications' => ['ticket' => 'Ticket']], 'layouts', 'header');
    }

    protected function tearDown(): void
    {
        foreach ([$this->publicFolder, $this->packageDir] as $dir) {
            if (is_dir($dir)) {
                exec('rm -rf ' . escapeshellarg($dir));
            }
        }
        parent::tearDown();
    }

    private function package(string $key, array $content): void
    {
        @mkdir("{$this->packageDir}/es", 0777, true);
        file_put_contents("{$this->packageDir}/es/{$key}.json", json_encode($content));
    }

    private function app(array $content, string $location = 'modules/user', string $name = 'user_chat'): void
    {
        @mkdir("{$this->publicFolder}/lang/es/{$location}", 0777, true);
        file_put_contents("{$this->publicFolder}/lang/es/{$location}/{$name}.json", json_encode(['es' => $content]));
    }

    private function edited(string $online = 'Conectado'): array
    {
        return ['meta' => ['title' => 'Chat'], 'labels' => ['online' => $online, 'offline' => 'Desconectado']];
    }

    public function test_a_screen_of_a_package_needs_no_file_in_the_app(): void
    {
        $this->assertSame('En línea', LangFiles::read($this->screen, 'es')['labels']['online']);
        $this->assertNull(LangFiles::read(['key' => 'nothing', 'location' => 'x', 'name' => 'nothing'], 'es'));
    }

    public function test_the_app_file_wins_and_its_keys_come_first(): void
    {
        $header = LangFiles::read($this->header, 'es');

        $this->assertSame(['buttons', 'system_notifications'], array_keys($header));
        $this->assertSame(['ticket' => 'Ticket', 'contact_added' => 'Nuevo contacto'], $header['system_notifications']);
        $this->assertSame(['chat_widget'], AppKit::layouts());
    }

    public function test_saving_stores_only_what_changed_with_the_text_it_replaced_and_never_touches_the_files(): void
    {
        LangFiles::save($this->screen, 'es', $this->edited(), userId: 7);

        $override = LangOverride::sole();
        $this->assertSame(['user_chat', 'es', 'labels.online', 'Conectado', 'En línea', 7], [$override->component_key, $override->locale, $override->key, $override->value, $override->base, $override->updated_by]);
        $this->assertSame('Conectado', LangFiles::read($this->screen, 'es')['labels']['online']);
        $this->assertDirectoryDoesNotExist("{$this->publicFolder}/lang/es/modules");
    }

    public function test_saving_the_texts_underneath_back_removes_the_override(): void
    {
        LangFiles::save($this->screen, 'es', $this->edited());
        LangFiles::save($this->screen, 'es', $this->edited('En línea'));

        $this->assertSame(0, LangOverride::count());
    }

    public function test_a_key_nobody_edited_follows_the_package_and_new_keys_appear(): void
    {
        LangFiles::save($this->screen, 'es', $this->edited());
        $this->package('user_chat', ['meta' => ['title' => 'Mensajes'], 'labels' => ['online' => 'En línea', 'offline' => 'Desconectado'], 'new' => 'Nuevo']);

        $content = LangFiles::read($this->screen, 'es');
        $this->assertSame(['Mensajes', 'Nuevo', 'Conectado'], [$content['meta']['title'], $content['new'], $content['labels']['online']]);
        $this->assertSame([], LangFiles::conflicts($this->screen, 'es'));
    }

    public function test_a_text_the_package_changed_after_the_edit_is_a_conflict(): void
    {
        LangFiles::save($this->screen, 'es', $this->edited());
        $this->package('user_chat', ['meta' => ['title' => 'Chat'], 'labels' => ['online' => 'Activo', 'offline' => 'Desconectado']]);

        $this->assertSame(
            [['key' => 'labels.online', 'base' => 'En línea', 'current' => 'Activo', 'removed' => false, 'app' => 'Conectado']],
            LangFiles::conflicts($this->screen, 'es'),
        );
    }

    public function test_a_text_the_developers_changed_in_the_app_file_after_the_edit_is_a_conflict_too(): void
    {
        LangFiles::save($this->header, 'es', ['buttons' => ['logout' => 'Cerrar sesión'], 'system_notifications' => ['ticket' => 'Ticket', 'contact_added' => 'Nuevo contacto']]);
        $this->app(['buttons' => ['logout' => 'Salir de la cuenta'], 'system_notifications' => ['ticket' => 'Ticket']], 'layouts', 'header');

        $this->assertSame('buttons.logout', LangFiles::conflicts($this->header, 'es')[0]['key']);
    }

    public function test_keeping_the_edit_or_taking_the_new_text_resolves_the_conflict(): void
    {
        LangFiles::save($this->screen, 'es', $this->edited());
        $this->package('user_chat', ['meta' => ['title' => 'Chat'], 'labels' => ['online' => 'Activo', 'offline' => 'Desconectado']]);

        LangFiles::keepApp($this->screen, 'es', 'labels.online');
        $this->assertSame([], LangFiles::conflicts($this->screen, 'es'));
        $this->assertSame('Conectado', LangFiles::read($this->screen, 'es')['labels']['online']);

        $this->package('user_chat', ['meta' => ['title' => 'Chat'], 'labels' => ['online' => 'Disponible', 'offline' => 'Desconectado']]);
        LangFiles::takeUnderlying($this->screen, 'es', 'labels.online');
        $this->assertSame('Disponible', LangFiles::read($this->screen, 'es')['labels']['online']);
        $this->assertSame(0, LangOverride::count());
    }

    public function test_saving_again_does_not_resolve_a_pending_conflict(): void
    {
        LangFiles::save($this->screen, 'es', $this->edited());
        $this->package('user_chat', ['meta' => ['title' => 'Chat'], 'labels' => ['online' => 'Activo', 'offline' => 'Desconectado']]);

        LangFiles::save($this->screen, 'es', $this->edited('Conectada'));

        $this->assertSame('En línea', LangOverride::sole()->base);
        $this->assertCount(1, LangFiles::conflicts($this->screen, 'es'));
    }

    public function test_a_key_that_disappeared_is_a_conflict_and_its_edit_is_not_shown(): void
    {
        LangFiles::save($this->screen, 'es', $this->edited());
        $this->package('user_chat', ['meta' => ['title' => 'Chat'], 'labels' => ['offline' => 'Desconectado']]);

        $this->assertTrue(LangFiles::conflicts($this->screen, 'es')[0]['removed']);
        $this->assertArrayNotHasKey('online', LangFiles::read($this->screen, 'es')['labels']);

        LangFiles::keepApp($this->screen, 'es', 'labels.online');
        $this->assertSame(0, LangOverride::count());
    }

    public function test_forgetting_a_package_removes_the_edits_of_its_keys_only(): void
    {
        LangFiles::save($this->screen, 'es', $this->edited());
        LangFiles::save($this->header, 'es', ['buttons' => ['logout' => 'Cerrar sesión'], 'system_notifications' => ['ticket' => 'Ticket', 'contact_added' => 'Contacto nuevo']]);

        $this->assertSame(2, LangFiles::forgetPackage('odenis/chat-laravel', dryRun: true));
        $this->assertSame(3, LangOverride::count());

        $this->assertSame(2, LangFiles::forgetPackage('odenis/chat-laravel'));
        $this->assertSame(['buttons.logout'], LangOverride::pluck('key')->all());
    }
}
