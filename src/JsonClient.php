<?php

namespace AdaptIT\LaravelOdoo;

use AdaptIT\LaravelOdoo\Exceptions\OdooException;

/**
 * Client for the JSON-2 API of Odoo 19 and later: POST /json/2/<model>/<method>.
 */
class JsonClient
{
    /**
     * JSON-2 takes named arguments only. These are the names of the positional
     * arguments of the common methods.
     */
    const ARGUMENTS = [
        'search' => ['domain', 'offset', 'limit', 'order'],
        'search_count' => ['domain', 'limit'],
        'search_read' => ['domain', 'fields', 'offset', 'limit', 'order'],
        'name_search' => ['name', 'domain', 'operator', 'limit'],
        'name_create' => ['name'],
        'fields_get' => ['allfields', 'attributes'],
        'default_get' => ['fields'],
        'create' => ['vals_list'],
        'read' => ['ids', 'fields', 'load'],
        'write' => ['ids', 'vals'],
        'copy' => ['ids', 'default'],
    ];

    private $host;
    private $db;
    private $key;
    private $timeout;

    public function __construct($host, $db, $key, $timeout = 30)
    {
        $this->host = $host;
        $this->db = $db;
        $this->key = $key;
        $this->timeout = $timeout;
    }

    /**
     * Call a model method.
     *
     * @param string $model
     * @param string $method
     * @param array $arguments positional arguments
     * @param array $named named arguments
     * @param array $context
     * @return mixed
     * @throws OdooException
     */
    public function call($model, $method, array $arguments = [], array $named = [], array $context = [])
    {
        $names = isset(self::ARGUMENTS[$method]) ? self::ARGUMENTS[$method] : ['ids'];

        if (count($arguments) > count($names))
            throw new OdooException("Odoo's JSON-2 API needs names for the arguments of [$method]. Pass them as the last array, for example ['name' => 'value'].");

        foreach (array_values($arguments) as $i => $value)
            $named[$names[$i]] = $value;

        // Odoo has its own default for everything that is left out.
        $named = array_filter($named, function ($value) {
            return $value !== null;
        });

        if (isset($named['ids'])) $named['ids'] = array_values((array) $named['ids']);
        if (isset($named['vals'])) $named['vals'] = (object) $named['vals'];
        if ($context) $named['context'] = $context;

        return $this->request('POST', '/json/2/' . rawurlencode($model) . '/' . rawurlencode($method), $named);
    }

    /**
     * Get the server version. Needs no API key.
     *
     * @return array
     * @throws OdooException
     */
    public function version()
    {
        $version = $this->request('GET', '/web/version');

        // The same keys as the XML-RPC API.
        return [
            'server_version' => $version['version'],
            'server_version_info' => $version['version_info'],
        ];
    }

    private function request($verb, $path, array $body = [])
    {
        $headers = ['Accept: application/json', 'User-Agent: laravelodoo'];
        $content = '';

        if ($verb === 'POST') {
            $headers[] = 'Content-Type: application/json; charset=utf-8';
            $headers[] = 'Authorization: bearer ' . $this->key;
            $content = json_encode((object) $body);

            if ($content === false)
                throw new OdooException('The data is not valid UTF-8 text: ' . json_last_error_msg());
        }

        if ($this->db) $headers[] = 'X-Odoo-Database: ' . $this->db;

        if (preg_match('/[\r\n]/', implode('', $headers)))
            throw new OdooException('The API key or database name contains a line break.');

        // Redirects are not followed, because that would send the key to another address.
        $stream = @fopen($this->host . $path, 'r', false, stream_context_create(['http' => [
            'method' => $verb,
            'header' => implode("\r\n", $headers),
            'content' => $content,
            'timeout' => $this->timeout,
            'ignore_errors' => true,
            'follow_location' => 0,
        ]]));

        if (!$stream)
            throw new OdooException('Could not connect to Odoo at ' . $this->host . '.');

        $answer = stream_get_contents($stream);
        $meta = stream_get_meta_data($stream);
        fclose($stream);

        if (!empty($meta['timed_out']))
            throw new OdooException('Odoo did not answer in time.');

        $status = preg_match('~^HTTP/\S+ (\d+)~', $meta['wrapper_data'][0], $match) ? (int) $match[1] : 0;
        $data = json_decode($answer, true);

        if ($status === 200 && json_last_error() === JSON_ERROR_NONE)
            return $data;

        if (is_array($data) && isset($data['message']))
            throw new OdooException($data['message'], $status);

        $hint = $status >= 300 && $status < 400 ? ' The host redirects, so use its final address.' : '';
        $hint = $status === 404 ? ' The JSON-2 API needs Odoo 19 or later.' : $hint;

        throw new OdooException("Odoo answered with status $status." . $hint, $status);
    }
}
