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

    private function jsonOdoo($key = 'good-key')
    {
        return new Odoo(['host' => 'http://'.self::$url.'/', 'db' => 'shop', 'api-key' => $key]);
    }

    private function lastBody()
    {
        return json_decode($this->lastRequest(), true)['body'];
    }

    public function test_json2_reads_records(): void
    {
        $odoo = $this->jsonOdoo();

        $this->assertSame(7, $odoo->connect()->getUid());
        $this->assertSame('19.0', $odoo->version('server_version'));
        $this->assertSame([1, 2], $odoo->search('res.partner')->all());
        $this->assertSame(2, $odoo->where('is_company', true)->count('res.partner'));
        $this->assertSame('char', $odoo->fieldsOf('res.partner')['name']['type']);
        $this->assertTrue($odoo->can('read', 'res.partner'));
        $this->assertFalse($odoo->can('unlink', 'res.partner'));

        $partners = $odoo->context(['lang' => 'fr_FR'])->where('is_company', true)->fields('name')->orderBy('name')->limit(2)->get('res.partner');
        $this->assertSame('Partner 1', $partners->first()['name']);

        $last = json_decode($this->lastRequest(), true);
        $this->assertSame('/json/2/res.partner/search_read', $last['url']);
        $this->assertSame('shop', $last['db']);
        $this->assertEquals([
            'domain' => [['is_company', '=', true]], 'fields' => ['name'], 'limit' => 2, 'offset' => 0,
            'order' => 'name asc', 'context' => ['lang' => 'fr_FR'],
        ], $last['body']);

        $odoo->get('res.partner');
        $this->assertSame(['domain' => [], 'context' => ['lang' => 'fr_FR']], $this->lastBody());
    }

    public function test_json2_writes_records(): void
    {
        $odoo = $this->jsonOdoo();

        $this->assertSame(8, $odoo->create('res.partner', ['name' => 'Asha']));
        $this->assertSame(['vals_list' => [['name' => 'Asha']]], $this->lastBody());

        $this->assertSame([8, 9], $odoo->createMany('res.partner', [['name' => 'A'], ['name' => 'B']])->all());
        $this->assertCount(2, $this->lastBody()['vals_list']);

        $this->assertTrue($odoo->where('id', 1)->update('res.partner', ['name' => 'B']));
        $this->assertSame(['ids' => [1, 2], 'vals' => ['name' => 'B']], $this->lastBody());

        $this->assertTrue($odoo->deleteById('res.partner', 3));
        $this->assertSame(['ids' => [3]], $this->lastBody());

        $this->assertTrue($odoo->call('sale.order', 'action_confirm', [[5]])->first());
        $this->assertSame(['ids' => [5]], $this->lastBody());
    }

    public function test_chunk_goes_through_all_records(): void
    {
        $seen = [];
        $this->jsonOdoo()->where('is_company', true)->chunk('res.partner', 2, function ($partners) use (&$seen) {
            $seen[] = $partners->pluck('id')->all();
        });
        $this->assertSame([[1, 2], [3, 4], [5]], $seen);
        $this->assertSame([['is_company', '=', true], ['id', '>', 4]], $this->lastBody()['domain']);

        $calls = 0;
        $this->jsonOdoo()->chunk('res.partner', 2, function () use (&$calls) {
            $calls++;

            return false;
        });
        $this->assertSame(1, $calls);
    }

    public function test_json2_reports_errors(): void
    {
        foreach ([
            [401, 'Invalid apikey', function () { $this->jsonOdoo('old-key')->connect(); }],
            [404, 'no method', function () { $this->jsonOdoo()->call('res.partner', 'nothing'); }],
            [302, 'final address', function () { $this->jsonOdoo('moved')->connect(); }],
            [0, 'needs names', function () { $this->jsonOdoo()->call('res.partner', 'custom', [[1], 'x']); }],
            [0, 'Could not connect', function () { $this->jsonOdoo()->host('http://127.0.0.1:1')->connect(); }],
            [0, 'line break', function () { $this->jsonOdoo("good-key\r\nX-Other: 1")->connect(); }],
        ] as list($status, $message, $call)) {
            try {
                $call();
                $this->fail("Expected: $message");
            } catch (OdooException $e) {
                $this->assertStringContainsString($message, $e->getMessage());
                $this->assertSame($status, $e->getCode());
            }
        }
    }

    public function test_api_key_from_the_config_selects_json2(): void
    {
        config(['laravelodoo.host' => 'http://'.self::$url, 'laravelodoo.api-key' => 'good-key']);

        $this->assertSame('Partner 1', app(Odoo::class)->first('res.partner')['name']);
    }
}
