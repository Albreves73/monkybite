<?php

$email = "analuciaeua@yahoo.com";

$command = [
    "/usr/bin/php8.3",
    "/var/www/monkybite-cloud/occ",
    "user:setting",
    $email,
    "files",
    "quota"
];

$escaped = implode(" ", array_map("escapeshellarg", $command));

exec($escaped . " 2>&1", $output, $returnCode);

echo "<pre>";
echo "Usuario PHP: ";
exec("id -un", $who);
echo htmlspecialchars(implode("", $who)) . "\n\n";

echo "Resultado OCC:\n";
echo htmlspecialchars(implode("\n", $output));
echo "\nCodigo: " . $returnCode;
echo "</pre>";
