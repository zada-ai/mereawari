<?php
/**
 * Temporary script to check storage directory permissions
 * Access via: https://your-domain.com/check-permissions.php
 * DELETE THIS FILE after checking!
 */

$base_path = dirname(__DIR__);

$directories_to_check = [
    'storage',
    'storage/app',
    'storage/app/public',
    'storage/framework',
    'storage/framework/cache',
    'storage/framework/cache/data',
    'storage/framework/sessions',
    'storage/framework/views',
    'storage/logs',
    'bootstrap/cache',
];

echo "<h1>Directory & Permission Check</h1>";
echo "<p><strong>Base Path:</strong> " . $base_path . "</p>";
echo "<hr>";

foreach ($directories_to_check as $dir) {
    $full_path = $base_path . '/' . $dir;

    echo "<div style='margin: 10px 0; padding: 10px; background: #f5f5f5; border-left: 4px solid ";

    if (file_exists($full_path)) {
        if (is_dir($full_path)) {
            $perms = substr(sprintf('%o', fileperms($full_path)), -4);
            $is_writable = is_writable($full_path);

            echo $is_writable ? "green" : "red";
            echo ";'>";
            echo "<strong>✓ {$dir}</strong><br>";
            echo "Path: {$full_path}<br>";
            echo "Permissions: {$perms} ";
            echo $is_writable ? "<span style='color:green'>(Writable)</span>" : "<span style='color:red'>(NOT Writable)</span>";
            echo "<br>Owner: " . (function_exists('posix_getpwuid') ? posix_getpwuid(fileowner($full_path))['name'] : 'N/A');
        } else {
            echo "orange;'>";
            echo "<strong>⚠ {$dir}</strong><br>";
            echo "Path: {$full_path}<br>";
            echo "<span style='color:orange'>EXISTS but is NOT a directory!</span>";
        }
    } else {
        echo "red;'>";
        echo "<strong>✗ {$dir}</strong><br>";
        echo "Path: {$full_path}<br>";
        echo "<span style='color:red'>DOES NOT EXIST - Needs to be created!</span>";
    }

    echo "</div>";
}

echo "<hr>";
echo "<h2>Recommended Actions:</h2>";
echo "<pre style='background: #000; color: #0f0; padding: 15px;'>";
echo "# Connect to your server via SSH and run:\n\n";
echo "cd " . $base_path . "\n\n";
echo "# Create missing directories\n";
echo "mkdir -p storage/framework/cache/data\n";
echo "mkdir -p storage/framework/sessions\n";
echo "mkdir -p storage/framework/views\n";
echo "mkdir -p storage/logs\n";
echo "mkdir -p storage/app/public\n\n";
echo "# Fix permissions (try this first)\n";
echo "chmod -R 775 storage\n";
echo "chmod -R 775 bootstrap/cache\n\n";
echo "# Fix ownership (replace 'www-data' with your web server user)\n";
echo "# Common users: www-data, apache, nginx, or your username\n";
echo "chown -R www-data:www-data storage\n";
echo "chown -R www-data:www-data bootstrap/cache\n";
echo "</pre>";

echo "<hr>";
echo "<p style='color: red; font-weight: bold;'>⚠️ DELETE THIS FILE (check-permissions.php) AFTER CHECKING!</p>";
?>
