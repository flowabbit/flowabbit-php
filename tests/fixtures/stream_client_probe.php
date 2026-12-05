<?php
// Runs StreamContextHttpClient in a fresh PHP process with every diagnostic
// recorded, so a notice emitted while the SDK classes are compiled is caught.
// argv: autoload path, base URL. Prints one JSON object.
$diagnostics = array();
set_error_handler(function ($errno, $errstr, $file, $line) use (&$diagnostics) {
    $diagnostics[] = $errno . ': ' . $errstr . ' @ ' . basename($file) . ':' . $line;
    return true;
});
error_reporting(-1);
require $argv[1];

$client = new \Flowabbit\Http\StreamContextHttpClient(5.0);
$out = array();
foreach (array('ok' => array('POST', '/ok', '{"x":1}'), 'problem' => array('GET', '/problem', null)) as $name => $req) {
    $resp = $client->request($req[0], $argv[2] . $req[1], array('Accept' => 'application/json'), $req[2], 5.0);
    $out[$name] = array('status' => $resp->getStatus(), 'headers' => $resp->getHeaders(), 'body' => $resp->getBody());
}
$out['diagnostics'] = $diagnostics;
echo json_encode($out);
