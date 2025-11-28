<?php
// Basic configuration and helpers for Casa Pelaez PHP endpoints

// TODO: Fill in with your actual Hostinger/MySQL credentials
const DB_HOST = 'localhost';
const DB_NAME = 'casapelaez';
const DB_USER = 'db_user';
const DB_PASS = 'db_password';

date_default_timezone_set('Asia/Manila');

function get_pdo(): PDO {
    $dsn = 'mysql:host=' . DB_HOST . ';dbname=' . DB_NAME . ';charset=utf8mb4';
    $options = [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES => false,
    ];
    return new PDO($dsn, DB_USER, DB_PASS, $options);
}

function json_response(array $data, int $status = 200): void {
    http_response_code($status);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode($data, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
}

function require_post_params(array $required): array {
    $missing = [];
    foreach ($required as $key) {
        if (!isset($_POST[$key]) || trim((string)$_POST[$key]) === '') {
            $missing[] = $key;
        }
    }
    if (!empty($missing)) {
        json_response([
            'success' => false,
            'error' => 'Missing required parameters',
            'missing' => $missing,
        ], 400);
        exit;
    }
    $out = [];
    foreach ($required as $key) {
        $out[$key] = trim((string)$_POST[$key]);
    }
    return $out;
}