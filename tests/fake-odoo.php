<?php // Router for PHP's built-in server that answers like Odoo's XML-RPC and JSON-2 APIs.

$log = sys_get_temp_dir().'/fake-odoo-'.$_SERVER['SERVER_PORT'].'.log';

if ($_SERVER['REQUEST_URI'] === '/last') {
    readfile($log);
    return;
}

// JSON-2. Like Odoo, it refuses unknown arguments, and ids for methods that take none.
if (strpos($_SERVER['REQUEST_URI'], '/xmlrpc') !== 0) {
    $answer = function ($status, $data) {
        http_response_code($status);
        header('Content-Type: application/json');
        echo json_encode($data);
    };

    if ($_SERVER['REQUEST_URI'] === '/web/version') {
        return $answer(200, ['version_info' => [19, 0, 0, 'final', 0, ''], 'version' => '19.0']);
    }

    $body = json_decode($request = file_get_contents('php://input'), true);
    file_put_contents($log, json_encode([
        'url' => $_SERVER['REQUEST_URI'],
        'db' => isset($_SERVER['HTTP_X_ODOO_DATABASE']) ? $_SERVER['HTTP_X_ODOO_DATABASE'] : null,
        'raw' => $request,
        'body' => $body,
    ]));

    if ($_SERVER['HTTP_AUTHORIZATION'] === 'bearer moved') {
        header('Location: /elsewhere', true, 302);
        return;
    }
    if ($_SERVER['HTTP_AUTHORIZATION'] !== 'bearer good-key') {
        return $answer(401, ['name' => 'werkzeug.exceptions.Unauthorized', 'message' => 'Invalid apikey']);
    }

    $methods = [
        'context_get' => [[], ['lang' => 'en_US', 'uid' => 7]],
        'search' => [['domain', 'offset', 'limit', 'order'], [1, 2]],
        'search_count' => [['domain', 'limit'], 2],
        'search_read' => [['domain', 'fields', 'offset', 'limit', 'order'], null],
        'create' => [['vals_list'], [8, 9]],
        'fields_get' => [['allfields', 'attributes'], ['name' => ['type' => 'char']]],
        'has_access' => [['ids', 'operation'], isset($body['operation']) && $body['operation'] === 'read'],
        'write' => [['ids', 'vals'], true],
        'unlink' => [['ids'], true],
        'action_confirm' => [['ids'], true],
    ];
    list(, , , , $method) = explode('/', $_SERVER['REQUEST_URI']);

    if (! isset($methods[$method])) {
        return $answer(404, ['message' => "no method $method"]);
    }
    if ($unknown = array_diff(array_keys($body), $methods[$method][0], ['context'])) {
        return $answer(422, ['message' => 'got an unexpected keyword argument '.implode(', ', $unknown)]);
    }
    if ($method === 'search_read') {
        // Five records, so paging can be tested.
        $after = 0;
        foreach ($body['domain'] as $rule) {
            $after = $rule[0] === 'id' && $rule[1] === '>' ? $rule[2] : $after;
        }
        $ids = array_filter(range(1, 5), function ($id) use ($after) { return $id > $after; });
        $ids = array_slice($ids, 0, isset($body['limit']) ? $body['limit'] : null);

        return $answer(200, array_map(function ($id) { return ['id' => $id, 'name' => "Partner $id"]; }, $ids));
    }

    return $answer(200, $methods[$method][1]);
}

preg_match('~<methodName>([^<]+)</methodName>~', $request = file_get_contents('php://input'), $m);
file_put_contents($log, $request);

$int = function ($i) { return "<value><int>$i</int></value>"; };
$list = function ($items) { return '<value><array><data>'.implode('', $items).'</data></array></value>'; };

if (strpos($request, 'wrong-password') !== false) {
    $value = '<value><boolean>0</boolean></value>';
} elseif ($m[1] === 'authenticate') {
    $value = $int(7);
} elseif (strpos($request, 'check_access_rights') !== false) {
    $value = '<value><boolean>1</boolean></value>';
} elseif (strpos($request, 'search_count') !== false) {
    $value = $int(2);
} elseif (strpos($request, '>search<') !== false) {
    $value = $list([$int(1), $int(2)]);
} else {
    $value = $list(['<value><struct><member><name>name</name><value><string>Asha</string></value></member></struct></value>']);
}

header('Content-Type: text/xml');
echo "<?xml version=\"1.0\"?><methodResponse><params><param>$value</param></params></methodResponse>";
