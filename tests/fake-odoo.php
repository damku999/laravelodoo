<?php // Router for PHP's built-in server that answers like Odoo's XML-RPC API.

$log = sys_get_temp_dir().'/fake-odoo-'.$_SERVER['SERVER_PORT'].'.log';

if ($_SERVER['REQUEST_URI'] === '/last') {
    readfile($log);
    return;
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
