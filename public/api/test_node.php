require_once __DIR__ . '/../includes/init.php';

$auth = getAuth();
$auth->requireLogin();

$nodePath = 'node';
$workerScript = realpath(__DIR__ . "/../../worker/index.js");
$cmd = "export PATH=\"/opt/plesk/node/24/bin:/opt/plesk/node/22/bin:/opt/plesk/node/20/bin:/opt/plesk/node/18/bin:/usr/local/bin:/usr/bin:\$PATH\"; \"$nodePath\" \"$workerScript\" 2>&1";

echo "Running: $cmd\n\n";

$descriptorspec = [
   0 => ["pipe", "r"],  // stdin
   1 => ["pipe", "w"],  // stdout
   2 => ["pipe", "w"]   // stderr
];

$process = proc_open($cmd, $descriptorspec, $pipes);

if (is_resource($process)) {
    // Wait for 3 seconds to gather output, then kill it
    sleep(3);
    $status = proc_get_status($process);
    
    stream_set_blocking($pipes[1], 0);
    stream_set_blocking($pipes[2], 0);
    
    $stdout = stream_get_contents($pipes[1]);
    $stderr = stream_get_contents($pipes[2]);
    
    fclose($pipes[0]);
    fclose($pipes[1]);
    fclose($pipes[2]);
    
    if ($status['running']) {
        proc_terminate($process);
    }
    proc_close($process);
    
    echo "STDOUT:\n$stdout\n\nSTDERR:\n$stderr";
}
