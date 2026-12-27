<?php

use AdaptIT\LaravelOdoo\Exceptions\OdooException;
use AdaptIT\LaravelOdoo\Odoo;
use Orchestra\Testbench\TestCase;

class OdooTest extends TestCase
{
    private static $server;
    private static $url;

    public static function setUpBeforeClass(): void
    {
        $socket = stream_socket_server('tcp://127.0.0.1:0');
        self::$url = stream_socket_get_name($socket, false);
        fclose($socket);

        $null = ['file', DIRECTORY_SEPARATOR === '\\' ? 'NUL' : '/dev/null', 'w'];
        self::$server = proc_open(
            [PHP_BINARY, '-S', self::$url, __DIR__.'/fake-odoo.php'],
            [1 => $null, 2 => $null],
            $pipes
        );

        for ($i = 0; $i < 100 && ! @stream_socket_client('tcp://'.self::$url); $i++) {
            usleep(50000);
        }
    }

    public static function tearDownAfterClass(): void
    {
        proc_terminate(self::$server);
    }

    private function odoo($password = 'secret')
    {
        return (new Odoo())->host('http://'.self::$url)->db('db')->username('admin')->password($password);
    }

    public function test_reads_records(): void
    {
        $odoo = $this->odoo()->connect();

        $this->assertSame(7, $odoo->getUid());
        $this->assertSame([1, 2], $odoo->where('customer', '=', true)->search('res.partner')->all());
        $this->assertSame(2, $odoo->count('res.partner'));
        $this->assertSame('Asha', $odoo->fields('name')->get('res.partner')->first()['name']);
    }

    protected function getPackageProviders($app)
    {
        return [AdaptIT\LaravelOdoo\Providers\OdooServiceProvider::class];
    }

    private function lastRequest()
    {
        return file_get_contents('http://'.self::$url.'/last');
    }

    public function test_sorts_records(): void
    {
        $odoo = $this->odoo();
        $odoo->orderBy('name')->orderBy('id', 'DESC')->search('res.partner');
        $this->assertStringContainsString('name asc, id desc', $this->lastRequest());

        $odoo->search('res.partner');
        $this->assertStringNotContainsString('name asc', $this->lastRequest());

        $this->expectException(OdooException::class);
        $odoo->orderBy('name', 'sideways');
    }

    public function test_finds_one_record(): void
    {
        $this->assertSame('Asha', $this->odoo()->find('res.partner', 1)['name']);
        $this->assertSame('Asha', $this->odoo()->orderBy('name')->first('res.partner')['name']);
    }

    public function test_uses_another_connection(): void
    {
        config(['laravelodoo.connections.shop' => ['host' => 'http://'.self::$url, 'db' => 'shop-db']]);

        $shop = app(Odoo::class)->connection('shop');
        $this->assertSame('shop-db', $shop->getDb());
        $this->assertSame('my-username', $shop->getUserName());
        $this->assertSame([1, 2], $shop->search('res.partner')->all());

        $this->expectException(OdooException::class);
        app(Odoo::class)->connection('missing');
    }

    public function test_sends_the_context(): void
    {
        $odoo = $this->odoo()->context(['lang' => 'fr_FR']);

        $odoo->get('res.partner');
        $this->assertStringContainsString('fr_FR', $this->lastRequest());

        $odoo->fieldsOf('res.partner');
        $this->assertStringContainsString('fr_FR', $this->lastRequest());
    }

    public function test_checks_access_without_calling_connect(): void
    {
        $this->assertTrue($this->odoo()->can('read', 'res.partner'));
    }

    public function test_reads_settings_from_laravel_config(): void
    {
        $this->assertSame('my-db', app(Odoo::class)->getDb());

        config(['laravelodoo.db' => 'cached-db']);
        $this->assertSame('cached-db', app(Odoo::class)->getDb());
    }

    public function test_rejects_bad_credentials(): void
    {
        $this->expectException(OdooException::class);
        $this->odoo('wrong-password')->connect();
    }
}
