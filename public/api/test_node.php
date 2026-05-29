<?php
$nodePath = 'node';
$cmd = "export PATH=\"/opt/plesk/node/24/bin:/opt/plesk/node/22/bin:/opt/plesk/node/20/bin:/opt/plesk/node/18/bin:/usr/local/bin:/usr/bin:\$PATH\"; which node; node -v; node -e \"console.log('Node works!');\" 2>&1";
exec($cmd, $output, $return_var);
echo "PATH used: " . $cmd . "\n";
echo "Return var: " . $return_var . "\n";
echo "Output: \n" . implode("\n", $output);
