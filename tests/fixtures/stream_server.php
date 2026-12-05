<?php
// Router for `php -S`: fixed responses for StreamContextHttpClientTest.
$path = parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);
if ($path === '/ok') {
    header('Content-Type: application/json');
    header('X-Request-Id: req-ok');
    header('X-Multi: a');
    header('X-Multi: b', false);
    echo json_encode(array('method' => $_SERVER['REQUEST_METHOD'], 'body' => file_get_contents('php://input')));
    return true;
}
if ($path === '/problem') {
    http_response_code(404);
    header('Content-Type: application/problem+json');
    header('X-Request-Id: req-404');
    echo '{"code":"SHIPMENT_NOT_FOUND","detail":"Shipment not found","request_id":"req-404"}';
    return true;
}
http_response_code(500);
echo 'unexpected path';
return true;
