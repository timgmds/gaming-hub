<?php

// Démo en ligne : crée le compte de démonstration (sans droits d'administration) dans la base neuve.
$pdo = new PDO(
    sprintf('mysql:host=%s;port=%s;dbname=%s;charset=utf8mb4', getenv('DB_HOST'), getenv('DB_PORT'), getenv('DB_NAME')),
    getenv('DB_USER'),
    getenv('DB_PASS'),
    [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION],
);
$pdo->prepare('INSERT INTO users (username, password) VALUES (?, ?)')
    ->execute([getenv('DEMO_USER'), password_hash(getenv('DEMO_PASSWORD'), PASSWORD_DEFAULT)]);
