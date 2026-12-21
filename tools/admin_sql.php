<?php
// Run only locally. No database credentials or connection are needed.
if (PHP_SAPI !== 'cli') exit(1);
$email = strtolower(trim($argv[1] ?? ''));
if (!filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($email)>191 || !str_ends_with($email,'@adminpeakgear.com')) {
    fwrite(STDERR, "Usage: php tools/admin_sql.php yourname@adminpeakgear.com\n");
    exit(1);
}
$password = bin2hex(random_bytes(16));
$hash = password_hash($password, PASSWORD_DEFAULT);
printf("Temporary password (store securely; do not share): %s\n\n", $password);
printf("Run only this SQL in the selected hosting database via phpMyAdmin:\n");
printf("INSERT INTO users (name,email,password,role) VALUES ('PeakGear Management', CONVERT(0x%s USING utf8mb4), '%s', 'admin');\n", bin2hex($email), $hash);
