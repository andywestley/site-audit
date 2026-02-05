<?php
header('Content-Type: text/plain');
echo "User: " . get_current_user() . "\n";
echo "PHP via exec: " . exec('which php') . "\n";
echo "Node via exec: " . exec('which node') . "\n";
echo "PATH: " . getenv('PATH') . "\n";
