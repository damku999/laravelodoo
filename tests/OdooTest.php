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

    public function test_rejects_bad_credentials(): void
    {
        $this->expectException(OdooException::class);
        $this->odoo('wrong-password')->connect();
    }
}
